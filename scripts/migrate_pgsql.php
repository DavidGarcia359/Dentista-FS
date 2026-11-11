<?php

declare(strict_types=1);

/*
 * Aplica las migraciones PostgreSQL (database/migrations_pgsql) contra
 * Supabase u otro PostgreSQL definido en .env (SUPABASE_*).
 * Uso:  C:\xampp\php\php.exe scripts\migrate_pgsql.php
 */

use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Core\Migrator;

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

Env::load($root . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Hermosillo'));

$dsn = sprintf(
    'pgsql:host=%s;port=%s;dbname=%s;sslmode=require',
    Env::get('SUPABASE_HOST'),
    Env::get('SUPABASE_PORT', '5432'),
    Env::get('SUPABASE_DB', 'postgres'),
);

$pdo = new PDO($dsn, Env::get('SUPABASE_USER'), Env::get('SUPABASE_PASSWORD') ?? '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$pdo->exec("SET TIME ZONE 'America/Hermosillo'");

// Fija la zona horaria a nivel de BASE DE DATOS: aplica a toda conexión nueva
// (incluidas las persistentes) sin costo de red por petición. Las funciones
// como NOW() devuelven hora local de Hermosillo.
$dbName = str_replace("'", "''", (string) Env::get('SUPABASE_DB', 'postgres'));
$pdo->exec("ALTER DATABASE \"$dbName\" SET TimeZone = 'America/Hermosillo'");

$ran = (new Migrator($pdo, $root . '/database/migrations_pgsql'))->migrate();

echo $ran === []
    ? "Sin cambios: las migraciones ya estaban aplicadas.\n"
    : 'Migraciones aplicadas: ' . implode(', ', $ran) . "\n";

Database::set($pdo); // no se usa, pero deja claro el alcance del script
