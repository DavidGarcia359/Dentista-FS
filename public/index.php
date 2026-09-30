<?php

declare(strict_types=1);

/*
 * Punto de entrada único de Dental FS (PHP puro, sin framework).
 * Rutas → controladores → Response. La BD solo se toca si una ruta la necesita.
 */

use Dental\Controllers\AuthController;
use Dental\Controllers\DashboardController;
use Dental\Core\Auth;
use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Core\Gate;
use Dental\Core\MethodNotAllowedException;
use Dental\Core\NotFoundException;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\Router;
use Dental\Core\Session;
use Dental\Core\View;
use Dental\Repositories\UserRepository;

$root = dirname(__DIR__);

// Autoload PSR-4 propio (Dental\ => src/). Con composer install se usa vendor/autoload.php.
if (is_file($root . '/vendor/autoload.php')) {
    try {
        require $root . '/vendor/autoload.php';
    } catch (Throwable $e) {
        // Autoloader heredado incompatible: seguimos con el autoload propio.
        error_log('vendor/autoload.php no usable: ' . $e->getMessage());
    }
}

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'Dental\\')) {
        return;
    }

    $path = $root . '/src/' . str_replace('\\', '/', substr($class, 7)) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

Env::load($root . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Hermosillo'));
Session::start();

// Fábrica perezosa del servicio de autenticación (conexión PDO diferida).
$makeAuth = static function () use ($root): Auth {
    static $auth = null;

    if ($auth === null) {
        $auth = new Auth(
            new UserRepository(Database::instance()),
            new Gate(require $root . '/config/permissions.php'),
        );
    }

    return $auth;
};

$router = new Router();

$router->get('/', static fn (Request $request): Response => Response::redirect('/dashboard'));

$router->get(
    '/login',
    static fn (Request $request): Response => (new AuthController($makeAuth()))->showLogin($request),
    'login',
);
$router->post(
    '/login',
    static fn (Request $request): Response => (new AuthController($makeAuth()))->login($request),
);
$router->post(
    '/logout',
    static fn (Request $request): Response => (new AuthController($makeAuth()))->logout($request),
);
$router->get(
    '/dashboard',
    static fn (Request $request): Response => (new DashboardController($makeAuth()))->index($request),
    'dashboard',
);

$request = Request::fromGlobals();

try {
    $match = $router->dispatch($request->method(), $request->path());
    $response = ($match['handler'])($request, $match['params']);
} catch (NotFoundException) {
    $response = Response::html(View::render('errors/404', ['title' => 'No encontrado']), 404);
} catch (MethodNotAllowedException) {
    $response = Response::text('Método no permitido.', 405);
} catch (Throwable $e) {
    error_log($e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    $response = Response::text('Error interno del servidor.', 500);
}

$response->send();
