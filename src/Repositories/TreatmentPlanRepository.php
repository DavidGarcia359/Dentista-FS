<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Presupuestos (treatment_plans) y sus partidas (treatment_plan_items).
 * La tabla vive en la BD real desde la era Laravel (soft deletes incluidos).
 */
final class TreatmentPlanRepository
{
    public const STATUSES = [
        'draft' => 'Borrador',
        'accepted' => 'Aceptado',
        'rejected' => 'Rechazado',
        'completed' => 'Completado',
        'cancelled' => 'Cancelado',
    ];

    public const TRANSITIONS = ['accepted', 'rejected', 'completed', 'cancelled'];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array{patient_id:int, provider_id:?int, description:?string, notes:?string} $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO treatment_plans (patient_id, provider_id, status, description, notes, total, created_at, updated_at)
             VALUES (?, ?, "draft", ?, ?, 0.00, NOW(), NOW())'
        );

        $stmt->execute([
            $data['patient_id'],
            $data['provider_id'] ?? null,
            $data['description'] ?? null,
            $data['notes'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function addItem(int $planId, ?int $procedureId, ?string $tooth, ?string $description, int $quantity, float $price): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO treatment_plan_items (treatment_plan_id, procedure_id, tooth, description, quantity, price, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );

        $stmt->execute([$planId, $procedureId, $tooth, $description, $quantity, $price]);

        return (int) $this->pdo->lastInsertId();
    }

    public function recalcTotal(int $planId): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(quantity * price), 0) FROM treatment_plan_items WHERE treatment_plan_id = ?'
        );
        $stmt->execute([$planId]);
        $total = (float) $stmt->fetchColumn();

        $upd = $this->pdo->prepare('UPDATE treatment_plans SET total = ?, updated_at = NOW() WHERE id = ?');
        $upd->execute([$total, $planId]);

        return $total;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tp.*, CONCAT(pt.first_name, " ", pt.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM treatment_plans tp
             LEFT JOIN patients pt ON pt.id = tp.patient_id
             LEFT JOIN providers pv ON pv.id = tp.provider_id
             WHERE tp.id = ? AND tp.deleted_at IS NULL'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function items(int $planId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tpi.*, pr.name AS procedure_name
             FROM treatment_plan_items tpi
             LEFT JOIN procedures pr ON pr.id = tpi.procedure_id
             WHERE tpi.treatment_plan_id = ?
             ORDER BY tpi.id'
        );
        $stmt->execute([$planId]);

        return $stmt->fetchAll();
    }

    /** Presupuestos de un paciente, más recientes primero. */
    public function forPatient(int $patientId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tp.*, CONCAT(pt.first_name, " ", pt.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM treatment_plans tp
             LEFT JOIN patients pt ON pt.id = tp.patient_id
             LEFT JOIN providers pv ON pv.id = tp.provider_id
             WHERE tp.patient_id = ? AND tp.deleted_at IS NULL
             ORDER BY tp.id DESC'
        );
        $stmt->execute([$patientId]);

        return $stmt->fetchAll();
    }

    /** Todos los presupuestos activos (no borrados), con paciente y dentista. */
    public function allActive(): array
    {
        $stmt = $this->pdo->query(
            'SELECT tp.*, CONCAT(pt.first_name, " ", pt.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM treatment_plans tp
             LEFT JOIN patients pt ON pt.id = tp.patient_id
             LEFT JOIN providers pv ON pv.id = tp.provider_id
             WHERE tp.deleted_at IS NULL
             ORDER BY tp.id DESC'
        );

        return $stmt->fetchAll();
    }

    /** Borra las partidas de un presupuesto (para reemplazar al editar). */
    public function clearItems(int $planId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM treatment_plan_items WHERE treatment_plan_id = ?');
        $stmt->execute([$planId]);
    }

    /** Cambia el estatus y sello de aceptación. */
    public function updateStatus(int $planId, string $status): void
    {
        if ($status === 'accepted') {
            $stmt = $this->pdo->prepare(
                'UPDATE treatment_plans SET status = ?, accepted_at = COALESCE(accepted_at, NOW()), updated_at = NOW() WHERE id = ?'
            );
        } else {
            $stmt = $this->pdo->prepare(
                'UPDATE treatment_plans SET status = ?, updated_at = NOW() WHERE id = ?'
            );
        }

        $stmt->execute([$status, $planId]);
    }

    /** Si el presupuesto está aceptado y está saldado, márcalo completado. */
    public function completeIfPaid(int $planId): bool
    {
        $plan = $this->find($planId);

        if ($plan === null || $plan['status'] !== 'accepted') {
            return false;
        }

        $payments = new PaymentRepository($this->pdo);
        $paid = $payments->sumForPlan($planId);
        $total = (float) $plan['total'];

        if ($paid + 0.001 >= $total) {
            $this->updateStatus($planId, 'completed');

            return true;
        }

        return false;
    }

    /** Borrado lógico con sus partidas. */
    public function softDelete(int $planId): void
    {
        $this->clearItems($planId);
        $stmt = $this->pdo->prepare('UPDATE treatment_plans SET deleted_at = NOW() WHERE id = ?');
        $stmt->execute([$planId]);
    }

    /**
     * Info de anticipo si alguna partida usa un procedimiento con requires_deposit.
     * Devuelve null cuando no se requiere anticipo.
     *
     * @return array{percent:int, amount:float}|null
     */
    public function depositInfo(int $planId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT MAX(pr.deposit_percent) AS max_percent
             FROM treatment_plan_items tpi
             JOIN procedures pr ON pr.id = tpi.procedure_id
             WHERE tpi.treatment_plan_id = ? AND pr.requires_deposit = 1'
        );
        $stmt->execute([$planId]);
        $percent = $stmt->fetchColumn();

        if ($percent === false || $percent === null || (int) $percent <= 0) {
            return null;
        }

        $plan = $this->find($planId);

        if ($plan === null) {
            return null;
        }

        $total = (float) $plan['total'];

        if ($total <= 0) {
            return null;
        }

        return [
            'percent' => (int) $percent,
            'amount' => round($total * (int) $percent / 100, 2),
        ];
    }
}
