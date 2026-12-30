<?php

/**
 * 本体の API のルート。api.php が読み込み、返した関数に EvoApiRouter を渡す
 */
return static function (EvoApiRouter $router): void {
    $root = '/' . EvoApiRouter::CORE_NAMESPACE . '/v1';

    $router->add('GET', $root, static function () use ($router, $root): array {
        return EvoApiRouter::respond([
            'namespace' => EvoApiRouter::CORE_NAMESPACE . '/v1',
            'routes' => $router->routes($root),
        ]);
    });

    $router->addAuthenticated('GET', "{$root}/me", static function (): array {
        return EvoApiRouter::respond([
            'id' => (int) evo()->getLoginUserID(),
            'username' => (string) evo()->getLoginUserName(),
        ]);
    });
};
