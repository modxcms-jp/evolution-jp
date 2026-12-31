<?php

use PHPUnit\Framework\TestCase;

/** キャッシュの作り直しで読み直したサイトの設定を、読み込み済みの設定に重ねる部分（DocumentParser::refreshSettings()） */
final class RefreshSettingsTest extends TestCase
{
    /**
     * @runInSeparateProcess
     */
    public function testOnlyChangedSiteSettingsAreApplied(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        define('MODX_BASE_PATH', $root);
        define('MODX_CORE_PATH', $root . 'manager/includes/');
        define('MODX_BASE_URL', '/sub/');
        require_once MODX_CORE_PATH . 'traits/document.parser.cache-config.trait.php';

        $stored = ['site_name' => 'old', 'manager_theme' => 'site', 'web_item' => 'site', 'base_url' => '',
            'rb_base_dir' => '[(base_path)]content/', 'error_page' => '4', 'unauthorized_page' => ''];
        $parser = new class {
            use DocumentParserCacheConfigTrait;

            public $config = [];
            public $userConfig = [];
            private $systemConfig = [];

            public function load(array $stored, array $user, array $web): void
            {
                $this->refreshSettings($stored);
                $this->userConfig = $user;
                $this->webUserConfig = $web;
                $this->config = array_replace($this->config, $web, $user);
            }
        };
        $parser->load($stored, ['manager_theme' => 'mine'], ['web_item' => 'web']);
        $parser->setConfig('runtime', 'kept');
        $parser->setConfig('site_name', 'by plugin');
        $loaded = $parser->config;

        $parser->refreshSettings($stored);
        $this->assertSame($loaded, $parser->config, '変わっていなければ、何も置き換えない');

        $parser->refreshSettings([
            'site_name' => 'new', 'manager_theme' => 'other', 'web_item' => 'other', 'base_url' => '/stored/',
            'rb_base_dir' => '[(base_path)]assets/', 'error_page' => '5',
        ] + $stored);

        $this->assertSame('new', $parser->config['site_name']);
        $this->assertSame('mine', $parser->config['manager_theme']);
        $this->assertSame('web', $parser->config['web_item']);
        $this->assertSame('kept', $parser->config['runtime']);
        $this->assertSame('/sub/', $parser->config['base_url']);
        $this->assertSame($root . 'assets/', $parser->config['rb_base_dir']);
        $this->assertSame('5', $parser->config['error_page']);
        $this->assertSame('5', $parser->config['unauthorized_page']);
        $this->assertSame('other', $parser->systemConfig('manager_theme'));
        $this->assertSame('[(base_path)]assets/', $parser->systemConfig('rb_base_dir'));
    }
}
