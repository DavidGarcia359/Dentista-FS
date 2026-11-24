<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    private string $dir;

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/dental_fs_mig_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*.sql') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir);
    }

    public function testAplicaMigracionesEnOrdenYLasRegistra(): void
    {
        file_put_contents($this->dir . '/001_base.sql', 'CREATE TABLE pacientes (id INTEGER PRIMARY KEY, nombre TEXT);');
        file_put_contents($this->dir . '/002_mas.sql', 'CREATE TABLE citas (id INTEGER PRIMARY KEY, paciente_id INTEGER);');

        $ran = (new Migrator($this->pdo, $this->dir))->migrate();

        $this->assertSame(['001_base.sql', '002_mas.sql'], $ran);
        $this->assertTrue($this->tableExists('pacientes'));
        $this->assertTrue($this->tableExists('citas'));

        $records = $this->pdo->query('SELECT migration FROM schema_migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['001_base.sql', '002_mas.sql'], $records);
    }

    public function testSegundaEjecucionNoVuelveAAplicar(): void
    {
        file_put_contents($this->dir . '/001_base.sql', 'CREATE TABLE pacientes (id INTEGER PRIMARY KEY);');

        $first = (new Migrator($this->pdo, $this->dir))->migrate();
        $second = (new Migrator($this->pdo, $this->dir))->migrate();

        $this->assertSame(['001_base.sql'], $first);
        $this->assertSame([], $second);
    }

    public function testMigracionRotaFallaSinQuedarRegistrada(): void
    {
        file_put_contents($this->dir . '/001_rota.sql', 'ESTO NO ES SQL VALIDO;');

        try {
            (new Migrator($this->pdo, $this->dir))->migrate();
            $this->fail('Se esperaba RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('001_rota.sql', $e->getMessage());
        }

        $records = $this->pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
        $this->assertSame(0, (int) $records);
    }

    public function testDirectorioVazioNoAplicaNada(): void
    {
        $this->assertSame([], (new Migrator($this->pdo, $this->dir))->migrate());
        $this->assertTrue($this->tableExists('schema_migrations'));
    }

    private function tableExists(string $name): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
        $stmt->execute([$name]);

        return (int) $stmt->fetchColumn() === 1;
    }
}
