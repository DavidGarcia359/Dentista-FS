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

$pdo = Database::instance();

$ran = (new Migrator($pdo, $root . '/database/migrations'))->migrate();

echo $ran === []
    ? "Sin cambios: las migraciones ya estaban aplicadas.\n"
    : 'Migraciones aplicadas: ' . implode(', ', $ran) . "\n";

if (in_array('--seed', $argv, true)) {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($count > 0) {
        echo "La tabla users ya tiene datos; seed omitido.\n";
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, 1, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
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
}
