<?php

require_once __DIR__ . '/migrator.class.inc.php';
require_once __DIR__ . '/version_requirement.class.inc.php';

/**
 * 管理画面のテーマが RevoStyle（更新を止めた古いテーマ）のサイトを、アップデートで AuroraFlow に切り替える（#2358）。
 * 切り替えるかの判定は pending() の 1 か所で、アップデーターのオプションの画面（install/actions/options.php・summary.php）と
 * EvoSetup::upgrade() が使う。Web は画面で利用者に聞き、CLI の migrate は聞かずに切り替える。
 * 対象はシステム設定の manager_theme だけ。ユーザーごとの設定（user_settings）は変えない
 */
final class EvoRevoStyleSwitch
{
    const FROM = 'RevoStyle';
    const TO = 'AuroraFlow';
    /** この版以前から上げるときだけ切り替える。上げたあとは settings_version が上がるので、二度は聞かない */
    const UNTIL_VERSION = '1.3.3';

    /**
     * settings_version と manager_theme の値から、切り替えの対象かを決める。
     * settings_version が '0' か空（新規インストールのあと設定を保存していない、または行が無い）は版が分からないので対象にしない
     * （EvoMigrator::settingsVersionDiffers() と同じ見方）。manager_theme の行が無ければ null（既定のテーマなので対象にしない）
     */
    public static function applies(string $settingsVersion, ?string $theme): bool
    {
        if ($theme !== self::FROM) {
            return false;
        }
        if ($settingsVersion === '' || $settingsVersion === '0') {
            return false;
        }
        return EvoVersionRequirement::satisfies($settingsVersion, '<=' . self::UNTIL_VERSION);
    }

    /**
     * 今の DB が切り替えの対象か。アップデートの手順が settings_version を上げる前に呼ぶ。
     * settings_version を読めないときは例外を投げる（EvoMigrator::settingsVersion()）
     */
    public static function pending(): bool
    {
        return self::applies((new EvoMigrator())->settingsVersion(), self::themeSetting());
    }

    /**
     * 切り替え先のテーマが使えるか（フォルダーに style.php があるか）
     */
    public static function targetAvailable(): bool
    {
        return is_file(MODX_MANAGER_PATH . 'media/style/' . self::TO . '/style.php');
    }

    /**
     * システム設定の manager_theme を切り替え先にする。書き込めたら true
     */
    public static function apply(): bool
    {
        return (bool) db()->update(
            db()->escape(['setting_value' => self::TO]),
            '[+prefix+]system_settings',
            "setting_name='manager_theme'"
        );
    }

    private static function themeSetting(): ?string
    {
        $rs = db()->select('setting_value', '[+prefix+]system_settings', "setting_name='manager_theme'");
        if (!$rs || !db()->count($rs)) {
            return null;
        }
        return (string) db()->getValue($rs);
    }
}
