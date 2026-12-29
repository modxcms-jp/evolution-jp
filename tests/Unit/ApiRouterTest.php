<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/api_router.class.inc.php';

/** API のルートの登録と振り分け（EvoApiRouter） */
final class ApiRouterTest extends TestCase
{
    private function router(): EvoApiRouter
    {
        $router = new EvoApiRouter();
        $echo = static function (string $name): callable {
            return static function (array $params) use ($name): array {
                return EvoApiRouter::respond(['handler' => $name, 'params' => $params]);
            };
        };
        $router->add('GET', '/evo/v1', $echo('root'));
        $router->add('GET', '/evo/v1/items', $echo('list'));
        $router->add('POST', '/evo/v1/items', $echo('create'));
        $router->add('GET', '/evo/v1/items/latest', $echo('latest'));
        $router->add('GET', '/evo/v1/items/{id}', $echo('show'));
        $router->add('DELETE', '/shop/v2/orders/{order_id}/lines/{line}', $echo('line'));
        return $router;
    }

    /** @dataProvider matchedPaths */
    public function testDispatchesToTheMatchingRoute(string $method, string $path, string $handler, array $params): void
    {
        $response = $this->router()->dispatch($method, $path);
        $this->assertSame(200, $response['status']);
        $this->assertSame(['handler' => $handler, 'params' => $params], $response['body']);
    }

    public static function matchedPaths(): array
    {
        return [
            '本体の名前空間' => ['GET', '/evo/v1', 'root', []],
            '名前空間の省略' => ['GET', '/v1', 'root', []],
            '末尾のスラッシュ' => ['GET', '/v1/items/', 'list', []],
            'メソッドで分ける' => ['POST', '/v1/items', 'create', []],
            'HEAD は GET のルート' => ['HEAD', '/v1/items', 'list', []],
            '先に登録したルートを使う' => ['GET', '/v1/items/latest', 'latest', []],
            '値を取り出す' => ['GET', '/v1/items/12', 'show', ['id' => '12']],
            '値をデコードする' => ['GET', '/v1/items/a%2Fb%20c', 'show', ['id' => 'a/b c']],
            '別の名前空間' => ['DELETE', '/shop/v2/orders/5/lines/2', 'line', ['order_id' => '5', 'line' => '2']],
        ];
    }

    /** @dataProvider unmatchedPaths */
    public function testReturns404ForUnknownRoutes(string $path): void
    {
        $response = $this->router()->dispatch('GET', $path);
        $this->assertSame(404, $response['status']);
        $this->assertSame('route_not_found', $response['body']['error']['code']);
    }

    public static function unmatchedPaths(): array
    {
        return [
            '空' => ['/'],
            '無い版' => ['/v2/items'],
            '無いルート' => ['/v1/none'],
            '区切りが多い' => ['/v1/items/1/2'],
            '改行つき' => ["/v1/items\n"],
            '別の名前空間の省略はできない' => ['/v2/orders/5/lines/2'],
        ];
    }

    public function testReturns405WithTheAllowedMethods(): void
    {
        $response = $this->router()->dispatch('PUT', '/v1/items');
        $this->assertSame(405, $response['status']);
        $this->assertSame(['Allow' => 'GET, POST, HEAD, OPTIONS'], $response['headers']);
    }

    public function testAnswersOptions(): void
    {
        $response = $this->router()->dispatch('OPTIONS', '/shop/v2/orders/5/lines/2');
        $this->assertSame(204, $response['status']);
        $this->assertNull($response['body']);
        $this->assertSame(['Allow' => 'DELETE, OPTIONS'], $response['headers']);
    }

    public function testListsRoutesUnderThePrefix(): void
    {
        $this->assertSame(
            [['path' => '/shop/v2/orders/{order_id}/lines/{line}', 'methods' => ['DELETE', 'OPTIONS']]],
            $this->router()->routes('/shop/v2')
        );
    }

    public function testRejectsDuplicateRoute(): void
    {
        $this->expectException(LogicException::class);
        $this->router()->add('GET', '/evo/v1/items/', 'strlen');
    }

    public function testRejectsPathWithoutVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->router()->add('GET', '/evo/items', 'strlen');
    }

    /** @dataProvider apiUrls */
    public function testTellsApiUrls(string $uri, string $baseUrl, bool $expected): void
    {
        $this->assertSame($expected, EvoApiRouter::isApiUrl($uri, $baseUrl));
    }

    public static function apiUrls(): array
    {
        return [
            '省略形' => ['/api/v1', '/', true],
            '続きとクエリ' => ['/api/v1/items?page=2', '/', true],
            '名前空間' => ['/api/shop/v2/orders', '/', true],
            'サブディレクトリ' => ['/sub/api/v1/', '/sub/', true],
            '別の置き場所' => ['/api/v1', '/sub/', false],
            '版の番号なし' => ['/api/guide', '/', false],
            'フォルダーだけ' => ['/api/', '/', false],
            '版の番号に続きの文字' => ['/api/v1.html', '/', false],
            '途中の階層' => ['/docs/api/v1', '/', false],
            'クエリの中' => ['/?u=/api/v1', '/', false],
        ];
    }

    /** @dataProvider requests */
    public function testReadsThePathFromTheRequest(string $uri, string $baseUrl, string $route, string $expected): void
    {
        $this->assertSame($expected, EvoApiRouter::pathFromRequest($uri, $baseUrl, $route));
    }

    public static function requests(): array
    {
        return [
            '書き換えた URL' => ['/api/v1/items?page=2', '/', '', '/v1/items'],
            'サブディレクトリ' => ['/sub/api/v1/items', '/sub/', '', '/v1/items'],
            'api.php を直接' => ['/api.php?route=/v1/items', '/', '/v1/items', '/v1/items'],
            '先頭のスラッシュなし' => ['/api.php?route=v1', '/', 'v1', '/v1'],
            '書き換えた URL では route を使わない' => ['/api/v1/items?route=/v1/other', '/', '/v1/other', '/v1/items'],
            'route なし' => ['/api.php', '/', '', '/'],
        ];
    }
}
