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
    ): int {
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO appointments
                    (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, \'scheduled\', ?, ?, ?)'
            );
            $stmt->execute([$patientId, $providerId, $chairId, $startsAt, $endsAt, $duration, $notes, $now, $now]);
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
            'SELECT a.id, a.provider_id, a.starts_at, a.ends_at, a.duration_minutes, a.status, a.notes,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    p.phone AS patient_phone,
                    pv.name AS provider_name,
                    ch.name AS chair_name,
                    GROUP_CONCAT(pr.name ORDER BY pr.name SEPARATOR \', \') AS procedures
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             JOIN chairs ch ON ch.id = a.chair_id
             LEFT JOIN appointment_procedure ap ON ap.appointment_id = a.id
             LEFT JOIN procedures pr ON pr.id = ap.procedure_id
             WHERE DATE(a.starts_at) = ?
               AND a.status NOT IN (\'cancelled\', \'no_show\')
             GROUP BY a.id
             ORDER BY a.starts_at'
        );
        $stmt->execute([$date]);

        return $stmt->fetchAll();
    }

    /**
     * Citas activas de una semana [from, to) con los mismos datos que byDate.
     *
     * @return list<array<string, mixed>>
     */
    public function byWeek(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.provider_id, a.starts_at, a.ends_at, a.duration_minutes, a.status, a.notes,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    p.phone AS patient_phone,
                    pv.name AS provider_name,
                    ch.name AS chair_name,
                    GROUP_CONCAT(pr.name ORDER BY pr.name SEPARATOR \', \') AS procedures
             FROM appointments a
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             JOIN chairs ch ON ch.id = a.chair_id
             LEFT JOIN appointment_procedure ap ON ap.appointment_id = a.id
             LEFT JOIN procedures pr ON pr.id = ap.procedure_id
             WHERE a.starts_at >= ? AND a.starts_at < ?
               AND a.status NOT IN (\'cancelled\', \'no_show\')
             GROUP BY a.id
             ORDER BY a.starts_at'
        );
        $stmt->execute([$from . ' 00:00:00', $to . ' 00:00:00']);

        return $stmt->fetchAll();
    }

    /**
     * Citas activas que se solapan con [startsAt, endsAt).
     *
     * @return list<array{provider_id: int, chair_id: int}>
     */
    public function overlapping(string $startsAt, string $endsAt): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT provider_id, chair_id
             FROM appointments
             WHERE starts_at < ? AND ends_at > ?
               AND status NOT IN (\'cancelled\', \'no_show\')'
        );
        $stmt->execute([$endsAt, $startsAt]);

        return $stmt->fetchAll();
    }
}
