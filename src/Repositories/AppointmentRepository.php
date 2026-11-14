<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de citas. La creación es transaccional:
 * cita + procedimientos (pivot) + registro inicial de historial de estatus.
 */
final class AppointmentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Crea la cita con sus procedimientos y su primer movimiento de estatus.
     *
     * @param list<int> $procedureIds
     * @return int id de la cita
     */
    public function create(
        int $patientId,
        int $providerId,
        int $chairId,
        string $startsAt,
        string $endsAt,
        int $duration,
        ?string $notes,
        array $procedureIds,
        int $userId,
        ?int $seriesId = null,
        ?int $treatmentPlanId = null,
    ): int {
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO appointments
                    (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, series_id, treatment_plan_id, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, \'scheduled\', ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$patientId, $providerId, $chairId, $startsAt, $endsAt, $duration, $notes, $seriesId, $treatmentPlanId, $now, $now]);
            $appointmentId = (int) $this->pdo->lastInsertId();

            if ($procedureIds !== []) {
                $pivot = $this->pdo->prepare(
                    'INSERT INTO appointment_procedure (appointment_id, procedure_id) VALUES (?, ?)'
                );

                foreach ($procedureIds as $procedureId) {
                    $pivot->execute([$appointmentId, $procedureId]);
                }
            }

            $history = $this->pdo->prepare(
                'INSERT INTO appointment_status_history
                    (appointment_id, from_status, to_status, user_id, created_at, updated_at)
                 VALUES (?, NULL, \'scheduled\', ?, ?, ?)'
            );
            $history->execute([$appointmentId, $userId, $now, $now]);

            $this->pdo->commit();

            return $appointmentId;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> citas activas de una fecha, con datos de paciente/dentista/sillón y procedimientos */
    public function byDate(string $date): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.provider_id, a.chair_id, a.starts_at, a.ends_at, a.duration_minutes, a.status, a.notes, a.treatment_plan_id,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    p.phone AS patient_phone,
                    pv.name AS provider_name,
                    ch.name AS chair_name
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             JOIN chairs ch ON ch.id = a.chair_id
             WHERE a.starts_at >= ? AND a.starts_at < ?
               AND a.status NOT IN (\'cancelled\', \'no_show\')
             ORDER BY a.starts_at'
        );
        $stmt->execute([$date . ' 00:00:00', date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00']);

        return $this->withProcedures($stmt->fetchAll());
    }

    /**
     * Citas activas de una semana [from, to) con los mismos datos que byDate.
     *
     * @return list<array<string, mixed>>
     */
    public function byWeek(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.provider_id, a.chair_id, a.starts_at, a.ends_at, a.duration_minutes, a.status, a.notes, a.treatment_plan_id,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    p.phone AS patient_phone,
                    pv.name AS provider_name,
                    ch.name AS chair_name
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             JOIN chairs ch ON ch.id = a.chair_id
             WHERE a.starts_at >= ? AND a.starts_at < ?
               AND a.status NOT IN (\'cancelled\', \'no_show\')
             ORDER BY a.starts_at'
        );
        $stmt->execute([$from . ' 00:00:00', $to . ' 00:00:00']);

        return $this->withProcedures($stmt->fetchAll());
    }

    /**
     * Una cita con sus datos completos para la ficha (aunque esté cancelada).
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.patient_id, a.provider_id, a.chair_id, a.starts_at, a.ends_at,
                    a.duration_minutes, a.status, a.notes, a.series_id, a.treatment_plan_id,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    p.phone AS patient_phone,
                    pv.name AS provider_name,
                    ch.name AS chair_name
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             JOIN chairs ch ON ch.id = a.chair_id
             WHERE a.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return $this->withProcedures([$row])[0];
    }

    /**
     * Adjunta 'procedures' (nombres separados por coma) a filas de citas.
     * Portable: MySQL y PostgreSQL no comparten función de concatenación
     * de grupos (GROUP_CONCAT / string_agg), así que se arma en PHP.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withProcedures(array $rows): array
    {
        if ($rows === []) {
            return $rows;
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT ap.appointment_id, pr.name
             FROM appointment_procedure ap
             JOIN procedures pr ON pr.id = ap.procedure_id
             WHERE ap.appointment_id IN ($placeholders)
             ORDER BY pr.name"
        );
        $stmt->execute($ids);

        $grouped = [];

        foreach ($stmt->fetchAll() as $r) {
            $grouped[(int) $r['appointment_id']][] = (string) $r['name'];
        }

        foreach ($rows as $i => $row) {
            $rows[$i]['procedures'] = isset($grouped[(int) $row['id']]) ? implode(', ', $grouped[(int) $row['id']]) : '';
        }

        return $rows;
    }

    /** Citas (activas o no) vinculadas a un presupuesto, por fecha. */
    public function forPlan(int $planId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.starts_at, a.ends_at, a.status, a.duration_minutes,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             WHERE a.treatment_plan_id = ? AND a.deleted_at IS NULL
             ORDER BY a.starts_at'
        );
        $stmt->execute([$planId]);

        return $stmt->fetchAll();
    }

    /** Borra la cita (el pivot e historial caen en cascada). */
    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM appointments WHERE id = ?');
        $stmt->execute([$id]);
    }

    /** Posición (1-based) de una cita dentro de su serie y total de visitas. */
    public function seriesVisit(int $seriesId, int $appointmentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM appointments x
                 WHERE x.series_id = ? AND (x.starts_at < a.starts_at
                    OR (x.starts_at = a.starts_at AND x.id <= a.id))) AS position,
                (SELECT COUNT(*) FROM appointments x WHERE x.series_id = ?) AS total
             FROM appointments a
             WHERE a.id = ? AND a.series_id = ?
             LIMIT 1'
        );
        $stmt->execute([$seriesId, $seriesId, $appointmentId, $seriesId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Cambio de estatus atómico: solo actualiza si el estatus actual sigue
     * siendo $expected (guarda optimista) y registra el movimiento en el
     * historial en la misma transacción.
     *
     * @return bool false = la cita cambió mientras tanto (no se hizo nada)
     */
    public function changeStatus(int $id, string $expected, string $to, ?string $notes, int $userId): bool
    {
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();

        try {
            $update = $this->pdo->prepare(
                'UPDATE appointments SET status = ?, updated_at = ? WHERE id = ? AND status = ?'
            );
            $update->execute([$to, $now, $id, $expected]);

            if ($update->rowCount() === 0) {
                $this->pdo->rollBack();
                return false;
            }

            $history = $this->pdo->prepare(
                'INSERT INTO appointment_status_history
                    (appointment_id, from_status, to_status, user_id, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $history->execute([$id, $expected, $to, $userId, $notes, $now, $now]);

            $this->pdo->commit();

            return true;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Historial de cambios de estatus de una cita, con el usuario que lo hizo.
     *
     * @return list<array<string, mixed>>
     */
    public function statusHistory(int $appointmentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT h.from_status, h.to_status, h.notes, h.created_at, u.name AS user_name
             FROM appointment_status_history h
             LEFT JOIN users u ON u.id = h.user_id
             WHERE h.appointment_id = ?
             ORDER BY h.id'
        );
        $stmt->execute([$appointmentId]);

        return $stmt->fetchAll();
    }

    /**
     * Citas activas que se solapan con [startsAt, endsAt).
     * $exceptId excluye una propia cita (al reprogramarla, para que no choque
     * consigo misma).
     *
     * @return list<array{provider_id: int, chair_id: int}>
     */
    public function overlapping(string $startsAt, string $endsAt, ?int $exceptId = null): array
    {
        $sql = 'SELECT provider_id, chair_id
                FROM appointments
                WHERE starts_at < ? AND ends_at > ?
                  AND status NOT IN (\'cancelled\', \'no_show\')';
        $params = [$endsAt, $startsAt];

        if ($exceptId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $exceptId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** Citas activas (las que ocupan sillón) que tocan el rango de fechas. */
    public function busyInRange(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, provider_id, chair_id, starts_at, ends_at
             FROM appointments
             WHERE starts_at < ? AND ends_at > ?
               AND status NOT IN (\'cancelled\', \'no_show\')
             ORDER BY starts_at, id'
        );
        $stmt->execute([$to . ' 23:59:59', $from . ' 00:00:00']);

        return $stmt->fetchAll();
    }

    /**
     * Reprogramación atómica: mueve inicio/fin, pone estatus rescheduled y
     * registra el movimiento (con guarda optimista sobre el estatus actual).
     *
     * @return bool false = la cita cambió mientras tanto (no se hizo nada)
     */
    public function reschedule(
        int $id,
        string $expectedStatus,
        string $startsAt,
        string $endsAt,
        ?string $notes,
        int $userId,
    ): bool {
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();

        try {
            $update = $this->pdo->prepare(
                'UPDATE appointments
                 SET starts_at = ?, ends_at = ?, status = \'rescheduled\', updated_at = ?
                 WHERE id = ? AND status = ?'
            );
            $update->execute([$startsAt, $endsAt, $now, $id, $expectedStatus]);

            if ($update->rowCount() === 0) {
                $this->pdo->rollBack();
                return false;
            }

            $history = $this->pdo->prepare(
                'INSERT INTO appointment_status_history
                    (appointment_id, from_status, to_status, user_id, notes, created_at, updated_at)
                 VALUES (?, ?, \'rescheduled\', ?, ?, ?, ?)'
            );
            $history->execute([$id, $expectedStatus, $userId, $notes, $now, $now]);

            $this->pdo->commit();

            return true;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
