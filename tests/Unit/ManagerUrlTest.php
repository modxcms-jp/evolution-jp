<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/manager_url.inc.php';

/** 管理画面の URL の名前（EvoManagerUrl）。#672 */
final class ManagerUrlTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-manager-url-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->dir . 'files-here', 0777, true);
        touch($this->dir . 'robots');
        $this->unsetEnv();
    }

    protected function tearDown(): void
    {
        $this->unsetEnv();
        if (is_file($this->dir . '.env')) {
            unlink($this->dir . '.env');
        }
        unlink($this->dir . 'robots');
        rmdir($this->dir . 'files-here');
        rmdir($this->dir);
    }

    private function unsetEnv(): void
    {
        putenv('MANAGER_URL_NAME');
        unset($_ENV['MANAGER_URL_NAME'], $_SERVER['MANAGER_URL_NAME']);
    }

    /** @dataProvider names */
    public function testUsableName(string $name, bool $usable): void
    {
        $this->assertSame($usable, EvoManagerUrl::isUsableName($name, $this->dir));
    }

    public static function names(): array
    {
        return [
            'manager' => ['manager', true],
            '英小文字・数字・記号' => ['my_admin-2', true],
            '空' => ['', false],
            '大文字' => ['Admin', false],
            'ドット' => ['admin.html', false],
            '2 段' => ['a/b', false],
            '上の階層' => ['..', false],
            '末尾の改行' => ["admin\n", false],
            'assets' => ['assets', false],
            'install' => ['install', false],
            'temp' => ['temp', false],
            'api' => ['api', false],
            'content' => ['content', false],
            '実在するフォルダー' => ['files-here', false],
            '実在するファイル' => ['robots', false],
        ];
    }

    /** @dataProvider resolveCases */
    public function testResolveName(?string $envName, ?string $configName, string $expected): void
    {
        $this->assertSame($expected, EvoManagerUrl::resolveName($envName, $configName, $this->dir));
    }

    public static function resolveCases(): array
    {
        return [
            'どちらも無い' => [null, null, 'manager'],
            'システム設定' => [null, 'admin', 'admin'],
            '.env が優先' => ['backend', 'admin', 'backend'],
            '.env の manager で元に戻る' => ['manager', 'admin', 'manager'],
            '.env の使えない値はシステム設定を使わない' => ['Admin', 'admin', 'manager'],
            '.env の空の値' => ['', 'admin', 'manager'],
            'システム設定の使えない値' => [null, 'files-here', 'manager'],
        ];
    }

    /** @dataProvider urls */
    public function testMatch(string $requestUri, string $baseUrl, ?array $expected): void
    {
        $this->assertSame($expected, EvoManagerUrl::match($requestUri, $baseUrl));
    }

    public static function urls(): array
    {
        return [
            'スラッシュなし' => ['/admin', '/', ['admin', null]],
            'トップ' => ['/admin/', '/', ['admin', 'index.php']],
            'クエリ' => ['/admin/?a=2&x=/', '/', ['admin', 'index.php']],
            'スラッシュなしのクエリ' => ['/admin?a=2', '/', ['admin', null]],
            'index.php' => ['/admin/index.php?a=17', '/', ['admin', 'index.php']],
            '直接開く PHP' => ['/admin/media/browser/evo/api.php', '/', ['admin', 'media/browser/evo/api.php']],
            'サブフォルダー' => ['/sub/admin/session_keepalive.php?tok=1', '/sub/', ['admin', 'session_keepalive.php']],
            'サブフォルダーの外' => ['/admin/', '/sub/', null],
            'サブフォルダーのトップ' => ['/sub/', '/sub/', null],
            'サイトのトップ' => ['/', '/', null],
            '一覧に無いパス' => ['/admin/includes/config.inc.php', '/', null],
            '公開側の 2 段の URL' => ['/admin/page', '/', null],
            '上の階層' => ['/admin/../', '/', null],
            '上の階層のあとの入口' => ['/admin/../index.php', '/', null],
            '重ねたスラッシュ（名前の前）' => ['//admin/', '/', null],
            '重ねたスラッシュ（名前の後）' => ['/admin//index.php', '/', null],
            '拡張子つきは名前ではない' => ['/admin.html', '/', null],
            '大文字' => ['/Admin/', '/', null],
        ];
    }

    public function testRoute(): void
    {
        $route = function (string $uri, ?string $configName = 'admin') {
            return EvoManagerUrl::route($uri, '/sub/', $this->dir, $configName);
        };
        $this->assertSame(['entry' => 'index.php'], $route('/sub/admin/?a=2'));
        $this->assertSame(['entry' => 'processors/login.processor.php'], $route('/sub/admin/processors/login.processor.php'));
        $this->assertSame(['redirect' => '/sub/admin/?a=2'], $route('/sub/admin?a=2'));
        $this->assertNull($route('/sub/backend/'));
        $this->assertNull($route('/sub/manager/', 'manager'));
        $this->assertNull($route('/sub/admin/', null));
    }

    public function testRouteReadsDotenvBeforeSystemSetting(): void
    {
        file_put_contents($this->dir . '.env', "MANAGER_URL_NAME=manager\n");

        $this->assertNull(EvoManagerUrl::route('/admin/', '/', $this->dir, 'admin'));
        $this->assertSame('manager', EvoManagerUrl::envName());
    }
}
