<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\SeriesController;

/** Series mensuales: formulario, validaciones, empalmes y creación de visitas. */
final class SeriesControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_series';

    private function controller(): SeriesController
    {
        return $this->makeController('Series');
    }

    /** @return array<string, mixed> */
    private function datosValidos(): array
    {
        return [
            'patient_id' => $this->patientId,
            'provider_id' => $this->providerId,
            'chair_id' => $this->chairId,
            'procedure_id' => $this->procedureId,
            'duration' => '60',
            'fecha' => date('Y-m-d', strtotime('next Tuesday')),
            'hora' => '10:00',
            'visits' => '1',
            'notes' => 'Serie de ortodoncia',
        ];
    }

    public function testCreateRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->create($this->request([], [], 'GET')));
    }

    public function testCreateRechazaRolSinPermiso(): void
    {
        $this->loginAs('viewer');
        $this->assertForbidden($this->controller()->create($this->request([], [], 'GET')));
    }

    public function testCreateMuestraFormularioConFechaFutura(): void
    {
        $this->loginAs('admin');
        $fecha = date('Y-m-d', strtotime('next Tuesday'));

        $response = $this->controller()->create($this->request([], ['fecha' => $fecha], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Nueva serie de citas', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('Dra. Sofía Ramírez', $response->body());
        $this->assertStringContainsString($fecha, $response->body());
    }

    public function testCreateCorrigeFechaInvalidaOPasada(): void
    {
        $this->loginAs('admin');

        $invalida = $this->controller()->create($this->request([], ['fecha' => 'no-es-fecha'], 'GET'));
        $this->assertStringContainsString(date('Y-m-d'), $invalida->body());

        $pasada = $this->controller()->create($this->request([], ['fecha' => '2020-01-01'], 'GET'));
        $this->assertStringContainsString(date('Y-m-d'), $pasada->body());
    }

    public function testStoreRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->store($this->formRequest($this->datosValidos())));
    }

    public function testStoreRechazaRolSinPermiso(): void
    {
        $this->loginAs('viewer');
        $this->assertForbidden($this->controller()->store($this->formRequest($this->datosValidos())));
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $body = $this->datosValidos();
        $body['_token'] = 'falso';

        $response = $this->controller()->store($this->request($body));

        $this->assertSame(419, $response->status());
        $this->assertSame(0, $this->contar('appointment_series'));
        $this->assertSame(0, $this->contar('appointments'));
    }

    public function testStoreValidaTodosLosCamposObligatorios(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest([
            'fecha' => 'fecha-mala',
            'hora' => '99:99',
            'visits' => '37',
        ]));

        $this->assertOk($response);
        foreach ([
            'Selecciona un paciente.',
            'Selecciona un dentista.',
            'Selecciona un sillón.',
            'Selecciona el procedimiento de la serie.',
            'Indica una fecha de inicio válida.',
            'Indica una hora válida (HH:MM).',
            'El número de visitas debe estar entre 1 y 36.',
        ] as $mensaje) {
            $this->assertStringContainsString($mensaje, $response->body());
        }
        $this->assertSame(0, $this->contar('appointment_series'));
    }

    public function testStoreRechazaPacienteInexistente(): void
    {
        $this->loginAs('admin');
        $body = $this->datosValidos();
        $body['patient_id'] = 999999;

        $response = $this->controller()->store($this->formRequest($body));

        $this->assertStringContainsString('Selecciona un paciente.', $response->body());
    }

    public function testStoreRechazaFechaPasadaYHoraPasada(): void
    {
        $this->loginAs('admin');

        $pasada = $this->datosValidos();
        $pasada['fecha'] = '2020-01-01';
        $response = $this->controller()->store($this->formRequest($pasada));
        $this->assertStringContainsString('No puedes agendar series en fechas pasadas.', $response->body());

        $hora = $this->datosValidos();
        $hora['fecha'] = date('Y-m-d');
        $hora['hora'] = '00:00';
        $response = $this->controller()->store($this->formRequest($hora));
        $this->assertStringContainsString('No puedes iniciar una serie en un horario que ya pasó.', $response->body());
    }

    public function testStoreRechazaDuracionFueraDeRango(): void
    {
        $this->loginAs('admin');
        $body = $this->datosValidos();
        $body['duration'] = '601';

        $response = $this->controller()->store($this->formRequest($body));

        $this->assertStringContainsString('Indica la duración de cada visita (15-600 minutos).', $response->body());
        $this->assertSame(0, $this->contar('appointment_series'));
    }

    public function testStoreUsaDuracionDelProcedimientoCuandoNoViene(): void
    {
        $this->loginAs('admin');
        $body = $this->datosValidos();
        $body['duration'] = '0';

        $response = $this->controller()->store($this->formRequest($body));

        $this->assertRedirect($response, '/dashboard?fecha=' . $body['fecha']);
        $this->assertFlash('Serie creada: 1 visita mensual.');
        $this->assertSame(60, (int) $this->fila('SELECT duration_minutes FROM appointments ORDER BY id DESC LIMIT 1')['duration_minutes']);
    }

    public function testStoreRechazaVisitaQueSeEmpalma(): void
    {
        $this->loginAs('admin');
        $datos = $this->datosValidos();
        $this->crearCita(
            $datos['fecha'] . ' ' . $datos['hora'] . ':00',
            null,
            (int) $datos['provider_id'],
            (int) $datos['chair_id'],
        );

        $response = $this->controller()->store($this->formRequest($datos));

        $this->assertOk($response);
        $this->assertStringContainsString('Visita 1', $response->body());
        $this->assertStringContainsString('ya tiene otra cita que se empalma', $response->body());
        $this->assertSame(0, $this->contar('appointment_series'));
        $this->assertSame(1, $this->contar('appointments'));
    }

    public function testStoreCreaSerieVisitasYRecordatorios(): void
    {
        $this->loginAs('admin');
        $datos = $this->datosValidos();
        $datos['visits'] = '2';

        $response = $this->controller()->store($this->formRequest($datos));

        $this->assertRedirect($response, '/dashboard?fecha=' . $datos['fecha']);
        $this->assertFlash('Serie creada: 2 visitas mensuales.');
        $this->assertSame(1, $this->contar('appointment_series'));
        $this->assertSame(2, $this->contar('appointments'));
        $this->assertSame(2, $this->contar('reminders'));

        $serie = $this->fila('SELECT * FROM appointment_series ORDER BY id DESC LIMIT 1');
        $this->assertSame(2, (int) $serie['visits_planned']);
        $this->assertSame('Serie de ortodoncia', $serie['notes']);

        $citas = $this->filas('SELECT starts_at, series_id FROM appointments ORDER BY id');
        $this->assertSame($datos['fecha'] . ' ' . $datos['hora'] . ':00', $citas[0]['starts_at']);
        $this->assertSame(
            date('Y-m-d', strtotime($datos['fecha'] . ' +1 month')) . ' ' . $datos['hora'] . ':00',
            $citas[1]['starts_at'],
        );
        foreach ($citas as $cita) {
            $this->assertSame((int) $serie['id'], (int) $cita['series_id']);
        }
        $this->assertSame(0, $this->contar('audit_logs'));
    }
}
