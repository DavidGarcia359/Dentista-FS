<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Consultas agregadas para los reportes del consultorio:
 * ingresos, pacientes nuevos, tratamientos y asistencia.
 */
final class ReportRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Ingresos por día en el rango [from, to], desglosados por método.
     *
     * @return list<array{day:string, cash:float, transfer:float, card:float, total:float}>
     */
    public function incomeByDay(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT CAST(received_at AS DATE) AS day,
                    COALESCE(SUM(CASE WHEN method = 'cash' THEN amount END), 0) AS cash,
                    COALESCE(SUM(CASE WHEN method = 'transfer' THEN amount END), 0) AS transfer,
                    COALESCE(SUM(CASE WHEN method = 'card' THEN amount END), 0) AS card,
                    COALESCE(SUM(amount), 0) AS total
             FROM payments
             WHERE deleted_at IS NULL AND CAST(received_at AS DATE) BETWEEN ? AND ?
             GROUP BY CAST(received_at AS DATE)
             ORDER BY day"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetchAll();
    }

    /** Totales del rango: suma global y por método. */
    public function incomeTotals(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN method = 'cash' THEN amount END), 0) AS cash,
                    COALESCE(SUM(CASE WHEN method = 'transfer' THEN amount END), 0) AS transfer,
                    COALESCE(SUM(CASE WHEN method = 'card' THEN amount END), 0) AS card,
                    COALESCE(SUM(amount), 0) AS total,
                    COUNT(*) AS payments_count
             FROM payments
             WHERE deleted_at IS NULL AND CAST(received_at AS DATE) BETWEEN ? AND ?"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetch() ?: ['cash' => 0, 'transfer' => 0, 'card' => 0, 'total' => 0, 'payments_count' => 0];
    }

    /** Pacientes dados de alta en el rango. */
    public function newPatients(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT CAST(created_at AS DATE) AS day, COUNT(*) AS qty
             FROM patients
             WHERE deleted_at IS NULL AND CAST(created_at AS DATE) BETWEEN ? AND ?
             GROUP BY CAST(created_at AS DATE)
             ORDER BY day"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetchAll();
    }

    /** Total de pacientes nuevos en el rango. */
    public function newPatientsTotal(string $from, string $to): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM patients
             WHERE deleted_at IS NULL AND CAST(created_at AS DATE) BETWEEN ? AND ?'
        );
        $stmt->execute([$from, $to]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Pacientes nuevos agrupados por fuente (referred_by).
     * Vacío se cuenta como "Sin fuente".
     *
     * @return list<array{source:string, qty:int}>
     */
    public function newPatientsBySource(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(NULLIF(TRIM(referred_by), ''), 'Sin fuente') AS source,
                    COUNT(*) AS qty
             FROM patients
             WHERE deleted_at IS NULL AND CAST(created_at AS DATE) BETWEEN ? AND ?
             GROUP BY source
             ORDER BY qty DESC, source"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetchAll();
    }

    /**
     * Tratamientos realizados (partidas de presupuestos completados y
     * procedimientos de citas completadas) en el rango.
     *
     * @return list<array{name:string, category:string, qty:int, revenue:float}>
     */
    public function treatments(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT name,
                    category,
                    SUM(qty) AS qty,
                    SUM(revenue) AS revenue
             FROM (
                 SELECT COALESCE(pr.name, tpi.description, 'Sin nombre') AS name,
                        COALESCE(pr.category, 'Sin categoría') AS category,
                        tpi.quantity AS qty,
                        (tpi.quantity * tpi.price) AS revenue
                 FROM treatment_plan_items tpi
                 JOIN treatment_plans tp ON tp.id = tpi.treatment_plan_id AND tp.deleted_at IS NULL
                 LEFT JOIN procedures pr ON pr.id = tpi.procedure_id
                 WHERE tp.status = 'completed'
                   AND CAST(tp.updated_at AS DATE) BETWEEN ? AND ?

                 UNION ALL

                 SELECT COALESCE(pr.name, 'Sin nombre') AS name,
                        COALESCE(pr.category, 'Sin categoría') AS category,
                        1 AS qty,
                        COALESCE(pr.base_price, 0) AS revenue
                 FROM appointment_procedure ap
                 JOIN appointments a ON a.id = ap.appointment_id AND a.deleted_at IS NULL
                 JOIN procedures pr ON pr.id = ap.procedure_id
                 LEFT JOIN treatment_plans tp2 ON tp2.id = a.treatment_plan_id AND tp2.deleted_at IS NULL AND tp2.status = 'completed'
                 WHERE a.status = 'completed'
                   AND tp2.id IS NULL
                   AND CAST(a.starts_at AS DATE) BETWEEN ? AND ?
             ) AS combined
             GROUP BY name, category
             ORDER BY revenue DESC"
        );
        $stmt->execute([$from, $to, $from, $to]);

        return $stmt->fetchAll();
    }

    /**
     * Asistencia: citas por estatus en el rango.
     *
     * @return list<array{status:string, qty:int}>
     */
    public function attendance(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT status, COUNT(*) AS qty
             FROM appointments
             WHERE deleted_at IS NULL AND CAST(starts_at AS DATE) BETWEEN ? AND ?
             GROUP BY status
             ORDER BY qty DESC"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetchAll();
    }

    /** Citas del rango con detalle (para CSV de asistencia). */
    public function appointmentsInRange(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT a.id, a.starts_at, a.status,
                    CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             WHERE a.deleted_at IS NULL AND CAST(a.starts_at AS DATE) BETWEEN ? AND ?
             ORDER BY a.starts_at"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetchAll();
    }

    /**
     * Ingresos por dentista en el rango. Prioriza el dentista del presupuesto;
     * si el pago no tiene plan, usa el dentista de la cita vinculada.
     *
     * @return list<array{provider:string, payments:int, total:float}>
     */
    public function incomeByProvider(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(pv.name, 'Sin dentista') AS provider,
                    COUNT(*) AS payments,
                    COALESCE(SUM(pay.amount), 0) AS total
             FROM payments pay
             LEFT JOIN treatment_plans tp ON tp.id = pay.treatment_plan_id AND tp.deleted_at IS NULL
             LEFT JOIN providers pv ON pv.id = COALESCE(tp.provider_id,
                 (SELECT a2.provider_id FROM appointments a2 WHERE a2.id = pay.appointment_id AND a2.deleted_at IS NULL))
             WHERE pay.deleted_at IS NULL AND CAST(pay.received_at AS DATE) BETWEEN ? AND ?
             GROUP BY provider
             ORDER BY total DESC"
        );
        $stmt->execute([$from, $to]);

        return $stmt->fetchAll();
    }
}
