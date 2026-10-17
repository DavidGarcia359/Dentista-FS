<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de series de citas mensuales (ortodoncia, N visitas).
 * Las visitas son citas normales enlazadas por appointments.series_id.
 */
final class AppointmentSeriesRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return int id de la serie */
    public function create(
        int $patientId,
        int $providerId,
        int $chairId,
        int $procedureId,
        int $duration,
        string $startDate,
        string $startTime,
        int $visits,
        ?string $notes,
    ): int {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO appointment_series
                (patient_id, provider_id, chair_id, procedure_id, duration_minutes,
                 visits_planned, start_date, start_time, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $patientId, $providerId, $chairId, $procedureId, $duration,
            $visits, $startDate, $startTime . ':00', $notes, $now, $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM appointment_series WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM appointment_series WHERE id = ?');
        $stmt->execute([$id]);
    }
}
