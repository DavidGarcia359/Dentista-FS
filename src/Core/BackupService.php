<?php

declare(strict_types=1);

namespace Dental\Core;

use RuntimeException;

/**
 * Respaldo completo: dump de la BD (mysqldump) + copia de storage/attachments.
 * Pensado para cron:  php scripts/backup.php
 * La rotación conserva los últimos N respaldos y borra los más viejos.
 */
final class BackupService
{
    /**
     * @param string $backupDir  Carpeta base donde se crean los respaldos (se crean subcarpetas por fecha).
     * @param string $attachDir  Carpeta de adjuntos a copiar (puede no existir).
     * @param string $mysqldump  Ruta al binario mysqldump (en Windows se pasa la .exe).
     * @param int    $keep       Cuántos respaldos conservar; <=0 = sin límite.
     */
    public function __construct(
        private string $backupDir,
        private string $attachDir,
        private string $mysqldump = 'mysqldump',
        private int $keep = 0,
    ) {
    }

    /**
     * Ejecuta un respaldo completo.
     *
     * @return array{
     *     dir: string,
     *     sql: string,
     *     sql_bytes: int,
     *     attach_files: int,
     *     deleted_old: int,
     * }
     */
    public function run(?string $dbName = null): array
    {
        $dbName ??= Env::get('DB_DATABASE', 'dentista_fs');
        if ($dbName === '' || preg_match('/^[A-Za-z0-9_]+$/', $dbName) !== 1) {
            throw new RuntimeException("Nombre de BD inválido: '$dbName'");
        }

        // Carpeta del respaldo: backupDir/YYYY-MM-DD_HHMMSS
        // Si ya existe (dos runs en el mismo segundo), agrega un sufijo único.
        $stamp = date('Y-m-d_His');
        $dir = rtrim($this->backupDir, '/\\') . DIRECTORY_SEPARATOR . $stamp;
        $suffix = 1;
        while (is_dir($dir)) {
            $dir = rtrim($this->backupDir, '/\\') . DIRECTORY_SEPARATOR . $stamp . '_' . $suffix;
            $suffix++;
        }
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException("No se pudo crear la carpeta de respaldo: $dir");
        }

        // --- 1. Dump de la base de datos ---
        $sqlPath = $dir . DIRECTORY_SEPARATOR . $dbName . '.sql';
        $this->dumpDatabase($dbName, $sqlPath);

        if (!is_file($sqlPath) || filesize($sqlPath) === 0) {
            throw new RuntimeException("El dump de la BD quedó vacío: $sqlPath");
        }

        // --- 2. Copia de adjuntos ---
        $attachCount = $this->copyAttachments($dir);

        // --- 3. Rotación ---
        $deleted = $this->rotate();

        return [
            'dir' => $dir,
            'sql' => $sqlPath,
            'sql_bytes' => (int) filesize($sqlPath),
            'attach_files' => $attachCount,
            'deleted_old' => $deleted,
        ];
    }

    /** Localiza mysqldump si no se pasó ruta explícita (Windows/XAMPP y Linux). */
    public static function findMysqldump(): string
    {
        $candidates = [
            'C:/xampp/mysql/bin/mysqldump.exe',
            'C:/xampp/mysql/bin/mysqldump',
            '/usr/bin/mysqldump',
            '/usr/local/bin/mysqldump',
            '/opt/local/bin/mysqldump',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        // Último recurso: confiar en el PATH del sistema.
        return 'mysqldump';
    }

    private function dumpDatabase(string $dbName, string $sqlPath): void
    {
        $host = Env::get('DB_HOST', '127.0.0.1');
        $port = Env::get('DB_PORT', '3306');
        $user = Env::get('DB_USERNAME', 'root');
        $pass = Env::get('DB_PASSWORD') ?? '';

        // mysqldump como proceso externo: no se puede con PDO.
        $cmd = sprintf(
            '%s --host=%s --port=%s --user=%s --single-transaction --quick --routines --triggers %s > %s',
            escapeshellcmd($this->mysqldump),
            escapeshellarg($host),
            escapeshellarg((string) $port),
            escapeshellarg($user),
            escapeshellarg($dbName),
            escapeshellarg($sqlPath),
        );

        if ($pass !== '') {
            // Pasar contraseña por variable de entorno para no exponerla en argv.
            $cmd = sprintf(
                'MYSQL_PWD=%s %s',
                escapeshellarg($pass),
                $cmd,
            );
        }

        // En Windows el redireccionamiento con > funciona en cmd.exe.
        // escapeshellcmd en mysqldump + escapeshellarg en el resto evita inyección.
        exec($cmd . ' 2>&1', $output, $code);

        if ($code !== 0) {
            throw new RuntimeException('mysqldump falló (código ' . $code . "):\n" . implode("\n", $output));
        }
    }

    private function copyAttachments(string $destDir): int
    {
        if (!is_dir($this->attachDir)) {
            return 0;
        }

        $attachDest = $destDir . DIRECTORY_SEPARATOR . 'attachments';
        if (!is_dir($attachDest) && !mkdir($attachDest, 0755, true) && !is_dir($attachDest)) {
            throw new RuntimeException("No se pudo crear: $attachDest");
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->attachDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        /** @var \SplFileInfo $item */
        foreach ($iterator as $item) {
            $relative = substr($item->getPathname(), strlen($this->attachDir) + 1);
            $target = $attachDest . DIRECTORY_SEPARATOR . $relative;

            if ($item->isDir()) {
                if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
                    throw new RuntimeException("No se pudo crear: $target");
                }
            } else {
                $parent = dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                    throw new RuntimeException("No se pudo crear: $parent");
                }
                if (!copy($item->getPathname(), $target)) {
                    throw new RuntimeException('No se pudo copiar: ' . $item->getPathname());
                }
                $count++;
            }
        }

        return $count;
    }

    /** Borra respaldos más antiguos que el límite. Devuelve cuántos borró. */
    private function rotate(): int
    {
        if ($this->keep <= 0) {
            return 0;
        }

        $base = rtrim($this->backupDir, '/\\');
        if (!is_dir($base)) {
            return 0;
        }

        $entries = scandir($base);
        if ($entries === false) {
            return 0;
        }

        // Solo carpetas con formato de fecha (son respaldos; otras se ignoran).
        // Acepta también el sufijo _N por colisión de segundo.
        $dirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $base . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path) && preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}(_\d+)?$/', $entry) === 1) {
                $dirs[] = $entry;
            }
        }

        // Más recientes primero (el nombre es sortable por fecha).
        rsort($dirs, SORT_STRING);

        $toDelete = array_slice($dirs, max(0, $this->keep));
        $deleted = 0;

        foreach ($toDelete as $entry) {
            $path = $base . DIRECTORY_SEPARATOR . $entry;
            if ($this->deleteDir($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function deleteDir(string $dir): bool
    {
        $items = scandir($dir);
        if ($items === false) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                unlink($path);
            }
        }

        return rmdir($dir);
    }
}
