<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\AuthController;
use Dental\Repositories\LoginAttemptRepository;

/** Acceso: login, logout, errores de credenciales y límite de intentos. */
final class AuthControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_auth';

    private string $ip = '127.0.0.1';

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['REMOTE_ADDR'] = $this->ip;
    }

    private function controller(bool $withAttempts = true): AuthController
    {
        if ($withAttempts === false) {
            return new AuthController($this->auth());
        }

        return $this->makeController('Auth');
    }

    public function testShowLoginMuestraFormularioParaInvitado(): void
    {
        $response = $this->controller(false)->showLogin($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Iniciar sesión', $response->body());
        $this->assertStringContainsString('Sistema administrativo del consultorio', $response->body());
    }

    public function testShowLoginMuestraErrorDelRequestAnterior(): void
    {
        $_SESSION['_flash']['error'] = 'Credenciales incorrectas o usuario desactivado.';

        $response = $this->controller(false)->showLogin($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Credenciales incorrectas o usuario desactivado.', $response->body());
        $this->assertArrayNotHasKey('error', $_SESSION['_flash']);
    }

    public function testShowLoginRedirigeAUsuarioAutenticado(): void
    {
        $this->loginAs('admin');
        $this->assertRedirect($this->controller(false)->showLogin($this->request([], [], 'GET')), '/dashboard');
    }

    public function testLoginRechazaTokenCsrfInvalido(): void
    {
        $response = $this->controller()->login($this->request([
            '_token' => 'falso',
            'email' => 'admin@phpunit.test',
            'password' => 'Secreto123!',
        ]));

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testLoginConCredencialesCorrectas(): void
    {
        $response = $this->controller()->login($this->formRequest([
            'email' => 'admin@phpunit.test',
            'password' => 'Secreto123!',
        ]));

        $this->assertRedirect($response, '/dashboard');
        $this->assertSame($this->adminId, $_SESSION['user_id'] ?? null);
        $this->assertSame(0, $this->contar('login_attempts'));

        $auditoria = $this->auditoria('login');
        $this->assertSame('login', $auditoria['action']);
        $this->assertSame($this->adminId, (int) $auditoria['user_id']);
        $this->assertSame('admin@phpunit.test', json_decode((string) $auditoria['details'], true)['email']);
    }

    public function testLoginConCredencialesIncorrectasRegistraIntento(): void
    {
        $response = $this->controller()->login($this->formRequest([
            'email' => 'admin@phpunit.test',
            'password' => 'incorrecta',
        ]));

        $this->assertRedirect($response, '/login');
        $this->assertSame('Credenciales incorrectas o usuario desactivado.', $_SESSION['_flash_new']['error'] ?? null);
        $this->assertSame(1, $this->contar('login_attempts'));
        $this->assertSame('login_failed', $this->auditoria('login_failed')['action']);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testLoginRechazaUsuarioInactivo(): void
    {
        $inactivo = $this->crearUsuario('Inactivo', 'inactivo@phpunit.test', 'admin', null, false);

        $response = $this->controller()->login($this->formRequest([
            'email' => 'inactivo@phpunit.test',
            'password' => 'Secreto123!',
        ]));

        $this->assertRedirect($response, '/login');
        $this->assertSame('Credenciales incorrectas o usuario desactivado.', $_SESSION['_flash_new']['error'] ?? null);
        $this->assertSame('admin', $this->fila('SELECT role FROM users WHERE id = ?', [$inactivo])['role']);
    }

    public function testLoginBloqueaDespuesDeCincoIntentos(): void
    {
        $controller = $this->controller();
        $body = ['email' => 'admin@phpunit.test', 'password' => 'incorrecta'];

        for ($i = 0; $i < LoginAttemptRepository::MAX_ATTEMPTS; $i++) {
            $this->assertRedirect($controller->login($this->formRequest($body)), '/login');
        }

        $response = $controller->login($this->formRequest([
            'email' => 'admin@phpunit.test',
            'password' => 'Secreto123!',
        ]));

        $this->assertRedirect($response, '/login');
        $this->assertSame(
            'Demasiados intentos fallidos. Espera unos minutos antes de volver a intentar.',
            $_SESSION['_flash_new']['error'] ?? null,
        );
        $this->assertSame(LoginAttemptRepository::MAX_ATTEMPTS, $this->contar('login_attempts'));
        $this->assertSame('login_blocked', $this->auditoria('login_blocked')['action']);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testLogoutLimpiaSesionYRegistraAuditoria(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->logout($this->formRequest());

        $this->assertRedirect($response, '/login');
        $this->assertSame([], $_SESSION);
        $auditoria = $this->auditoria('logout');
        $this->assertSame('logout', $auditoria['action']);
        $this->assertSame($this->adminId, (int) $auditoria['user_id']);
    }

    public function testLogoutRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->logout($this->request(['_token' => 'falso']));

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertSame($this->adminId, $_SESSION['user_id'] ?? null);
        $this->assertSame(0, $this->contar('audit_logs'));
    }
}
