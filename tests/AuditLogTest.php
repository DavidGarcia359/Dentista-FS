<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Audit;
use Dental\Core\Database;
use Dental\Core\Migrator;
use Dental\Repositories\AuditLogRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Bitácora de auditoría: Audit::log persiste eventos; el repositorio
 * pagina y filtra; un fallo de log no rompe la operación principal.
 */
final class AuditLogTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static AuditLogRepository $repo;

    public static function setUpBeforeClass(): void
    {
        try {
            $server = new PDO(
                'mysql:host=127.0.0.1;connect_timeout=3;charset=utf8mb4',
                'root',
                '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\PDOException $e) {
            self::markTestSkipped('MySQL no disponible: ' . $e->getMessage());
        }

        $server->exec('DROP DATABASE IF EXISTS `' . self::DB . '`');
        $server->exec('CREATE DATABASE `' . self::DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=' . self::DB . ';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate();

        self::$pdo = $pdo;
        self::$repo = new AuditLogRepository($pdo);
        // Audit::log usa Database::instance() global: apuntarla a la BD de pruebas.
        Database::set($pdo);
    }

    protected function setUp(): void
    {
        self::$pdo->exec('DELETE FROM audit_logs');
    }

    public function testLogPersisteConUsuarioYDetalles(): void
    {
        Audit::log('login', 'user', 7, ['email' => 'x@test'], 1, 'Admin');

        $result = self::$repo->paginate();
        $this->assertSame(1, $result['total']);
        $row = $result['items'][0];
        $this->assertSame('login', $row['action']);
        $this->assertSame('user', $row['entity_type']);
        $this->assertSame(7, (int) $row['entity_id']);
        $this->assertSame('Admin', $row['user_name']);
        $details = json_decode((string) $row['details'], true);
        $this->assertSame('x@test', $details['email']);
    }

    public function testPaginaFiltradoPorAccion(): void
    {
        Audit::log('login', 'user', null, null, 1, 'Admin');
        Audit::log('patient_create', 'patient', 10, null, 1, 'Admin');
        Audit::log('patient_update', 'patient', 10, null, 1, 'Admin');

        $all = self::$repo->paginate();
        $this->assertSame(3, $all['total']);

        $filtered = self::$repo->paginate('patient_create');
        $this->assertSame(1, $filtered['total']);
        $this->assertSame('patient_create', $filtered['items'][0]['action']);
    }

    public function testPaginacion(): void
    {
        for ($i = 0; $i < 5; $i++) {
            Audit::log('test_event', null, $i, null, 1, 'Admin');
        }

        $page1 = self::$repo->paginate(null, 1, 2);
        $this->assertSame(5, $page1['total']);
        $this->assertSame(3, $page1['pages']);
        $this->assertCount(2, $page1['items']);
        // Orden DESC: el más reciente primero.
        $this->assertSame(4, (int) $page1['items'][0]['entity_id']);

        $page3 = self::$repo->paginate(null, 3, 2);
        $this->assertCount(1, $page3['items']);
        $this->assertSame(0, (int) $page3['items'][0]['entity_id']);
    }

    public function testDistinctActions(): void
    {
        Audit::log('login', null, null, null, 1, 'A');
        Audit::log('logout', null, null, null, 1, 'A');
        Audit::log('login', null, null, null, 1, 'A');

        $actions = self::$repo->distinctActions();
        $this->assertSame(['login', 'logout'], $actions);
    }

    public function testLogSinTablaNoLanza(): void
    {
        // Conexión a una BD inexistente: Audit::log debe fallar en silencio
        // al intentar INSERT (aunque el connect() lance, lo atrapa Audit).
        // Simulamos rompiendo la conexión global con una PDO "rota".
        Database::set(null);

        // Database::instance() intentará conectar a dentista_fs real; si no
        // está disponible, igual no debe lanzar desde Audit::log.
        try {
            Audit::log('login'); // no debe lanzar
            $this->assertTrue(true);
        } catch (\Throwable $e) {
            $this->fail('Audit::log lanzó excepción: ' . $e->getMessage());
        } finally {
            Database::set(self::$pdo);
        }
    }
}
