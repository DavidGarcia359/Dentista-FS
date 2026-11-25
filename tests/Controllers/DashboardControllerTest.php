<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\DashboardController;
use Dental\Repositories\AppointmentRepository;

/** Inicio: guard, fecha de agenda, citas de hoy y colores del consultorio. */
final class DashboardControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_dashboard';

    private function controller(bool $withSettings = true): DashboardController
    {
        if ($withSettings === false) {
            return new DashboardController($this->auth(), new AppointmentRepository(self::$pdo), null);
        }

        return $this->makeController('Dashboard');
    }

    public function testIndexRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexRechazaRolSinPermiso(): void
    {
        $this->loginAs('viewer');
        $this->assertForbidden($this->controller()->index($this->request([], [], 'GET')));
    }

    public function testIndexMuestraCitasDeHoy(): void
    {
        $this->loginAs('admin');
        $this->crearCita(date('Y-m-d') . ' 09:00:00');

        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Inicio', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
    }

    public function testIndexAceptaFechaValidaDelSelector(): void
    {
        $this->loginAs('dentist');
        $fecha = date('Y-m-d', strtotime('next Tuesday'));

        $response = $this->controller()->index($this->request([], ['fecha' => $fecha], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString($fecha, $response->body());
    }

    public function testIndexConFechaInvalidaVuelveAHoy(): void
    {
        $this->loginAs('assistant');

        $response = $this->controller()->index($this->request([], ['fecha' => 'no-es-fecha'], 'GET'));

        $this->assertOk($response);
        $this->assertStringNotContainsString('no-es-fecha', $response->body());
        $this->assertStringNotContainsString('&fecha=no-es-fecha', $response->body());
    }

    public function testIndexFuncionaSinRepositorioDeAjustes(): void
    {
        $this->loginAs('admin');

        $this->assertOk($this->controller(false)->index($this->request([], [], 'GET')));
    }
}
