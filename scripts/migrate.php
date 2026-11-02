<?php

declare(strict_types=1);

/*
 * Aplica las migraciones .sql pendientes.
 * Uso:  php scripts/migrate.php [--seed]
 *   --seed crea usuarios de ejemplo si la tabla users está vacía.
 */

use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Core\Migrator;

$root = dirname(__DIR__);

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

// Crea la base de datos si no existe (primera vez en otra PC).
$dbName = Env::get('DB_DATABASE', 'dentista_fs');

if (preg_match('/^[A-Za-z0-9_]+$/', $dbName) !== 1) {
    fwrite(STDERR, "DB_DATABASE inválido: '$dbName' (solo letras, números y guion bajo).\n");
    exit(1);
}

$boot = new PDO(
    sprintf(
        'mysql:host=%s;port=%s;charset=utf8mb4',
        Env::get('DB_HOST', '127.0.0.1'),
        Env::get('DB_PORT', '3306'),
    ),
    Env::get('DB_USERNAME', 'root'),
    Env::get('DB_PASSWORD') ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$exists = $boot->query("SHOW DATABASES LIKE " . $boot->quote($dbName))->fetch() !== false;

if (! $exists) {
    $boot->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Base de datos `$dbName` creada.\n";
}

$pdo = Database::instance();

$ran = (new Migrator($pdo, $root . '/database/migrations'))->migrate();

echo $ran === []
    ? "Sin cambios: las migraciones ya estaban aplicadas.\n"
    : 'Migraciones aplicadas: ' . implode(', ', $ran) . "\n";

if (in_array('--seed', $argv, true)) {
    $now = date('Y-m-d H:i:s');

    // --- Usuarios (solo si la tabla está vacía) ---
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($count > 0) {
        echo "La tabla users ya tiene datos; seed de usuarios omitido.\n";
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, 1, ?, ?)'
        );

        $demo = [
            ['Administrador', Env::get('SEED_ADMIN_EMAIL', 'admin@demo.test'), 'admin'],
            ['Dentista Demo', 'dentista@demo.test', 'dentist'],
            ['Asistente Demo', 'asistente@demo.test', 'assistant'],
        ];

        foreach ($demo as [$name, $email, $role]) {
            $password = $role === 'admin'
                ? (string) Env::get('SEED_ADMIN_PASSWORD', 'password')
                : 'password';

            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $now, $now]);
        }

        echo "Usuarios de ejemplo creados (contraseña: password; admin: "
            . Env::get('SEED_ADMIN_EMAIL', 'admin@demo.test') . ").\n";
    }

    // --- Sillones (catálogo) ---
    if ((int) $pdo->query('SELECT COUNT(*) FROM chairs')->fetchColumn() === 0) {
        $stmt = $pdo->prepare('INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES (?, 1, ?, ?, ?)');
        $stmt->execute(['Sillón 1', 1, $now, $now]);
        $stmt->execute(['Sillón 2', 2, $now, $now]);
        echo "Sillones de ejemplo creados.\n";
    }

    // --- Dentistas (catálogo) ---
    if ((int) $pdo->query('SELECT COUNT(*) FROM providers')->fetchColumn() === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO providers (name, type, specialty, is_active, created_at, updated_at)
             VALUES (?, ?, ?, 1, ?, ?)'
        );
        $stmt->execute(['Dra. Ejemplo', 'internal', null, $now, $now]);
        $stmt->execute(['Especialista Invitado', 'guest', 'Endodoncia', $now, $now]);
        echo "Dentistas de ejemplo creados.\n";
    }

    // --- Procedimientos (catálogo) ---
    if ((int) $pdo->query('SELECT COUNT(*) FROM procedures')->fetchColumn() === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO procedures (name, category, default_duration_minutes, base_price, requires_deposit, deposit_amount, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );

        // [nombre, categoría, minutos, precio, requiere anticipo, cantidad de anticipo]
        $catalogo = [
            ['Consulta', 'Diagnóstico', 30, '300.00', 0, null],
            ['Limpieza', 'Prevención', 45, '500.00', 0, null],
            ['Extracción', 'Cirugía', 30, '600.00', 0, null],
            ['Resina', 'Restauración', 30, '400.00', 0, null],
            ['Radiografía periapical', 'Imagen', 15, '150.00', 0, null],
            ['Placa dental', 'Prótesis', 60, '2500.00', 1, '1250.00'],
        ];

        foreach ($catalogo as [$name, $category, $minutes, $price, $deposit, $depositAmount]) {
            $stmt->execute([$name, $category, $minutes, $price, $deposit, $depositAmount, $now, $now]);
        }

        echo "Procedimientos de ejemplo creados.\n";
    }

    // --- Categorías de procedimientos (catálogo de la migración 024) ---
    // En una BD nueva, 024 corrió antes que el seed (tabla procedures vacía);
    // aquí se siembra el catálogo con las categorías de los procedimientos.
    $pdo->exec(
        "INSERT IGNORE INTO procedure_categories (name, created_at, updated_at)
         SELECT DISTINCT TRIM(category), NOW(), NOW() FROM procedures
         WHERE category IS NOT NULL AND TRIM(category) <> ''"
    );

    echo "Catálogo de categorías sincronizado.\n";
}
