<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\BackupService;
use Dental\Core\Env;
use PHPUnit\Framework\TestCase;

/**
 * Restauración: verifica que el dump de un respaldo contiene las tablas
 * clave y que la estructura de scripts/restore.php es utilizable.
 */
final class RestoreTest extends TestCase
{
    private string $tmpRoot;

    protected function setUp(): void
    {
        $this->tmpRoot = sys_get_temp_dir() . '/dentista_restore_test_' . bin2hex(random_bytes(4));
        mkdir($this->tmpRoot, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->deleteTree($this->tmpRoot);
    }

    public function testDumpRestaurableContieneTablasClave(): void
    {
        if (BackupService::findMysqldump() === 'mysqldump' && ! is_file('mysqldump')) {
            self::markTestSkipped('mysqldump no encontrado');
        }

        Env::set('DB_HOST', '127.0.0.1');
        Env::set('DB_PORT', '3306');
        Env::set('DB_USERNAME', 'root');
        Env::set('DB_PASSWORD', '');
        Env::set('DB_DATABASE', 'dentista_fs');

        $service = new BackupService(
            $this->tmpRoot . '/backups',
            $this->tmpRoot . '/attachments',
            BackupService::findMysqldump(),
            0,
        );

        $result = $service->run('dentista_fs');
        $sql = file_get_contents($result['sql']);

        // Tablas críticas que deben estar en cualquier dump utilizable.
        foreach (['CREATE TABLE', 'patients', 'appointments', 'users', 'settings', 'audit_logs'] as $needle) {
            $this->assertStringContainsString($needle, $sql, "El dump debe contener: $needle");
        }
    }

    public function testScriptRestoreExisteYSuEsqueleto(): void
    {
        $script = dirname(__DIR__) . '/scripts/restore.php';
        $this->assertFileExists($script);

        $code = file_get_contents($script);
        $this->assertStringContainsString('mysql', $code, 'usa el binario mysql para importar');
        $this->assertStringContainsString('RESTAURAR', $code, 'pide confirmación antes de destruir');
        $this->assertStringContainsString('migrate.php', $code, 'sugiere migrar tras restaurar');
    }

    private function deleteTree(string $dir): void
    {
        if (! is_dir($dir)) {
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
