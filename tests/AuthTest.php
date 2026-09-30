<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Auth;
use Dental\Core\Gate;
use Dental\Repositories\UserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    private PDO $pdo;

    private Auth $auth;

    private int $adminId;

    private int $assistantId;

    private int $inactiveId;

    protected function setUp(): void
    {
        $_SESSION = [];

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'assistant\',
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT,
                updated_at TEXT
            )'
        );

        $this->adminId = $this->insertUser('Admin', 'admin@demo.test', 'secreto123', 'admin', 1);
        $this->assistantId = $this->insertUser('Asistente', 'asist@demo.test', 'secreto123', 'assistant', 1);
        $this->inactiveId = $this->insertUser('Inactivo', 'inactivo@demo.test', 'secreto123', 'dentist', 0);

        $this->auth = new Auth(
            new UserRepository($this->pdo),
            new Gate(require dirname(__DIR__) . '/config/permissions.php'),
        );
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testLoginCorrectoCreaSesion(): void
    {
        $this->assertTrue($this->auth->attempt('admin@demo.test', 'secreto123'));

        $this->assertTrue($this->auth->check());
        $this->assertSame($this->adminId, $this->auth->id());
        $this->assertSame('admin', $this->auth->user()['role']);
    }

    public function testPasswordIncorrectoNoEntra(): void
    {
        $this->assertFalse($this->auth->attempt('admin@demo.test', 'otra-clave'));
        $this->assertFalse($this->auth->check());
        $this->assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testEmailInexistenteNoEntra(): void
    {
        $this->assertFalse($this->auth->attempt('nobody@demo.test', 'secreto123'));
        $this->assertFalse($this->auth->check());
    }

    public function testUsuarioDesactivadoNoPuedeEntrar(): void
    {
        $this->assertFalse($this->auth->attempt('inactivo@demo.test', 'secreto123'));
        $this->assertFalse($this->auth->check());
    }

    public function testAdminPuedeTodoTrasLogin(): void
    {
        $this->auth->attempt('admin@demo.test', 'secreto123');

        $this->assertTrue($this->auth->can('manage.users'));
        $this->assertTrue($this->auth->can('view.reports'));
    }

    public function testAsistenteNoPuedeVerReportesNiHistoriaClinica(): void
    {
        $this->auth->attempt('asist@demo.test', 'secreto123');

        $this->assertTrue($this->auth->can('view.patients.contact'));
        $this->assertTrue($this->auth->can('manage.appointments'));

        $this->assertFalse($this->auth->can('view.reports'));
        $this->assertFalse($this->auth->can('view.medical_history'));
    }

    public function testSinSesionNoTienePermisos(): void
    {
        $this->assertFalse($this->auth->can('view.dashboard'));
    }

    public function testLogoutLimpiaLaSesion(): void
    {
        $this->auth->attempt('admin@demo.test', 'secreto123');
        $this->assertTrue($this->auth->check());

        $this->auth->logout();

        $this->assertFalse($this->auth->check());
        $this->assertNull($this->auth->id());
        $this->assertSame([], $_SESSION);
    }

    private function insertUser(string $name, string $email, string $password, string $role, int $active): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $active, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }
}
