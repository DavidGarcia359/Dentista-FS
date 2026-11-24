<?php

declare(strict_types=1);

// Raíz del proyecto: los tests pueden vivir en subcarpetas y necesitan
// esta ruta para migraciones, permisos y scripts.
define('DENTAL_FS_ROOT', dirname(__DIR__));

/*
 * Autoload PSR-4 propio (Dental\ => src/) para que los tests no dependan
 * de composer install. En producción se usa vendor/autoload.php.
 */
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Dental\\')) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen('Dental\\')));
    $path = dirname(__DIR__) . '/src/' . $relative . '.php';

    if (is_file($path)) {
        require $path;
    }
});

date_default_timezone_set('America/Hermosillo');

// Los tests de sesión trabajan contra el superglobal sin iniciar sesión real.
$_SESSION = [];
