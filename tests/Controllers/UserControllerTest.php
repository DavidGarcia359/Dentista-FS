<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\UserController;

/** Usuarios: alta, edición, validación de correo/contraseña y autocontrol. */
final class UserControllerTest extends ControllerTestCase
{
    private function controller(): UserController
    {
        return $this->makeController('User');
    }

    public function testIndexRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexRechazaRolSinPermiso(): void
    {
        $this->loginAs('dentist');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexListaUsuarios(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Administrador', $response->body());
        $this->assertStringContainsString('Usuarios', $response->body());
    }

    public function testCrearMuestraFormulario(): void
    {
        $this->loginAs('admin');
        $this->assertStringContainsString(
            'Nuevo usuario',
            $this->controller()->create($this->request([], [], 'GET'))->body(),
        );
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->request([
            '_token' => 'falso',
            'name' => 'Nuevo',
            'email' => 'nuevo@phpunit.test',
            'password' => 'Secreto123!',
        ]));

        $this->assertSame(419, $response->status());
        $this->assertSame(3, $this->contar('users'));
    }

    public function testStoreValidaNombreCorreoYContrasena(): void
    {
        $this->loginAs('admin');

        $sinNombre = $this->controller()->store($this->formRequest([
            'name' => '',
            'email' => 'nuevo@phpunit.test',
            'password' => 'Secreto123!',
        ]));
        $this->assertStringContainsString('El nombre es obligatorio.', $sinNombre->body());

        $correoInvalido = $this->controller()->store($this->formRequest([
            'name' => 'Nuevo',
            'email' => 'malo',
            'password' => 'Secreto123!',
        ]));
        $this->assertStringContainsString('El correo no tiene un formato válido.', $correoInvalido->body());

        $duplicado = $this->controller()->store($this->formRequest([
            'name' => 'Nuevo',
            'email' => 'admin@phpunit.test',
            'password' => 'Secreto123!',
        ]));
        $this->assertStringContainsString('Ese correo ya está registrado.', $duplicado->body());

        $corta = $this->controller()->store($this->formRequest([
            'name' => 'Nuevo',
            'email' => 'nuevo@phpunit.test',
            'password' => '123',
        ]));
        $this->assertStringContainsString('La contraseña debe tener al menos 8 caracteres.', $corta->body());
        $this->assertSame(3, $this->contar('users'));
    }

    public function testStoreCreaUsuarioRolPorDefectoYAudiencia(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest([
            'name' => 'Nuevo usuario',
            'email' => 'nuevo@phpunit.test',
            'password' => 'Secreto123!',
            'role' => 'invalido',
        ]));

        $this->assertRedirect($response, '/usuarios');
        $this->assertFlash('Usuario creado.');
        $usuario = $this->fila('SELECT * FROM users WHERE email = ?', ['nuevo@phpunit.test']);
        $this->assertSame('assistant', $usuario['role']);
        $this->assertTrue(password_verify('Secreto123!', (string) $usuario['password']));

        $auditoria = $this->auditoria('user_create');
        $this->assertNull($auditoria['entity_id']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame('assistant', $detalles['role']);
        $this->assertSame('nuevo@phpunit.test', $detalles['email']);
    }

    public function testEditMuestra404YFormulario(): void
    {
        $this->loginAs('admin');
        $noExiste = $this->controller()->edit($this->request([], [], 'GET'), ['id' => 999999]);
        $this->assertSame(404, $noExiste->status());
        $this->assertSame('Usuario no encontrado.', $noExiste->body());

        $existe = $this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->dentistId]);
        $this->assertOk($existe);
        $this->assertStringContainsString('Editar usuario', $existe->body());
    }

    public function testUpdateMuestra404YValidaCorreoDuplicadoYContrasena(): void
    {
        $this->loginAs('admin');
        $this->assertSame(
            404,
            $this->controller()->update($this->formRequest(['name' => 'X']), ['id' => 999999])->status(),
        );

        $duplicado = $this->controller()->update(
            $this->formRequest(['name' => 'Dentista', 'email' => 'admin@phpunit.test', 'role' => 'dentist']),
            ['id' => $this->dentistId],
        );
        $this->assertStringContainsString('Ese correo ya está registrado.', $duplicado->body());

        $corta = $this->controller()->update(
            $this->formRequest([
                'name' => 'Dentista',
                'email' => 'dentista@phpunit.test',
                'role' => 'dentist',
                'password' => 'corta',
            ]),
            ['id' => $this->dentistId],
        );
        $this->assertStringContainsString('La contraseña debe tener al menos 8 caracteres.', $corta->body());
    }

    public function testUpdateRechazaCambiarRolPropio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->formRequest([
                'name' => 'Administrador',
                'email' => 'admin@phpunit.test',
                'role' => 'dentist',
            ]),
            ['id' => $this->adminId],
        );

        $this->assertOk($response);
        $this->assertStringContainsString('No puedes cambiar tu propio rol.', $response->body());
        $this->assertSame('admin', $this->fila('SELECT role FROM users WHERE id = ?', [$this->adminId])['role']);
    }

    public function testUpdateGuardaCambiosSinTocarContrasenaSiVaVacia(): void
    {
        $this->loginAs('admin');
        $hashAntes = (string) $this->fila('SELECT password FROM users WHERE id = ?', [$this->dentistId])['password'];

        $response = $this->controller()->update(
            $this->formRequest([
                'name' => 'Dentista actualizado',
                'email' => 'dentista@phpunit.test',
                'role' => 'dentist',
                'password' => '',
            ]),
            ['id' => $this->dentistId],
        );

        $this->assertRedirect($response, '/usuarios');
        $this->assertFlash('Cambios guardados.');
        $usuario = $this->fila('SELECT * FROM users WHERE id = ?', [$this->dentistId]);
        $this->assertSame('Dentista actualizado', $usuario['name']);
        $this->assertSame($hashAntes, $usuario['password']);
        $this->assertSame('user_update', $this->auditoria('user_update')['action']);
    }

    public function testToggleMuestra404ImpideDesactivarseYAudiencia(): void
    {
        $this->loginAs('admin');
        $this->assertSame(404, $this->controller()->toggle($this->formRequest(), ['id' => 999999])->status());

        $propio = $this->controller()->toggle($this->formRequest(), ['id' => $this->adminId]);
        $this->assertRedirect($propio, '/usuarios');
        $this->assertFlash('No puedes desactivar tu propio usuario.', 'error');
        $this->assertSame(0, $this->contar('audit_logs'));

        $desactivar = $this->controller()->toggle($this->formRequest(), ['id' => $this->dentistId]);
        $this->assertFlash('Usuario desactivado.');
        $this->assertSame(0, (int) $this->fila('SELECT is_active FROM users WHERE id = ?', [$this->dentistId])['is_active']);
        $this->assertFalse(json_decode((string) $this->auditoria('user_toggle')['details'], true)['activated']);

        $activar = $this->controller()->toggle($this->formRequest(), ['id' => $this->dentistId]);
        $this->assertFlash('Usuario activado.');
        $this->assertSame(1, (int) $this->fila('SELECT is_active FROM users WHERE id = ?', [$this->dentistId])['is_active']);
    }

    public function testAccionesDeGestionRechazanRolSinPermiso(): void
    {
        $this->loginAs('dentist');
        $controller = $this->controller();

        $this->assertForbidden($controller->create($this->request([], [], 'GET')));
        $this->assertForbidden($controller->store($this->formRequest(['name' => 'Nuevo', 'email' => 'nuevo@phpunit.test'])));
        $this->assertForbidden($controller->edit($this->request([], [], 'GET'), ['id' => $this->dentistId]));
        $this->assertForbidden($controller->update($this->formRequest(['name' => 'Otro']), ['id' => $this->dentistId]));
        $this->assertForbidden($controller->toggle($this->formRequest(), ['id' => $this->dentistId]));
        $this->assertSame(3, $this->contar('users'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->request(['_token' => 'falso', 'name' => 'Otro']),
            ['id' => $this->dentistId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Dentista', $this->fila('SELECT name FROM users WHERE id = ?', [$this->dentistId])['name']);
    }

    public function testToggleRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->toggle($this->request(['_token' => 'falso']), ['id' => $this->dentistId]);

        $this->assertSame(419, $response->status());
        $this->assertSame(1, (int) $this->fila('SELECT is_active FROM users WHERE id = ?', [$this->dentistId])['is_active']);
    }
}
