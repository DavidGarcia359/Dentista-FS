<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Pagos del consultorio: efectivo, transferencia o tarjeta.
 * La tabla vive en la BD real desde la era Laravel (soft deletes incluidos).
 */
final class PaymentRepository
{
    public const METHODS = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'card' => 'Tarjeta'];
    public const MAX_AMOUNT = 1000000;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array{patient_id:int, appointment_id:?int, treatment_plan_id:?int, amount:float, method:string, received_at:string, notes:?string, user_id:?int} $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );

        $stmt->execute([
            $data['patient_id'],
            $data['appointment_id'] ?? null,
            $data['treatment_plan_id'] ?? null,
            $data['amount'],
            $data['method'],
            $data['received_at'],
            $data['notes'] ?? null,
            $data['user_id'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, u.name AS user_name,
                    CONCAT(pt.first_name, " ", pt.last_name) AS patient_name
             FROM payments p
             LEFT JOIN users u ON u.id = p.user_id
             LEFT JOIN patients pt ON pt.id = p.patient_id
             WHERE p.id = ? AND p.deleted_at IS NULL'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** Pagos de un paciente, más recientes primero. */
    public function forPatient(int $patientId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, u.name AS user_name
             FROM payments p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.patient_id = ? AND p.deleted_at IS NULL
             ORDER BY p.received_at DESC, p.id DESC'
        );
        $stmt->execute([$patientId]);

        return $stmt->fetchAll();
    }

    /** Pagos ligados a un presupuesto. */
    public function forPlan(int $planId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, u.name AS user_name
             FROM payments p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.treatment_plan_id = ? AND p.deleted_at IS NULL
             ORDER BY p.received_at DESC, p.id DESC'
        );
        $stmt->execute([$planId]);

        return $stmt->fetchAll();
    }

    /** Pagos ligados a una cita específica. */
    public function forAppointment(int $appointmentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, u.name AS user_name
             FROM payments p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.appointment_id = ? AND p.deleted_at IS NULL
             ORDER BY p.received_at DESC, p.id DESC'
        );
        $stmt->execute([$appointmentId]);

        return $stmt->fetchAll();
    }

    /** Suma de pagos no eliminados de un presupuesto. */
    public function sumForPlan(int $planId): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM payments
             WHERE treatment_plan_id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$planId]);

        return (float) $stmt->fetchColumn();
    }

    /** Suma de pagos no eliminados de un paciente (todo concepto). */
    public function sumForPatient(int $patientId): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM payments
             WHERE patient_id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$patientId]);

        return (float) $stmt->fetchColumn();
    }

    /** Borrado lógico (la bitácora debe registrar el importe antes). */
    public function softDelete(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE payments SET deleted_at = NOW() WHERE id = ?'
        );
        $stmt->execute([$id]);
    }

    /** Historial global de pagos (más recientes primero). */
    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 200): array
    {
        $sql = 'SELECT p.id, p.patient_id, p.amount, p.method, p.received_at, p.notes, p.treatment_plan_id,
                       CONCAT(pa.first_name, \' \', pa.last_name) AS patient_name,
                       u.name AS recorded_by_name
                FROM payments p
                JOIN patients pa ON pa.id = p.patient_id
                LEFT JOIN users u ON u.id = p.user_id
                WHERE p.deleted_at IS NULL
                ORDER BY p.received_at DESC, p.id DESC
                LIMIT ' . max(1, $limit);

        return $this->pdo->query($sql)->fetchAll() ?: [];
    }

    /** @return list<array<string, mixed>> pagos del rango [from, to] (más recientes primero) */
    public function forRange(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.patient_id, p.amount, p.method, p.received_at, p.notes, p.treatment_plan_id,
                    CONCAT(pa.first_name, \' \', pa.last_name) AS patient_name,
                    u.name AS recorded_by_name
             FROM payments p
             JOIN patients pa ON pa.id = p.patient_id
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.deleted_at IS NULL AND CAST(p.received_at AS DATE) BETWEEN :from AND :to
             ORDER BY p.received_at DESC, p.id DESC'
        );
        $stmt->execute([':from' => $from, ':to' => $to]);

        return $stmt->fetchAll() ?: [];
    }

    /** @return array{count: int, sum: float} totales globales de pagos */
    public function totals(): array
    {
        $row = $this->pdo->query(
            'SELECT COUNT(*) AS c, COALESCE(SUM(amount), 0) AS s FROM payments WHERE deleted_at IS NULL'
        )->fetch();

        return ['count' => (int) ($row['c'] ?? 0), 'sum' => (float) ($row['s'] ?? 0)];
    }
}
