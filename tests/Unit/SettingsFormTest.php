<?php

declare(strict_types=1);

namespace EvolutionCMS\Tests\Unit;

use EvoSettingsForm;
use PHPUnit\Framework\TestCase;

/**
 * EvoSettingsForm が scope ごとに出す形（#2680）。system は大分類と縦並びの行、ほかの scope はタブと表
 */
final class SettingsFormTest extends TestCase
{
    private $savedModx;
    private $savedLang;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../manager/includes/field_row.class.inc.php';
        if (!defined('MODX_MANAGER_PATH')) {
            define('MODX_MANAGER_PATH', dirname(__DIR__, 2) . '/manager/');
        }
    }

    protected function setUp(): void
    {
        $this->savedModx = $GLOBALS['modx'] ?? null;
        $this->savedLang = $GLOBALS['_lang'] ?? null;
        $GLOBALS['_lang'] = ['yes' => 'はい', 'no' => 'いいえ'];
        // 行の tpl を読むときの設定の参照（custom_tpl_dir）と、イベントの呼び出しだけを受ける
        $GLOBALS['modx'] = new class {
            public function config($key = null, $default = null)
            {
                return $default;
            }

            public function invokeEvent($name): array
            {
                return ["<input type=\"text\" name=\"plugin_{$name}\" />"];
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['modx'] = $this->savedModx;
        $GLOBALS['_lang'] = $this->savedLang;
    }

    private function tabs(): array
    {
        $all = ['system', 'user', 'profile', 'web'];
        $row = static function (string $key, string $type, array $extra = []) use ($all): array {
            return $extra + ['key' => $key, 'type' => $type, 'scope' => $all, 'label' => $key, 'options' => ['1' => 'A']];
        };

        return [
            [
                'id' => 'tabA',
                'title' => 'A',
                'event' => 'OnSiteSettingsRender',
                'eventScope' => $all,
                'sections' => [
                    ['title' => '小見出し', 'rows' => [
                        $row('k_text', 'text'),
                        $row('k_textarea', 'textarea'),
                        $row('k_radio', 'radio'),
                        $row('k_yesno', 'yesno'),
                    ]],
                    ['title' => null, 'rows' => [
                        $row('k_select', 'select'),
                        $row('k_checkboxes', 'checkboxes'),
                        $row('k_password', 'password'),
                        $row('k_types', 'content_types'),
                        $row('k_path', 'path'),
                    ]],
                ],
            ],
            [
                'id' => 'tabB',
                'title' => 'B',
                'sections' => [['rows' => [$row('k_second', 'enabled')]]],
            ],
        ];
    }

    private function keys(): array
    {
        return ['k_text', 'k_textarea', 'k_radio', 'k_yesno', 'k_select', 'k_checkboxes', 'k_password', 'k_types', 'k_path', 'k_second'];
    }

    public function testSystemShowsEveryFieldOnceInCategories(): void
    {
        $form = new EvoSettingsForm($this->tabs(), [], []);
        $html = $form->render() . $form->renderPluginCategory('<input name="plugin_last" />');

        foreach ($this->keys() as $key) {
            $this->assertSame(1, substr_count($html, "data-field=\"{$key}\""), $key);
        }
        $names = array_count_values(EvoSettingsForm::fieldNames($html));
        $this->assertSame(1, $names['k_text']);
        $this->assertSame(1, $names['plugin_last']);
        $this->assertSame(['plugin_OnSiteSettingsRender'], $form->pluginFieldNames());
        $this->assertSame(3, substr_count($html, '<section class="settings-category"'));
        $this->assertStringNotContainsString('tab-page', $html);

        $navigation = $form->renderNavigation();
        foreach (['tabA', 'tabA-0', 'tabA-plugins', 'tabB', 'settingsTabPlugins'] as $id) {
            $this->assertStringContainsString("=\"{$id}\"", $navigation, $id);
        }
        $this->assertStringNotContainsString(' name=', $navigation . $form->renderCategorySelect());
    }

    public function testNoPluginCategoryWithoutOutput(): void
    {
        $form = new EvoSettingsForm($this->tabs(), [], []);
        $form->render();

        $this->assertSame('', $form->renderPluginCategory(''));
        $this->assertStringNotContainsString('settingsTabPlugins', $form->renderNavigation());
    }

    /**
     * @dataProvider tableScopeProvider
     */
    public function testOtherScopesStayTables(string $scope): void
    {
        $html = (new EvoSettingsForm($this->tabs(), [], [], $scope))->render();

        $this->assertSame(2, substr_count($html, '<div class="tab-page"'));
        $this->assertStringContainsString('<table class="settings-table user-scope">', $html);
        $this->assertSame(count($this->keys()), substr_count($html, '<tr class="field-row" data-field='));
        $this->assertStringNotContainsString('field-row--stacked', $html);
        $this->assertStringNotContainsString('settings-category', $html);
        // はい／いいえは縦に並べる
        $this->assertStringContainsString("はい</label><br/>\n", $html);
    }

    public static function tableScopeProvider(): array
    {
        return ['user' => ['user'], 'profile' => ['profile'], 'web' => ['web']];
    }

    /** @return array<string, ?string> [設定の名前 => data-default（無ければ null）] */
    private function defaults(array $rows, array $values = [], string $scope = 'system'): array
    {
        $tabs = [['id' => 'tab', 'title' => 'T', 'sections' => [['rows' => $rows]]]];
        $html = (new EvoSettingsForm($tabs, $values, [], $scope))->render();
        preg_match_all('/data-field="(\w+)"(?: data-show-if="[^"]*")?(?: style="[^"]*")?(?: data-default="([^"]*)")?>/', $html, $m, PREG_SET_ORDER);
        $defaults = [];
        foreach ($m as $found) {
            $defaults[$found[1]] = isset($found[2]) ? htmlspecialchars_decode($found[2], ENT_QUOTES) : null;
        }
        $this->assertSame(count(array_filter($defaults, 'is_string')), substr_count($html, 'class="icon-button setting-reset"'));
        return $defaults;
    }

    public function testResetValueComesFromConfigThenRowThenLanguage(): void
    {
        $GLOBALS['_lang']['smoke_text'] = '言語の文面';

        $this->assertSame(
            [
                'site_start' => '1',
                'smtp_port' => '25',
                'smoke_lang' => '言語の文面',
                'smoke_none' => null,
            ],
            $this->defaults([
                // default.config.php にある名前は、行の default より先に使う
                ['key' => 'site_start', 'type' => 'text', 'default' => '9'],
                ['key' => 'smtp_port', 'type' => 'text', 'default' => '25'],
                ['key' => 'smoke_lang', 'type' => 'text', 'langKey' => 'smoke_text'],
                ['key' => 'smoke_none', 'type' => 'text'],
            ])
        );
    }

    public function testNoResetForPasswordStaticAndDisabledRows(): void
    {
        $this->assertSame(
            ['smtppw' => null, 'base_url' => null, 'use_captcha' => null],
            $this->defaults([
                ['key' => 'smtppw', 'type' => 'password', 'default' => 'secret'],
                ['key' => 'base_url', 'type' => 'static', 'value' => '/'],
                ['key' => 'use_captcha', 'type' => 'yesno', 'disabled' => true],
            ])
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testPathDefaultsComeFromDefaultConfig(): void
    {
        define('MODX_BASE_PATH', '/smoke/base/');
        $expected = [
            'filemanager_path' => '[(base_path)]',
            'rb_base_dir' => '[(base_path)]content/',
            'export_dir' => '[(base_path)]temp/export/',
            'snapshot_path' => '[(base_path)]temp/backup/',
        ];
        $rows = [];
        foreach (array_keys($expected) as $key) {
            // 行に書いた値は使わない
            $rows[] = ['key' => $key, 'type' => 'path', 'default' => 'row-default/'];
        }

        $this->assertSame($expected, $this->defaults($rows));

        $tabs = [['id' => 'tab', 'title' => 'T', 'sections' => [['rows' => $rows]]]];
        $html = (new EvoSettingsForm($tabs, [], []))->render();
        foreach ($expected as $value) {
            // 欄に添える「既定値」の表示も同じ値
            $this->assertStringContainsString('default ' . $value . '<br/>', $html);
        }
    }

    /**
     * 定義を読むので、定数を足しても他のテストに残らないように、別のプロセスで流す
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testUploadMaxsizeResetValueIsInMegabytes(): void
    {
        define('MODX_BASE_PATH', dirname(__DIR__, 2) . '/');
        define('MODX_BASE_URL', '/');
        define('MODX_SITE_URL', 'http://example.com/');
        $rows = [];
        foreach (EvoSettingsForm::definition() as $tab) {
            foreach ($tab['sections'] as $section) {
                foreach ($section['rows'] as $row) {
                    if ($row['key'] === 'upload_maxsize') {
                        // 定義の変換で、保存の形（バイト）の既定値を欄の形（MB）にする
                        $rows['defined'] = ['desc' => '', 'label' => 'upload_maxsize'] + $row;
                    }
                }
            }
        }
        $toInput = $rows['defined']['toInput'];

        $this->assertSame('32', $toInput('33554432'));
        $this->assertSame('', $this->defaults(array_values($rows))['upload_maxsize']);
        $this->assertSame(
            ['smoke_size' => '2.5'],
            $this->defaults([['key' => 'smoke_size', 'type' => 'text', 'default' => '2621440', 'toInput' => $toInput]])
        );
    }

    public function testOtherScopesHaveNoResetValue(): void
    {
        $this->assertSame(
            ['manager_theme' => null],
            $this->defaults([['key' => 'manager_theme', 'type' => 'text', 'scope' => ['user']]], [], 'user')
        );
    }

    private function defineSiteUrls(): void
    {
        foreach (['MODX_BASE_URL' => '/', 'MODX_SITE_URL' => 'http://example.com/', 'MODX_BASE_PATH' => dirname(__DIR__, 2) . '/'] as $name => $value) {
            if (!defined($name)) {
                define($name, $value);
            }
        }
    }

    /** EvoSettingsForm::storedValues() と同じ形（DB の行に default.config.php を下敷きにする） */
    private function storedValues(array $rows): array
    {
        return array_merge(
            include __DIR__ . '/../../manager/includes/default.config.php',
            ['default_role' => '2'],
            $rows
        );
    }

    public function testSnapshotReportsOnlyChangedScreenValues(): void
    {
        $this->defineSiteUrls();
        $stored = $this->storedValues(['site_name' => 'A', 'smtppw' => 'secret', 'site_url' => 'http://a/', 'base_url' => '/', 'recent_update' => '1']);
        $snapshot = EvoSettingsForm::snapshot($stored, ['smoke_plugin']);
        $changed = static function (array $values) use ($stored, $snapshot): array {
            return EvoSettingsForm::changedKeys($snapshot, $values + $stored);
        };

        $this->assertSame([], $changed([]));
        // 毎回自動で決まる値と、画面の外で書く値は見ない
        $this->assertSame([], $changed(['site_url' => 'http://b/', 'base_url' => '/b/', 'recent_update' => '2']));
        // 行が無い値が空になっても、変わったとは扱わない
        $this->assertSame([], $changed(['smoke_plugin' => '']));
        $this->assertEqualsCanonicalizing(
            ['site_name', 'smtppw', 'smoke_plugin'],
            $changed(['site_name' => 'B', 'smtppw' => 'other', 'smoke_plugin' => 'x'])
        );
        // 値そのものは控えない
        $this->assertNotContains('secret', $snapshot);
    }

    public function testSnapshotComparesMissingRowsAsShownOnScreen(): void
    {
        $this->defineSiteUrls();
        // 新しく入れたサイト。行が無く、default.config.php の値（絶対パス）が下敷き
        $stored = $this->storedValues(['filemanager_path' => MODX_BASE_PATH, 'rb_base_dir' => MODX_BASE_PATH . 'content/']);
        $snapshot = EvoSettingsForm::snapshot($stored, []);
        // ほかの人が何も変えずに保存すると、画面に出ている値が行に入る
        $saved = [
            'filemanager_path' => '[(base_path)]',
            'rb_base_dir' => '[(base_path)]content/',
            'email_method' => 'mail',
            'emailsubject' => lang('emailsubject_default'),
        ];
        $this->assertSame([], EvoSettingsForm::changedKeys($snapshot, $saved + $stored));
        // 複数行の欄は、何も変えずに保存すると改行が CRLF になる
        $mail = EvoSettingsForm::snapshot(['site_slogan' => "a\nb"] + $stored, []);
        $this->assertSame([], EvoSettingsForm::changedKeys($mail, ['site_slogan' => "a\r\nb"] + $stored));
        $this->assertEqualsCanonicalizing(
            ['filemanager_path', 'email_method'],
            EvoSettingsForm::changedKeys($snapshot, ['filemanager_path' => '[(base_path)]assets/', 'email_method' => 'smtp'] + $saved + $stored)
        );
    }

    public function testSnapshotIsKeptPerScreenInSession(): void
    {
        $saved = $_SESSION ?? null;
        $_SESSION = [];
        $first = EvoSettingsForm::rememberSnapshot(['site_name' => '1']);
        $second = EvoSettingsForm::rememberSnapshot(['site_name' => '2']);
        $this->assertSame(['site_name' => '1'], EvoSettingsForm::recallSnapshot($first));
        $this->assertSame(['site_name' => '2'], EvoSettingsForm::recallSnapshot($second));
        $this->assertNull(EvoSettingsForm::recallSnapshot('unknown'));

        // 控えは新しいものから 10 件
        for ($i = 0; $i < 9; $i++) {
            EvoSettingsForm::rememberSnapshot([]);
        }
        $this->assertNull(EvoSettingsForm::recallSnapshot($first));
        $this->assertSame(['site_name' => '2'], EvoSettingsForm::recallSnapshot($second));

        if ($saved === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $saved;
        }
    }

    public function testLabelsFallBackToSettingKey(): void
    {
        $this->defineSiteUrls();
        $GLOBALS['_lang']['sitename_title'] = 'サイト名：';
        $labels = EvoSettingsForm::labels(['smoke_plugin']);
        $this->assertSame(['smoke_plugin'], $labels);
        $this->assertContains('api_public_tvs', EvoSettingsForm::checkboxNames());
    }
}
