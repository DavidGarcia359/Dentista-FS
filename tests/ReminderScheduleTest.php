<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ReminderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\ReminderRules;
use Dental\Services\ReminderService;
use Dental\Services\WhatsAppManualSender;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Pantalla Recordatorios pendientes de hoy": ReminderService
 * programa el recordatorio al agendar (regla configurable + teléfono
 * normalizado), conserva los enviados al reprogramar y solo muestra en
 * due() los pendientes vencidos de citas futuras activas. Si MySQL no
 * está disponible, la clase se omite y la suite restante sigue sin BD.
 */
final class ReminderScheduleTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static ReminderService $service;
    private static int $provider;
    private static int $chair;
    private static int $user;

    public static function setUpBeforeClass(): void
    {
        try {
            $server = new PDO(
                'mysql:host=127.0.0.1;connect_timeout=3;charset=utf8mb4',
                'root',
                '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\PDOException $e) {
            self::markTestSkipped('MySQL no disponible: ' . $e->getMessage());
        }

        $server->exec('DROP DATABASE IF EXISTS `' . self::DB . '`');
        $server->exec('CREATE DATABASE `' . self::DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=' . self::DB . ';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate();

        self::$pdo = $pdo;

        $pdo->exec("INSERT INTO providers (name, type, is_active, created_at, updated_at)
                    VALUES ('Dentista Recordatorios', 'internal', 1, NOW(), NOW())");
        self::$provider = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at)
                    VALUES ('Sillon R', 1, 1, NOW(), NOW())");
        self::$chair = (int) $pdo->lastInsertId();

        // user_id del recordatorio enviado apunta a usuarios (FK).
        $pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                    VALUES ('Tester Recordatorios', 'reminder@phpunit.test', 'x', 'admin', 1, NOW(), NOW())");
        self::$user = (int) $pdo->lastInsertId();

        self::$service = new ReminderService(new ReminderRepository($pdo), new SettingRepository($pdo), new WhatsAppManualSender());
    }

    public function testCitaDeLaMananaSeRecuerdaLaTardeAnterior(): void
    {
        $appointment = $this->makeAppointment('2026-12-21 11:00:00', '6441234567');

        self::$service->schedule($appointment, '6441234567', '2026-12-21 11:00:00');
        $row = $this->reminderFor($appointment);

        $this->assertNotNull($row);
        $this->assertSame('pending', $row['status']);
        $this->assertSame('2026-12-20 17:00:00', $row['scheduled_at']);
        $this->assertSame('526441234567', $row['recipient_phone']);
    }

    public function testCitaDeLaTardeSeRecuerdaLaMismaManana(): void
    {
        $appointment = $this->makeAppointment('2026-12-21 15:30:00', '6441234567');

        self::$service->schedule($appointment, '6441234567', '2026-12-21 15:30:00');
        $row = $this->reminderFor($appointment);

        $this->assertNotNull($row);
        $this->assertSame('2026-12-21 08:00:00', $row['scheduled_at']);
    }

    public function testUsaLasHorasConfiguradasEnElSetting(): void
    {
        $settings = new SettingRepository(self::$pdo);
        $settings->set('reminder_rule', json_encode([
            'cutoff_time' => '11:00',
            'previous_day_send_at' => '16:30',
            'same_day_send_at' => '09:15',
        ]));

        $morning = $this->makeAppointment('2026-12-22 10:00:00', '6441234567');
        self::$service->schedule($morning, '6441234567', '2026-12-22 10:00:00');
        $this->assertSame('2026-12-21 16:30:00', $this->reminderFor($morning)['scheduled_at']);

        // 11:00 ya es "desde el corte": mismo día a la hora de la mañana.
        $after = $this->makeAppointment('2026-12-22 11:00:00', '6441234567');
        self::$service->schedule($after, '6441234567', '2026-12-22 11:00:00');
        $this->assertSame('2026-12-22 09:15:00', $this->reminderFor($after)['scheduled_at']);

        $settings->set('reminder_rule', json_encode([
            'cutoff_time' => '12:00',
            'previous_day_send_at' => '17:00',
            'same_day_send_at' => '08:00',
        ]));
    }

    public function testTelefonoInvalidoNoCreaRecordatorio(): void
    {
        $appointment = $this->makeAppointment('2026-12-23 10:00:00', 'no-es-telefono');

        $created = self::$service->schedule($appointment, 'no-es-telefono', '2026-12-23 10:00:00');

        $this->assertNull($created);
        $this->assertNull($this->reminderFor($appointment));
    }

    public function testReprogramarConservaLosEnviados(): void
    {
        $appointment = $this->makeAppointment('2026-12-24 10:00:00', '6441234567');
        self::$service->schedule($appointment, '6441234567', '2026-12-24 10:00:00');

        $sent = $this->reminderFor($appointment);
        self::$service->markSent((int) $sent['id'], self::$user);

        self::$service->schedule($appointment, '6441234567', '2026-12-28 16:00:00');

        $stmt = self::$pdo->prepare('SELECT status, scheduled_at FROM reminders WHERE appointment_id = ? ORDER BY id');
        $stmt->execute([$appointment]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->assertCount(2, $rows);
        $this->assertSame('sent', $rows[0]['status']);
        $this->assertSame('pending', $rows[1]['status']);
        $this->assertSame('2026-12-28 08:00:00', $rows[1]['scheduled_at']);
    }

    public function testDueSoloMuestraPendientesVencidosDeCitasFuturasActivas(): void
    {
        // Vencido + cita futura activa => se muestra.
        $visible = $this->makeAppointment('2026-12-29 10:00:00', '6441234567');
        self::$service->schedule($visible, '6441234567', '2026-12-29 10:00:00');
        $this->makeDue((int) self::$pdo->query("SELECT id FROM reminders WHERE appointment_id = $visible")->fetchColumn());

        // Vencido pero la cita está cancelada => no se muestra.
        $cancelled = $this->makeAppointment('2026-12-29 11:00:00', '6441234567', 'cancelled');
        self::$service->schedule($cancelled, '6441234567', '2026-12-29 11:00:00');
        $this->makeDue((int) self::$pdo->query("SELECT id FROM reminders WHERE appointment_id = $cancelled")->fetchColumn());

        // Pendiente pero aún no toca enviarlo => no se muestra.
        $notYet = $this->makeAppointment('2026-12-30 10:00:00', '6441234567');
        self::$service->schedule($notYet, '6441234567', '2026-12-30 10:00:00');

        // Vencido pero la cita ya pasó => no se muestra.
        $past = $this->makeAppointment('2020-01-06 10:00:00', '6441234567');
        self::$service->schedule($past, '6441234567', '2020-01-06 10:00:00');
        $this->makeDue((int) self::$pdo->query("SELECT id FROM reminders WHERE appointment_id = $past")->fetchColumn());

        // Reprogramada: sigue activa en el futuro => sí se muestra.
        $rescheduled = $this->makeAppointment('2026-12-31 10:00:00', '6441234567');
        self::$service->schedule($rescheduled, '6441234567', '2026-12-31 10:00:00');
        $this->makeDue((int) self::$pdo->query("SELECT id FROM reminders WHERE appointment_id = $rescheduled")->fetchColumn());
        self::$pdo->exec("UPDATE appointments SET status = 'rescheduled' WHERE id = $rescheduled");

        $due = self::$service->due();

        $this->assertCount(2, $due);
        $dueIds = array_map(static fn (array $r): int => (int) $r['appointment_id'], $due);
        $this->assertContains($visible, $dueIds);
        $this->assertContains($rescheduled, $dueIds);
    }

    public function testRespuestaNoAsistirCancelaLaCita(): void
    {
        $appointment = $this->makeAppointment('2026-12-31 10:00:00', '6441234567');
        self::$service->schedule($appointment, '6441234567', '2026-12-31 10:00:00');
        $reminder = $this->reminderFor($appointment);

        self::$service->recordResponse((int) $reminder['id'], 'cannot_attend', null, self::$user);

        $repo = new AppointmentRepository(self::$pdo);
        $cancelled = $repo->changeStatus(
            $appointment,
            'scheduled',
            'cancelled',
            'El paciente indicó en el recordatorio que no asistirá.',
            self::$user,
        );

        $this->assertTrue($cancelled);
        $this->assertSame('cancelled', self::$pdo->query("SELECT status FROM appointments WHERE id = $appointment")->fetchColumn());
        $this->assertSame('cannot_attend', $this->reminderFor($appointment)['response']);

        // Con la cita cancelada, su recordatorio desaparece de la pantalla.
        $dueIds = array_map(static fn (array $r): int => (int) $r['appointment_id'], self::$service->due());
        $this->assertNotContains($appointment, $dueIds);
    }

    public function testRespuestaConfirmadaConservaLaCitaYLasNotas(): void
    {
        $appointment = $this->makeAppointment('2027-01-05 10:00:00', '6441234567');
        self::$service->schedule($appointment, '6441234567', '2027-01-05 10:00:00');
        $reminder = $this->reminderFor($appointment);

        self::$service->recordResponse((int) $reminder['id'], 'confirmed', "  Llamada a las 9  \n", self::$user);

        $this->assertSame('scheduled', self::$pdo->query("SELECT status FROM appointments WHERE id = $appointment")->fetchColumn());
        $stored = $this->reminderFor($appointment);
        $this->assertSame('confirmed', $stored['response']);
        $this->assertSame('Llamada a las 9', $stored['notes']);
        $this->assertSame(self::$user, (int) $stored['user_id']);
    }

    /** Crea paciente con teléfono y cita (status por defecto scheduled). */
    private function makeAppointment(string $startsAt, string $phone, string $status = 'scheduled'): int
    {
        self::$pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                          VALUES ('Pac', 'Recordatorio', " . self::$pdo->quote($phone) . ", NOW(), NOW())");
        $patient = (int) self::$pdo->lastInsertId();

        $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + 60 * 60);
        $stmt = self::$pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, ?, NOW(), NOW())'
        );
        $stmt->execute([$patient, self::$provider, self::$chair, $startsAt, $endsAt, $status]);

        return (int) self::$pdo->lastInsertId();
    }

    private function reminderFor(int $appointmentId): ?array
    {
        $stmt = self::$pdo->prepare('SELECT * FROM reminders WHERE appointment_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$appointmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** Fuerza "ya tocó enviar" sin depender de la hora real. */
    private function makeDue(int $reminderId): void
    {
        $stmt = self::$pdo->prepare("UPDATE reminders SET scheduled_at = '2026-01-01 00:00:00' WHERE id = ?");
        $stmt->execute([$reminderId]);
    }
}
