<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\BackupService;
use Dental\Core\Env;
use PHPUnit\Framework\TestCase;

/**
 * Respaldos: rotación, copia de adjuntos y dump real de la BD de prueba.
 */
final class BackupTest extends TestCase
{
    private string $tmpRoot;
    private string $backupDir;
    private string $attachDir;

    protected function setUp(): void
    {
        $this->tmpRoot = sys_get_temp_dir() . '/dentista_backup_test_' . bin2hex(random_bytes(4));
        $this->backupDir = $this->tmpRoot . '/backups';
        $this->attachDir = $this->tmpRoot . '/attachments';
        mkdir($this->backupDir, 0755, true);
        mkdir($this->attachDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->deleteTree($this->tmpRoot);
    }

    public function testRotacionBorraLosMasViejos(): void
    {
        // Crea 5 respaldos falsos con nombres ordenables por fecha.
        for ($i = 1; $i <= 5; $i++) {
            $dir = $this->backupDir . "/2026-01-0{$i}_120000";
            mkdir($dir, 0755, true);
            file_put_contents($dir . '/fake.sql', "dump$i");
        }

        $service = new BackupService($this->backupDir, $this->attachDir, 'mysqldump', 2);
        $result = $this->invokeRotate($service);

        $this->assertSame(3, $result, 'Deben borrarse 3 respaldos (quedan 2)');

        $remaining = array_values(array_diff(scandir($this->backupDir), ['.', '..']));
        sort($remaining);
        $this->assertSame(['2026-01-04_120000', '2026-01-05_120000'], $remaining);
    }

    public function testRotacionConservaTodoSiKeepEsCero(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $dir = $this->backupDir . "/2026-02-0{$i}_120000";
            mkdir($dir, 0755, true);
        }

        $service = new BackupService($this->backupDir, $this->attachDir, 'mysqldump', 0);
        $result = $this->invokeRotate($service);

        $this->assertSame(0, $result);
        $this->assertCount(3, array_diff(scandir($this->backupDir), ['.', '..']));
    }

    public function testCopiaAdjuntos(): void
    {
        mkdir($this->attachDir . '/42', 0755, true);
        file_put_contents($this->attachDir . '/42/foto.jpg', 'imagedata');
        file_put_contents($this->attachDir . '/42/rx.pdf', 'pdfdata');

        $service = new BackupService($this->backupDir, $this->attachDir);
        $dest = $this->tmpRoot . '/dest';
        mkdir($dest);

        $count = $this->invokeCopyAttachments($service, $dest);

        $this->assertSame(2, $count);
        $this->assertFileExists($dest . '/attachments/42/foto.jpg');
        $this->assertFileExists($dest . '/attachments/42/rx.pdf');
        $this->assertSame('imagedata', file_get_contents($dest . '/attachments/42/foto.jpg'));
    }

    public function testCopiaAdjuntosVacioSinError(): void
    {
        $service = new BackupService($this->backupDir, $this->attachDir . '/noexiste');
        $dest = $this->tmpRoot . '/dest2';
        mkdir($dest);

        $count = $this->invokeCopyAttachments($service, $dest);
        $this->assertSame(0, $count);
    }

    public function testRunDumpRealDeLaBaseDePrueba(): void
    {
        // Usa la BD de pruebas (ya migrada por otros tests o por migrate.php).
        if (BackupService::findMysqldump() === 'mysqldump' && !is_file('mysqldump')) {
            self::markTestSkipped('mysqldump no encontrado en el sistema');
        }

        // Apunta la BD de prueba en Env (BackupService::run la lee).
        Env::set('DB_HOST', '127.0.0.1');
        Env::set('DB_PORT', '3306');
        Env::set('DB_USERNAME', 'root');
        Env::set('DB_PASSWORD', '');
        Env::set('DB_DATABASE', 'dentista_fs');

        // Adjuntos mínimos.
        mkdir($this->attachDir . '/1', 0755, true);
        file_put_contents($this->attachDir . '/1/a.txt', 'x');

        $service = new BackupService(
            $this->backupDir,
            $this->attachDir,
            BackupService::findMysqldump(),
            2,
        );

        $result = $service->run('dentista_fs');

        $this->assertDirectoryExists($result['dir']);
        $this->assertFileExists($result['sql']);
        $this->assertGreaterThan(0, $result['sql_bytes'], 'El dump debe tener contenido');
        $this->assertSame(1, $result['attach_files']);
        $this->assertFileExists($result['dir'] . '/attachments/1/a.txt');

        // El dump debe contener al menos un CREATE TABLE.
        $sql = file_get_contents($result['sql']);
        $this->assertStringContainsString('CREATE TABLE', $sql);
    }

    // --- helpers ---

    private function invokeRotate(BackupService $service): int
    {
        $m = new \ReflectionMethod(BackupService::class, 'rotate');
        $m->setAccessible(true);

        return (int) $m->invoke($service);
    }

    private function invokeCopyAttachments(BackupService $service, string $destDir): int
    {
        $m = new \ReflectionMethod(BackupService::class, 'copyAttachments');
        $m->setAccessible(true);

        return (int) $m->invoke($service, $destDir);
    }

    private function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->deleteTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
