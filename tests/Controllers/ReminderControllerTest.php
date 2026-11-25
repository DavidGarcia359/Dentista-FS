<?php

declare(strict_types=1);

namespace Tests\Controllers;

require_once __DIR__ . '/ControllerTestCase.php';

use Dental\Controllers\ReminderController;

/** Recordatorios: lista de pendientes, enlace wa.me y respuestas del paciente. */
final class ReminderControllerTest extends ControllerTestCase
{
    protected const DB = 'dentista_fs_phpunit_reminder';

    private function controller(): ReminderController
    {
        return $this->makeController('Reminder');
    }

    private function crearRecordatorio(
        string $phone = '6441234567',
        string $status = 'pending',
        ?int $appointmentId = null,
        ?string $scheduledAt = null,
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO reminders
                (appointment_id, scheduled_at, status, channel, recipient_phone, user_id, created_at, updated_at)
             VALUES (?, ?, ?, \'whatsapp\', ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $appointmentId ?? $this->crearCita(date('Y-m-d', strtotime('+1 day')) . ' 10:00:00'),
            $scheduledAt ?? date('Y-m-d H:i:s', strtotime('-1 hour')),
            $status,
            $phone,
            $this->adminId,
        ]);

        return (int) self::$pdo->lastInsertId();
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

    public function testSendYRespondRechazanRolSinPermiso(): void
    {
        $this->loginAs('viewer');
        $id = $this->crearRecordatorio();

        $this->assertForbidden($this->controller()->send($this->formRequest(), ['id' => $id]));
        $this->assertForbidden($this->controller()->respond($this->formRequest(['response' => 'confirmed']), ['id' => $id]));
        $this->assertSame('pending', $this->fila('SELECT status FROM reminders WHERE id = ?', [$id])['status']);
        $this->assertNull($this->fila('SELECT response FROM reminders WHERE id = ?', [$id])['response']);
    }

    public function testIndexListaRecordatoriosVencidos(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio();
        $citaId = (int) self::$pdo->query('SELECT appointment_id FROM reminders WHERE id = ' . $id)->fetchColumn();
        self::$pdo->prepare('INSERT INTO appointment_procedure (appointment_id, procedure_id) VALUES (?, ?)')
            ->execute([$citaId, $this->procedureId]);

        $response = $this->controller()->index($this->request([], [], 'GET'));

        $this->assertOk($response);
        $this->assertStringContainsString('Recordatorios pendientes', $response->body());
        $this->assertStringContainsString('Ana Pérez', $response->body());
        $this->assertStringContainsString('Consulta general', $response->body());
    }

    public function testSendRechazaTokenCsrfInvalido(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio();

        $response = $this->controller()->send($this->request(['_token' => 'falso']), ['id' => $id]);

        $this->assertSame(419, $response->status());
        $this->assertSame('pending', $this->fila('SELECT status FROM reminders WHERE id = ?', [$id])['status']);
    }

    public function testSendMuestra404CuandoNoExiste(): void
    {
        $this->loginAs('admin');
        $response = $this->controller()->send($this->formRequest(), ['id' => 999999]);

        $this->assertSame(404, $response->status());
        $this->assertSame('Recordatorio no encontrado.', $response->body());
    }

    public function testSendRechazaRecordatorioYaEnviado(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio('6441234567', 'sent');

        $response = $this->controller()->send($this->formRequest(), ['id' => $id]);

        $this->assertRedirect($response, '/recordatorios');
        $this->assertFlash('Este recordatorio ya fue enviado.', 'error');
    }

    public function testSendRechazaTelefonoInvalido(): void
    {
        $this->loginAs('admin');
        (new \Dental\Repositories\SettingRepository(self::$pdo))
            ->set('appointment_policy', 'Avisar con anticipación.');
        $id = $this->crearRecordatorio('no-es-telefono');

        $response = $this->controller()->send($this->formRequest(), ['id' => $id]);

        $this->assertRedirect($response, '/recordatorios');
        $this->assertFlash('El paciente no tiene teléfono válido para WhatsApp.', 'error');
        $this->assertSame('pending', $this->fila('SELECT status FROM reminders WHERE id = ?', [$id])['status']);
    }

    public function testSendAbreWhatsappYMarcaComoEnviado(): void
    {
        $this->loginAs('admin');
        (new \Dental\Repositories\SettingRepository(self::$pdo))
            ->set('appointment_policy', 'Avisar con anticipación.');
        $id = $this->crearRecordatorio();

        $response = $this->controller()->send($this->formRequest(), ['id' => $id]);

        $this->assertSame(302, $response->status());
        $this->assertStringStartsWith('https://wa.me/52', $response->headers()['Location'] ?? '');
        $fila = $this->fila('SELECT * FROM reminders WHERE id = ?', [$id]);
        $this->assertSame('sent', $fila['status']);
        $this->assertNotNull($fila['sent_at']);
        $this->assertSame($this->adminId, (int) $fila['user_id']);
    }

    public function testRespondRechazaTokenCsrfInvalidoY404(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio();

        $sinToken = $this->controller()->respond($this->request(['_token' => 'falso']), ['id' => $id]);
        $this->assertSame(419, $sinToken->status());

        $noExiste = $this->controller()->respond($this->formRequest(), ['id' => 999999]);
        $this->assertSame(404, $noExiste->status());
        $this->assertSame('Recordatorio no encontrado.', $noExiste->body());
    }

    public function testRespondValidaRespuestaYLongitudDeNotas(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio();

        $invalida = $this->controller()->respond($this->formRequest(['response' => 'rara']), ['id' => $id]);
        $this->assertRedirect($invalida, '/recordatorios');
        $this->assertFlash('Respuesta no válida.', 'error');

        $largas = $this->controller()->respond($this->formRequest([
            'response' => 'confirmed',
            'notes' => str_repeat('a', 501),
        ]), ['id' => $id]);
        $this->assertRedirect($largas, '/recordatorios');
        $this->assertFlash('Las notas no pueden pasar de 500 caracteres.', 'error');
    }

    public function testRespondRegistraConfirmacionYReprogramacion(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio();

        $confirmo = $this->controller()->respond($this->formRequest([
            'response' => 'confirmed',
            'notes' => '  Todo correcto  ',
        ]), ['id' => $id]);
        $this->assertRedirect($confirmo, '/recordatorios');
        $this->assertFlash('Respuesta registrada: Confirmó.');
        $fila = $this->fila('SELECT * FROM reminders WHERE id = ?', [$id]);
        $this->assertSame('confirmed', $fila['response']);
        $this->assertSame('Todo correcto', $fila['notes']);

        $reprogramo = $this->controller()->respond($this->formRequest(['response' => 'rescheduled']), ['id' => $id]);
        $this->assertRedirect($reprogramo, '/recordatorios');
        $this->assertFlash('Respuesta registrada: Reprogramó.');
        $this->assertSame('rescheduled', $this->fila('SELECT response FROM reminders WHERE id = ?', [$id])['response']);
    }

    public function testRespondNoAsistiraCancelaLaCita(): void
    {
        $this->loginAs('admin');
        $citaId = $this->crearCita(date('Y-m-d', strtotime('+1 day')) . ' 10:00:00');
        $id = $this->crearRecordatorio('6441234567', 'pending', $citaId);

        $response = $this->controller()->respond($this->formRequest(['response' => 'cannot_attend']), ['id' => $id]);

        $this->assertRedirect($response, '/recordatorios');
        $this->assertFlash('Respuesta registrada: No asistirá (la cita se canceló).');
        $this->assertSame('cancelled', $this->fila('SELECT status FROM appointments WHERE id = ?', [$citaId])['status']);
        $this->assertSame('cannot_attend', $this->fila('SELECT response FROM reminders WHERE id = ?', [$id])['response']);
    }

    public function testRespondGuardaNotasVaciasComoNull(): void
    {
        $this->loginAs('admin');
        $id = $this->crearRecordatorio();

        $response = $this->controller()->respond($this->formRequest([
            'response' => 'confirmed',
            'notes' => '   ',
        ]), ['id' => $id]);

        $this->assertRedirect($response, '/recordatorios');
        $this->assertSame('confirmed', $this->fila('SELECT response FROM reminders WHERE id = ?', [$id])['response']);
        $this->assertNull($this->fila('SELECT notes FROM reminders WHERE id = ?', [$id])['notes']);
    }
}
