<?php

require_once __DIR__ . '/migration_helper.class.inc.php';

/**
 * 管理画面のテーマが RevoStyle（更新を止めた古いテーマ）のサイトを、アップデートで AuroraFlow に切り替える（#2358）。
 * 切り替えるかの判定は pending() の 1 か所で、アップデーターのオプションの画面（install/actions/options.php・summary.php）と
 * install/instprocessor.php・CLI の migrate が使う。Web は画面で利用者に聞き、CLI の migrate は聞かずに切り替える。
 * システム設定とユーザーごとの設定（user_settings）の manager_theme の両方を切り替える
 */
final class EvoRevoStyleSwitch
{
    const FROM = 'RevoStyle';
    const TO = 'AuroraFlow';
    /** この版以前から上げるときだけ切り替える。上げたあとは settings_version が上がるので、二度は聞かない */
    const UNTIL_VERSION = '1.3.3';

    /**
     * settings_version と、RevoStyle を使っているか（システム設定かユーザーごとの設定のどちらか）から、切り替えの対象かを決める。
     * settings_version が '0' か空のサイトはバージョンが分からない（新規インストールのあと設定を保存していないサイトも含む）ので、
     * 1.3.3 以前とみなして対象にする
     */
    public static function applies(string $settingsVersion, bool $usesFrom): bool
    {
        if (!$usesFrom) {
            return false;
        }
        if ($settingsVersion === '' || $settingsVersion === '0') {
            return true;
        }
        // 末尾の J や rc などを除いた数字の部分で比べる
        return preg_match('/^[0-9]+(?:\.[0-9]+){0,2}/', $settingsVersion, $m) === 1
            && version_compare($m[0], self::UNTIL_VERSION, '<=');
    }

    /**
     * 今の DB が切り替えの対象か。アップデートの手順が settings_version を上げる前に呼ぶ。
     * 設定を読めないときは例外を投げる
     */
    public static function pending(): bool
    {
        $m = new EvoMigrationHelper();
        $usesFrom = $m->setting('manager_theme') === self::FROM || self::userCount($m) > 0;
        return self::applies((string) $m->setting('settings_version', ''), $usesFrom);
    }

    /**
     * 切り替え先のテーマが使えるか（フォルダーに style.php があるか）
     */
    public static function targetAvailable(): bool
    {
        return is_file(MODX_MANAGER_PATH . 'media/style/' . self::TO . '/style.php');
    }

    /**
     * 対象のサイトなら切り替えて、結果を返す（アップデーターと CLI の共通の入口）。例外は投げず、アップデートを止めない
     *
     * @param bool $switch 切り替えるか（利用者が「変更しない」を選んだときは false）
     * @return array ['result' => 結果, ...]。結果は skipped（対象でない）・declined（切り替えないことを選んだ）・
     *     missing（切り替え先のフォルダーが無い）・failed（読み書きの失敗。error 付き）・switched（apply() の system・users 付き）
     */
    public static function run(bool $switch): array
    {
        try {
            if (!self::pending()) {
                return ['result' => 'skipped'];
            }
            if (!$switch) {
                return ['result' => 'declined'];
            }
            if (!self::targetAvailable()) {
                return ['result' => 'missing'];
            }
            return ['result' => 'switched'] + self::apply();
        } catch (Throwable $e) {
            return ['result' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * RevoStyle になっている manager_theme を、システム設定とユーザーごとの設定の両方で切り替え先にする。
     * 1 つのトランザクションで替える。読み書きに失敗したら、何も替えずに例外を投げる。
     * トランザクションの効かない MyISAM の表では、システム設定だけ替わって残ることがある（残りは、CLI の migrate をもう一度実行すれば替わる）
     *
     * @return array{system: bool, users: int} system はシステム設定を替えたか、users は替えたユーザーの数
     */
    public static function apply(): array
    {
        $m = new EvoMigrationHelper();
        $system = $m->setting('manager_theme') === self::FROM;
        $users = self::userCount($m);
        $to = db()->escape(self::TO);
        // 片方だけ替わった状態を残さない
        $m->exec('START TRANSACTION');
        try {
            if ($system) {
                $m->exec(sprintf(
                    "UPDATE %s SET setting_value='%s' WHERE setting_name='manager_theme'",
                    $m->table('system_settings'),
                    $to
                ));
            }
            if ($users > 0) {
                $m->exec(sprintf(
                    "UPDATE %s SET setting_value='%s' WHERE %s",
                    $m->table('user_settings'),
                    $to,
                    self::userWhere()
                ));
            }
            $m->exec('COMMIT');
        } catch (Throwable $e) {
            db()->query('ROLLBACK', false);
            throw $e;
        }
        return ['system' => $system, 'users' => $users];
    }

    /** ユーザーごとの設定で RevoStyle を選んでいるユーザーの数 */
    private static function userCount(EvoMigrationHelper $m): int
    {
        $rows = $m->rows(sprintf(
            'SELECT COUNT(*) AS n FROM %s WHERE %s',
            $m->table('user_settings'),
            self::userWhere()
        ));
        return (int) ($rows[0]['n'] ?? 0);
    }

    private static function userWhere(): string
    {
        return "setting_name='manager_theme' AND setting_value='" . db()->escape(self::FROM) . "'";
    }
}
