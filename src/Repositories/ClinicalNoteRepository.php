<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de notas de evolución por cita (registro clínico).
 * La nota se asocia a la cita; al borrar la cita cae en cascada.
 */
final class ClinicalNoteRepository
{
    public const MAX_BODY = 4000;

    public function __construct(private PDO $pdo)
    {
    }

    /** Notas de una cita con el usuario que las escribió, más recientes primero. */
    public function forAppointment(int $appointmentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT n.id, n.appointment_id, n.user_id, n.body, n.created_at, u.name AS user_name
             FROM clinical_notes n
             LEFT JOIN users u ON u.id = n.user_id
             WHERE n.appointment_id = ?
             ORDER BY n.created_at DESC, n.id DESC'
        );
        $stmt->execute([$appointmentId]);

        return $stmt->fetchAll();
    }

    /** @return int id de la nota */
    public function create(int $appointmentId, ?int $userId, string $body): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO clinical_notes (appointment_id, user_id, body, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$appointmentId, $userId, $body, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }
}
