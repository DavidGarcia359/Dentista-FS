<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Core\Session;
use Dental\Repositories\LoginAttemptRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Fase 3: rate limiting de login (5 fallos / 15 min por email+IP) y
 * expiración de sesión por inactividad (Session::enforceIdle).
 */
final class SecurityHardeningTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static LoginAttemptRepository $repo;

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
        self::$repo = new LoginAttemptRepository($pdo);
    }

    protected function setUp(): void
    {
        self::$pdo->exec('DELETE FROM login_attempts');
        $_SESSION = [];
    }

    public function testNoBloqueadoSinFallos(): void
    {
        $this->assertFalse(self::$repo->isBlocked('a@test.local', '127.0.0.1'));
    }

    public function testBloqueaAlQuintoFallo(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            self::$repo->recordFailure('a@test.local', '127.0.0.1');
            $this->assertFalse(self::$repo->isBlocked('a@test.local', '127.0.0.1'), "fallo $i aún no bloquea");
        }

        self::$repo->recordFailure('a@test.local', '127.0.0.1');
        $this->assertTrue(self::$repo->isBlocked('a@test.local', '127.0.0.1'));
    }

    public function testOtroIpNoSeBloquea(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::$repo->recordFailure('a@test.local', '10.0.0.1');
        }
        $this->assertTrue(self::$repo->isBlocked('a@test.local', '10.0.0.1'));
        $this->assertFalse(self::$repo->isBlocked('a@test.local', '10.0.0.2'));
    }

    public function testClearQuitaElBloqueo(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::$repo->recordFailure('a@test.local', '127.0.0.1');
        }
        $this->assertTrue(self::$repo->isBlocked('a@test.local', '127.0.0.1'));

        self::$repo->clear('a@test.local', '127.0.0.1');
        $this->assertFalse(self::$repo->isBlocked('a@test.local', '127.0.0.1'));
    }

    public function testEnforceIdleSinUsuarioPasa(): void
    {
        $_SESSION = [];
        $this->assertTrue(Session::enforceIdle());
    }

    public function testEnforceIdleConActividadRecienteMantieneSesion(): void
    {
        $_SESSION = ['user_id' => 1, 'last_activity' => time()];
        $this->assertTrue(Session::enforceIdle());
        $this->assertSame(1, $_SESSION['user_id']);
        $this->assertArrayHasKey('last_activity', $_SESSION);
    }

    public function testEnforceIdleExpiraTrasInactividad(): void
    {
        // Simula una sesión de hace 2 horas (> IDLE_MINUTES = 60).
        $_SESSION = [
            'user_id' => 1,
            'last_activity' => time() - 7200,
            '_token' => 'abc',
        ];

        $this->assertFalse(Session::enforceIdle());
        // La sesión vieja murió: sin user_id.
        $this->assertNull($_SESSION['user_id'] ?? null);
        // Queda flash para el login (en la sesión nueva).
        $flash = $_SESSION['_flash_new']['error'] ?? $_SESSION['_flash']['error'] ?? null;
        $this->assertNotNull($flash);
        $this->assertStringContainsString('inactividad', (string) $flash);
    }

    public function testEnforceIdleNoExpiraJustoEnElLimite(): void
    {
        // Exactamente en el límite (60 min): aún no expira.
        $_SESSION = [
            'user_id' => 1,
            'last_activity' => time() - (Session::IDLE_MINUTES * 60),
        ];
        $this->assertTrue(Session::enforceIdle());
        $this->assertSame(1, $_SESSION['user_id']);
    }
}
