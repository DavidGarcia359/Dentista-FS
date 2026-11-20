<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Controllers\Api\ReminderApiController;
use Dental\Core\Migrator;
use Dental\Core\Request;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\ReminderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\ReminderService;
use Dental\Services\WhatsAppManualSender;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas de integración para los endpoints de automatización n8n + WAHA + Gemini:
 * - GET /api/reminders/due
 * - POST /api/reminders/status
 */
final class ReminderApiControllerTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';
    private const API_KEY = 'test_n8n_secret_key_999';

    private static ?PDO $pdo = null;
    private static ReminderService $service;
    private static ReminderApiController $controller;
    private static int $provider;
    private static int $chair;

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
                    VALUES ('Dra. Automatización', 'internal', 1, NOW(), NOW())");
        self::$provider = (int) $pdo->lastInsertId();

        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at)
                    VALUES ('Sillón API', 1, 1, NOW(), NOW())");
        self::$chair = (int) $pdo->lastInsertId();

        self::$service = new ReminderService(
            new ReminderRepository($pdo),
            new SettingRepository($pdo),
            new WhatsAppManualSender(),
        );

        self::$controller = new ReminderApiController(
            self::$service,
            new AppointmentRepository($pdo),
            self::API_KEY,
        );
    }

    public function testRechazaPeticionSinApiKeyOConApiKeyIncorrecta(): void
    {
        $reqNoKey = new Request('GET', '/api/reminders/due');
        $resNoKey = self::$controller->due($reqNoKey);
        $this->assertSame(401, $resNoKey->status());

        $reqBadKey = new Request('GET', '/api/reminders/due', [], [], ['X-Api-Key' => 'clave_falsa']);
        $resBadKey = self::$controller->due($reqBadKey);
        $this->assertSame(401, $resBadKey->status());
    }

    public function testDueDevuelveJsonConTelefonoChatIdYMensajeRenderizado(): void
    {
        self::$pdo->exec('DELETE FROM reminders');
        self::$pdo->exec('DELETE FROM appointments');

        $apptId = $this->makeAppointment('2026-12-20 10:30:00', '6441112233', 'María API');
        $remId = self::$service->schedule($apptId, '6441112233', '2026-12-20 10:30:00');
        $this->assertNotNull($remId);

        // Forzar vencimiento para que aparezca en due()
        self::$pdo->exec("UPDATE reminders SET scheduled_at = '2026-01-01 08:00:00' WHERE id = " . (int) $remId);

        $req = new Request('GET', '/api/reminders/due', [], [], ['X-Api-Key' => self::API_KEY]);
        $res = self::$controller->due($req);

        $this->assertSame(200, $res->status());
        $data = json_decode($res->body(), true);
        $this->assertTrue($data['ok']);
        $this->assertSame(1, $data['count']);
        $this->assertSame($remId, $data['items'][0]['reminder_id']);
        $this->assertSame('526441112233', $data['items'][0]['phone']);
        $this->assertSame('5216441112233@c.us', $data['items'][0]['chat_id']);
        $this->assertStringContainsString('María API', $data['items'][0]['message']);
        $this->assertStringContainsString('Dra. Automatización', $data['items'][0]['message']);
    }

    public function testUpdateStatusMarcaRecordatorioComoEnviado(): void
    {
        $apptId = $this->makeAppointment('2026-12-21 12:00:00', '6442223344', 'Carlos WAHA');
        $remId = self::$service->schedule($apptId, '6442223344', '2026-12-21 12:00:00');

        $req = new Request(
            'POST',
            '/api/reminders/status',
            [],
            ['reminder_id' => $remId, 'status' => 'sent'],
            ['X-Api-Key' => self::API_KEY],
        );
        $res = self::$controller->updateStatus($req);

        $this->assertSame(200, $res->status());
        $data = json_decode($res->body(), true);
        $this->assertTrue($data['ok']);
        $this->assertTrue($data['updated']);

        $statusInDb = self::$pdo->query("SELECT status FROM reminders WHERE id = " . (int) $remId)->fetchColumn();
        $this->assertSame('sent', $statusInDb);
    }

    public function testRespuestaCannotAttendPorTelefonoWahaCancelaLaCitaAutomaticamente(): void
    {
        $apptId = $this->makeAppointment('2026-12-22 16:00:00', '6449998877', 'Laura Gemini');
        $remId = self::$service->schedule($apptId, '6449998877', '2026-12-22 16:00:00');
        self::$service->markSent((int) $remId, null);

        // WAHA en México suele enviar 521 + 10 dígitos + @c.us
        $req = new Request(
            'POST',
            '/api/reminders/status',
            [],
            [
                'phone' => '5216449998877@c.us',
                'response' => 'cannot_attend',
                'notes' => 'WhatsApp: Disculpe doctora, no voy a poder asistir mañana.',
            ],
            ['X-Api-Key' => self::API_KEY],
        );
        $res = self::$controller->updateStatus($req);

        $this->assertSame(200, $res->status());
        $data = json_decode($res->body(), true);
        $this->assertTrue($data['ok']);
        $this->assertTrue($data['appointment_cancelled']);

        $apptStatus = self::$pdo->query("SELECT status FROM appointments WHERE id = $apptId")->fetchColumn();
        $this->assertSame('cancelled', $apptStatus);

        $remResponse = self::$pdo->query("SELECT response FROM reminders WHERE id = " . (int) $remId)->fetchColumn();
        $this->assertSame('cannot_attend', $remResponse);
    }

    public function testRespuestaConfirmedPorTelefonoConfirmaLaCitaAutomaticamente(): void
    {
        $apptId = $this->makeAppointment('2026-12-23 11:00:00', '6445556677', 'Pedro Confirmado');
        $remId = self::$service->schedule($apptId, '6445556677', '2026-12-23 11:00:00');
        self::$service->markSent((int) $remId, null);

        $req = new Request(
            'POST',
            '/api/reminders/status',
            [],
            [
                'phone' => '526445556677@c.us',
                'response' => 'confirmed',
                'notes' => 'WhatsApp: Sí confirmo mi asistencia, gracias.',
            ],
            ['X-Api-Key' => self::API_KEY],
        );
        $res = self::$controller->updateStatus($req);

        $this->assertSame(200, $res->status());
        $data = json_decode($res->body(), true);
        $this->assertTrue($data['ok']);
        $this->assertTrue($data['appointment_confirmed']);

        $apptStatus = self::$pdo->query("SELECT status FROM appointments WHERE id = $apptId")->fetchColumn();
        $this->assertSame('confirmed', $apptStatus);
    }

    private function makeAppointment(string $startsAt, string $phone, string $fullName): int
    {
        $parts = explode(' ', $fullName, 2);
        $first = $parts[0];
        $last = $parts[1] ?? 'Test';

        $stmtP = self::$pdo->prepare(
            'INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
             VALUES (?, ?, ?, NOW(), NOW())'
        );
        $stmtP->execute([$first, $last, $phone]);
        $patientId = (int) self::$pdo->lastInsertId();

        $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + 3600);
        $stmtA = self::$pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, \'scheduled\', NOW(), NOW())'
        );
        $stmtA->execute([$patientId, self::$provider, self::$chair, $startsAt, $endsAt]);

        return (int) self::$pdo->lastInsertId();
    }
}
