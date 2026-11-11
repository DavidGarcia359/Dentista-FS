<?php

declare(strict_types=1);

/*
 * Migraciones de base de datos DESDE EL NAVEGADOR — solo para hosting
 * compartido donde no hay terminal (InfinityFree).
 *
 * USO:
 *   1. Agrega al .env:   INSTALADOR_CLAVE=una-clave-larga-y-secreta
 *   2. Abre:  https://tu-dominio.com/migrar.php?clave=esa-clave
 *   3. BORRA este archivo después de usarlo.
 *
 * Sin la clave correcta responde 404 (no revela que existe).
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (! str_starts_with($class, 'Dental\\')) {
        return;
    }

    $path = $root . '/src/' . str_replace('\\', '/', substr($class, 7)) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Core\Migrator;

Env::load($root . '/.env');

header('Content-Type: text/plain; charset=utf-8');

$clave = (string) ($_GET['clave'] ?? '');
$esperada = (string) (Env::get('INSTALADOR_CLAVE') ?? '');

if ($clave === '' || $esperada === '' || ! hash_equals($esperada, $clave)) {
    http_response_code(404);
    echo 'Not Found';
    exit;
}

// No dejar el instalador activo en una instalación ya desplegada.
if (Env::get('APP_DEBUG', 'true') === 'false' && ($_GET['forzar'] ?? '') !== '1') {
    echo "APP_DEBUG=false: instalación en producción.\n";
    echo "Si de verdad quieres correr migraciones, agrega &forzar=1.\n";
    exit;
}

echo "=== Dental FS: migraciones (" . Env::get('DB_CONNECTION', 'mysql') . ") ===\n\n";

try {
    $pdo = Database::instance();
    $dir = Env::get('DB_CONNECTION', 'mysql') === 'pgsql'
        ? $root . '/database/migrations_pgsql'
        : $root . '/database/migrations';

    $ran = (new Migrator($pdo, $dir))->migrate();

    echo $ran === []
        ? "Sin cambios: las migraciones ya estaban aplicadas.\n"
        : 'Migraciones aplicadas: ' . implode(', ', $ran) . "\n";

    echo "\nListo. Ahora BORRA este archivo (public/migrar.php).\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'ERROR: ' . $e->getMessage() . "\n";
}
