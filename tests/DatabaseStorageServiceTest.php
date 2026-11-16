<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Env;
use Dental\Core\Migrator;
use Dental\Repositories\SettingRepository;
use Dental\Services\DatabaseStorageService;
use PDO;
use PHPUnit\Framework\TestCase;

final class DatabaseStorageServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Env::set('DB_HOST', '127.0.0.1');
        Env::set('DB_STORAGE_INDICATOR', 'auto');
        Env::set('DB_STORAGE_LIMIT_MB', '');

        parent::tearDown();
    }

    public function testIndicadorSoloSeMuestraEnInfinityFree(): void
    {
        Env::set('DB_STORAGE_INDICATOR', 'auto');

        // Local / Supabase: el indicador queda oculto.
        Env::set('DB_HOST', '127.0.0.1');
        $this->assertFalse(DatabaseStorageService::isInfinityFree());
        $this->assertFalse(DatabaseStorageService::shouldShow());

        Env::set('DB_HOST', 'aws-0-us-east-1.pooler.supabase.com');
        $this->assertFalse(DatabaseStorageService::shouldShow());

        // Producción: InfinityFree lo muestra.
        Env::set('DB_HOST', 'sql305.infinityfree.com');
        $this->assertTrue(DatabaseStorageService::isInfinityFree());
        $this->assertTrue(DatabaseStorageService::shouldShow());

        // El override por .env manda (DB_STORAGE_INDICATOR=on|off).
        Env::set('DB_STORAGE_INDICATOR', 'off');
        $this->assertFalse(DatabaseStorageService::shouldShow());

        Env::set('DB_STORAGE_INDICATOR', 'on');
        Env::set('DB_HOST', '127.0.0.1');
        $this->assertTrue(DatabaseStorageService::shouldShow());
    }

    public function testPresupuestoPorDefectoDeInfinityFreeEsCincoGib(): void
    {
        // Plan gratis de InfinityFree: 5 GB de disco (web + base de datos).
        $this->assertSame(5120, DatabaseStorageService::DEFAULT_INFINITYFREE_LIMIT_MB);

        Env::set('DB_STORAGE_LIMIT_MB', '5120');

        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE settings ("key" TEXT PRIMARY KEY, "value" TEXT, created_at TEXT, updated_at TEXT)');

        $service = new DatabaseStorageService($pdo, new SettingRepository($pdo));

        $this->assertSame(5120, $service->limitMb());
    }

    public function testEstadoOptimoDebajoDelUmbralPreventivo(): void
    {
        // 10 MB usados de 500 MB (2% ocupado, 98% libre)
        $report = DatabaseStorageService::buildReport(10 * 1048576, 500, 'pgsql');

        $this->assertSame('ok', $report['level']);
        $this->assertFalse($report['is_alert']);
        $this->assertSame(490 * 1048576, $report['remaining_bytes']);
        $this->assertSame('490 MB', $report['remaining_formatted']);
        $this->assertSame('10.0 MB', $report['used_formatted']);
        $this->assertSame('500 MB', $report['limit_formatted']);
        $this->assertSame(2.0, $report['used_percent']);
        $this->assertSame(98.0, $report['remaining_percent']);
    }

    public function testAlertaPreventivaAlSuperarSetentaPorCiento(): void
    {
        // 300 MB usados de 400 MB (75% ocupado, 25% libre -> 100 MB disponibles)
        $report = DatabaseStorageService::buildReport(300 * 1048576, 400, 'mysql');

        $this->assertSame('warning', $report['level']);
        $this->assertTrue($report['is_alert']);
        $this->assertSame(75.0, $report['used_percent']);
        $this->assertSame(25.0, $report['remaining_percent']);
        $this->assertSame('100 MB', $report['remaining_formatted']);
        $this->assertStringContainsString('100 MB disponibles', $report['alert_message']);
    }

    public function testAlertaCriticaAlSuperarOchentaYCincoPorCiento(): void
    {
        // 360 MB usados de 400 MB (90% ocupado, 10% libre -> 40 MB disponibles)
        $report = DatabaseStorageService::buildReport(360 * 1048576, 400, 'mysql');

        $this->assertSame('critical', $report['level']);
        $this->assertTrue($report['is_alert']);
        $this->assertSame(90.0, $report['used_percent']);
        $this->assertSame(10.0, $report['remaining_percent']);
        $this->assertSame('40.0 MB', $report['remaining_formatted']);
        $this->assertStringContainsString('crítica', $report['alert_title']);
    }

    public function testAnalyzeEnSqliteYRespetaLimiteDeSettings(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE settings ("key" TEXT PRIMARY KEY, "value" TEXT, created_at TEXT, updated_at TEXT)');

        $settings = new SettingRepository($pdo);
        $settings->set(DatabaseStorageService::SETTING_KEY, '250');

        $service = new DatabaseStorageService($pdo, $settings);
        $report = $service->analyze();

        $this->assertSame(250, $report['limit_mb']);
        $this->assertSame('250 MB', $report['limit_formatted']);
        $this->assertGreaterThan(0, $report['used_bytes']);
        $this->assertSame('ok', $report['level']);
    }
}
