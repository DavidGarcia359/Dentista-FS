<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\ChairController;
use Dental\Services\DatabaseStorageService;

/** Sillones: guard, CSRF, validaciones, alta/edición/borrado y auditoría. */
final class ChairControllerTest extends ControllerTestCase
{
    private function controller(?bool $withSettings = true): ChairController
    {
        $controller = $this->makeController('Chair');

        if ($withSettings === false) {
            // Sin SettingRepository las rutas de color quedan en modo simple.
            $controller = new ChairController(
                $this->auth(),
                new \Dental\Repositories\ChairRepository(self::$pdo),
            );
        }

        return $controller;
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

    public function testIndexListaSillonesYSusColores(): void
    {
        $this->loginAs('admin');
        (new \Dental\Repositories\SettingRepository(self::$pdo))->set(
            'chair_colors',
            \Dental\Support\ColorPalette::encodeColorMap([$this->chairId => 'cyan']),
        );

        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Sillón 1', $response->body());
        $this->assertStringContainsString('Sillones', $response->body());
    }

    public function testIndexFuncionaSinRepositorioDeAjustes(): void
    {
        $this->loginAs('admin');
        $this->assertOk($this->controller(false)->index($this->request([], [], 'GET')));
    }

    public function testCrearMuestraFormulario(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->create($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Nuevo sillón', $response->body());
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->request(['_token' => 'falso', 'name' => 'Sillón 2']));

        $this->assertSame(419, $response->status());
        $this->assertSame('Token CSRF inválido o caducado.', $response->body());
        $this->assertSame(1, $this->contar('chairs'));
    }

    public function testStoreRechazaNombreVacio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(['name' => '   ', 'sort' => 5]));

        $this->assertOk($response);
        $this->assertStringContainsString('El nombre es obligatorio.', $response->body());
        $this->assertSame(1, $this->contar('chairs'));
    }

    public function testStoreRechazaOrdenDuplicado(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest(['name' => 'Sillón 2', 'sort' => 1]));

        $this->assertOk($response);
        $this->assertStringContainsString('Ya existe un sillón con ese orden', $response->body());
        $this->assertSame(1, $this->contar('chairs'));
    }

    public function testStoreRegistraSillonColorYAudiencia(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->store($this->formRequest([
            'name' => 'Sillón 2',
            'sort' => 5,
            'color' => 'cyan',
            'is_active' => '1',
        ]));

        $this->assertRedirect($response, '/sillones');
        $this->assertFlash('Sillón registrado.');
        $this->assertSame(2, $this->contar('chairs'));

        $sillon = $this->fila('SELECT * FROM chairs ORDER BY id DESC LIMIT 1');
        $this->assertSame('Sillón 2', $sillon['name']);
        $this->assertSame(5, (int) $sillon['sort']);
        $this->assertSame(1, (int) $sillon['is_active']);

        $colores = \Dental\Support\ColorPalette::parseColorMap(
            (new \Dental\Repositories\SettingRepository(self::$pdo))->get('chair_colors'),
        );
        $this->assertSame('cyan', $colores[(int) $sillon['id']] ?? null);

        $auditoria = $this->auditoria('chair_create');
        $this->assertSame('chair', $auditoria['entity_type']);
        $this->assertSame((int) $sillon['id'], (int) $auditoria['entity_id']);
        $this->assertSame('Sillón 2', json_decode((string) $auditoria['details'], true)['name']);
    }

    public function testStoreIgnoraColorNoCatalogado(): void
    {
        $this->loginAs('admin');
        $this->controller()->store($this->formRequest([
            'name' => 'Sillón 2',
            'sort' => 5,
            'color' => 'inexistente',
        ]));

        $this->assertSame('', (string) (new \Dental\Repositories\SettingRepository(self::$pdo))->get('chair_colors'));
    }

    public function testEditMuestra404CuandoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->edit($this->request([], [], 'GET'), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Sillón no encontrado.', $response->body());
    }

    public function testEditMuestraFormularioConColorActual(): void
    {
        $this->loginAs('admin');
        (new \Dental\Repositories\SettingRepository(self::$pdo))->set(
            'chair_colors',
            \Dental\Support\ColorPalette::encodeColorMap([$this->chairId => 'amber']),
        );

        $response = $this->controller()->edit($this->request([], [], 'GET'), ['id' => $this->chairId]);

        $this->assertOk($response);
        $this->assertStringContainsString('Editar sillón', $response->body());
    }

    public function testUpdateMuestra404CuandoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update($this->formRequest(['name' => 'X']), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Sillón no encontrado.', $response->body());
    }

    public function testUpdateRechazaDatosInvalidosSinCambiarLaFila(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->formRequest(['name' => '', 'sort' => 1]),
            ['id' => $this->chairId],
        );

        $this->assertOk($response);
        $this->assertStringContainsString('El nombre es obligatorio.', $response->body());
        $this->assertSame('Sillón 1', $this->fila('SELECT name FROM chairs WHERE id = ?', [$this->chairId])['name']);
    }

    public function testUpdateGuardaCambiosYAudiencia(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->formRequest(['name' => 'Sillón renombrado', 'sort' => 3, 'color' => 'emerald', 'is_active' => '0']),
            ['id' => $this->chairId],
        );

        $this->assertRedirect($response, '/sillones');
        $this->assertFlash('Cambios guardados.');

        $sillon = $this->fila('SELECT * FROM chairs WHERE id = ?', [$this->chairId]);
        $this->assertSame('Sillón renombrado', $sillon['name']);
        $this->assertSame(3, (int) $sillon['sort']);
        $this->assertSame(0, (int) $sillon['is_active']);
        $this->assertSame('chair_update', $this->auditoria('chair_update')['action']);
    }

    public function testDestroyRequiereCsrfYAudiencia(): void
    {
        $this->loginAs('admin');
        $sinToken = $this->controller()->destroy($this->request(['_token' => 'falso']), ['id' => $this->chairId]);
        $this->assertSame(419, $sinToken->status());
        $this->assertSame(1, $this->contar('chairs'));

        $response = $this->controller()->destroy($this->formRequest(), ['id' => $this->chairId]);

        $this->assertRedirect($response, '/sillones');
        $this->assertFlash('Sillón eliminado.');
        $this->assertSame(0, $this->contar('chairs'));
        $auditoria = $this->auditoria('chair_delete');
        $this->assertSame('Sillón 1', json_decode((string) $auditoria['details'], true)['name']);
    }

    public function testAccionesDeGestionRechazanRolSinPermiso(): void
    {
        $this->loginAs('dentist');
        $controller = $this->controller();

        $this->assertForbidden($controller->create($this->request([], [], 'GET')));
        $this->assertForbidden($controller->store($this->formRequest(['name' => 'Sillón 2'])));
        $this->assertForbidden($controller->edit($this->request([], [], 'GET'), ['id' => $this->chairId]));
        $this->assertForbidden($controller->update($this->formRequest(['name' => 'Otro']), ['id' => $this->chairId]));
        $this->assertForbidden($controller->destroy($this->formRequest(), ['id' => $this->chairId]));
        $this->assertSame(1, $this->contar('chairs'));
        $this->assertSame(0, $this->contar('audit_logs'));
    }

    public function testUpdateRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->update(
            $this->request(['_token' => 'falso', 'name' => 'Otro']),
            ['id' => $this->chairId],
        );

        $this->assertSame(419, $response->status());
        $this->assertSame('Sillón 1', $this->fila('SELECT name FROM chairs WHERE id = ?', [$this->chairId])['name']);
    }

    public function testDestroyDeSillonInexistenteRegistraNombreVacio(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroy($this->formRequest(), ['id' => 999999]);

        $this->assertRedirect($response, '/sillones');
        $this->assertSame('', json_decode((string) $this->auditoria('chair_delete')['details'], true)['name']);
    }
}
