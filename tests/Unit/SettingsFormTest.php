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
                        $row('k_path', 'path', ['defaultPath' => 'dir/']),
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
}
