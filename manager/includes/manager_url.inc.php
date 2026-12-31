<?php

/**
 * 管理画面の URL の名前の決まりと、URL から manager/ の入口を選ぶ処理（assets/docs/site-url.md の「管理画面の URL」）。
 *
 * index.php がヘルパーもパーサーも読み込む前に使うので、ほかのファイルに頼らない（.env の読み込みだけを中で行う）。
 */
final class EvoManagerUrl
{
    /** 名前を変えていないときの名前（manager/ フォルダーそのもの） */
    const DEFAULT_NAME = 'manager';

    /** サイトのルートで別の役割があり、フォルダーが無くても使えない名前 */
    const RESERVED_NAMES = ['assets', 'install', 'temp', 'api', 'content'];

    /** ブラウザが直接開く manager/ の中の PHP。名前を変えた URL で開けるのはこれだけ */
    const ENTRIES = [
        'index.php',
        'processors/login.processor.php',
        'session_keepalive.php',
        'media/browser/evo/browser.php',
        'media/browser/evo/api.php',
        'processors/remove_installer.processor.php',
    ];

    /**
     * 名前に使える値か。1 段の英小文字・数字・「-」「_」で、予約した名前でも、サイトのルートにあるものの名前でもないこと。
     * manager は「元のまま」の意味で使える
     */
    public static function isUsableName(string $name, string $basePath): bool
    {
        if ($name === self::DEFAULT_NAME) {
            return true;
        }
        return preg_match('/\A[a-z0-9_-]+\z/', $name) === 1
            && !in_array($name, self::RESERVED_NAMES, true)
            && !file_exists($basePath . $name);
    }

    /** .env（環境変数）の MANAGER_URL_NAME。無ければ null（空は「空の値がある」） */
    public static function envName(): ?string
    {
        $value = getenv('MANAGER_URL_NAME');
        return $value === false ? null : $value;
    }

    /**
     * 使う名前を決める。.env の値があればそれ、無ければ basicConfig.php に書き出したシステム設定、どちらも無ければ manager。
     * 使えない値のときは manager（.env に使えない値を書いたときも、システム設定は使わない）
     */
    public static function resolveName(?string $envName, ?string $configName, string $basePath): string
    {
        $name = $envName ?? $configName ?? self::DEFAULT_NAME;
        return self::isUsableName($name, $basePath) ? $name : self::DEFAULT_NAME;
    }

    /**
     * URL が「<名前>」か「<名前>/<入口>」の形なら [名前, 入口] を返す（「<名前>」は入口が null、「<名前>/」は index.php）。
     * 書かれたとおりの文字で比べ、「..」や重ねた「/」はまとめない
     *
     * @param string $baseUrl サイトの設置パス（先頭と末尾が /）
     * @return array{0: string, 1: string|null}|null
     */
    public static function match(string $requestUri, string $baseUrl): ?array
    {
        $path = explode('?', $requestUri, 2)[0];
        if (strpos($path, $baseUrl) !== 0) {
            return null;
        }
        $parts = explode('/', substr($path, strlen($baseUrl)), 2);
        if (preg_match('/\A[a-z0-9_-]+\z/', $parts[0]) !== 1) {
            return null;
        }
        if (!isset($parts[1])) {
            return [$parts[0], null];
        }
        $entry = $parts[1] === '' ? 'index.php' : $parts[1];
        return in_array($entry, self::ENTRIES, true) ? [$parts[0], $entry] : null;
    }

    /**
     * index.php の振り分け。名前を変えた管理画面の URL なら、開く入口か転送先を返す。そうでなければ null（公開側の処理を続ける）。
     * .env を読むのは、URL が match() の形のときだけ
     *
     * @param string|null $configName basicConfig.php の $manager_url_name
     * @return array{entry: string}|array{redirect: string}|null entry は manager/ からの相対パス
     */
    public static function route(string $requestUri, string $baseUrl, string $basePath, ?string $configName): ?array
    {
        $match = self::match($requestUri, $baseUrl);
        // manager/ はウェブサーバーがそのまま開くので、振り分けない
        if ($match === null || $match[0] === self::DEFAULT_NAME) {
            return null;
        }
        if (is_file($basePath . '.env')) {
            require_once __DIR__ . '/dotenv-loader.php';
            (new Dotenv($basePath . '.env'))->load();
        }
        [$name, $entry] = $match;
        if ($name !== self::resolveName(self::envName(), $configName, $basePath)) {
            return null;
        }
        if ($entry !== null) {
            return ['entry' => $entry];
        }
        $query = strstr($requestUri, '?');
        return ['redirect' => $baseUrl . $name . '/' . ($query === false ? '' : $query)];
    }
}
