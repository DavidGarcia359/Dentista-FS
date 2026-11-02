<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ReportRepository;
use Dental\Repositories\TreatmentPlanRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * ReportRepository: ingresos, pacientes nuevos y tratamientos.
 */
final class ReportRepositoryTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static ReportRepository $reports;
    private static int $patientId;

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
        self::$reports = new ReportRepository($pdo);

        $patients = new PatientRepository($pdo);
        self::$patientId = $patients->create([
            'first_name' => 'Report',
            'last_name' => 'Test',
            'phone' => '6442223333',
            'email' => '',
            'birth_date' => '',
            'referred_by' => '',
            'notes' => '',
        ]);
    }

    protected function setUp(): void
    {
        self::$pdo->exec('DELETE FROM payments');
        self::$pdo->exec('DELETE FROM treatment_plan_items');
        self::$pdo->exec('DELETE FROM treatment_plans');
    }

    public function testIngresosPorDiaYMetodo(): void
    {
        $payments = new PaymentRepository(self::$pdo);
        $payments->create([
            'patient_id' => self::$patientId, 'appointment_id' => null, 'treatment_plan_id' => null,
            'amount' => 100.00, 'method' => 'cash', 'received_at' => '2026-10-15 10:00:00', 'notes' => null, 'user_id' => null,
        ]);
        $payments->create([
            'patient_id' => self::$patientId, 'appointment_id' => null, 'treatment_plan_id' => null,
            'amount' => 200.00, 'method' => 'cash', 'received_at' => '2026-10-15 11:00:00', 'notes' => null, 'user_id' => null,
        ]);
        $payments->create([
            'patient_id' => self::$patientId, 'appointment_id' => null, 'treatment_plan_id' => null,
            'amount' => 300.00, 'method' => 'transfer', 'received_at' => '2026-10-16 09:00:00', 'notes' => null, 'user_id' => null,
        ]);

        $rows = self::$reports->incomeByDay('2026-10-01', '2026-10-31');
        $this->assertCount(2, $rows, 'Dos días con ingresos');
        $this->assertSame('2026-10-15', $rows[0]['day']);
        $this->assertSame(300.00, (float) $rows[0]['total'], 'Día 15: 100+200=300');
        $this->assertSame(300.00, (float) $rows[0]['cash']);
        $this->assertSame(0.00, (float) $rows[0]['transfer']);

        $totals = self::$reports->incomeTotals('2026-10-01', '2026-10-31');
        $this->assertSame(600.00, (float) $totals['total']);
        $this->assertSame(300.00, (float) $totals['cash']);
        $this->assertSame(300.00, (float) $totals['transfer']);
        $this->assertSame(0.00, (float) $totals['card']);
        $this->assertSame(3, (int) $totals['payments_count']);
    }

    public function testPacientesNuevos(): void
    {
        $patients = new PatientRepository(self::$pdo);
        $patients->create([
            'first_name' => 'Nuevo', 'last_name' => 'Uno', 'phone' => '6440001111',
            'email' => '', 'birth_date' => '', 'referred_by' => '', 'notes' => '',
        ]);
        $patients->create([
            'first_name' => 'Nuevo', 'last_name' => 'Dos', 'phone' => '6440002222',
            'email' => '', 'birth_date' => '', 'referred_by' => '', 'notes' => '',
        ]);

        $total = self::$reports->newPatientsTotal('2000-01-01', '2999-12-31');
        $this->assertGreaterThanOrEqual(3, $total, 'Al menos los 3 pacientes de este test');

        $rows = self::$reports->newPatients('2000-01-01', '2999-12-31');
        $this->assertNotEmpty($rows);
    }

    public function testTratamientosCompletados(): void
    {
        $procedures = new ProcedureRepository(self::$pdo);
        $procId = $procedures->create([
            'name' => 'Blanqueamiento', 'category' => 'Estética',
            'default_duration_minutes' => 60, 'base_price' => 2000.00,
            'requires_deposit' => false, 'deposit_amount' => null,
        ]);

        $plans = new TreatmentPlanRepository(self::$pdo);
        $planId = $plans->create([
            'patient_id' => self::$patientId, 'provider_id' => null,
            'description' => 'Plan completado', 'notes' => null,
        ]);
        $plans->addItem($planId, $procId, null, 'Blanqueamiento', 2, 1000.00);
        $plans->recalcTotal($planId);
        $plans->updateStatus($planId, 'accepted');
        $plans->updateStatus($planId, 'completed');

        $rows = self::$reports->treatments('2000-01-01', '2999-12-31');
        $this->assertNotEmpty($rows);
        $found = null;
        foreach ($rows as $r) {
            if ($r['name'] === 'Blanqueamiento') {
                $found = $r;
                break;
            }
        }
        $this->assertNotNull($found, 'Blanqueamiento aparece en tratamientos');
        $this->assertSame(2, (int) $found['qty']);
        $this->assertSame(2000.00, (float) $found['revenue']);
    }
}
