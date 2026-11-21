<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Adjuntos del expediente: metadatos en BD, binario en storage/attachments/.
 * El nombre en disco es aleatorio; el original solo se usa al servir.
 */
final class AttachmentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> archivos de un paciente, más recientes primero */
    public function forPatient(int $patientId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.name AS uploader_name
             FROM attachments a
             LEFT JOIN users u ON u.id = a.created_by
             WHERE a.patient_id = ?
             ORDER BY a.created_at DESC, a.id DESC'
        );
        $stmt->execute([$patientId]);

        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> archivos ligados a una cita, más recientes primero */
    public function forAppointment(int $appointmentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, u.name AS uploader_name
             FROM attachments a
             LEFT JOIN users u ON u.id = a.created_by
             WHERE a.appointment_id = ?
             ORDER BY a.created_at DESC, a.id DESC'
        );
        $stmt->execute([$appointmentId]);

        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM attachments WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return int id del registro */
    public function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO attachments
                (patient_id, appointment_id, original_name, stored_name, mime, size, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['patient_id'],
            $data['appointment_id'] ?? null,
            $data['original_name'],
            $data['stored_name'],
            $data['mime'],
            $data['size'],
            $data['created_by'] ?? null,
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM attachments WHERE id = ?');
        $stmt->execute([$id]);
    }
}
