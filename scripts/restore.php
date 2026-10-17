<?php

declare(strict_types=1);

/*
 * Restaura un respaldo: BD (import .sql) + adjuntos (copia de la carpeta).
 * Uso:  php scripts/restore.php <carpeta-del-respaldo> [--yes]
 *
 * Ejemplo:
 *   php scripts/restore.php storage/backups/2026-10-17_120000
 *
 * La restauración es DESTRUCTIVA: reemplaza tablas y borra adjuntos actuales.
 * Pide confirmación salvo con --yes (para scripts/cron de emergencia).
 */

use Dental\Core\BackupService;
use Dental\Core\Database;
use Dental\Core\Env;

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

$args = array_slice($argv, 1);
$yes = in_array('--yes', $args, true);
$args = array_values(array_filter($args, static fn (string $a): bool => $a !== '--yes'));

$backupDir = $args[0] ?? null;

if ($backupDir === null) {
    fwrite(STDERR, "Uso: php scripts/restore.php <carpeta-del-respaldo> [--yes]\n");
    fwrite(STDERR, "Ejemplo: php scripts/restore.php storage/backups/2026-10-17_120000\n");
    exit(1);
}

if (!is_dir($backupDir)) {
    fwrite(STDERR, "No existe la carpeta: $backupDir\n");
    exit(1);
}

// Busca el dump .sql dentro de la carpeta.
$sqlFiles = glob($backupDir . '/*.sql');
if ($sqlFiles === false || $sqlFiles === []) {
    fwrite(STDERR, "No se encontró ningún .sql en: $backupDir\n");
    exit(1);
}

$sqlFile = $sqlFiles[0];
$dbName = Env::get('DB_DATABASE', 'dentista_fs');

echo "=== Restauración de respaldo ===\n";
echo "Carpeta: $backupDir\n";
echo "Dump:    $sqlFile (" . number_format(filesize($sqlFile) / 1024, 0) . " KB)\n";
echo "BD:      $dbName\n";

$attachSource = $backupDir . '/attachments';
$attachDest = $root . '/storage/attachments';
echo "Adjuntos: " . (is_dir($attachSource) ? $attachSource : '(sin carpeta de adjuntos)') . "\n";

echo "\n¡ATENCIÓN! Esto REEMPLAZA las tablas actuales de '$dbName' y los\n";
echo "archivos de storage/attachments. La operación es irreversible.\n";

if (! $yes) {
    echo "Escribe 'RESTAURAR' para confirmar (o Ctrl+C para cancelar): ";
    $answer = trim((string) fgets(STDIN));

    if ($answer !== 'RESTAURAR') {
        echo "Cancelado.\n";
        exit(0);
    }
}

// 1. Importa el dump vía mysql client (más robusto que PDO multi-statement).
$host = Env::get('DB_HOST', '127.0.0.1');
$port = Env::get('DB_PORT', '3306');
$user = Env::get('DB_USERNAME', 'root');
$pass = Env::get('DB_PASSWORD') ?? '';

$mysql = BackupService::findMysqldump();
$mysql = str_replace('mysqldump', 'mysql', $mysql);

if (! is_file($mysql)) {
    // Fallback: rutas comunes.
    foreach (['C:/xampp/mysql/bin/mysql.exe', 'C:/xampp/mysql/bin/mysql', '/usr/bin/mysql'] as $candidate) {
        if (is_file($candidate)) {
            $mysql = $candidate;
            break;
        }
    }
}

if (! is_file($mysql)) {
    fwrite(STDERR, "No se encontró el binario mysql para importar.\n");
    fwrite(STDERR, "Importa manualmente: mysql -u $user $dbName < $sqlFile\n");
    exit(1);
}

$cmd = sprintf(
    '%s --host=%s --port=%s --user=%s %s < %s 2>&1',
    escapeshellcmd($mysql),
    escapeshellarg($host),
    escapeshellarg((string) $port),
    escapeshellarg($user),
    escapeshellarg($dbName),
    escapeshellarg($sqlFile),
);

if ($pass !== '') {
    $cmd = sprintf('MYSQL_PWD=%s %s', escapeshellarg($pass), $cmd);
}

echo "\nImportando BD...\n";
exec($cmd, $output, $code);

if ($code !== 0) {
    fwrite(STDERR, 'Importación falló (código ' . $code . "):\n" . implode("\n", $output) . "\n");
    exit(1);
}

echo "BD restaurada.\n";

// 2. Copia de adjuntos (sobrescribe).
if (is_dir($attachSource)) {
    echo "Copiando adjuntos...\n";

    // Elimina los actuales.
    if (is_dir($attachDest)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($attachDest, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($it as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
    } else {
        mkdir($attachDest, 0755, true);
    }

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($attachSource, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    $count = 0;
    foreach ($it as $item) {
        $relative = substr($item->getPathname(), strlen($attachSource) + 1);
        $target = $attachDest . '/' . $relative;

        if ($item->isDir()) {
            if (! is_dir($target)) {
                mkdir($target, 0755, true);
            }
        } else {
            $parent = dirname($target);
            if (! is_dir($parent)) {
                mkdir($parent, 0755, true);
            }
            copy($item->getPathname(), $target);
            $count++;
        }
    }

    echo "Adjuntos copiados: $count archivo(s).\n";
}

echo "\nRestauración completa.\n";
echo "Siguiente paso: php scripts/migrate.php (por si el respaldo es de una versión anterior).\n";
exit(0);
