<?php

require_once __DIR__ . '/migrator.class.inc.php';
require_once __DIR__ . '/version_requirement.class.inc.php';

/**
 * 管理画面のテーマが RevoStyle（更新を止めた古いテーマ）のサイトを、アップデートで AuroraFlow に切り替える（#2358）。
 * 切り替えるかの判定は pending() の 1 か所で、アップデーターのオプションの画面（install/actions/options.php・summary.php）と
 * EvoSetup::upgrade() が使う。Web は画面で利用者に聞き、CLI の migrate は聞かずに切り替える。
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
     * settings_version が '0' か空（設定を一度も保存していない）のサイトは 1.3.3 以前なので対象にする
     */
    public static function applies(string $settingsVersion, bool $usesFrom): bool
    {
        if (!$usesFrom) {
            return false;
        }
        if ($settingsVersion === '' || $settingsVersion === '0') {
            return true;
        }
        return EvoVersionRequirement::satisfies($settingsVersion, '<=' . self::UNTIL_VERSION);
    }

    /**
     * 今の DB が切り替えの対象か。アップデートの手順が settings_version を上げる前に呼ぶ。
     * 設定を読めないときは例外を投げる
     */
    public static function pending(): bool
    {
        $usesFrom = self::systemTheme() === self::FROM || self::userCount() > 0;
        return self::applies((new EvoMigrator())->settingsVersion(), $usesFrom);
    }

    /**
     * 切り替え先のテーマが使えるか（フォルダーに style.php があるか）
     */
    public static function targetAvailable(): bool
    {
        return is_file(MODX_MANAGER_PATH . 'media/style/' . self::TO . '/style.php');
    }

    /**
     * RevoStyle になっている manager_theme を、システム設定とユーザーごとの設定の両方で切り替え先にする。
     * 1 つのトランザクションで替える。読み書きに失敗したら、何も替えずに例外を投げる
     *
     * @return array{system: bool, users: int} system はシステム設定を替えたか、users は替えたユーザーの数
     */
    public static function apply(): array
    {
        $system = self::systemTheme() === self::FROM;
        $users = self::userCount();
        // 片方だけ替わった状態を残さない
        self::query('START TRANSACTION');
        try {
            if ($system) {
                self::update('system_settings', "setting_name='manager_theme'");
            }
            if ($users > 0) {
                self::update('user_settings', self::userWhere());
            }
            self::query('COMMIT');
        } catch (Throwable $e) {
            db()->query('ROLLBACK', false);
            throw $e;
        }
        return ['system' => $system, 'users' => $users];
    }

    private static function update(string $table, string $where): void
    {
        self::query(sprintf(
            "UPDATE %s SET setting_value='%s' WHERE %s",
            db()->getFullTableName($table),
            db()->escape(self::TO),
            $where
        ));
    }

    /** システム設定の manager_theme。行が無ければ null（既定のテーマ） */
    private static function systemTheme(): ?string
    {
        $row = db()->getRow(self::query(
            'SELECT setting_value FROM ' . db()->getFullTableName('system_settings') . " WHERE setting_name='manager_theme'"
        ), 'assoc');
        return $row ? (string) $row['setting_value'] : null;
    }

    /** ユーザーごとの設定で RevoStyle を選んでいるユーザーの数 */
    private static function userCount(): int
    {
        $row = db()->getRow(self::query(
            'SELECT COUNT(*) AS n FROM ' . db()->getFullTableName('user_settings') . ' WHERE ' . self::userWhere()
        ), 'assoc');
        return (int) ($row['n'] ?? 0);
    }

    private static function userWhere(): string
    {
        return "setting_name='manager_theme' AND setting_value='" . db()->escape(self::FROM) . "'";
    }

    /**
     * 失敗したら例外を投げる（DBAPI の既定の query() は、失敗するとその場で処理を終えるため）
     */
    private static function query(string $sql)
    {
        $rs = db()->query($sql, false);
        if ($rs === false) {
            throw new RuntimeException('Query failed: ' . db()->getLastError());
        }
        return $rs;
    }
}
