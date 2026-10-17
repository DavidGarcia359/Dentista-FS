<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\AppointmentSeriesRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\AppointmentSeriesService;
use Dental\Services\AppointmentService;
use Dental\Services\ScheduleService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Series de citas mensuales": AppointmentSeriesService genera N
 * visitas mensuales (todo-o-nada, validando horario/bloqueos/empalmes de
 * cada visita antes de crear CUALQUIERA), ajusta el día al fin de mes
 * (31 → febrero) y cada visita queda como cita normal editable. Si MySQL
 * no está disponible, la clase se omite.
 */
final class AppointmentSeriesTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static AppointmentSeriesService $service;
    private static int $provider;
    private static int $chair;
    private static int $patient;
    private static int $procedure;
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
                    VALUES ('Dentista Serie', 'internal', 1, NOW(), NOW())");
        self::$provider = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at)
                    VALUES ('Sillon Serie', 1, 1, NOW(), NOW())");
        self::$chair = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Pac', 'Serie', '6441234567', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO procedures (name, category, default_duration_minutes, base_price, created_at, updated_at)
                    VALUES ('Ortodoncia', 'ortodoncia', 45, 0, NOW(), NOW())");
        self::$procedure = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                    VALUES ('Tester Serie', 'series@phpunit.test', 'x', 'admin', 1, NOW(), NOW())");
        self::$user = (int) $pdo->lastInsertId();

        $repo = new AppointmentRepository($pdo);
        $schedule = new ScheduleService(new SettingRepository($pdo), new ProviderBlockRepository($pdo));

        self::$service = new AppointmentSeriesService(
            new AppointmentSeriesRepository($pdo),
            $repo,
            new AppointmentService($repo, $schedule),
        );
    }

    public function testGeneraNMensualesConElMismoDentistaSillonYProcedimiento(): void
    {
        $result = self::$service->create($this->data(['fecha' => '2027-01-05', 'visits' => 3]));

        $this->assertNull($result['error']);
        $this->assertNotNull($result['series_id']);
        $this->assertCount(3, $result['visits']);

        $stmt = self::$pdo->prepare(
            'SELECT provider_id, chair_id, starts_at, duration_minutes, series_id
             FROM appointments WHERE series_id = ? ORDER BY starts_at'
        );
        $stmt->execute([$result['series_id']]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->assertCount(3, $rows);
        $this->assertSame(['2027-01-05 10:00:00', '2027-02-05 10:00:00', '2027-03-05 10:00:00'], array_column($rows, 'starts_at'));

        foreach ($rows as $row) {
            $this->assertSame(self::$provider, (int) $row['provider_id']);
            $this->assertSame(self::$chair, (int) $row['chair_id']);
            $this->assertSame(45, (int) $row['duration_minutes']);
        }

        // Cada visita lleva el procedimiento de la serie en el pivot.
        $pivot = self::$pdo->prepare(
            'SELECT COUNT(*) FROM appointment_procedure ap
             JOIN appointments a ON a.id = ap.appointment_id
             WHERE a.series_id = ? AND ap.procedure_id = ?'
        );
        $pivot->execute([$result['series_id'], self::$procedure]);
        $this->assertSame(3, (int) $pivot->fetchColumn());
    }

    public function testAjustaElDiaAlUltimoDelMes(): void
    {
        // 31 de enero de 2028 (lunes) → 29 de febrero (bisiesto) → 31 de marzo.
        $result = self::$service->create($this->data(['fecha' => '2028-01-31', 'visits' => 3]));

        $this->assertNull($result['error']);
        $starts = array_column($result['visits'], 'starts_at');
        $this->assertSame(['2028-01-31 10:00:00', '2028-02-29 10:00:00', '2028-03-31 10:00:00'], $starts);
    }

    public function testTodoONadaSiUnaVisitaEmpalma(): void
    {
        // Otra cita del dentista el día de la visita 2 (15 feb) a la misma hora.
        $other = $this->makeAppointment('2027-02-15 10:00:00', '2027-02-15 11:00:00');

        $beforeAppts = (int) self::$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
        $beforeSeries = (int) self::$pdo->query('SELECT COUNT(*) FROM appointment_series')->fetchColumn();
        $result = self::$service->create($this->data(['fecha' => '2027-01-15', 'visits' => 3]));

        $this->assertNotNull($result['error']);
        $this->assertStringContainsString('Visita 2', $result['error']);
        $this->assertStringContainsString('15/02/2027', $result['error']);
        $this->assertNull($result['series_id']);
        $this->assertSame([], $result['visits']);
        // Ni la serie ni las citas se crearon (solo existe la cita ajena).
        $this->assertSame($beforeAppts, (int) self::$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn());
        $this->assertSame($beforeSeries, (int) self::$pdo->query('SELECT COUNT(*) FROM appointment_series')->fetchColumn());

        $this->deleteAppointment($other);
    }

    public function testBloqueoDelDentistaAbortaLaSerie(): void
    {
        self::$pdo->prepare(
            'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
             VALUES (?, ?, ?, "Serie", "absence", NOW(), NOW())'
        )->execute([self::$provider, '2027-04-01 00:00:00', '2027-04-30 23:59:59']);

        $result = self::$service->create($this->data(['fecha' => '2027-03-20', 'visits' => 3]));

        $this->assertNotNull($result['error']);
        $this->assertStringContainsString('Visita 2', $result['error']);
        $this->assertStringContainsString('20/04/2027', $result['error']);

        self::$pdo->exec("DELETE FROM provider_blocks WHERE reason = 'Serie'");
    }

    public function testDomingoCerradoAbortaLaSerie(): void
    {
        // 2 de enero de 2027 es domingo; la visita 1 ya falla.
        $result = self::$service->create($this->data(['fecha' => '2027-01-03', 'visits' => 2]));

        $this->assertNotNull($result['error']);
        $this->assertStringContainsString('Visita 1', $result['error']);
    }

    public function testVisitasEditablesIndividualmente(): void
    {
        // Viernes 7 de mayo → lunes 7 de junio → miércoles 7 de julio.
        $result = self::$service->create($this->data(['fecha' => '2027-05-07', 'visits' => 3]));
        $this->assertNull($result['error']);

        $repo = new AppointmentRepository(self::$pdo);
        $second = (int) $result['visits'][1]['id'];

        // Reprogramar una visita no toca al resto y conserva la serie.
        $moved = $repo->reschedule($second, 'scheduled', '2027-05-11 11:00:00', '2027-05-11 11:45:00', 'Cambio de agenda', self::$user);
        $this->assertTrue($moved);

        $stmt = self::$pdo->prepare('SELECT starts_at, series_id FROM appointments WHERE id = ?');
        $stmt->execute([$second]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('2027-05-11 11:00:00', $row['starts_at']);
        $this->assertSame($result['series_id'], (int) $row['series_id']);

        // Las otras dos visitas siguen intactas.
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE series_id = ? AND id != ? AND starts_at IN ('2027-05-07 10:00:00', '2027-07-07 10:00:00')");
        $stmt->execute([$result['series_id'], $second]);
        $this->assertSame(2, (int) $stmt->fetchColumn());

        // Cancelar una visita no toca al resto.
        $this->assertTrue($repo->changeStatus((int) $result['visits'][0]['id'], 'scheduled', 'cancelled', 'El paciente no puede', self::$user));
        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM appointments WHERE series_id = ? AND status != \'cancelled\'');
        $stmt->execute([$result['series_id']]);
        $this->assertSame(2, (int) $stmt->fetchColumn());
    }

    public function testPosicionDeVisitaEnLaSerie(): void
    {
        $result = self::$service->create($this->data(['fecha' => '2027-07-06', 'visits' => 4]));
        $repo = new AppointmentRepository(self::$pdo);

        $second = $repo->seriesVisit((int) $result['series_id'], (int) $result['visits'][1]['id']);
        $this->assertSame(2, (int) $second['position']);
        $this->assertSame(4, (int) $second['total']);

        $last = $repo->seriesVisit((int) $result['series_id'], (int) $result['visits'][3]['id']);
        $this->assertSame(4, (int) $last['position']);
    }

    public function testRechazaParametrosInvalidosSinTocarLaBD(): void
    {
        $beforeAppts = (int) self::$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
        $beforeSeries = (int) self::$pdo->query('SELECT COUNT(*) FROM appointment_series')->fetchColumn();

        $this->assertNotNull(self::$service->create($this->data(['visits' => 0]))['error']);
        $this->assertNotNull(self::$service->create($this->data(['visits' => 99]))['error']);
        $this->assertNotNull(self::$service->create($this->data(['fecha' => 'no-fecha']))['error']);
        $this->assertNotNull(self::$service->create($this->data(['hora' => '25:99']))['error']);
        $this->assertNotNull(self::$service->create($this->data(['duration' => 5]))['error']);
        $this->assertNotNull(self::$service->create($this->data(['patient_id' => 0]))['error']);

        $this->assertSame($beforeAppts, (int) self::$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn());
        $this->assertSame($beforeSeries, (int) self::$pdo->query('SELECT COUNT(*) FROM appointment_series')->fetchColumn());
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function data(array $overrides = []): array
    {
        return $overrides + [
            'patient_id' => self::$patient,
            'provider_id' => self::$provider,
            'chair_id' => self::$chair,
            'procedure_id' => self::$procedure,
            'duration' => 45,
            'fecha' => '2027-01-05',
            'hora' => '10:00',
            'visits' => 3,
            'notes' => 'Ortodoncia mensual',
            'user_id' => self::$user,
        ];
    }

    private function makeAppointment(string $start, string $end): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, \'scheduled\', NOW(), NOW())'
        );
        $stmt->execute([self::$patient, self::$provider, self::$chair, $start, $end]);

        return (int) self::$pdo->lastInsertId();
    }

    private function deleteAppointment(int $id): void
    {
        $stmt = self::$pdo->prepare('DELETE FROM appointments WHERE id = ?');
        $stmt->execute([$id]);
    }
}
