<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\AppointmentService;
use Dental\Services\ScheduleService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Validación de empalmes": reglas críticas de AppointmentService
 * (horario de atención, bloqueos y empalmes de dentista/sillón) contra una
 * BD de prueba recién migrada. Incluye la tarjeta "Bloqueo optimista":
 * AppointmentRepository rechaza escrituras con estatus esperado obsoleto
 * (dos sesiones que leyeron el mismo estatus). Si MySQL no está disponible,
 * la clase se omite y la suite restante sigue funcionando sin BD.
 */
final class AppointmentValidationTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static AppointmentRepository $repo;
    private static AppointmentService $service;
    private static int $provider1;
    private static int $provider2;
    private static int $chair1;
    private static int $chair2;
    private static int $patient;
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
        self::seed($pdo);

        self::$repo = new AppointmentRepository($pdo);
        self::$service = new AppointmentService(
            self::$repo,
            new ScheduleService(new SettingRepository($pdo), new ProviderBlockRepository($pdo)),
        );
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo !== null) {
            self::$pdo = null;
            $server = new PDO('mysql:host=127.0.0.1;connect_timeout=3', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $server->exec('DROP DATABASE IF EXISTS `' . self::DB . '`');
        }
    }

    /**
     * Fixtures sobre el horario por defecto (lun-vie 09:00-19:00, dom cerrado):
     * - lunes 19/10: A1 dentista1/sillón1 09:00-10:00, A2 dentista2/sillón2 11:00-12:00,
     *   A3 dentista1/sillón1 14:00-15:00 (cancelada).
     * - bloqueo del dentista2: martes 20/10 08:00-12:00; bloqueo global: miércoles 21/10.
     */
    private static function seed(PDO $pdo): void
    {
        $pdo->exec("INSERT INTO providers (name, type, is_active, created_at, updated_at)
                    VALUES ('Dentista Uno', 'internal', 1, NOW(), NOW())");
        self::$provider1 = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO providers (name, type, is_active, created_at, updated_at)
                    VALUES ('Dentista Dos', 'internal', 1, NOW(), NOW())");
        self::$provider2 = (int) $pdo->lastInsertId();

        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at)
                    VALUES ('Sillon 1', 1, 1, NOW(), NOW())");
        self::$chair1 = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at)
                    VALUES ('Sillon 2', 1, 2, NOW(), NOW())");
        self::$chair2 = (int) $pdo->lastInsertId();

        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Pac', 'Prueba', '555-0101', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();

        // El historial exige user_id válido (FK → users): usuario de pruebas.
        $pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                    VALUES ('Tester PHP', 'tester@phpunit.test', 'x', 'admin', 1, NOW(), NOW())");
        self::$user = (int) $pdo->lastInsertId();

        $insert = $pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, ?, NOW(), NOW())'
        );
        $insert->execute([self::$patient, self::$provider1, self::$chair1, '2026-10-19 09:00:00', '2026-10-19 10:00:00', 'scheduled']);
        $insert->execute([self::$patient, self::$provider2, self::$chair2, '2026-10-19 11:00:00', '2026-10-19 12:00:00', 'scheduled']);
        $insert->execute([self::$patient, self::$provider1, self::$chair1, '2026-10-19 14:00:00', '2026-10-19 15:00:00', 'cancelled']);

        $pdo->exec("INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
                    VALUES (" . self::$provider2 . ", '2026-10-20 08:00:00', '2026-10-20 12:00:00', 'Vacaciones', 'vacation', NOW(), NOW())");
        $pdo->exec("INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
                    VALUES (NULL, '2026-10-21 00:00:00', '2026-10-22 00:00:00', 'Feriado', 'holiday', NOW(), NOW())");
    }

    private function validate(string $startsAt, string $endsAt, ?int $provider = null, ?int $chair = null): ?string
    {
        return self::$service->validate(
            $provider ?? self::$provider1,
            $chair ?? self::$chair1,
            $startsAt,
            $endsAt,
        );
    }

    public function testCitaEnHuecoLibreEsValida(): void
    {
        $this->assertNull($this->validate('2026-10-19 16:00:00', '2026-10-19 17:00:00'));
    }

    public function testTopeExactoConCitaPreviaNoEsEmpalme(): void
    {
        // A1 termina a las 10:00; la nueva empieza a las 10:00.
        $this->assertNull($this->validate('2026-10-19 10:00:00', '2026-10-19 11:00:00'));
    }

    public function testCitaCanceladaNoGeneraEmpalme(): void
    {
        // A3 (14:00-15:00) está cancelada.
        $this->assertNull($this->validate('2026-10-19 14:30:00', '2026-10-19 15:00:00'));
    }

    public function testFinAntesDeInicioEsRechazada(): void
    {
        $err = $this->validate('2026-10-19 11:00:00', '2026-10-19 10:00:00');
        $this->assertNotNull($err);
        $this->assertStringContainsString('posterior a la hora de inicio', $err);
    }

    public function testDomingoCerradoEsRechazado(): void
    {
        $err = $this->validate('2026-10-18 10:00:00', '2026-10-18 11:00:00');
        $this->assertNotNull($err);
        $this->assertStringContainsString('cerrado', $err);
    }

    public function testFueraDeHorarioPorLaMananaEsRechazado(): void
    {
        $err = $this->validate('2026-10-19 07:00:00', '2026-10-19 08:00:00');
        $this->assertNotNull($err);
        $this->assertStringContainsString('fuera del horario', $err);
    }

    public function testFueraDeHorarioPorLaNocheEsRechazado(): void
    {
        // El horario lunes cierra a las 19:00.
        $err = $this->validate('2026-10-19 18:30:00', '2026-10-19 20:00:00');
        $this->assertNotNull($err);
        $this->assertStringContainsString('fuera del horario', $err);
    }

    public function testBloqueoDelDentistaEsRechazado(): void
    {
        $err = $this->validate('2026-10-20 10:00:00', '2026-10-20 11:00:00', self::$provider2, self::$chair2);
        $this->assertNotNull($err);
        $this->assertStringContainsString('no está disponible', $err);
    }

    public function testBloqueoGlobalAfectaATodos(): void
    {
        $err = $this->validate('2026-10-21 10:00:00', '2026-10-21 11:00:00', self::$provider1, self::$chair1);
        $this->assertNotNull($err);
        $this->assertStringContainsString('no está disponible', $err);
    }

    public function testEmpalmeDelMismoDentistaEsRechazado(): void
    {
        // Solapa con A1 (09:00-10:00) del mismo dentista; sillón 2 libre.
        $err = $this->validate('2026-10-19 09:30:00', '2026-10-19 10:30:00', self::$provider1, self::$chair2);
        $this->assertNotNull($err);
        $this->assertStringContainsString('empalma', $err);
    }

    public function testEmpalmeDelMismoSillonEsRechazado(): void
    {
        // Otro dentista, pero el sillón 1 está ocupado por A1.
        $err = $this->validate('2026-10-19 09:30:00', '2026-10-19 10:30:00', self::$provider2, self::$chair1);
        $this->assertNotNull($err);
        $this->assertStringContainsString('ocupado', $err);
    }

    public function testSolapePorLaIzquierdaEsRechazado(): void
    {
        // Empieza antes (10:30) y termina dentro de A2 (11:00-12:00).
        $err = $this->validate('2026-10-19 10:30:00', '2026-10-19 11:30:00', self::$provider2, self::$chair1);
        $this->assertNotNull($err);
        $this->assertStringContainsString('empalma', $err);
    }

    public function testSolapePorLaDerechaEsRechazado(): void
    {
        // Empieza dentro de A2 (11:30) y termina después (12:30).
        $err = $this->validate('2026-10-19 11:30:00', '2026-10-19 12:30:00', self::$provider2, self::$chair1);
        $this->assertNotNull($err);
        $this->assertStringContainsString('empalma', $err);
    }

    // ------------------------------------------------------------------
    // Bloqueo optimista: dos sesiones leen el mismo estatus y ambas
    // intentan escribir; solo la primera debe ganar.
    // Usa citas propias en viernes 23/10 para no tocar los fixtures.
    // ------------------------------------------------------------------

    public function testCambioDeEstatusConDatosObsoletosNoSeAplica(): void
    {
        $id = $this->insertAppointment('2026-10-23 09:00:00');

        $this->assertTrue(self::$repo->changeStatus($id, 'scheduled', 'confirmed', null, self::$user));

        // Otra sesión todavía cree 'scheduled': escritura obsoleta.
        $this->assertFalse(self::$repo->changeStatus($id, 'scheduled', 'cancelled', 'Desde otra sesión', self::$user));

        $this->assertSame('confirmed', $this->appointmentStatus($id));
        $this->assertSame(1, $this->historyCount($id));
    }

    public function testCambioDeEstatusConEstatusVigenteSiSeAplica(): void
    {
        $id = $this->insertAppointment('2026-10-23 11:00:00');

        $this->assertTrue(self::$repo->changeStatus($id, 'scheduled', 'confirmed', null, self::$user));
        $this->assertTrue(self::$repo->changeStatus($id, 'confirmed', 'cancelled', 'Cancelada tras confirmar', self::$user));

        $this->assertSame('cancelled', $this->appointmentStatus($id));
        $this->assertSame(2, $this->historyCount($id));
    }

    public function testReprogramacionConEstatusObsoletoNoSeAplica(): void
    {
        $id = $this->insertAppointment('2026-10-23 14:00:00');

        // Alguien más canceló la cita.
        $this->assertTrue(self::$repo->changeStatus($id, 'scheduled', 'cancelled', null, self::$user));

        // Reprogramar con el estatus viejo ('scheduled') debe rechazarse.
        $this->assertFalse(self::$repo->reschedule(
            $id,
            'scheduled',
            '2026-10-23 16:00:00',
            '2026-10-23 17:00:00',
            'Reprogramada desde otra sesión',
            self::$user,
        ));

        $row = self::$pdo->query('SELECT starts_at, status FROM appointments WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('2026-10-23 14:00:00', $row['starts_at']);
        $this->assertSame('cancelled', $row['status']);
        $this->assertSame(1, $this->historyCount($id));
    }

    /** Cita propia en viernes 23/10 (fuera de los fixtures). */
    private function insertAppointment(string $startsAt): int
    {
        $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + 3600);
        self::$pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, "scheduled", NOW(), NOW())'
        )->execute([self::$patient, self::$provider1, self::$chair1, $startsAt, $endsAt]);

        return (int) self::$pdo->lastInsertId();
    }

    private function appointmentStatus(int $appointmentId): string
    {
        $stmt = self::$pdo->prepare('SELECT status FROM appointments WHERE id = ?');
        $stmt->execute([$appointmentId]);

        return (string) $stmt->fetchColumn();
    }

    private function historyCount(int $appointmentId): int
    {
        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM appointment_status_history WHERE appointment_id = ?');
        $stmt->execute([$appointmentId]);

        return (int) $stmt->fetchColumn();
    }
}
