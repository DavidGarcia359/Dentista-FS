<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Services\AvailabilityService;
use Dental\Services\ScheduleService;
use Dental\Repositories\SettingRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Buscador de disponibilidad": AvailabilityService calcula huecos
 * [inicio, fin) respetando horario de atención, bloqueos (global y del
 * dentista), empalmes de dentista y sillones ocupados (2 sillones ⇒ siempre
 * se propone un sillón libre concreto). Dentista 0 = cualquier activo.
 * Si MySQL no está disponible, la clase se omite.
 */
final class AvailabilityServiceTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static AvailabilityService $service;
    private static int $alpha;
    private static int $beta;
    private static int $chair1;
    private static int $chair2;
    private static int $patient;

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

        // ORDER BY name ⇒ Alpha antes que Beta en la lista de candidatos.
        foreach (['Dentista Alpha', 'Dentista Beta'] as $name) {
            $stmt = $pdo->prepare('INSERT INTO providers (name, type, is_active, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())');
            $stmt->execute([$name, 'internal']);
        }
        self::$alpha = (int) $pdo->query("SELECT id FROM providers WHERE name = 'Dentista Alpha'")->fetchColumn();
        self::$beta = (int) $pdo->query("SELECT id FROM providers WHERE name = 'Dentista Beta'")->fetchColumn();

        foreach ([['Sillon Uno', 1], ['Sillon Dos', 2]] as [$name, $sort]) {
            $stmt = $pdo->prepare('INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES (?, 1, ?, NOW(), NOW())');
            $stmt->execute([$name, $sort]);
        }
        self::$chair1 = (int) $pdo->query("SELECT id FROM chairs WHERE name = 'Sillon Uno'")->fetchColumn();
        self::$chair2 = (int) $pdo->query("SELECT id FROM chairs WHERE name = 'Sillon Dos'")->fetchColumn();

        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Pac', 'Buscador', '6441234567', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();

        self::$service = new AvailabilityService(
            new ScheduleService(new SettingRepository($pdo), new ProviderBlockRepository($pdo)),
            new AppointmentRepository($pdo),
            new ProviderRepository($pdo),
            new ChairRepository($pdo),
            new ProviderBlockRepository($pdo),
        );
    }

    public function testAgendaVaciaOfreceHuecosDesdeLaApertura(): void
    {
        $slots = self::$service->search('2026-12-07', '2026-12-07', 30, 0);

        $this->assertNotEmpty($slots);
        $this->assertSame('2026-12-07', $slots[0]['fecha']);
        $this->assertSame('09:00', $slots[0]['hora']);
        $this->assertSame(self::$alpha, $slots[0]['provider_id']);
        $this->assertSame(self::$chair1, $slots[0]['chair_id']);
        // 09:00–18:30 cada 30 min = 20 huecos por dentista × 2 dentistas.
        $this->assertCount(40, $slots);
        // Todos terminan dentro del horario (19:00) y duran 30 min.
        foreach ($slots as $slot) {
            $this->assertSame(30, $slot['duration']);
            $this->assertLessThanOrEqual('2026-12-07 19:00:00', $slot['end']);
        }
    }

    public function testEmpalmeConCitaQuitaSoloLosHuecosDelDentista(): void
    {
        // 2026-12-08 (martes): Alpha ocupado 09:00–10:00 en el sillón 1.
        $this->makeAppointment(self::$alpha, self::$chair1, '2026-12-08 09:00:00', '2026-12-08 10:00:00');

        $slots = self::$service->search('2026-12-08', '2026-12-08', 30, 0);

        foreach ($slots as $slot) {
            if ($slot['provider_id'] === self::$alpha) {
                $this->assertGreaterThanOrEqual('10:00', $slot['hora']);
            }
        }

        // A las 09:00 sigue habiendo hueco, pero con el otro dentista y el sillón libre.
        $nine = array_values(array_filter($slots, static fn (array $s): bool => $s['hora'] === '09:00'));
        $this->assertCount(1, $nine);
        $this->assertSame(self::$beta, $nine[0]['provider_id']);
        $this->assertSame(self::$chair2, $nine[0]['chair_id']);
    }

    public function testAmbosSillonesOcupadosSinHuecoParaNadie(): void
    {
        // 2026-12-09 (miércoles): cada dentista con su sillón a las 09:00.
        $this->makeAppointment(self::$alpha, self::$chair1, '2026-12-09 09:00:00', '2026-12-09 10:00:00');
        $this->makeAppointment(self::$beta, self::$chair2, '2026-12-09 09:00:00', '2026-12-09 10:00:00');

        $slots = self::$service->search('2026-12-09', '2026-12-09', 30, 0);

        $this->assertSame([], array_values(array_filter($slots, static fn (array $s): bool => $s['hora'] === '09:00')));
        // A las 10:00 vuelve a haber espacio.
        $ten = array_values(array_filter($slots, static fn (array $s): bool => $s['hora'] === '10:00'));
        $this->assertCount(2, $ten);
    }

    public function testBloqueoGlobalSinHuecosEseDia(): void
    {
        // 2026-12-10 (jueves): bloqueo global todo el día.
        $this->makeBlock(null, '2026-12-10 00:00:00', '2026-12-10 23:59:59');

        $this->assertSame([], self::$service->search('2026-12-10', '2026-12-10', 30, 0));
    }

    public function testBloqueoDelDentistaQuitaSoloLosSuyos(): void
    {
        // 2026-12-11 (viernes): Alpha de vacaciones todo el día.
        $this->makeBlock(self::$alpha, '2026-12-11 00:00:00', '2026-12-11 23:59:59');

        $slots = self::$service->search('2026-12-11', '2026-12-11', 30, 0);

        $this->assertNotEmpty($slots);

        foreach ($slots as $slot) {
            $this->assertSame(self::$beta, $slot['provider_id']);
        }
    }

    public function testDomingoCerradoSinHuecos(): void
    {
        $this->assertSame([], self::$service->search('2026-12-06', '2026-12-06', 30, 0));
    }

    public function testDuracionNoCruzaElCierreDelSabado(): void
    {
        // 2026-12-05 (sábado): cierra 14:00; con 90 min el último inicio es 12:30.
        $slots = self::$service->search('2026-12-05', '2026-12-05', 90, 0);

        $this->assertNotEmpty($slots);

        $horas = array_map(static fn (array $s): string => $s['hora'], $slots);
        $this->assertSame('09:00', min($horas));
        $this->assertSame('12:30', max($horas));
        $this->assertSame([], array_values(array_filter($horas, static fn (string $h): bool => $h > '12:30')));
        // 09:00…12:30 cada 30 min = 8 inicios × 2 dentistas.
        $this->assertCount(16, $slots);

        foreach ($slots as $slot) {
            $this->assertSame(90, $slot['duration']);
            $this->assertLessThanOrEqual('2026-12-05 14:00:00', $slot['end']);
        }
    }

    public function testDentistaEspecificoSoloListaEse(): void
    {
        $slots = self::$service->search('2026-12-14', '2026-12-14', 30, self::$beta);

        $this->assertNotEmpty($slots);

        foreach ($slots as $slot) {
            $this->assertSame(self::$beta, $slot['provider_id']);
        }

        // Sin dentistas activos que coincidan no hay nada.
        $this->assertSame([], self::$service->search('2026-12-14', '2026-12-14', 30, 9999));
    }

    public function testCitaCanceladaNoOcupaHueco(): void
    {
        // 2026-12-15 (martes): cita cancelada de Alpha 09:00–10:00 no bloquea.
        $this->makeAppointment(self::$alpha, self::$chair1, '2026-12-15 09:00:00', '2026-12-15 10:00:00', 'cancelled');

        $slots = self::$service->search('2026-12-15', '2026-12-15', 30, self::$alpha);
        $nine = array_values(array_filter($slots, static fn (array $s): bool => $s['hora'] === '09:00'));

        $this->assertCount(1, $nine);
        $this->assertSame(self::$chair1, $nine[0]['chair_id']);
    }

    public function testRangoInvalidoOInvertidoSinHuecos(): void
    {
        $this->assertSame([], self::$service->search('no-fecha', '2026-12-07', 30, 0));
        $this->assertSame([], self::$service->search('2026-12-08', '2026-12-07', 30, 0));
    }

    private function makeAppointment(int $provider, int $chair, string $start, string $end, string $status = 'scheduled'): void
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, ?, NOW(), NOW())'
        );
        $stmt->execute([self::$patient, $provider, $chair, $start, $end, $status]);
    }

    private function makeBlock(?int $provider, string $start, string $end): void
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
             VALUES (?, ?, ?, "Buscador", "block", NOW(), NOW())'
        );
        $stmt->execute([$provider, $start, $end]);
    }
}
