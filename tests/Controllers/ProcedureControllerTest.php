<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\ProcedureController;

/** Procedimientos: catálogo, precios (mínimo/máximo), anticipo y activación. */
final class ProcedureControllerTest extends ControllerTestCase
{
    private function controller(): ProcedureController
    {
        return $this->makeController('Procedure');
    }

    private function categoria(): string
    {
        return (string) self::$pdo->query('SELECT name FROM procedure_categories ORDER BY id LIMIT 1')->fetchColumn();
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

    public function testIndexListaProcedimientos(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Consulta general', $response->body());
        $this->assertStringContainsString('Procedimientos', $response->body());
    }

    public function testCrearMuestraFormularioConCategorias(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->create($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Nuevo procedimiento', $response->body());
        $this->assertStringContainsString($this->categoria(), $response->body());
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->request([
            '_token' => 'falso',
            'name' => 'Nuevo',
            'category' => $this->categoria(),
        ]));

        $this->assertSame(419, $response->status());
        $this->assertSame(1, $this->contar('procedures'));
    }

    public function testStoreRechazaNombreYCategoriaVacios(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(['name' => '', 'category' => '']));

        $this->assertOk($response);
        $this->assertStringContainsString('El nombre es obligatorio.', $response->body());
        $this->assertStringContainsString('La categoría es obligatoria.', $response->body());
        $this->assertSame(1, $this->contar('procedures'));
    }

    public function testStoreRechazaCategoriaFueraDelCatalogo(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest([
            'name' => 'Nuevo',
            'category' => 'Inventada',
        ]));

        $this->assertOk($response);
        $this->assertStringContainsString('Selecciona una categoría del catálogo', $response->body());
    }

    public function testStoreRechazaPreciosInvalidos(): void
    {
        $this->loginAs('admin');
        $base = ['name' => 'Nuevo', 'category' => $this->categoria()];

        $response = $this->controller()->store($this->formRequest($base + ['base_price' => '0']));
        $this->assertStringContainsString('El precio mínimo debe ser mayor a 0', $response->body());

        $response = $this->controller()->store($this->formRequest($base + ['base_price_max' => '900']));
        $this->assertStringContainsString('El precio máximo requiere un precio mínimo.', $response->body());

        $response = $this->controller()->store($this->formRequest($base + [
            'base_price' => '500',
            'base_price_max' => '100',
        ]));
        $this->assertStringContainsString('El precio máximo debe ser mayor o igual al mínimo.', $response->body());

        // Con mínimo positivo, el mensaje final es el de "mayor o igual al mínimo".
        $response = $this->controller()->store($this->formRequest($base + [
            'base_price' => '500',
            'base_price_max' => '0',
        ]));
        $this->assertOk($response);
        $this->assertSame(1, $this->contar('procedures'));
    }

    public function testStoreRechazaAnticipoInvalido(): void
    {
        $this->loginAs('admin');
        $base = ['name' => 'Nuevo', 'category' => $this->categoria(), 'requires_deposit' => '1'];

        $response = $this->controller()->store($this->formRequest($base));
        $this->assertStringContainsString('Si requiere anticipo, indica la cantidad del anticipo.', $response->body());

        $response = $this->controller()->store($this->formRequest($base + ['deposit_amount' => '0']));
        $this->assertStringContainsString('La cantidad del anticipo debe ser mayor a 0.', $response->body());
    }

    public function testStoreRegistraProcedimientoConRangoDePrecio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest([
            'name' => 'Corona',
            'category' => $this->categoria(),
            'default_duration_minutes' => '30',
            'base_price' => '1000',
            'base_price_max' => '1500',
            'requires_deposit' => '1',
            'deposit_amount' => '500',
        ]));

        $this->assertRedirect($response, '/procedimientos');
        $this->assertFlash('Procedimiento registrado.');
        $procedimiento = $this->fila('SELECT * FROM procedures ORDER BY id DESC LIMIT 1');
        $this->assertSame('1000.00', (string) $procedimiento['base_price']);
        $this->assertSame('1500.00', (string) $procedimiento['base_price_max']);
        $this->assertSame('500.00', (string) $procedimiento['deposit_amount']);
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testStoreMaximoIgualAlMinimoSeGuardaComoPrecioFijo(): void
    {
        $this->loginAs('admin');
        $this->controller()->store($this->formRequest([
            'name' => 'Precio fijo',
            'category' => $this->categoria(),
            'base_price' => '800',
            'base_price_max' => '800',
        ]));

        $procedimiento = $this->fila('SELECT * FROM procedures ORDER BY id DESC LIMIT 1');
        $this->assertNull($procedimiento['base_price_max']);
    }

    public function testEditMuestra404YFormulario(): void
    {
        $this->loginAs('admin');
        $noExiste = $this->controller()->edit($this->request([], [], 'GET'), ['id' => 999999]);
        $this->assertSame(404, $noExiste->status());
        $this->assertSame('Procedimiento no encontrado.', $noExiste->body());

        $existe = $this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->procedureId]);
        $this->assertOk($existe);
        $this->assertStringContainsString('Editar procedimiento', $existe->body());
    }

    public function testUpdateMuestra404RechazaDatosYGuardaCambios(): void
    {
        $this->loginAs('admin');
        $this->assertSame(
            404,
            $this->controller()->update($this->formRequest(['name' => 'X']), ['id' => 999999])->status(),
        );

        $invalido = $this->controller()->update(
            $this->formRequest(['name' => '', 'category' => $this->categoria()]),
            ['id' => $this->procedureId],
        );
        $this->assertOk($invalido);
        $this->assertStringContainsString('El nombre es obligatorio.', $invalido->body());

        $guardado = $this->controller()->update(
            $this->formRequest([
                'name' => 'Consulta renombrada',
                'category' => $this->categoria(),
                'base_price' => '700',
            ]),
            ['id' => $this->procedureId],
        );
        $this->assertRedirect($guardado, '/procedimientos');
        $this->assertFlash('Cambios guardados.');
        $this->assertSame(
            'Consulta renombrada',
            $this->fila('SELECT name FROM procedures WHERE id = ?', [$this->procedureId])['name'],
        );
    }

    public function testToggleMuestra404YActivaDesactiva(): void
    {
        $this->loginAs('admin');
        $this->assertSame(404, $this->controller()->toggle($this->formRequest(), ['id' => 999999])->status());

        $desactivar = $this->controller()->toggle($this->formRequest(), ['id' => $this->procedureId]);
        $this->assertRedirect($desactivar, '/procedimientos');
        $this->assertFlash('Procedimiento desactivado.');
        $this->assertSame(0, (int) $this->fila('SELECT is_active FROM procedures WHERE id = ?', [$this->procedureId])['is_active']);

        $activar = $this->controller()->toggle($this->formRequest(), ['id' => $this->procedureId]);
        $this->assertFlash('Procedimiento activado.');
        $this->assertSame(1, (int) $this->fila('SELECT is_active FROM procedures WHERE id = ?', [$this->procedureId])['is_active']);
    }

    public function testAccionesDeGestionRechazanRolSinPermiso(): void
    {
        $this->loginAs('dentist');
        $controller = $this->controller();

        $this->assertForbidden($controller->create($this->request([], [], 'GET')));
        $this->assertForbidden($controller->store($this->formRequest(['name' => 'Otro procedimiento'])));
        $this->assertForbidden($controller->edit($this->request([], [], 'GET'), ['id' => $this->procedureId]));
        $this->assertForbidden($controller->update($this->formRequest(['name' => 'Otro']), ['id' => $this->procedureId]));
        $this->assertForbidden($controller->toggle($this->formRequest(), ['id' => $this->procedureId]));
        $this->assertSame(1, $this->contar('procedures'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->request(['_token' => 'falso', 'name' => 'Otro']),
            ['id' => $this->procedureId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Consulta general', $this->fila('SELECT name FROM procedures WHERE id = ?', [$this->procedureId])['name']);
    }

    public function testToggleRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->toggle($this->request(['_token' => 'falso']), ['id' => $this->procedureId]);

        $this->assertSame(419, $response->status());
        $this->assertSame(1, (int) $this->fila('SELECT is_active FROM procedures WHERE id = ?', [$this->procedureId])['is_active']);
    }
}
