<?php
/**
 * Router — URL Yönlendirme
 *
 * Route tanımlama (config/routes.php içinde):
 *   Router::get('/panel/giris', 'AuthController@showLogin', ['guest']);
 *   Router::post('/panel/giris', 'AuthController@login',   ['guest']);
 *   Router::get('/panel/ogrenci/{id}', 'StudentController@show', ['auth']);
 *
 * Handler formatı  : 'ClassName@methodName'
 * Middleware listesi: ['auth'], ['auth','role:admin,yonetici'], ['guest']
 *
 * Controller dosyaları aranma sırası (APP_ROOT/app/panel/controllers/):
 *   'AuthController@login'           → controllers/AuthController.php
 */
class Router
{
    private static array $routes = [];

    // ----------------------------------------------------------------
    // ROUTE KAYIT
    // ----------------------------------------------------------------

    public static function get(string $path, string $handler, array $middleware = []): void
    {
        self::add('GET', $path, $handler, $middleware);
    }

    public static function post(string $path, string $handler, array $middleware = []): void
    {
        self::add('POST', $path, $handler, $middleware);
    }

    public static function put(string $path, string $handler, array $middleware = []): void
    {
        self::add('PUT', $path, $handler, $middleware);
    }

    public static function delete(string $path, string $handler, array $middleware = []): void
    {
        self::add('DELETE', $path, $handler, $middleware);
    }

    private static function add(string $method, string $path, string $handler, array $middleware): void
    {
        self::$routes[$method][] = [
            'path'       => '/' . trim($path, '/'),
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    // ----------------------------------------------------------------
    // DISPATCH
    // ----------------------------------------------------------------

    public static function dispatch(string $rawUrl, string $method): void
    {
        $method = strtoupper($method);

        // POST method override (_method=PUT / _method=DELETE)
        if ($method === 'POST' && !empty($_POST['_method'])) {
            $override = strtoupper($_POST['_method']);
            if (in_array($override, ['PUT', 'DELETE', 'PATCH'], true)) {
                $method = $override;
            }
        }

        $url = '/' . trim($rawUrl, '/');

        foreach (self::$routes[$method] ?? [] as $route) {
            $params = self::match($route['path'], $url);
            if ($params !== null) {
                self::runMiddleware($route['middleware']);
                self::callHandler($route['handler'], $params);
                return;
            }
        }

        self::notFound($url);
    }

    /**
     * Adresin rol kapısı (v85): menü ve testler aynı kuralı route tablosundan okur.
     * @return array<int,string>|null rol listesi; rol şartı yoksa [] ; adres tanımlı değilse null
     */
    public static function rolesFor(string $url, string $method = 'GET'): ?array
    {
        $url = '/' . trim($url, '/');
        foreach (self::$routes[strtoupper($method)] ?? [] as $route) {
            if (self::match($route['path'], $url) === null) {
                continue;
            }
            foreach ($route['middleware'] as $mw) {
                if (str_starts_with($mw, 'role:')) {
                    return explode(',', substr($mw, 5));
                }
            }
            return [];
        }
        return null;
    }

    /** Tüm rotalar (yalnız testler için). @return array<string,array<int,array<string,mixed>>> */
    public static function all(): array
    {
        return self::$routes;
    }

    // ----------------------------------------------------------------
    // PRIVATE — PATTERN MATCH
    // ----------------------------------------------------------------

    /**
     * Route path'i regex'e çevir ve eşleşmeyi kontrol et.
     * Parametreli path: /panel/ogrenci/{id}
     * @return array|null  eşleşirse parametre dizisi, eşleşmezse null
     */
    private static function match(string $routePath, string $url): ?array
    {
        // Statik eşleşme (hızlı yol)
        if ($routePath === $url) {
            return [];
        }

        // Dinamik parametre içeriyorsa regex oluştur
        if (!str_contains($routePath, '{')) {
            return null;
        }

        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $routePath);
        $regex = '#^' . $regex . '$#u';

        if (!preg_match($regex, $url, $matches)) {
            return null;
        }

        // Sadece isimli yakalama gruplarını döndür
        return array_filter($matches, fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);
    }

    // ----------------------------------------------------------------
    // MIDDLEWARE ÇALIŞTIRMA
    // ----------------------------------------------------------------

    private static function runMiddleware(array $middleware): void
    {
        foreach ($middleware as $mw) {
            match (true) {
                $mw === 'auth'             => AuthMiddleware::handle(),
                $mw === 'guest'            => GuestMiddleware::handle(),
                str_starts_with($mw, 'role:') => RoleMiddleware::handle(
                    explode(',', substr($mw, 5))
                ),
                default                    => null,
            };
        }
    }

    // ----------------------------------------------------------------
    // HANDLER ÇAĞIRMA
    // ----------------------------------------------------------------

    private static function callHandler(string $handler, array $params): void
    {
        [$class, $method] = explode('@', $handler, 2);

        $file = APP_ROOT . '/app/panel/controllers/' . $class . '.php';

        if (!file_exists($file)) {
            self::serverError("Controller dosyası bulunamadı: <code>$file</code>");
        }

        require_once $file;

        if (!class_exists($class)) {
            self::serverError("Sınıf bulunamadı: <code>$class</code>");
        }

        $instance = new $class();

        if (!method_exists($instance, $method)) {
            self::serverError("Metod bulunamadı: <code>$class::$method()</code>");
        }

        $instance->$method($params);
    }

    // ----------------------------------------------------------------
    // HATA SAYFALARI
    // ----------------------------------------------------------------

    private static function notFound(string $url): void
    {
        http_response_code(404);
        $view = APP_ROOT . '/app/panel/views/errors/404.php';
        if (file_exists($view)) {
            include $view;
        } else {
            echo '<h1 style="font-family:sans-serif;padding:2rem">404 — Sayfa Bulunamadı</h1>';
            echo '<p style="font-family:sans-serif;padding:0 2rem">İstenen adres: <code>' . htmlspecialchars($url) . '</code></p>';
        }
        exit;
    }

    private static function serverError(string $message): void
    {
        http_response_code(500);
        if (defined('APP_DEBUG') && APP_DEBUG) {
            die('<p style="font-family:sans-serif;color:red;padding:1rem">500 — ' . $message . '</p>');
        }
        die('<p style="font-family:sans-serif;padding:1rem">Sunucu hatası oluştu. Lütfen daha sonra tekrar deneyin.</p>');
        exit;
    }
}
