<?php

declare(strict_types=1);

/*
 * Genera un .sql listo para importar en MySQL (InfinityFree/phpMyAdmin)
 * con el esquema + TODOS los datos actuales (lee de la BD configurada en
 * .env: hoy Supabase/PostgreSQL; también sirve desde MySQL local).
 *
 * Uso:  C:\xampp\php\php.exe scripts\generar_dump_mysql.php
 * Salida: storage/backups/dentista_fs_infinityfree.sql
 */

use Dental\Core\Database;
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

$pdo = Database::instance();

/** Escapa un valor para un literal de MySQL. */
function sqlValue(mixed $v): string
{
    if ($v === null) {
        return 'NULL';
    }

    if (is_bool($v)) {
        return $v ? '1' : '0';
    }

    if (is_int($v) || is_float($v)) {
        return (string) $v;
    }

    $s = str_replace(
        ["\\", "\0", "\n", "\r", "'", '"', "\x1a"],
        ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
        (string) $v,
    );

    return "'" . $s . "'";
}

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

$out = [];

$out[] = '-- ============================================================';
$out[] = '--  Dental FS — copia completa para MySQL (InfinityFree)';
$out[] = '--  Generado: ' . date('Y-m-d H:i:s');
$out[] = '--  Importar con phpMyAdmin. Contiene esquema + datos + control de migraciones.';
$out[] = '-- ============================================================';
$out[] = '';
$out[] = "SET NAMES utf8mb4;";
$out[] = "SET sql_mode = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION';";
$out[] = 'SET FOREIGN_KEY_CHECKS = 0;';
$out[] = '';

// 1) Esquema: las migraciones MySQL oficiales (001-025).
foreach (glob($root . '/database/migrations/*.sql') ?: [] as $file) {
    $out[] = '-- ---------- ' . basename($file) . ' ----------';
    $out[] = trim((string) file_get_contents($file));
    $out[] = '';
}

// 2) Control de migraciones: tabla + todas aplicadas.
$out[] = 'CREATE TABLE IF NOT EXISTS schema_migrations (';
$out[] = '    migration VARCHAR(190) NOT NULL PRIMARY KEY,';
$out[] = '    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP';
$out[] = ');';
$out[] = '';

$names = array_map('basename', glob($root . '/database/migrations/*.sql') ?: []);
sort($names, SORT_STRING);
$values = [];

foreach ($names as $name) {
    $values[] = '(' . sqlValue($name) . ', NOW())';
}

$out[] = 'REPLACE INTO schema_migrations (migration, applied_at) VALUES';
$out[] = implode(",\n", $values) . ';';
$out[] = '';

// 3) Datos desde la BD origen (REPLACE: pisa los datos de ejemplo de las migraciones).
foreach ($tables as $t) {
    $rows = $pdo->query("SELECT * FROM $t")->fetchAll();

    if ($rows === []) {
        $out[] = "-- $t: sin datos";
        $out[] = '';
        continue;
    }

    $cols = array_keys($rows[0]);
    $colList = '`' . implode('`, `', $cols) . '`';

    foreach (array_chunk($rows, 50) as $chunk) {
        $tuples = [];

        foreach ($chunk as $row) {
            $tuples[] = '(' . implode(', ', array_map('sqlValue', array_values($row))) . ')';
        }

        $out[] = "REPLACE INTO `$t` ($colList) VALUES";
        $out[] = implode(",\n", $tuples) . ';';
    }

    // Alinea el auto_increment para los próximos registros.
    $max = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM $t")->fetchColumn();
    $out[] = "ALTER TABLE `$t` AUTO_INCREMENT = " . ($max + 1) . ';';
    $out[] = '';

    echo str_pad($t, 28) . ' ' . count($rows) . " filas\n";
}

$out[] = 'SET FOREIGN_KEY_CHECKS = 1;';
$out[] = '';

$dir = $root . '/storage/backups';

if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}

$file = $dir . '/dentista_fs_infinityfree.sql';
file_put_contents($file, implode("\n", $out));

echo "\nDump generado: $file (" . round(filesize($file) / 1024) . " KB)\n";
