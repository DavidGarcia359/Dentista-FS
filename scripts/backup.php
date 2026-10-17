<?php

declare(strict_types=1);

/*
 * Respaldo completo (BD + adjuntos).
 * Uso:  php scripts/backup.php
 *
 * Para cron (Linux):   0 2 * * *  php /ruta/scripts/backup.php
 * Para tareas de Windows: Programar tarea con la misma línea.
 *
 * Variables .env relevantes:
 *   MYSQLDUMP_PATH  ruta al binario mysqldump (por defecto 'mysqldump' en PATH).
 *   BACKUP_DIR      carpeta base de respaldos (por defecto storage/backups).
 *   BACKUP_KEEP     cuántos respaldos conservar (por defecto 30; 0 = sin límite).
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

// Verifica conexión antes de mysqldump (error más claro si MySQL está caído).
try {
    Database::instance()->query('SELECT 1');
} catch (Throwable $e) {
    fwrite(STDERR, "No se pudo conectar a la base de datos: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Revisa DB_HOST, DB_PORT, DB_USERNAME y DB_PASSWORD en .env\n");
    exit(1);
}

$backupDir = Env::get('BACKUP_DIR') ?? ($root . '/storage/backups');
$attachDir = $root . '/storage/attachments';
$mysqldump = Env::get('MYSQLDUMP_PATH') ?? BackupService::findMysqldump();
$keep = (int) (Env::get('BACKUP_KEEP') ?? 30);

try {
    $service = new BackupService($backupDir, $attachDir, $mysqldump, $keep);
    $result = $service->run();

    echo "Respaldo creado en: {$result['dir']}\n";
    echo '  BD dump: ' . number_format($result['sql_bytes'] / 1024, 0) . " KB ({$result['sql']})\n";
    echo "  Adjuntos copiados: {$result['attach_files']} archivo(s)\n";

    if ($result['deleted_old'] > 0) {
        echo "  Rotación: {$result['deleted_old']} respaldo(s) antiguo(s) eliminado(s)\n";
    }

    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Respaldo falló: ' . $e->getMessage() . "\n");
    exit(1);
}
