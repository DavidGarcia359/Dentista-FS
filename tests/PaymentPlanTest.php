<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\TreatmentPlanRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pagos y presupuestos: crear pago, saldo de plan, auto-completado
 * al saldar, borrado lógico.
 */
final class PaymentPlanTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static PaymentRepository $payments;
    private static TreatmentPlanRepository $plans;
    private static int $patientId;
    private static int $procedureId;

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
        self::$payments = new PaymentRepository($pdo);
        self::$plans = new TreatmentPlanRepository($pdo);

        $patients = new PatientRepository($pdo);
        self::$patientId = $patients->create([
            'first_name' => 'Plan',
            'last_name' => 'Test',
            'phone' => '6441112222',
            'email' => '',
            'birth_date' => '',
            'referred_by' => '',
            'notes' => '',
        ]);

        $procedures = new ProcedureRepository($pdo);
        self::$procedureId = $procedures->create([
            'name' => 'Limpieza',
            'category' => 'Prevención',
            'default_duration_minutes' => 45,
            'base_price' => 500.00,
            'requires_deposit' => false,
            'deposit_percent' => 50,
        ]);
    }

    protected function setUp(): void
    {
        self::$pdo->exec('DELETE FROM payments');
        self::$pdo->exec('DELETE FROM treatment_plan_items');
        self::$pdo->exec('DELETE FROM treatment_plans');
    }

    public function testCrearPlanConPartidasYTotal(): void
    {
        $planId = self::$plans->create([
            'patient_id' => self::$patientId,
            'provider_id' => null,
            'description' => 'Tratamiento integral',
            'notes' => null,
        ]);

        self::$plans->addItem($planId, self::$procedureId, '21', 'Limpieza', 1, 500.00);
        self::$plans->addItem($planId, self::$procedureId, null, 'Resina', 2, 450.00);

        $total = self::$plans->recalcTotal($planId);
        $this->assertSame(1400.00, $total, '500 + 2×450 = 1400');

        $plan = self::$plans->find($planId);
        $this->assertSame('draft', $plan['status']);
        $this->assertSame(1400.00, (float) $plan['total']);
    }

    public function testPagoParcialNoCompletaElPlan(): void
    {
        $planId = $this->crearPlanAceptado(1000.00);

        self::$payments->create([
            'patient_id' => self::$patientId,
            'appointment_id' => null,
            'treatment_plan_id' => $planId,
            'amount' => 500.00,
            'method' => 'cash',
            'received_at' => '2026-10-17 10:00:00',
            'notes' => 'Anticipo',
            'user_id' => null,
        ]);

        $this->assertSame(500.00, self::$payments->sumForPlan($planId));

        $completed = self::$plans->completeIfPaid($planId);
        $this->assertFalse($completed, 'Con solo la mitad no se completa');
        $this->assertSame('accepted', self::$plans->find($planId)['status']);
    }

    public function testPagoTotalCompletaElPlan(): void
    {
        $planId = $this->crearPlanAceptado(800.00);

        self::$payments->create([
            'patient_id' => self::$patientId,
            'appointment_id' => null,
            'treatment_plan_id' => $planId,
            'amount' => 800.00,
            'method' => 'transfer',
            'received_at' => '2026-10-17 11:00:00',
            'notes' => null,
            'user_id' => null,
        ]);

        $completed = self::$plans->completeIfPaid($planId);
        $this->assertTrue($completed);
        $this->assertSame('completed', self::$plans->find($planId)['status']);
    }

    public function testBorradoLogicoDePago(): void
    {
        $planId = $this->crearPlanAceptado(500.00);

        $payId = self::$payments->create([
            'patient_id' => self::$patientId,
            'appointment_id' => null,
            'treatment_plan_id' => $planId,
            'amount' => 500.00,
            'method' => 'card',
            'received_at' => '2026-10-17 12:00:00',
            'notes' => null,
            'user_id' => null,
        ]);

        $this->assertSame(500.00, self::$payments->sumForPlan($planId));

        self::$payments->softDelete($payId);

        $this->assertSame(0.00, self::$payments->sumForPlan($planId), 'Tras borrar, la suma es 0');
        $this->assertNull(self::$payments->find($payId), 'find ya no lo devuelve');
        $this->assertCount(0, self::$payments->forPatient(self::$patientId));
    }

    public function testPresupuestoNoAceptadoNoSeCompleta(): void
    {
        $planId = self::$plans->create([
            'patient_id' => self::$patientId,
            'provider_id' => null,
            'description' => null,
            'notes' => null,
        ]);
        self::$plans->addItem($planId, null, null, 'Extracción', 1, 600.00);
        self::$plans->recalcTotal($planId);
        // Sigue en draft (no aceptado).

        self::$payments->create([
            'patient_id' => self::$patientId,
            'appointment_id' => null,
            'treatment_plan_id' => $planId,
            'amount' => 600.00,
            'method' => 'cash',
            'received_at' => '2026-10-17 13:00:00',
            'notes' => null,
            'user_id' => null,
        ]);

        $this->assertFalse(self::$plans->completeIfPaid($planId));
        $this->assertSame('draft', self::$plans->find($planId)['status']);
    }

    public function testDepositoRequeridoEnProcedimientoConAnticipo(): void
    {
        // Crear procedimiento que requiere anticipo.
        $procedures = new ProcedureRepository(self::$pdo);
        $procId = $procedures->create([
            'name' => 'Blanqueamiento',
            'category' => 'Estética',
            'default_duration_minutes' => 60,
            'base_price' => 2000.00,
            'requires_deposit' => true,
            'deposit_percent' => 50,
        ]);

        $planId = self::$plans->create([
            'patient_id' => self::$patientId,
            'provider_id' => null,
            'description' => 'Blanqueamiento',
            'notes' => null,
        ]);
        self::$plans->addItem($planId, $procId, null, 'Blanqueamiento', 1, 2000.00);
        self::$plans->recalcTotal($planId);

        $info = self::$plans->depositInfo($planId);
        $this->assertNotNull($info, 'Procedimiento con requires_deposit genera anticipo');
        $this->assertSame(50, $info['percent']);
        $this->assertSame(1000.00, $info['amount'], '50% de $2000 = $1000');
    }

    public function testSinDepositoCuandoProcedimientoNoLoRequiere(): void
    {
        $planId = self::$plans->create([
            'patient_id' => self::$patientId,
            'provider_id' => null,
            'description' => null,
            'notes' => null,
        ]);
        // Procedimiento 1 = Consulta (requires_deposit = 0).
        self::$plans->addItem($planId, 1, null, 'Consulta', 1, 400.00);
        self::$plans->recalcTotal($planId);

        $this->assertNull(self::$plans->depositInfo($planId), 'Sin requires_deposit no hay anticipo');
    }

    // --- helpers ---

    private function crearPlanAceptado(float $total): int
    {
        $planId = self::$plans->create([
            'patient_id' => self::$patientId,
            'provider_id' => null,
            'description' => 'Plan ' . $total,
            'notes' => null,
        ]);
        self::$plans->addItem($planId, null, null, 'Partida', 1, $total);
        self::$plans->recalcTotal($planId);
        self::$plans->updateStatus($planId, 'accepted');

        return $planId;
    }
}

