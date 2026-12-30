<?php

/**
 * API のルートの登録と振り分け。DB・$modx・リクエストの変数には触れない（呼び出し側の api.php が値を渡す）。
 *
 * ルートのパスは /<名前空間>/v<番号>/… の形。本体の名前空間は evo で、/v1/… は /evo/v1/… の省略形として扱う。
 * 応答は ['status' => int, 'headers' => [名前 => 値], 'body' => 配列か null] で表す。
 */
class EvoApiRouter
{
    const CORE_NAMESPACE = 'evo';

    /** @var array<int, array{path: string, regex: string, methods: array<string, callable>}> */
    private $routes = [];

    /** @var callable|null */
    private $authenticate;

    /**
     * @param callable|null $authenticate function (): bool。addAuthenticated() のルートで、処理の前に呼ぶ
     */
    public function __construct(?callable $authenticate = null)
    {
        $this->authenticate = $authenticate;
    }

    /**
     * @param string $method  GET・POST・PUT・PATCH・DELETE のどれか。GET のルートは HEAD にも応える
     * @param string $path    /evo/v1/resources/{id} の形。{名前} は「/」を含まない 1 区切り
     * @param callable $handler function (array $params): array（respond()・error() の戻り値を返す）
     */
    public function add(string $method, string $path, callable $handler): void
    {
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException("Unsupported API method: {$method}");
        }
        if (!preg_match('@^/[a-z][a-z0-9-]*/v[0-9]+(/|$)@', $path)) {
            throw new InvalidArgumentException("API route must start with /<namespace>/v<number>: {$path}");
        }
        $path = self::trimSlash($path);
        foreach ($this->routes as $i => $route) {
            if ($route['path'] !== $path) {
                continue;
            }
            if (isset($route['methods'][$method])) {
                throw new LogicException("API route is already registered: {$method} {$path}");
            }
            $this->routes[$i]['methods'][$method] = $handler;
            return;
        }
        $this->routes[] = [
            'path' => $path,
            'regex' => self::toRegex($path),
            'methods' => [$method => $handler],
        ];
    }

    /**
     * 認証を通った要求だけが処理を呼ぶルートを足す。通らなければ 401。引数は add() と同じ
     */
    public function addAuthenticated(string $method, string $path, callable $handler): void
    {
        $authenticate = $this->authenticate;
        if (!$authenticate) {
            throw new LogicException("API route requires authentication, but no authenticator is set: {$method} {$path}");
        }
        $this->add($method, $path, static function (array $params) use ($authenticate, $handler): array {
            if (!$authenticate()) {
                return self::error(401, 'unauthorized', 'A valid API token is required.', ['WWW-Authenticate' => 'Bearer']);
            }
            return $handler($params);
        });
    }

    /** 先に登録したルートから順に見て、最初にパスが合ったルートを使う */
    public function dispatch(string $method, string $path): array
    {
        $path = self::normalizePath($path);
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            $handler = $route['methods'][$method === 'HEAD' ? 'GET' : $method] ?? null;
            if ($handler) {
                return $handler(array_map('rawurldecode', array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY)));
            }
            $allow = ['Allow' => implode(', ', self::allowedMethods($route['methods']))];
            if ($method === 'OPTIONS') {
                return self::respond(null, 204, $allow);
            }
            return self::error(405, 'method_not_allowed', 'This method is not allowed for the route.', $allow);
        }
        return self::error(404, 'route_not_found', 'No API route matches the URL.');
    }

    /**
     * 登録したルートの一覧
     *
     * @return array<int, array{path: string, methods: string[]}>
     */
    public function routes(string $prefix): array
    {
        $list = [];
        foreach ($this->routes as $route) {
            if ($route['path'] === $prefix || strpos($route['path'], $prefix . '/') === 0) {
                $list[] = ['path' => $route['path'], 'methods' => self::allowedMethods($route['methods'])];
            }
        }
        return $list;
    }

    public static function respond(?array $body, int $status = 200, array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => $body];
    }

    public static function error(int $status, string $code, string $message, array $headers = []): array
    {
        return self::respond(['error' => ['code' => $code, 'message' => $message]], $status, $headers);
    }

    /**
     * API の URL（/api/v1/…・/api/<名前空間>/v1/… の形）か。/api/ や /api/guide は、サイトのページなので含まない
     *
     * @param string $requestUri REQUEST_URI
     * @param string $baseUrl    サイトの置き場所（/ や /sub/）
     */
    public static function isApiUrl(string $requestUri, string $baseUrl): bool
    {
        $path = explode('?', $requestUri, 2)[0];
        return strpos($path, $baseUrl) === 0
            && preg_match('@^api/([a-z][a-z0-9-]*/)?v[0-9]+(/|$)@D', substr($path, strlen($baseUrl))) === 1;
    }

    /**
     * リクエストの URL からルートのパスを取り出す。
     * /api/… で届いたら URL から、api.php を直接開いたら（URL の書き換えが使えないサーバー）route の値から取る
     *
     * @param string $requestUri REQUEST_URI
     * @param string $baseUrl    サイトの置き場所（MODX_BASE_URL）
     */
    public static function pathFromRequest(string $requestUri, string $baseUrl, string $routeParam): string
    {
        $path = explode('?', $requestUri, 2)[0];
        $prefix = rtrim($baseUrl, '/') . '/api/';
        if (strpos($path, $prefix) === 0) {
            return '/' . substr($path, strlen($prefix));
        }
        return '/' . ltrim($routeParam, '/');
    }

    private static function normalizePath(string $path): string
    {
        $path = self::trimSlash($path);
        if (preg_match('@^/v[0-9]+(/|$)@', $path)) {
            return '/' . self::CORE_NAMESPACE . $path;
        }
        return $path;
    }

    private static function trimSlash(string $path): string
    {
        return '/' . trim($path, '/');
    }

    private static function toRegex(string $path): string
    {
        $parts = preg_split('@\{([a-z_]+)\}@', $path, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        foreach ($parts as $i => $part) {
            $regex .= $i % 2 ? "(?P<{$part}>[^/]+)" : preg_quote($part, '@');
        }
        return "@^{$regex}$@D";
    }

    private static function allowedMethods(array $handlers): array
    {
        $methods = array_keys($handlers);
        if (isset($handlers['GET'])) {
            $methods[] = 'HEAD';
        }
        $methods[] = 'OPTIONS';
        return $methods;
    }
}
