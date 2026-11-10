<?php

declare(strict_types=1);

/*
 * Copia TODOS los datos del MySQL local a Supabase (PostgreSQL),
 * conservando los IDs originales para que las llaves foráneas cuadren.
 *
 * Uso:  C:\xampp\php\php.exe scripts\copiar_datos_a_supabase.php
 *
 * Origen: credenciales normales del .env (DB_* con DB_CONNECTION=mysql).
 * Destino: credenciales SUPABASE_* del .env.
 * El destino se vacía primero (TRUNCATE) para dejar una copia idéntica.
 */

use Dental\Core\Env;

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

// --- Conexiones ---
$mysql = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', Env::get('DB_HOST', '127.0.0.1'), Env::get('DB_PORT', '3306'), Env::get('DB_DATABASE', 'dentista_fs')),
    Env::get('DB_USERNAME', 'root'),
    Env::get('DB_PASSWORD') ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
);

$pgsql = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=require', Env::get('SUPABASE_HOST'), Env::get('SUPABASE_PORT', '5432'), Env::get('SUPABASE_DB', 'postgres')),
    Env::get('SUPABASE_USER'),
    Env::get('SUPABASE_PASSWORD') ?? '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
);

$pgsql->exec("SET TIME ZONE 'America/Hermosillo'");

// --- Orden respetando llaves foráneas ---
$tables = [
    'users',
    'password_reset_tokens',
    'patients',
    'providers',
    'chairs',
    'procedure_categories',
    'procedures',
    'treatment_plans',
    'treatment_plan_items',
    'appointment_series',
    'appointments',
    'appointment_procedure',
    'appointment_status_history',
    'settings',
    'provider_blocks',
    'reminders',
    'clinical_notes',
    'medical_histories',
    'attachments',
    'login_attempts',
    'audit_logs',
    'payments',
];

echo "=== Copia MySQL -> Supabase ===\n\n";

// 1) Vaciar destino (en orden inverso por las FK)
$pgsql->exec('SET session_replication_role = replica'); // desactiva FKs durante la carga
foreach (array_reverse($tables) as $t) {
    $pgsql->exec("TRUNCATE TABLE $t RESTART IDENTITY CASCADE");
}

// 2) Copiar tabla por tabla conservando IDs
$total = 0;

foreach ($tables as $t) {
    $rows = $mysql->query("SELECT * FROM `$t`")->fetchAll();

    if ($rows === []) {
        echo str_pad($t, 28) . " 0 filas\n";
        continue;
    }

    $cols = array_keys($rows[0]);
    $colList = implode(', ', array_map(static fn ($c) => "\"$c\"", $cols));
    $placeholders = implode(', ', array_fill(0, count($cols), '?'));

    $stmt = $pgsql->prepare("INSERT INTO $t ($colList) VALUES ($placeholders)");

    $pgsql->beginTransaction();

    foreach ($rows as $row) {
        $values = [];

        foreach ($cols as $c) {
            $v = $row[$c];
            $values[] = $v === null ? null : (is_int($v) || is_float($v) ? $v : (string) $v);
        }

        $stmt->execute($values);
    }

    $pgsql->commit();

    // Alinear la secuencia de IDs para los próximos registros
    $max = $pgsql->query("SELECT MAX(id) FROM $t")->fetchColumn();

    if ($max === null || (int) $max === 0) {
        $pgsql->query("SELECT setval(pg_get_serial_sequence('$t', 'id'), 1, false)");
    } else {
        $pgsql->query("SELECT setval(pg_get_serial_sequence('$t', 'id'), " . (int) $max . ", true)");
    }

    echo str_pad($t, 28) . ' ' . count($rows) . " filas\n";
    $total += count($rows);
}

$pgsql->exec('SET session_replication_role = DEFAULT');

echo "\nTotal copiado: $total filas en " . count($tables) . " tablas.\n";
