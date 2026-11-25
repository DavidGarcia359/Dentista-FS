<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\ProviderController;
use Dental\Repositories\SettingRepository;

/** Dentistas: CRUD, validaciones de teléfono/correo, colores y activación. */
final class ProviderControllerTest extends ControllerTestCase
{
    private function controller(): ProviderController
    {
        return $this->makeController('Provider');
    }

    public function testIndexRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexRechazaRolSinPermiso(): void
    {
        $this->loginAs('assistant');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexListaDentistas(): void
    {
        $this->loginAs('admin');
        (new SettingRepository(self::$pdo))->set(
            'provider_colors',
            \Dental\Support\ColorPalette::encodeColorMap([$this->providerId => 'teal']),
        );

        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Dra. Sofía Ramírez', $response->body());
        $this->assertStringContainsString('Dentistas', $response->body());
    }

    public function testCrearMuestraFormulario(): void
    {
        $this->loginAs('admin');
        $this->assertStringContainsString(
            'Nuevo dentista',
            $this->controller()->create($this->request([], [], 'GET'))->body(),
        );
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->request(['_token' => 'falso', 'name' => 'Dr. Nuevo']));

        $this->assertSame(419, $response->status());
        $this->assertSame(1, $this->contar('providers'));
    }

    public function testStoreRechazaNombreVacio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(['name' => '', 'phone' => '6441234567']));

        $this->assertOk($response);
        $this->assertStringContainsString('El nombre es obligatorio.', $response->body());
        $this->assertSame(1, $this->contar('providers'));
    }

    public function testStoreRechazaTelefonoInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(['name' => 'Dr. Nuevo', 'phone' => '123']));

        $this->assertOk($response);
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $response->body());
    }

    public function testStoreRechazaCorreoInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest([
            'name' => 'Dr. Nuevo',
            'phone' => '6441234567',
            'email' => 'no-es-correo',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString('El correo no tiene un formato válido.', $response->body());
    }

    public function testStoreRegistraDentistaTipoInvitadoColorYAudiencia(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest([
            'name' => 'Dr. Invitado',
            'type' => 'guest',
            'specialty' => 'Cirugía',
            'phone' => '6449876543',
            'email' => 'invitado@ejemplo.test',
            'color' => 'violet',
        ]));

        $this->assertRedirect($response, '/dentistas');
        $this->assertFlash('Dentista registrado.');
        $dentista = $this->fila('SELECT * FROM providers ORDER BY id DESC LIMIT 1');
        $this->assertSame('guest', $dentista['type']);
        $this->assertSame('Cirugía', $dentista['specialty']);
        $this->assertSame('violet', \Dental\Support\ColorPalette::parseColorMap(
            (new SettingRepository(self::$pdo))->get('provider_colors'),
        )[(int) $dentista['id']] ?? null);

        $auditoria = $this->auditoria('provider_create');
        $this->assertSame('provider', $auditoria['entity_type']);
        $this->assertSame('Dr. Invitado', json_decode((string) $auditoria['details'], true)['name']);
    }

    public function testStoreTipoDesconocidoCaeAInterno(): void
    {
        $this->loginAs('admin');
        $this->controller()->store($this->formRequest(['name' => 'Dr. Tipo Raro', 'type' => 'otro']));

        $dentista = $this->fila('SELECT * FROM providers ORDER BY id DESC LIMIT 1');
        $this->assertSame('internal', $dentista['type']);
    }

    public function testEditMuestra404YFormulario(): void
    {
        $this->loginAs('admin');
        $noExiste = $this->controller()->edit($this->request([], [], 'GET'), ['id' => 999999]);
        $this->assertSame(404, $this->controller()->edit($this->request([], [], 'GET'), ['id' => 999999])->status());
        $this->assertSame('Dentista no encontrado.', $noExiste->body());

        $existe = $this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->providerId]);
        $this->assertOk($existe);
        $this->assertStringContainsString('Editar dentista', $existe->body());
    }

    public function testUpdateMuestra404RechazaDatosYGuardaCambios(): void
    {
        $this->loginAs('admin');
        $noExiste = $this->controller()->update($this->formRequest(['name' => 'X']), ['id' => 999999]);
        $this->assertSame(404, $noExiste->status());

        $invalido = $this->controller()->update(
            $this->formRequest(['name' => '', 'phone' => 'abc']),
            ['id' => $this->providerId],
        );
        $this->assertOk($invalido);
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $invalido->body());

        $guardado = $this->controller()->update(
            $this->formRequest([
                'name' => 'Dra. Renombrada',
                'phone' => '',
                'email' => '',
                'specialty' => 'Ortodoncia',
                'color' => 'blue',
            ]),
            ['id' => $this->providerId],
        );
        $this->assertRedirect($guardado, '/dentistas');
        $this->assertFlash('Cambios guardados.');
        $dentista = $this->fila('SELECT * FROM providers WHERE id = ?', [$this->providerId]);
        $this->assertSame('Dra. Renombrada', $dentista['name']);
        $this->assertNull($dentista['phone']);
        $this->assertSame('provider_update', $this->auditoria('provider_update')['action']);
    }

    public function testToggleMuestra404YActivaDesactiva(): void
    {
        $this->loginAs('admin');
        $noExiste = $this->controller()->toggle($this->formRequest(), ['id' => 999999]);
        $this->assertSame(404, $noExiste->status());

        $desactivar = $this->controller()->toggle($this->formRequest(), ['id' => $this->providerId]);
        $this->assertRedirect($desactivar, '/dentistas');
        $this->assertFlash('Dentista desactivado.');
        $this->assertSame(0, (int) $this->fila('SELECT is_active FROM providers WHERE id = ?', [$this->providerId])['is_active']);
        $detalles = json_decode((string) $this->auditoria('provider_toggle')['details'], true);
        $this->assertFalse($detalles['activated']);

        $activar = $this->controller()->toggle($this->formRequest(), ['id' => $this->providerId]);
        $this->assertFlash('Dentista activado.');
        $this->assertSame(1, (int) $this->fila('SELECT is_active FROM providers WHERE id = ?', [$this->providerId])['is_active']);
    }

    public function testAccionesDeGestionRechazanRolSinPermiso(): void
    {
        $this->loginAs('dentist');
        $controller = $this->controller();

        $this->assertForbidden($controller->create($this->request([], [], 'GET')));
        $this->assertForbidden($controller->store($this->formRequest(['name' => 'Dr. Nuevo'])));
        $this->assertForbidden($controller->edit($this->request([], [], 'GET'), ['id' => $this->providerId]));
        $this->assertForbidden($controller->update($this->formRequest(['name' => 'Otro']), ['id' => $this->providerId]));
        $this->assertForbidden($controller->toggle($this->formRequest(), ['id' => $this->providerId]));
        $this->assertSame(1, $this->contar('providers'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->request(['_token' => 'falso', 'name' => 'Otro']),
            ['id' => $this->providerId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Dra. Sofía Ramírez', $this->fila('SELECT name FROM providers WHERE id = ?', [$this->providerId])['name']);
    }

    public function testToggleRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->toggle($this->request(['_token' => 'falso']), ['id' => $this->providerId]);

        $this->assertSame(419, $response->status());
        $this->assertSame(1, (int) $this->fila('SELECT is_active FROM providers WHERE id = ?', [$this->providerId])['is_active']);
    }
}
