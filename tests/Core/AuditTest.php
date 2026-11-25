<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Audit;
use Dental\Core\Database;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class AuditTest extends TestCase
{
    private PDO $pdo;
    private ?string $previousRemoteAddr = null;
    private mixed $previousSessionUserId = null;
    private bool $hadSessionUserId = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $this->hadSessionUserId = array_key_exists('user_id', $_SESSION ?? []);
        $this->previousSessionUserId = $_SESSION['user_id'] ?? null;

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec("INSERT INTO users (id, name) VALUES (7, 'Dra. Ramírez')");

        $this->pdo->exec(
            'CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                user_name TEXT NULL,
                action TEXT NOT NULL,
                entity_type TEXT NULL,
                entity_id INTEGER NULL,
                details TEXT NULL,
                ip_address TEXT NULL
            )'
        );

        $this->bindSqliteToDatabase($this->pdo);
    }

    protected function tearDown(): void
    {
        if ($this->previousRemoteAddr === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->previousRemoteAddr;
        }

        if ($this->hadSessionUserId) {
            $_SESSION['user_id'] = $this->previousSessionUserId;
        } else {
            unset($_SESSION['user_id']);
        }

        parent::tearDown();
    }

    private function bindSqliteToDatabase(PDO $pdo): void
    {
        $ref = new ReflectionClass(Database::class);
        foreach ($ref->getProperties() as $prop) {
            if ($prop->isStatic()) {
                $prop->setAccessible(true);
                $current = $prop->getValue();
                if ($current instanceof PDO || $current === null) {
                    $prop->setValue(null, $pdo);
                    break;
                }
            }
        }
    }

    public function testLogInsertsExplicitFieldsAndJsonDetails(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.5.25';

        Audit::log(
            action: 'appointment.created',
            entityType: 'appointment',
            entityId: 42,
            details: ['motivo' => 'Revisión ortodoncia', 'sillon' => 1],
            userId: 3,
            userName: 'Recepción'
        );

        $row = $this->pdo->query('SELECT * FROM audit_logs')->fetch();

        $this->assertNotFalse($row);
        $this->assertSame(3, (int) $row['user_id']);
        $this->assertSame('Recepción', $row['user_name']);
        $this->assertSame('appointment.created', $row['action']);
        $this->assertSame('appointment', $row['entity_type']);
        $this->assertSame(42, (int) $row['entity_id']);
        $this->assertSame('192.168.5.25', $row['ip_address']);

        $decoded = json_decode((string) $row['details'], true);
        $this->assertSame('Revisión ortodoncia', $decoded['motivo']);
        $this->assertSame(1, $decoded['sillon']);
    }

    public function testLogResolvesUserFromSessionAndLooksUpNameInUsersTable(): void
    {
        unset($_SERVER['REMOTE_ADDR']);
        $_SESSION['user_id'] = 7;

        Audit::log(action: 'login.success');

        $row = $this->pdo->query('SELECT * FROM audit_logs')->fetch();

        $this->assertNotFalse($row);
        $this->assertSame(7, (int) $row['user_id']);
        $this->assertSame('Dra. Ramírez', $row['user_name']);
        $this->assertSame('login.success', $row['action']);
        $this->assertNull($row['entity_type']);
        $this->assertNull($row['entity_id']);
        $this->assertNull($row['details']);
        $this->assertSame('0.0.0.0', $row['ip_address']);
    }

    public function testLogSwallowsExceptionsWhenDatabaseFails(): void
    {
        $this->pdo->exec('DROP TABLE audit_logs');

        // No debe lanzar excepción aunque falle el INSERT.
        Audit::log(action: 'fail.safe.check');

        $this->assertTrue(true);
    }
}