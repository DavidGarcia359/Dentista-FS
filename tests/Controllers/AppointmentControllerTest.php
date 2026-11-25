<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\AppointmentController;
use Dental\Core\Response;
use Dental\Repositories\ClinicalNoteRepository;
use Dental\Repositories\PaymentRepository;
use Dental\Services\AttachmentService;

/**
 * Agenda: vistas HTMX, timeline JSON, alta de citas, bloqueos, notas,
 * cambios de estatus y reprogramaciones contra repositorios y servicios reales.
 */
final class AppointmentControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_appointment';

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_HX_REQUEST'], $_SERVER['HTTP_HX_BOOSTED']);
        $_FILES = [];

        parent::tearDown();
    }

    private function controller(): AppointmentController
    {
        return $this->makeController('Appointment');
    }

    private function fechaCita(): string
    {
        return substr($this->proximoMartes(), 0, 10);
    }

    private function domingo(): string
    {
        return date('Y-m-d', strtotime('next Sunday'));
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function datosCita(array $overrides = []): array
    {
        return array_replace([
            'patient_id' => $this->patientId,
            'provider_id' => $this->providerId,
            'chair_id' => $this->chairId,
            'fecha' => $this->fechaCita(),
            'hora' => '10:00',
            'duration' => 60,
            'notes' => 'Consulta de control',
            'procedures' => [$this->procedureId],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function jsonDe(Response $response): array
    {
        $this->assertSame('application/json; charset=utf-8', $response->headers()['Content-Type'] ?? null);
        $data = json_decode($response->body(), true);
        $this->assertIsArray($data);

        return $data;
    }

    private function insertarBloque(
        string $inicio,
        string $fin,
        ?int $providerId = null,
        string $tipo = 'dead_time',
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$providerId, $inicio, $fin, 'Bloque de prueba', $tipo]);

        return (int) self::$pdo->lastInsertId();
    }

    private function insertarNota(int $appointmentId, string $cuerpo): void
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO clinical_notes (appointment_id, user_id, body, created_at, updated_at)
             VALUES (?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$appointmentId, $this->adminId, $cuerpo]);
    }

    private function crearPresupuesto(string $estatus = 'draft', float $total = 500.00): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO treatment_plans (patient_id, provider_id, status, description, total, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([$this->patientId, $this->providerId, $estatus, 'Plan de prueba', $total]);

        return (int) self::$pdo->lastInsertId();
    }

    private function activarHtmx(): void
    {
        $_SERVER['HTTP_HX_REQUEST'] = 'true';
    }

    // ---------------------------------------------------------------------
    // day()
    // ---------------------------------------------------------------------

    public function testDayRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->day($this->request([], [], 'GET')));
    }

    public function testDayRechazaRolSinPermisoDeAgenda(): void
    {
        $this->loginAs('sinpermisos');
        $this->assertForbidden($this->controller()->day($this->request([], [], 'GET')));
    }

    public function testDaySinHtmxRedirigeAlInicio(): void
    {
        $this->loginAs('admin');

        $this->assertRedirect($this->controller()->day($this->request([], [], 'GET')), '/dashboard');
        $this->assertRedirect(
            $this->controller()->day($this->request([], ['fecha' => $this->fechaCita()], 'GET')),
            '/dashboard?fecha=' . $this->fechaCita(),
        );
    }

    public function testDayConHtmxBoostedRedirigeEnLugarDeFragmento(): void
    {
        $this->loginAs('admin');
        $_SERVER['HTTP_HX_REQUEST'] = 'true';
        $_SERVER['HTTP_HX_BOOSTED'] = 'true';

        $this->assertRedirect($this->controller()->day($this->request([], [], 'GET')), '/dashboard');
    }

    public function testDayConHtmxMuestraFragmentoConCitasYBloqueos(): void
    {
        $this->loginAs('admin');
        $this->activarHtmx();
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');
        $this->insertarBloque($fecha . ' 12:00:00', $fecha . ' 12:30:00', null, 'hard_block');
        $this->insertarBloque($fecha . ' 14:00:00', $fecha . ' 14:30:00', $this->providerId);

        $response = $this->controller()->day($this->request([], ['fecha' => $fecha], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('id="agenda-day"', $response->body());
        $this->assertStringContainsString('Agenda del día', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('Dra. Sofía Ramírez', $response->body());
        $this->assertStringContainsString('value="' . $fecha . '"', $response->body());
        $this->assertStringContainsString((string) $id, $response->body());
    }

    public function testDayConHtmxYFechaInexistenteMuestraHoy(): void
    {
        $this->loginAs('admin');
        $this->activarHtmx();

        $response = $this->controller()->day($this->request([], ['fecha' => 'fecha-que-no-existe'], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('id="agenda-day"', $response->body());
        $this->assertStringContainsString('value="' . date('Y-m-d') . '"', $response->body());
        $this->assertStringContainsString('(hoy)', $response->body());
    }

    public function testDayConHtmxEnDiaCerradoMuestraAviso(): void
    {
        $this->loginAs('admin');
        $this->activarHtmx();

        $response = $this->controller()->day($this->request([], ['fecha' => $this->domingo()], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('El consultorio está cerrado en esta fecha', $response->body());
    }

    // ---------------------------------------------------------------------
    // week()
    // ---------------------------------------------------------------------

    public function testWeekRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->week($this->request([], [], 'GET')));
    }

    public function testWeekRechazaRolSinPermisoDeAgenda(): void
    {
        $this->loginAs('sinpermisos');
        $this->assertForbidden($this->controller()->week($this->request([], [], 'GET')));
    }

    public function testWeekSinHtmxRenderizaPaginaCompleta(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->week($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Agenda de la semana', $response->body());
        $this->assertStringContainsString('id="agenda-week"', $response->body());
    }

    public function testWeekConHtmxMuestraFragmentoConLaCitaDeLaSemana(): void
    {
        $this->loginAs('admin');
        $this->activarHtmx();
        $this->crearCita($this->proximoMartes('11:00:00'));

        $response = $this->controller()->week($this->request([], ['fecha' => $this->fechaCita()], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('id="agenda-week"', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('Programada', $response->body());
    }

    public function testWeekConFechaInvalidaMuestraLaSemanaActual(): void
    {
        $this->loginAs('admin');
        $lunes = date('Y-m-d', strtotime(date('Y-m-d')) - (((int) date('w') + 6) % 7) * 86400);

        $response = $this->controller()->week($this->request([], ['fecha' => 'no-es-una-fecha'], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Semana del ' . date('d/m/Y', strtotime($lunes)), $response->body());
    }

    // ---------------------------------------------------------------------
    // timeline()
    // ---------------------------------------------------------------------

    public function testTimelineRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->timeline($this->request([], [], 'GET')));
    }

    public function testTimelineDevuelveBloquesLibresYLaCitaOcupada(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->crearCita($fecha . ' 10:00:00');

        $data = $this->jsonDe($this->controller()->timeline($this->request([], ['fecha' => $fecha], 'GET')));

        $this->assertFalse($data['closed']);
        $this->assertSame('09:00', $data['open']['v']);
        $this->assertSame('19:00', $data['open']['c']);
        $this->assertCount(20, $data['slots']);
        $this->assertSame('free', $data['slots'][0]['state']);
        $this->assertSame('Libre', $data['slots'][0]['label']);
        $this->assertSame('appointment', $data['slots'][2]['state']);
        $this->assertSame('Cita', $data['slots'][2]['label']);
        $this->assertSame('appointment', $data['slots'][3]['state']);
        $this->assertSame('free', $data['slots'][4]['state']);
    }

    public function testTimelineExcluyeLaCitaIndicada(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');

        $data = $this->jsonDe($this->controller()->timeline($this->request([], [
            'fecha' => $fecha,
            'excluir' => $id,
        ], 'GET')));

        $this->assertSame('free', $data['slots'][2]['state']);
        $this->assertSame('free', $data['slots'][3]['state']);
    }

    public function testTimelineMuestraBloqueosDurosYHorasMuertas(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->insertarBloque($fecha . ' 12:00:00', $fecha . ' 12:30:00', null, 'hard_block');
        $this->insertarBloque($fecha . ' 14:00:00', $fecha . ' 14:30:00', $this->providerId, 'dead_time');

        $data = $this->jsonDe($this->controller()->timeline($this->request([], [
            'fecha' => $fecha,
            'dentista' => $this->providerId,
        ], 'GET')));

        $this->assertSame('hard_block', $data['slots'][6]['state']);
        $this->assertSame('Bloqueado', $data['slots'][6]['label']);
        $this->assertSame('dead_time', $data['slots'][10]['state']);
        $this->assertSame('Ocupado', $data['slots'][10]['label']);
    }

    public function testTimelineIgnoraCitasNoShow(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->crearCita($fecha . ' 10:00:00', null, null, null, 'no_show');

        $data = $this->jsonDe($this->controller()->timeline($this->request([], ['fecha' => $fecha], 'GET')));

        $this->assertSame('free', $data['slots'][2]['state']);
    }

    public function testTimelineConSillonAjenoNoMarcaLaCitaDeOtroDentista(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $otroDentista = $this->crearDentista('Dr. Invitado');
        $otroSillon = $this->crearSillon('Sillón 2', 2);
        $this->crearCita($fecha . ' 10:00:00', null, $otroDentista, $otroSillon);

        $data = $this->jsonDe($this->controller()->timeline($this->request([], [
            'fecha' => $fecha,
            'dentista' => $this->providerId,
            'sillon' => $this->chairId,
        ], 'GET')));

        $this->assertSame('free', $data['slots'][2]['state']);
    }

    public function testTimelineMarcaSillonOcupadoDeOtroDentista(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $otroDentista = $this->crearDentista('Dr. Invitado');
        $this->crearCita($fecha . ' 10:00:00', null, $otroDentista, $this->chairId);

        $data = $this->jsonDe($this->controller()->timeline($this->request([], [
            'fecha' => $fecha,
            'dentista' => $this->providerId,
            'sillon' => $this->chairId,
        ], 'GET')));

        $this->assertSame('appointment', $data['slots'][2]['state']);
        $this->assertSame('Sillón ocupado', $data['slots'][2]['label']);
    }

    public function testTimelineConFechaInvalidaCaeAHoy(): void
    {
        $this->loginAs('admin');

        $data = $this->jsonDe($this->controller()->timeline($this->request([], ['fecha' => 'rara'], 'GET')));

        $this->assertArrayHasKey('closed', $data);
        $this->assertArrayHasKey('slots', $data);
        $this->assertIsBool($data['closed']);
        $this->assertIsArray($data['slots']);
    }

    public function testTimelineTodosDevuelveBloquesPorCadaDentista(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $otroDentista = $this->crearDentista('Dr. Segundo');
        $this->insertarBloque($fecha . ' 12:00:00', $fecha . ' 12:30:00', $this->providerId, 'hard_block');

        $data = $this->jsonDe($this->controller()->timeline($this->request([], [
            'fecha' => $fecha,
            'todos' => '1',
        ], 'GET')));

        $this->assertSame($fecha, $data['date']);
        $this->assertFalse($data['closed']);
        $this->assertArrayHasKey((string) $this->providerId, $data['timelines']);
        $this->assertArrayHasKey((string) $otroDentista, $data['timelines']);
        $this->assertCount(20, $data['timelines'][(string) $this->providerId]);
        $this->assertSame('hard_block', $data['timelines'][(string) $this->providerId][6]['state']);
        $this->assertSame('free', $data['timelines'][(string) $otroDentista][6]['state']);
        $this->assertStringContainsString('de ' . date('Y', strtotime($fecha)), $data['fechaLarga']);
    }

    public function testTimelineTodosConDiaCerradoDevuelveTimelinesVacios(): void
    {
        $this->loginAs('admin');
        $domingo = $this->domingo();

        $data = $this->jsonDe($this->controller()->timeline($this->request([], [
            'fecha' => $domingo,
            'todos' => '1',
        ], 'GET')));

        $this->assertTrue($data['closed']);
        $this->assertNull($data['open']);
        $this->assertSame([], $data['timelines']);
        $this->assertStringStartsWith('Domingo ', $data['fechaLarga']);
    }

    // ---------------------------------------------------------------------
    // show()
    // ---------------------------------------------------------------------

    public function testShowRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->show($this->request([], [], 'GET'), ['id' => 1]));
    }

    public function testShowDevuelve404CuandoLaCitaNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Cita no encontrada.', $response->body());
    }

    public function testShowMuestraFichaConDesdeValidoYEnlaceDeWhatsapp(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');
        $desde = '/dashboard?fecha=' . $fecha;

        $response = $this->controller()->show($this->request([], ['desde' => $desde], 'GET'), ['id' => $id]);

        $this->assertOk($response);
        $this->assertStringContainsString('Cita de Ana Pérez', $response->body());
        $this->assertStringContainsString('Dra. Sofía Ramírez', $response->body());
        $this->assertStringContainsString('https://wa.me/526441234567?text=', $response->body());
        $this->assertStringContainsString('href="' . $desde . '"', $response->body());
        $this->assertStringContainsString('Volver al inicio', $response->body());
        $this->assertMatchesRegularExpression('/>\s*Esperando confirmación\s*<\/span>/', $response->body());
    }

    public function testShowIgnoraUnDesdeExterno(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->show(
            $this->request([], ['desde' => 'https://sitio-example.test'], 'GET'),
            ['id' => $id],
        );

        $this->assertOk($response);
        $this->assertStringNotContainsString('sitio-example.test', $response->body());
        $this->assertStringContainsString('href="/dashboard" class="btn-touch', $response->body());
    }

    public function testShowMuestraConfirmacionYaRecibida(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'), null, null, null, 'confirmed');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);

        $this->assertOk($response);
        $this->assertStringContainsString('Confirmación del paciente', $response->body());
        $this->assertMatchesRegularExpression('/>\s*Confirmada\s*<\/span>/', $response->body());
        $this->assertStringNotContainsString('Sin confirmar (plazo vencido)', $response->body());
    }

    public function testShowMuestraPlazoVencidoYOcultaReprogramacionEnCitaPasada(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita('2020-01-07 10:00:00');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);

        $this->assertOk($response);
        $this->assertStringContainsString('Sin confirmar (plazo vencido)', $response->body());
        $this->assertMatchesRegularExpression('/>\s*Programada\s*<\/span>/', $response->body());
        $this->assertStringNotContainsString('<!-- Reprogramar', $response->body());
        $this->assertStringNotContainsString('Reprogramar</h3>', $response->body());
    }

    public function testShowDeCitaCanceladaMuestraResumenDeCierre(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'), null, null, null, 'cancelled');

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);

        $this->assertOk($response);
        $this->assertStringContainsString('Resumen de cierre', $response->body());
        $this->assertMatchesRegularExpression('/>\s*Cancelada\s*<\/span>/', $response->body());
        $this->assertStringNotContainsString('Estatus y cierre', $response->body());
        $this->assertStringNotContainsString('Confirmación del paciente', $response->body());
    }

    public function testShowMuestraNotasDeEvolucionSoloConPermiso(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $this->insertarNota($id, 'Evolución favorable de la movilidad.');

        $admin = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);
        $this->assertOk($admin);
        $this->assertStringContainsString('Notas de evolución', $admin->body());
        $this->assertStringContainsString('Evolución favorable de la movilidad.', $admin->body());

        $this->loginAs('assistant');
        $asistente = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);
        $this->assertOk($asistente);
        $this->assertStringNotContainsString('Notas de evolución', $asistente->body());
        $this->assertStringNotContainsString('Evolución favorable de la movilidad.', $asistente->body());
    }

    public function testShowMuestraLaEtiquetaDeLaSerie(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $stmt = self::$pdo->prepare(
            'INSERT INTO appointment_series
                (patient_id, provider_id, chair_id, procedure_id, duration_minutes, visits_planned, start_date, start_time, created_at, updated_at)
             VALUES (?, ?, ?, ?, 60, 3, ?, \'10:00:00\', NOW(), NOW())'
        );
        $stmt->execute([$this->patientId, $this->providerId, $this->chairId, $this->procedureId, $this->fechaCita()]);
        $serieId = (int) self::$pdo->lastInsertId();
        self::$pdo->exec('UPDATE appointments SET series_id = ' . $serieId . ' WHERE id = ' . $id);

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);

        $this->assertOk($response);
        $this->assertStringContainsString('Serie #' . $serieId . ' · visita 1 de 1', $response->body());
    }

    public function testShowSinTelefonoNoMuestraEnlaceDeWhatsapp(): void
    {
        $this->loginAs('admin');
        $paciente = $this->crearPaciente('Sin', 'Teléfono', '');
        $id = $this->crearCita($this->proximoMartes('10:00:00'), $paciente);

        $response = $this->controller()->show($this->request([], [], 'GET'), ['id' => $id]);

        $this->assertOk($response);
        $this->assertStringNotContainsString('https://wa.me/52', $response->body());
    }

    // ---------------------------------------------------------------------
    // create()
    // ---------------------------------------------------------------------

    public function testCreateRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->create($this->request([], [], 'GET')));
    }

    public function testCreateAplicaPresetsDeFechaHoraPacienteYDentista(): void
    {
        $this->loginAs('admin');
        $otroSillon = $this->crearSillon('Sillón 2', 2);
        $fecha = $this->fechaCita();

        $response = $this->controller()->create($this->request([], [
            'fecha' => $fecha,
            'hora' => '10:00',
            'paciente' => $this->patientId,
            'dentista' => $this->providerId,
            'sillon' => $otroSillon,
            'duracion' => 45,
            'procedimiento' => $this->procedureId,
        ], 'GET'));

        $this->assertOk($response);
        $body = $response->body();
        $this->assertStringContainsString('Nueva cita', $body);
        $this->assertStringContainsString("providerId: '" . $this->providerId . "'", $body);
        $this->assertStringContainsString("chairId: '" . $otroSillon . "'", $body);
        $this->assertStringContainsString("fecha: '" . $fecha . "'", $body);
        $this->assertStringContainsString("hora: '10:00'", $body);
        $this->assertStringContainsString("duration: '45'", $body);
        $this->assertMatchesRegularExpression(
            '/value="' . $this->procedureId . '" data-minutes="60"[^>]*checked/',
            $body,
        );
    }

    public function testCreateMueveUnaHoraYaPasadaAlPrimerBloqueLibre(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->create($this->request([], [
            'fecha' => date('Y-m-d'),
            'hora' => '00:00',
        ], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString("fecha: '" . date('Y-m-d') . "'", $response->body());
        $this->assertStringNotContainsString("hora: '00:00'", $response->body());
    }

    public function testCreateCorrigeFechaYHoraConFormatoInvalido(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->create($this->request([], [
            'fecha' => 'fecha-rara',
            'hora' => '99:99',
        ], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString("fecha: '" . date('Y-m-d') . "'", $response->body());
        $this->assertStringNotContainsString("hora: '99:99'", $response->body());
    }

    public function testCreateSinSillonPreseleccionaElPrimerSillonLibre(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->create($this->request([], [
            'fecha' => $this->fechaCita(),
            'hora' => '10:00',
        ], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString("chairId: '" . $this->chairId . "'", $response->body());
    }

    public function testCreateSinSillonOmiteUnSillonOcupado(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $otroDentista = $this->crearDentista('Dr. Invitado');
        $libre = $this->crearSillon('Sillón libre', 2);
        $this->crearCita($fecha . ' 10:00:00', null, $otroDentista, $this->chairId);

        $response = $this->controller()->create($this->request([], [
            'fecha' => $fecha,
            'hora' => '10:00',
            'duracion' => 40,
        ], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString("chairId: '" . $libre . "'", $response->body());
        $this->assertStringNotContainsString("chairId: '" . $this->chairId . "'", $response->body());
    }

    public function testCreateConProcedimientoDesconocidoNoPreseleccionaNada(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->create($this->request([], [
            'procedimiento' => 999999,
        ], 'GET'));

        $this->assertOk($response);
        $this->assertDoesNotMatchRegularExpression(
            '/value="' . $this->procedureId . '" data-minutes="60"[^>]*checked/',
            $response->body(),
        );
    }

    public function testCreateMuestraLosPresupuestosActivos(): void
    {
        $this->loginAs('admin');
        $planId = $this->crearPresupuesto('accepted', 750.00);

        $response = $this->controller()->create($this->request([], [
            'paciente' => $this->patientId,
        ], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Presupuesto (opcional)', $response->body());
        $this->assertStringContainsString('value="' . $planId . '"', $response->body());
        $this->assertStringContainsString('Plan de prueba', $response->body());
    }

    // ---------------------------------------------------------------------
    // store()
    // ---------------------------------------------------------------------

    public function testStoreRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->store($this->formRequest($this->datosCita())));
    }

    public function testStoreRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $datos = $this->datosCita();
        $datos['_token'] = 'falso';

        $response = $this->controller()->store($this->request($datos));

        $this->assertSame(419, $response->status());
        $this->assertSame(0, $this->contar('appointments'));
    }

    public function testStoreRechazaPacienteSinSeleccionar(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest(
            $this->datosCita(['patient_id' => 0]),
        ));

        $this->assertOk($response);
        $this->assertStringContainsString('Selecciona un paciente o marca &quot;¿Es un paciente nuevo?&quot;.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
        $this->assertSame(0, $this->contar('appointments'));
    }

    public function testStoreValidaNombreYTelefonoDelPacienteNuevo(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosCita([
            'patient_id' => 0,
            'new_patient_name' => 'A',
            'new_patient_phone' => '12345',
        ])));

        $this->assertOk($response);
        $this->assertStringContainsString('Escribe el nombre completo del paciente (mínimo 2 caracteres).', $response->body());
        $this->assertStringContainsString('El teléfono debe tener 10 dígitos.', $response->body());
        $this->assertSame(1, $this->contar('patients'));
    }

    public function testStoreRechazaPacienteQueNoExiste(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest(
            $this->datosCita(['patient_id' => 999999]),
        ));

        $this->assertOk($response);
        $this->assertStringContainsString('Selecciona un paciente.', $response->body());
    }

    public function testStoreRechazaDentistaYSillonSinSeleccionar(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest($this->datosCita([
            'provider_id' => 0,
            'chair_id' => 0,
        ])));

        $this->assertOk($response);
        $this->assertStringContainsString('Selecciona un dentista.', $response->body());
        $this->assertStringContainsString('Selecciona un sillón.', $response->body());
    }

    public function testStoreRechazaFechaInvalidaYPasada(): void
    {
        $this->loginAs('admin');

        $invalida = $this->controller()->store($this->formRequest(
            $this->datosCita(['fecha' => 'no-es-fecha']),
        ));
        $this->assertStringContainsString('Indica una fecha válida.', $invalida->body());

        $pasada = $this->controller()->store($this->formRequest(
            $this->datosCita(['fecha' => '2020-01-07']),
        ));
        $this->assertStringContainsString('No puedes agendar citas en fechas pasadas.', $pasada->body());
    }

    public function testStoreRechazaHoraInvalidaYHoraYaPasada(): void
    {
        $this->loginAs('admin');

        $invalida = $this->controller()->store($this->formRequest(
            $this->datosCita(['hora' => '25:00']),
        ));
        $this->assertStringContainsString('Indica una hora válida (HH:MM).', $invalida->body());

        $pasada = $this->controller()->store($this->formRequest(
            $this->datosCita(['fecha' => date('Y-m-d'), 'hora' => '00:00']),
        ));
        $this->assertStringContainsString('No puedes agendar citas en un horario que ya pasó.', $pasada->body());
    }

    public function testStoreRechazaSinProcedimientos(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->store($this->formRequest(
            $this->datosCita(['procedures' => []]),
        ));

        $this->assertOk($response);
        $this->assertStringContainsString('Selecciona al menos un procedimiento.', $response->body());
    }

    public function testStoreRechazaDuracionInferiorAQuinceMinutos(): void
    {
        $this->loginAs('admin');
        $sinDuracion = $this->crearProcedimiento('Procedimiento sin duración', null, 100.00, 0);

        $response = $this->controller()->store($this->formRequest($this->datosCita([
            'procedures' => [$sinDuracion],
            'duration' => 0,
        ])));

        $this->assertOk($response);
        $this->assertStringContainsString('Indica la duración de la cita (mínimo 15 minutos).', $response->body());
        $this->assertSame(0, $this->contar('appointments'));
    }

    public function testStoreRechazaEmpalmeConCitaDelDentistaYOcupacionDelSillon(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $otroDentista = $this->crearDentista('Dr. Invitado');
        $this->crearCita($fecha . ' 10:00:00');

        $dentista = $this->controller()->store($this->formRequest($this->datosCita()));
        $this->assertOk($dentista);
        $this->assertStringContainsString('El dentista ya tiene otra cita que se empalma con ese horario.', $dentista->body());

        self::$pdo->exec('DELETE FROM appointments');
        $this->crearCita($fecha . ' 10:00:00', null, $otroDentista, $this->chairId);

        $sillon = $this->controller()->store($this->formRequest($this->datosCita()));
        $this->assertOk($sillon);
        $this->assertStringContainsString('El sillón seleccionado estará ocupado a esa hora.', $sillon->body());
        $this->assertSame(1, $this->contar('appointments'));
    }

    public function testStoreRechazaBloqueoDiaCerradoYFueraDeHorario(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->insertarBloque($fecha . ' 10:00:00', $fecha . ' 11:00:00', $this->providerId, 'hard_block');

        $bloqueado = $this->controller()->store($this->formRequest($this->datosCita()));
        $this->assertStringContainsString('El dentista no está disponible en ese horario', $bloqueado->body());

        $cerrado = $this->controller()->store($this->formRequest(
            $this->datosCita(['fecha' => $this->domingo()]),
        ));
        $this->assertStringContainsString('El consultorio está cerrado ese día.', $cerrado->body());

        $fuera = $this->controller()->store($this->formRequest(
            $this->datosCita(['hora' => '20:00']),
        ));
        $this->assertStringContainsString('La cita cae fuera del horario de atención', $fuera->body());
        $this->assertSame(0, $this->contar('appointments'));
    }

    public function testStoreCreaCitaConPacienteExistenteHistorialYRecordatorio(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();

        $response = $this->controller()->store($this->formRequest($this->datosCita([
            'notes' => 'Revisión anual',
        ])));

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $this->assertFlash('Cita de Ana Pérez registrada.');
        $this->assertSame(1, $this->contar('appointments'));
        $this->assertSame(1, $this->contar('appointment_procedure'));
        $this->assertSame(1, $this->contar('appointment_status_history'));

        $cita = $this->fila('SELECT * FROM appointments ORDER BY id DESC LIMIT 1');
        $this->assertSame($this->patientId, (int) $cita['patient_id']);
        $this->assertSame($fecha . ' 10:00:00', $cita['starts_at']);
        $this->assertSame($fecha . ' 11:00:00', $cita['ends_at']);
        $this->assertSame(60, (int) $cita['duration_minutes']);
        $this->assertSame('scheduled', $cita['status']);
        $this->assertSame('Revisión anual', $cita['notes']);

        $historial = $this->fila('SELECT * FROM appointment_status_history ORDER BY id DESC LIMIT 1');
        $this->assertNull($historial['from_status']);
        $this->assertSame('scheduled', $historial['to_status']);

        $recordatorio = $this->fila('SELECT * FROM reminders WHERE appointment_id = ?', [(int) $cita['id']]);
        $this->assertNotNull($recordatorio);
        $this->assertSame('pending', $recordatorio['status']);
        $this->assertSame('526441234567', $recordatorio['recipient_phone']);

        $auditoria = $this->auditoria('appointment_create');
        $this->assertNotNull($auditoria);
        $this->assertSame('appointment', $auditoria['entity_type']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame($fecha . ' 10:00:00', $detalles['starts_at']);
        $this->assertSame(60, $detalles['duration_minutes']);
    }

    public function testStoreCalculaDuracionAutomaticaYVinculaPresupuesto(): void
    {
        $this->loginAs('admin');
        $planId = $this->crearPresupuesto();
        $fecha = $this->fechaCita();

        $response = $this->controller()->store($this->formRequest($this->datosCita([
            'duration' => 0,
            'treatment_plan_id' => $planId,
        ])));

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $cita = $this->fila('SELECT * FROM appointments ORDER BY id DESC LIMIT 1');
        $this->assertSame(60, (int) $cita['duration_minutes']);
        $this->assertSame($fecha . ' 11:00:00', $cita['ends_at']);
        $this->assertSame($planId, (int) $cita['treatment_plan_id']);
    }

    public function testStoreCreaPacienteNuevoSoloCuandoLaCitaEsValida(): void
    {
        $this->loginAs('admin');
        $fallo = $this->controller()->store($this->formRequest($this->datosCita([
            'patient_id' => 0,
            'new_patient_name' => 'Luis García',
            'new_patient_phone' => '6449876543',
            'hora' => '25:00',
        ])));
        $this->assertOk($fallo);
        $this->assertSame(1, $this->contar('patients'));

        $response = $this->controller()->store($this->formRequest($this->datosCita([
            'patient_id' => 0,
            'new_patient_name' => 'Luis García',
            'new_patient_phone' => '6449876543',
        ])));

        $this->assertRedirect($response, '/dashboard?fecha=' . $this->fechaCita());
        $this->assertFlash('Paciente Luis García creado. Cita de Luis García registrada.');
        $this->assertSame(2, $this->contar('patients'));

        $paciente = $this->fila('SELECT * FROM patients ORDER BY id DESC LIMIT 1');
        $this->assertSame('Luis', $paciente['first_name']);
        $this->assertSame('García', $paciente['last_name']);
        $this->assertSame('Alta rápida desde la agenda.', $paciente['notes']);

        $recordatorio = $this->fila('SELECT * FROM reminders ORDER BY id DESC LIMIT 1');
        $this->assertSame('526449876543', $recordatorio['recipient_phone']);
    }

    // ---------------------------------------------------------------------
    // storeBlock()
    // ---------------------------------------------------------------------

    public function testStoreBlockRequiereAutenticacion(): void
    {
        $response = $this->controller()->storeBlock($this->formRequest([
            'date' => $this->fechaCita(),
            'start_time' => '11:00',
            'end_time' => '11:30',
        ]));

        $this->assertLoginRedirect($response);
    }

    public function testStoreBlockRechazaRolSinPermisoDeAgenda(): void
    {
        $this->loginAs('sinpermisos');
        $response = $this->controller()->storeBlock($this->formRequest([
            'date' => $this->fechaCita(),
            'start_time' => '11:00',
            'end_time' => '11:30',
        ]));

        $this->assertForbidden($response);
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->storeBlock($this->request([
            '_token' => 'falso',
            'date' => $this->fechaCita(),
            'start_time' => '11:00',
            'end_time' => '11:30',
        ]));

        $this->assertSame(419, $response->status());
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaFechaInvalidaYPasada(): void
    {
        $this->loginAs('admin');

        $invalida = $this->controller()->storeBlock($this->formRequest(['date' => 'fecha-rara']));
        $this->assertFlash('Indica una fecha válida.', 'error');
        $this->assertRedirect($invalida, '/dashboard?fecha=' . date('Y-m-d'));

        $pasada = $this->controller()->storeBlock($this->formRequest(['date' => '2020-01-07']));
        $this->assertFlash('No se pueden registrar horas muertas en fechas pasadas.', 'error');
    }

    public function testStoreBlockRechazaDiaCerrado(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->storeBlock($this->formRequest([
            'date' => $this->domingo(),
            'start_time' => '10:00',
            'end_time' => '10:30',
        ]));

        $this->assertFlash('El consultorio está cerrado ese día.', 'error');
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaSinSlotsValidos(): void
    {
        $this->loginAs('admin');

        $vacio = $this->controller()->storeBlock($this->formRequest(['date' => $this->fechaCita()]));
        $this->assertFlash('Selecciona al menos un bloque de horario válido.', 'error');

        $corto = $this->controller()->storeBlock($this->formRequest([
            'date' => $this->fechaCita(),
            'slots_json' => '[{"start":"10:00","end":"10:10"}]',
        ]));
        $this->assertFlash('Selecciona al menos un bloque de 30 minutos.', 'error');
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaHorarioPasadoYFueraDeHorario(): void
    {
        $this->loginAs('admin');

        $pasado = $this->controller()->storeBlock($this->formRequest([
            'date' => date('Y-m-d'),
            'start_time' => '00:00',
            'end_time' => '00:30',
        ]));
        $this->assertFlash('No se puede marcar hora muerta en un horario que ya pasó (00:00–00:30).', 'error');

        $fuera = $this->controller()->storeBlock($this->formRequest([
            'date' => $this->fechaCita(),
            'start_time' => '08:00',
            'end_time' => '08:30',
        ]));
        $this->assertFlash('Las horas muertas deben quedar dentro del horario de atención (09:00–19:00).', 'error');
        $this->assertSame(0, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRechazaCruceConCitaYOcupacionPrevia(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->crearCita($fecha . ' 10:00:00');

        $cruce = $this->controller()->storeBlock($this->formRequest([
            'date' => $fecha,
            'provider_id' => $this->providerId,
            'start_time' => '10:00',
            'duration_minutes' => 30,
        ]));
        $this->assertFlash('No se puede marcar hora muerta: el bloque 10:00–10:30 se cruza con una cita.', 'error');

        $this->insertarBloque($fecha . ' 12:00:00', $fecha . ' 12:30:00', $this->providerId);
        $ocupado = $this->controller()->storeBlock($this->formRequest([
            'date' => $fecha,
            'provider_id' => $this->providerId,
            'start_time' => '12:00',
            'duration_minutes' => 30,
        ]));
        $this->assertFlash('El bloque 12:00–12:30 ya está ocupado.', 'error');
        $this->assertSame(1, $this->contar('provider_blocks'));
    }

    public function testStoreBlockRegistraUnaHoraMuertaConMotivoPorDefectoYAudiencia(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();

        $response = $this->controller()->storeBlock($this->formRequest([
            'date' => $fecha,
            'provider_id' => $this->providerId,
            'start_time' => '11:00',
            'duration_minutes' => 30,
            'reason' => '   ',
        ]));

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $this->assertFlash('Hora muerta registrada (11:00–11:30).');
        $bloque = $this->fila('SELECT * FROM provider_blocks ORDER BY id DESC LIMIT 1');
        $this->assertSame($this->providerId, (int) $bloque['provider_id']);
        $this->assertSame($fecha . ' 11:00:00', $bloque['starts_at']);
        $this->assertSame($fecha . ' 11:30:00', $bloque['ends_at']);
        $this->assertSame('Hora muerta / espacio reservado', $bloque['reason']);
        $this->assertSame('dead_time', $bloque['type']);

        $auditoria = $this->auditoria('appointment_block_create');
        $this->assertNotNull($auditoria);
        $this->assertSame('provider_blocks', $auditoria['entity_type']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame($this->providerId, $detalles['provider_id']);
        $this->assertSame('Hora muerta / espacio reservado', $detalles['reason']);
    }

    public function testStoreBlockRegistraVariosBloquesDesdeSlotsJson(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();

        $response = $this->controller()->storeBlock($this->formRequest([
            'date' => $fecha,
            'slots_json' => '[{"start":"10:00","end":"11:00"},{"start":"13:00","end":"13:30"}]',
            'reason' => 'Limpieza profunda',
        ]));

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $this->assertFlash('3 bloques de 30 min marcados como hora muerta.');
        $this->assertSame(3, $this->contar('provider_blocks'));
        $bloques = $this->filas('SELECT starts_at, ends_at FROM provider_blocks ORDER BY starts_at');
        $this->assertSame($fecha . ' 10:00:00', $bloques[0]['starts_at']);
        $this->assertSame($fecha . ' 13:30:00', $bloques[2]['ends_at']);
        $this->assertNull($bloques[0]['provider_id'] ?? null);
    }

    public function testStoreBlockLimitaLaDuracionMaximaAOchoHoras(): void
    {
        $this->loginAs('admin');

        $response = $this->controller()->storeBlock($this->formRequest([
            'date' => $this->fechaCita(),
            'start_time' => '10:00',
            'duration_minutes' => 1000,
        ]));

        $this->assertRedirect($response, '/dashboard?fecha=' . $this->fechaCita());
        $this->assertSame(16, $this->contar('provider_blocks'));
    }

    // ---------------------------------------------------------------------
    // releaseSlot()
    // ---------------------------------------------------------------------

    public function testReleaseSlotDevuelveJsonYLiberaLaHoraMuerta(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->insertarBloque($fecha . ' 10:00:00', $fecha . ' 10:30:00', $this->providerId);

        $response = $this->controller()->releaseSlot($this->formRequest([
            'date' => $fecha,
            'provider_id' => $this->providerId,
            'start_time' => '10:00',
            'end_time' => '10:30',
            'json' => '1',
        ]));

        $data = $this->jsonDe($response);
        $this->assertSame('free', $data['slots'][2]['state']);
        $this->assertSame(0, $this->contar('provider_blocks'));
        $auditoria = $this->auditoria('appointment_block_release_slot');
        $this->assertNotNull($auditoria);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame($fecha . ' 10:00:00', $detalles['starts_at']);
    }

    public function testReleaseSlotRecortaLaHoraMuertaPorAmbosLados(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $this->insertarBloque($fecha . ' 09:30:00', $fecha . ' 11:00:00', $this->providerId);

        $response = $this->controller()->releaseSlot($this->formRequest([
            'date' => $fecha,
            'provider_id' => $this->providerId,
            'start_time' => '10:00',
            'end_time' => '10:30',
        ]));

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $this->assertFlash('Bloque 10:00–10:30 liberado.');
        $bloques = $this->filas('SELECT starts_at, ends_at FROM provider_blocks ORDER BY starts_at');
        $this->assertCount(2, $bloques);
        $this->assertSame($fecha . ' 09:30:00', $bloques[0]['starts_at']);
        $this->assertSame($fecha . ' 10:00:00', $bloques[0]['ends_at']);
        $this->assertSame($fecha . ' 10:30:00', $bloques[1]['starts_at']);
        $this->assertSame($fecha . ' 11:00:00', $bloques[1]['ends_at']);
    }

    public function testReleaseSlotSinDatosValidosNoTocaBloqueos(): void
    {
        $this->loginAs('admin');
        $this->insertarBloque($this->fechaCita() . ' 10:00:00', $this->fechaCita() . ' 10:30:00');

        $flash = $this->controller()->releaseSlot($this->formRequest([
            'date' => '',
            'start_time' => '',
            'end_time' => '',
        ]));
        $this->assertRedirect($flash, '/dashboard?fecha=' . date('Y-m-d'));
        $this->assertFlash('Bloque – liberado.');

        $json = $this->jsonDe($this->controller()->releaseSlot($this->formRequest([
            'date' => 'fecha-rara',
            'json' => '1',
        ])));
        $this->assertTrue($json['closed']);
        $this->assertSame([], $json['slots']);
        $this->assertSame(1, $this->contar('provider_blocks'));
    }

    public function testReleaseSlotRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->releaseSlot($this->request(['_token' => 'falso']));

        $this->assertSame(419, $response->status());
    }

    public function testReleaseSlotRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->releaseSlot($this->formRequest(['json' => '1'])));
    }

    public function testReleaseSlotRechazaRolSinPermisoDeAgenda(): void
    {
        $this->loginAs('sinpermisos');
        $this->assertForbidden($this->controller()->releaseSlot($this->formRequest(['json' => '1'])));
    }

    // ---------------------------------------------------------------------
    // destroyBlock()
    // ---------------------------------------------------------------------

    public function testDestroyBlockEliminaElBloqueYAudiencia(): void
    {
        $this->loginAs('admin');
        $id = $this->insertarBloque($this->fechaCita() . ' 10:00:00', $this->fechaCita() . ' 10:30:00', $this->providerId);

        $response = $this->controller()->destroyBlock($this->formRequest([
            'date' => $this->fechaCita(),
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard?fecha=' . $this->fechaCita());
        $this->assertFlash('Espacio liberado en la agenda.');
        $this->assertSame(0, $this->contar('provider_blocks'));
        $auditoria = $this->auditoria('appointment_block_delete');
        $this->assertNotNull($auditoria);
        $this->assertSame($id, (int) $auditoria['entity_id']);
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame('dead_time', $detalles['type']);
    }

    public function testDestroyBlockConIdInexistenteNoEliminaNada(): void
    {
        $this->loginAs('admin');
        $this->insertarBloque($this->fechaCita() . ' 10:00:00', $this->fechaCita() . ' 10:30:00');

        $response = $this->controller()->destroyBlock($this->formRequest(), ['id' => 999999]);

        $this->assertRedirect($response, '/dashboard?fecha=' . date('Y-m-d'));
        $this->assertFlash('Espacio liberado en la agenda.');
        $this->assertSame(1, $this->contar('provider_blocks'));
        $this->assertNull($this->auditoria('appointment_block_delete'));
    }

    public function testDestroyBlockRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->destroyBlock($this->request(['_token' => 'falso']), ['id' => 1]);

        $this->assertSame(419, $response->status());
    }

    public function testDestroyBlockRequiereAutenticacion(): void
    {
        $this->assertLoginRedirect($this->controller()->destroyBlock($this->formRequest(), ['id' => 1]));
    }

    public function testDestroyBlockRechazaRolSinPermisoDeAgenda(): void
    {
        $this->loginAs('sinpermisos');
        $this->assertForbidden($this->controller()->destroyBlock($this->formRequest(), ['id' => 1]));
    }

    // ---------------------------------------------------------------------
    // addNote()
    // ---------------------------------------------------------------------

    public function testAddNoteRechazaRolSinPermisoClinico(): void
    {
        $this->loginAs('assistant');
        $response = $this->controller()->addNote($this->formRequest(['body' => 'Nota']), ['id' => 1]);

        $this->assertForbidden($response);
        $this->assertSame(0, $this->contar('clinical_notes'));
    }

    public function testAddNoteRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->addNote($this->request(['_token' => 'falso', 'body' => 'Nota']), ['id' => 1]);

        $this->assertSame(419, $response->status());
    }

    public function testAddNoteDevuelve404ParaCitaInexistente(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->addNote($this->formRequest(['body' => 'Nota']), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Cita no encontrada.', $response->body());
    }

    public function testAddNoteValidaCuerpoVacioYDemasiadoLargo(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $vacia = $this->controller()->addNote($this->formRequest(['body' => '   ']), ['id' => $id]);
        $this->assertFlash('Escribe la nota de evolución.', 'error');

        $larga = $this->controller()->addNote(
            $this->formRequest(['body' => str_repeat('a', ClinicalNoteRepository::MAX_BODY + 1)]),
            ['id' => $id],
        );
        $this->assertFlash('La nota no puede superar 4000 caracteres.', 'error');
        $this->assertSame(0, $this->contar('clinical_notes'));
    }

    public function testAddNoteGuardaYAudiencia(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->addNote(
            $this->formRequest(['body' => 'Mejoró la movilidad del hombro.']),
            ['id' => $id],
        );

        $this->assertRedirect($response, '/dashboard/agenda/citas/' . $id);
        $this->assertFlash('Nota de evolución registrada.');
        $nota = $this->fila('SELECT * FROM clinical_notes ORDER BY id DESC LIMIT 1');
        $this->assertSame($id, (int) $nota['appointment_id']);
        $this->assertSame($this->adminId, (int) $nota['user_id']);
        $this->assertSame('Mejoró la movilidad del hombro.', $nota['body']);
        $auditoria = $this->auditoria('clinical_note_add');
        $this->assertNotNull($auditoria);
        $this->assertSame($id, (int) $auditoria['entity_id']);
    }

    // ---------------------------------------------------------------------
    // status()
    // ---------------------------------------------------------------------

    public function testStatusRequiereSesionYPermisos(): void
    {
        $sinSesion = $this->controller()->status($this->formRequest(['new_status' => 'confirmed']), ['id' => 1]);
        $this->assertLoginRedirect($sinSesion);

        $this->loginAs('sinpermisos');
        $this->assertForbidden($this->controller()->status(
            $this->formRequest(['new_status' => 'confirmed']),
            ['id' => 1],
        ));
    }

    public function testStatusRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->status(
            $this->request(['_token' => 'falso', 'new_status' => 'confirmed']),
            ['id' => 1],
        );

        $this->assertSame(419, $response->status());
    }

    public function testStatusDevuelve404ParaCitaInexistente(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->status(
            $this->formRequest(['new_status' => 'confirmed']),
            ['id' => 999999],
        );

        $this->assertSame(404, $response->status());
        $this->assertSame('Cita no encontrada.', $response->body());
    }

    public function testStatusRechazaEstatusNoValidoYCitaCerrada(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $invalido = $this->controller()->status(
            $this->formRequest(['new_status' => 'bogus']),
            ['id' => $id],
        );
        $this->assertFlash('Estatus no válido.', 'error');

        self::$pdo->exec('UPDATE appointments SET status = \'completed\' WHERE id = ' . $id);
        $cerrada = $this->controller()->status(
            $this->formRequest(['new_status' => 'confirmed']),
            ['id' => $id],
        );
        $this->assertFlash('Esta cita ya fue cerrada y su estatus no puede modificarse.', 'error');
        $this->assertSame('completed', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
    }

    public function testStatusRechazaEstatusIgualYMotivoLargo(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'), null, null, null, 'confirmed');

        $igual = $this->controller()->status(
            $this->formRequest(['new_status' => 'confirmed']),
            ['id' => $id],
        );
        $this->assertRedirect($igual, '/dashboard');
        $this->assertFlash('La cita ya está en Confirmada.');

        $largo = $this->controller()->status(
            $this->formRequest(['new_status' => 'in_attention', 'notes' => str_repeat('a', 201)]),
            ['id' => $id],
        );
        $this->assertFlash('El motivo no puede pasar de 200 caracteres.', 'error');
        $this->assertSame('confirmed', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
    }

    public function testStatusCambiaEstatusConNotaHistorialYAudiencia(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');
        $desde = '/dashboard?fecha=' . $fecha;

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'confirmed',
            'notes' => 'Confirmó por teléfono',
            'desde' => $desde,
        ]), ['id' => $id]);

        $this->assertRedirect($response, $desde);
        $this->assertFlash('Estatus actualizado a Confirmada.');
        $cita = $this->fila('SELECT status FROM appointments WHERE id = ?', [$id]);
        $this->assertSame('confirmed', $cita['status']);
        $historial = $this->fila('SELECT * FROM appointment_status_history ORDER BY id DESC LIMIT 1');
        $this->assertSame('scheduled', $historial['from_status']);
        $this->assertSame('confirmed', $historial['to_status']);
        $this->assertSame('Confirmó por teléfono', $historial['notes']);
        $auditoria = $this->auditoria('appointment_status');
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame('scheduled', $detalles['from']);
        $this->assertSame('confirmed', $detalles['to']);
        $this->assertSame('Confirmó por teléfono', $detalles['notes']);
    }

    public function testStatusIgnoraUnDesdeExternoYRespondeEnLaFicha(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'in_attention',
            'desde' => 'https://sitio-example.test',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard');
    }

    public function testStatusIgnoraUnDesdeConProtocoloRelativo(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'confirmed',
            'desde' => '//sitio-example.test/dashboard',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard');
    }

    public function testStatusConStayVuelveAlOrigenIndicado(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $desde = '/dashboard?fecha=' . $this->fechaCita();

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'confirmed',
            'desde' => $desde,
            'stay' => '1',
        ]), ['id' => $id]);

        $this->assertRedirect($response, $desde);
    }

    public function testStatusCompletaCitaSinPago(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->status(
            $this->formRequest(['new_status' => 'completed']),
            ['id' => $id],
        );

        $this->assertRedirect($response, '/dashboard/agenda/citas/' . $id);
        $this->assertFlash('Cita finalizada.');
        $this->assertSame('completed', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
        $this->assertSame(0, $this->contar('payments'));
        $this->assertSame(0, $this->contar('clinical_notes'));
        $detalles = json_decode((string) $this->auditoria('appointment_status')['details'], true);
        $this->assertNull($detalles['payment_method']);
        $this->assertSame(0, $detalles['files_count']);
    }

    public function testStatusCompletaCitaConPagoNotaYPresupuestoSaldado(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $planId = $this->crearPresupuesto('accepted', 500.00);
        self::$pdo->exec('UPDATE appointments SET treatment_plan_id = ' . $planId . ' WHERE id = ' . $id);

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'completed',
            'payment_method' => 'cash',
            'payment_amount' => '500.00',
            'notes' => 'Se colocó resina.',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard/agenda/citas/' . $id);
        $this->assertFlash('Cita finalizada · Pago: Efectivo ($500.00) · Nota registrada.');
        $pago = $this->fila('SELECT * FROM payments ORDER BY id DESC LIMIT 1');
        $this->assertSame($id, (int) $pago['appointment_id']);
        $this->assertSame($planId, (int) $pago['treatment_plan_id']);
        $this->assertSame('500.00', (string) $pago['amount']);
        $this->assertSame('cash', $pago['method']);
        $this->assertSame('Se colocó resina.', $pago['notes']);
        $nota = $this->fila('SELECT * FROM clinical_notes ORDER BY id DESC LIMIT 1');
        $this->assertSame('Se colocó resina.', $nota['body']);
        $this->assertSame(
            'completed',
            $this->fila('SELECT status FROM treatment_plans WHERE id = ?', [$planId])['status'],
        );
        $this->assertNotNull($this->auditoria('payment_create'));
        $this->assertNotNull($this->auditoria('clinical_note_add'));
        $detalles = json_decode((string) $this->auditoria('appointment_status')['details'], true);
        $this->assertSame('cash', $detalles['payment_method']);
        $this->assertSame(500, $detalles['payment_amount']);
    }

    public function testStatusCompletaCitaConPagoPeroSinPermisoDePagos(): void
    {
        $this->loginAs('assistant');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'completed',
            'payment_method' => 'cash',
            'payment_amount' => '500',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard/agenda/citas/' . $id);
        $this->assertFlash('Cita finalizada.');
        $this->assertSame(0, $this->contar('payments'));
        $this->assertSame('completed', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
    }

    public function testStatusRechazaMetodoDePagoNoValido(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'completed',
            'payment_method' => 'bitcoin',
            'payment_amount' => '100',
        ]), ['id' => $id]);

        $this->assertFlash('Método de pago no válido.', 'error');
        $this->assertSame('scheduled', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStatusRechazaImportesCeroYMayorAlMaximo(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $mensaje = 'Indica un importe válido mayor a $0.00 para registrar el pago, o elige "Sin cobro ahora".';

        $cero = $this->controller()->status($this->formRequest([
            'new_status' => 'completed',
            'payment_method' => 'transfer',
            'payment_amount' => '0',
        ]), ['id' => $id]);
        $this->assertFlash($mensaje, 'error');

        $exceso = $this->controller()->status($this->formRequest([
            'new_status' => 'completed',
            'payment_method' => 'card',
            'payment_amount' => (string) (PaymentRepository::MAX_AMOUNT + 1),
        ]), ['id' => $id]);
        $this->assertFlash($mensaje, 'error');
        $this->assertSame(0, $this->contar('payments'));
    }

    public function testStatusRechazaNotaClinicaDemasiadoLargaAlCompletar(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $response = $this->controller()->status($this->formRequest([
            'new_status' => 'completed',
            'notes' => str_repeat('a', ClinicalNoteRepository::MAX_BODY + 1),
        ]), ['id' => $id]);

        $this->assertFlash('La nota no puede superar 4000 caracteres.', 'error');
        $this->assertSame('scheduled', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
    }

    public function testStatusIgnoraElCampoDeArchivosVacio(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $_FILES['files'] = [
            'name' => '',
            'tmp_name' => '',
            'error' => UPLOAD_ERR_NO_FILE,
            'size' => 0,
        ];

        $response = $this->controller()->status(
            $this->formRequest(['new_status' => 'completed']),
            ['id' => $id],
        );

        $this->assertRedirect($response, '/dashboard/agenda/citas/' . $id);
        $this->assertFlash('Cita finalizada.');
        $this->assertSame(0, $this->contar('attachments'));
        $this->assertNull($this->auditoria('attachment_upload'));
    }

    public function testStatusAvisaDeArchivosQueNoSePuedenGuardar(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $_FILES['files'] = [
            'name' => 'radiografia.png',
            'tmp_name' => '/archivo/que/no/existe.png',
            'error' => UPLOAD_ERR_INI_SIZE,
            'size' => 123,
        ];

        $response = $this->controller()->status(
            $this->formRequest(['new_status' => 'completed']),
            ['id' => $id],
        );

        $this->assertRedirect($response, '/dashboard/agenda/citas/' . $id);
        $this->assertFlash('Aviso en archivos:', 'error');
        $this->assertSame('completed', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
        $this->assertSame(0, $this->contar('attachments'));
    }

    public function testStatusRechazaMasArchivosDelMaximoPermitido(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));
        $nombres = [];
        $errores = [];
        $rutas = [];
        $tamanos = [];
        for ($i = 0; $i <= AttachmentService::MAX_FILES; $i++) {
            $nombres[] = 'foto' . $i . '.png';
            $errores[] = UPLOAD_ERR_OK;
            $rutas[] = '/tmp/foto' . $i . '.png';
            $tamanos[] = 10;
        }
        $_FILES['files'] = [
            'name' => $nombres,
            'tmp_name' => $rutas,
            'error' => $errores,
            'size' => $tamanos,
        ];

        $response = $this->controller()->status(
            $this->formRequest(['new_status' => 'completed']),
            ['id' => $id],
        );

        $this->assertFlash('Máximo 10 archivos por carga.', 'error');
        $this->assertSame('scheduled', $this->fila('SELECT status FROM appointments WHERE id = ?', [$id])['status']);
    }

    // ---------------------------------------------------------------------
    // reschedule()
    // ---------------------------------------------------------------------

    public function testRescheduleRequiereSesionYPermisos(): void
    {
        $this->assertLoginRedirect($this->controller()->reschedule($this->formRequest(), ['id' => 1]));

        $this->loginAs('sinpermisos');
        $this->assertForbidden($this->controller()->reschedule($this->formRequest(), ['id' => 1]));
    }

    public function testRescheduleRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->reschedule(
            $this->request(['_token' => 'falso', 'fecha' => $this->fechaCita(), 'hora' => '14:00']),
            ['id' => 1],
        );

        $this->assertSame(419, $response->status());
    }

    public function testRescheduleDevuelve404ParaCitaInexistente(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->reschedule($this->formRequest(), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Cita no encontrada.', $response->body());
    }

    public function testRescheduleRechazaCitaCerrada(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'), null, null, null, 'cancelled');

        $response = $this->controller()->reschedule($this->formRequest([
            'fecha' => $this->fechaCita(),
            'hora' => '14:00',
        ]), ['id' => $id]);

        $this->assertFlash('No se puede reprogramar una cita que ya fue cerrada.', 'error');
    }

    public function testRescheduleRechazaCitaCuyaHoraYaPasó(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita('2020-01-07 10:00:00');

        $response = $this->controller()->reschedule($this->formRequest([
            'fecha' => $this->fechaCita(),
            'hora' => '14:00',
        ]), ['id' => $id]);

        $this->assertFlash('No se puede reprogramar una cita cuya fecha y hora ya pasaron.', 'error');
    }

    public function testRescheduleRechazaFormatosInvalidos(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $fecha = $this->controller()->reschedule($this->formRequest([
            'fecha' => 'fecha-rara',
            'hora' => '14:00',
        ]), ['id' => $id]);
        $this->assertFlash('Indica una fecha y una hora válidas.', 'error');

        $hora = $this->controller()->reschedule($this->formRequest([
            'fecha' => $this->fechaCita(),
            'hora' => '25:00',
        ]), ['id' => $id]);
        $this->assertFlash('Indica una fecha y una hora válidas.', 'error');
    }

    public function testRescheduleRechazaFechaPasadaYHoraPasadaHoy(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $pasada = $this->controller()->reschedule($this->formRequest([
            'fecha' => '2020-01-07',
            'hora' => '14:00',
        ]), ['id' => $id]);
        $this->assertFlash('No se puede reprogramar una cita a una fecha pasada.', 'error');

        $hora = $this->controller()->reschedule($this->formRequest([
            'fecha' => date('Y-m-d'),
            'hora' => '00:00',
        ]), ['id' => $id]);
        $this->assertFlash('No se puede reprogramar una cita a un horario que ya pasó.', 'error');
    }

    public function testRescheduleRechazaLaMismaFechaYHora(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');

        $response = $this->controller()->reschedule($this->formRequest([
            'fecha' => $fecha,
            'hora' => '10:00',
        ]), ['id' => $id]);

        $this->assertFlash('La cita ya está en esa fecha y hora.');
    }

    public function testRescheduleRechazaEmpalmeConOtraCita(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');
        $otroDentista = $this->crearDentista('Dr. Invitado');
        $otroSillon = $this->crearSillon('Sillón invitado', 2);
        $otraCita = $this->crearCita($fecha . ' 12:00:00', null, $this->providerId, $otroSillon);

        $dentista = $this->controller()->reschedule($this->formRequest([
            'fecha' => $fecha,
            'hora' => '12:00',
        ]), ['id' => $id]);
        $this->assertFlash('El dentista ya tiene otra cita que se empalma con ese horario.', 'error');

        self::$pdo->exec('DELETE FROM appointments WHERE id = ' . $otraCita);
        $this->crearCita($fecha . ' 12:00:00', null, $otroDentista, $this->chairId);
        $sillon = $this->controller()->reschedule($this->formRequest([
            'fecha' => $fecha,
            'hora' => '12:00',
        ]), ['id' => $id]);
        $this->assertFlash('El sillón seleccionado estará ocupado a esa hora.', 'error');
        $this->assertSame($fecha . ' 10:00:00', $this->fila('SELECT starts_at FROM appointments WHERE id = ?', [$id])['starts_at']);
    }

    public function testRescheduleRechazaDiaCerradoFueraDeHorarioYBloqueo(): void
    {
        $this->loginAs('admin');
        $id = $this->crearCita($this->proximoMartes('10:00:00'));

        $cerrado = $this->controller()->reschedule($this->formRequest([
            'fecha' => $this->domingo(),
            'hora' => '10:00',
        ]), ['id' => $id]);
        $this->assertFlash('El consultorio está cerrado ese día.', 'error');

        $fuera = $this->controller()->reschedule($this->formRequest([
            'fecha' => $this->fechaCita(),
            'hora' => '20:00',
        ]), ['id' => $id]);
        $this->assertFlash('La cita cae fuera del horario de atención', 'error');

        $fecha = $this->fechaCita();
        $this->insertarBloque($fecha . ' 15:00:00', $fecha . ' 16:00:00', $this->providerId, 'hard_block');
        $bloqueado = $this->controller()->reschedule($this->formRequest([
            'fecha' => $fecha,
            'hora' => '15:00',
        ]), ['id' => $id]);
        $this->assertFlash('El dentista no está disponible en ese horario', 'error');
    }

    public function testRescheduleMueveLaCitaConHistorialAuditoriaYRecordatorio(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');
        $this->insertarBloque($fecha . ' 14:00:00', $fecha . ' 16:00:00', $this->providerId);

        $response = $this->controller()->reschedule($this->formRequest([
            'fecha' => $fecha,
            'hora' => '14:00',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $this->assertFlash('Cita reprogramada al ' . date('d/m/Y', strtotime($fecha)) . ' a las 14:00.');
        $cita = $this->fila('SELECT * FROM appointments WHERE id = ?', [$id]);
        $this->assertSame($fecha . ' 14:00:00', $cita['starts_at']);
        $this->assertSame($fecha . ' 15:00:00', $cita['ends_at']);
        $this->assertSame('rescheduled', $cita['status']);

        $historial = $this->fila('SELECT * FROM appointment_status_history ORDER BY id DESC LIMIT 1');
        $this->assertSame('scheduled', $historial['from_status']);
        $this->assertSame('rescheduled', $historial['to_status']);
        $this->assertStringContainsString('Reprogramada: de ', (string) $historial['notes']);

        $auditoria = $this->auditoria('appointment_reschedule');
        $detalles = json_decode((string) $auditoria['details'], true);
        $this->assertSame($fecha . ' 10:00:00', $detalles['from']);
        $this->assertSame($fecha . ' 14:00:00', $detalles['to']);

        $this->assertSame(1, $this->contar('reminders'));
        $recordatorio = $this->fila('SELECT * FROM reminders WHERE appointment_id = ?', [$id]);
        $this->assertNotNull($recordatorio);
        $this->assertSame('pending', $recordatorio['status']);
        $this->assertSame('526441234567', $recordatorio['recipient_phone']);
        $this->assertStringStartsWith($fecha, $this->fila(
            'SELECT scheduled_at FROM reminders WHERE appointment_id = ?',
            [$id],
        )['scheduled_at']);
    }

    public function testRescheduleRecortaLaHoraMuertaQueQuedaAntesDelNuevoHorario(): void
    {
        $this->loginAs('admin');
        $fecha = $this->fechaCita();
        $id = $this->crearCita($fecha . ' 10:00:00');
        $this->insertarBloque($fecha . ' 13:30:00', $fecha . ' 14:30:00', $this->providerId);

        $response = $this->controller()->reschedule($this->formRequest([
            'fecha' => $fecha,
            'hora' => '14:00',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/dashboard?fecha=' . $fecha);
        $bloques = $this->filas('SELECT starts_at, ends_at FROM provider_blocks ORDER BY id');
        $this->assertCount(1, $bloques);
        $this->assertSame($fecha . ' 13:30:00', $bloques[0]['starts_at']);
        $this->assertSame($fecha . ' 14:00:00', $bloques[0]['ends_at']);
    }
}
