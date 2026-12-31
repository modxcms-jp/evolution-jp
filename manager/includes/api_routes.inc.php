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

    $router->addAuthenticated('GET', "{$root}/manager/documents", static function (): array {
        require_once __DIR__ . '/api_manager_documents.class.inc.php';
        return EvoApiManagerDocuments::index();
    });
    $router->addAuthenticated('GET', "{$root}/manager/documents/{id}", static function (array $params): array {
        require_once __DIR__ . '/api_manager_documents.class.inc.php';
        return EvoApiManagerDocuments::show($params['id']);
    });
    $router->addAuthenticated('POST', "{$root}/manager/documents", static function (): array {
        require_once __DIR__ . '/api_manager_documents.class.inc.php';
        return EvoApiManagerDocuments::create();
    });
    $router->addAuthenticated('PATCH', "{$root}/manager/documents/{id}", static function (array $params): array {
        require_once __DIR__ . '/api_manager_documents.class.inc.php';
        return EvoApiManagerDocuments::update($params['id']);
    });
    $router->addAuthenticated('DELETE', "{$root}/manager/documents/{id}", static function (array $params): array {
        require_once __DIR__ . '/api_manager_documents.class.inc.php';
        return EvoApiManagerDocuments::trash($params['id']);
    });
    foreach (['publish', 'unpublish', 'restore'] as $action) {
        $router->addAuthenticated(
            'POST',
            "{$root}/manager/documents/{id}/{$action}",
            static function (array $params) use ($action): array {
                require_once __DIR__ . '/api_manager_documents.class.inc.php';
                return EvoApiManagerDocuments::$action($params['id']);
            }
        );
    }

    if (evo()->config('api_public_documents')) {
        require_once __DIR__ . '/api_documents.class.inc.php';
        $router->add('GET', "{$root}/documents", static function (): array {
            return EvoApiDocuments::index();
        });
        $router->add('GET', "{$root}/documents/{id}", static function (array $params): array {
            return EvoApiDocuments::show($params['id']);
        });
    }
};
