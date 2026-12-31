<?php

require_once __DIR__ . '/release_source.class.inc.php';

/**
 * 新しいバージョンの確認。設定（ONLINE_UPDATE）・間隔・結果の記録・排他を持つ。
 * 記録は temp/update_check.json の派生データで、消してもよい。知らせるものは、読むたびに今のバージョンから選ぶ
 */
final class EvoUpdateCheck
{
    /** .env か extra.config.php の putenv() で指定する。値は off・check・apply（指定が無ければ check） */
    public const SETTING = 'ONLINE_UPDATE';

    /** 利用者がダッシュボードで閉じた知らせのタグ（, 区切り）を持つ、個人の設定（user_settings）の名前 */
    public const CLOSED_SETTING = 'dashboard_update_closed';

    /** 確認の間隔（秒） */
    public const INTERVAL = 86400;

    private const TIMEOUT = 10;

    /** GitHub から届く値で使うのは、この形のタグだけ */
    private const TAG = '/\Arelease-[0-9]+(?:\.[0-9]+){1,2}J?\z/';

    private $file;

    private $lockFile;

    private $log;

    /**
     * @param string|null $dir 記録を置くディレクトリ
     * @param callable|null $log 失敗の理由を受けて残す処理。省くとシステムログ
     */
    public function __construct(?string $dir = null, ?callable $log = null)
    {
        $dir = rtrim($dir ?? MODX_BASE_PATH . 'temp/', '/') . '/';
        $this->file = $dir . 'update_check.json';
        $this->lockFile = $dir . 'update_check.lock';
        $this->log = $log ?? static function (string $error): void {
            evo()->logEvent(0, 2, 'Failed to check for a new version', 'Update check', ['reason' => $error]);
        };
    }

    /** @return string off（使わない）・check（知らせと、アップデートできるかの確認）・apply（画面からのアップデートも）・invalid（使えない値） */
    public static function mode(): string
    {
        $value = env(self::SETTING, 'check');
        return in_array($value, ['off', 'check', 'apply'], true) ? $value : 'invalid';
    }

    /** 知らせと、アップデートできるかの確認を使うか */
    public static function enabled(): bool
    {
        return in_array(self::mode(), ['check', 'apply'], true);
    }

    /** 今、取りに行く時か */
    public function due(int $now): bool
    {
        return self::enabled() && self::expired($this->read(), $now);
    }

    /**
     * 間隔が過ぎていれば（$force なら間隔を見ずに）、リリースの一覧を取って記録する。
     * 取りに行く前に時刻を書くので、失敗も 1 回に数える。失敗の理由は返してシステムログに残し、記録には成否だけを書く
     * （応答の本文にサーバーの IP アドレスが入ることがある）。ログに残すのは、前回が成功か初めてのときだけ
     *
     * @param callable|null $fetch リリースの一覧を返す処理
     * @return array{state: string, error: string} state は checked・fresh・busy・failed・off・invalid
     */
    public function run(int $now, bool $force = false, ?callable $fetch = null): array
    {
        if (!self::enabled()) {
            return self::result(self::mode());
        }
        // 書けないときの警告で画面を止めず、理由を結果として返す
        $lock = @fopen($this->lockFile, 'c');
        if ($lock === false) {
            return $this->fail("Cannot write {$this->lockFile}", false);
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return self::result('busy');
        }
        try {
            return $this->check($now, $force, $fetch ?? static function (): array {
                return EvoReleaseSource::releases(self::TIMEOUT);
            });
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * 知らせるバージョン。same は今と同じ系列の、other は別の系列の、今より新しい最新のタグ。無ければ null
     *
     * @param string $closed CLOSED_SETTING の値。閉じたタグは null にする
     * @return array{same: string|null, other: string|null}
     */
    public function notice(string $current, string $closed = ''): array
    {
        $releases = self::enabled() ? $this->read()['releases'] : [];
        $same = EvoReleaseSource::pick($releases, $current);
        $other = EvoReleaseSource::newestOfOtherSeries($releases, $current);
        $closed = explode(',', $closed);
        return array_map(static function (?string $tag) use ($closed): ?string {
            return in_array($tag, $closed, true) ? null : $tag;
        }, ['same' => $same['tag_name'] ?? null, 'other' => $other['tag_name'] ?? null]);
    }

    /**
     * $tag の知らせを閉じたあとの CLOSED_SETTING の値。今の知らせにないタグは残さないので、2 つより増えない
     */
    public function close(string $tag, string $closed, string $current): string
    {
        $shown = array_filter($this->notice($current));
        return implode(',', array_intersect($shown, array_merge(explode(',', $closed), [$tag])));
    }

    private function check(int $now, bool $force, callable $fetch): array
    {
        $record = $this->read();
        if (!$force && !self::expired($record, $now)) {
            return self::result('fresh');
        }
        $previousFailed = $record['failed'];
        $record['checked_at'] = $now;
        if (!$this->write($record)) {
            return $this->fail("Cannot write {$this->file}", $previousFailed);
        }

        $error = '';
        // 通信の警告は、本体のエラーの処理に渡さず、失敗の理由にする
        set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $level)) {
                return true;
            }
            throw new ErrorException($message, 0, $level, $file, $line);
        }, E_WARNING);
        try {
            $releases = $fetch();
            $record['releases'] = self::published($releases);
            $record['failed'] = false;
        } catch (Exception $e) {
            $record['failed'] = true;
            $error = $e->getMessage();
        } finally {
            restore_error_handler();
        }

        if (!$this->write($record)) {
            return $this->fail("Cannot write {$this->file}", $previousFailed);
        }
        return $record['failed'] ? $this->fail($error, $previousFailed) : self::result('checked');
    }

    private function fail(string $error, bool $previousFailed): array
    {
        if (!$previousFailed) {
            ($this->log)($error);
        }
        return self::result('failed', $error);
    }

    private static function result(string $state, string $error = ''): array
    {
        return ['state' => $state, 'error' => $error];
    }

    /** 公開済みの正式版のタグだけを残す */
    private static function published(array $releases): array
    {
        $result = [];
        foreach ($releases as $release) {
            if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                continue;
            }
            $tag = $release['tag_name'] ?? null;
            if (is_string($tag) && preg_match(self::TAG, $tag)) {
                $result[] = ['tag_name' => $tag];
            }
        }
        return $result;
    }

    /** 記録の時刻が未来のときも、過ぎたものとして扱う */
    private static function expired(array $record, int $now): bool
    {
        return $record['checked_at'] > $now || $now - $record['checked_at'] >= self::INTERVAL;
    }

    /** 無い・壊れた記録は、記録が無いものとする */
    private function read(): array
    {
        $record = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
        if (
            !is_array($record)
            || !is_int($record['checked_at'] ?? null)
            || !is_bool($record['failed'] ?? null)
            || !is_array($record['releases'] ?? null)
        ) {
            return ['checked_at' => 0, 'failed' => false, 'releases' => []];
        }
        return $record;
    }

    private function write(array $record): bool
    {
        $temporary = $this->file . '.tmp';
        return @file_put_contents($temporary, json_encode($record)) !== false && @rename($temporary, $this->file);
    }
}
