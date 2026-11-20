<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de recordatorios. La fila se genera al agendar la cita
 * (pending) y se marca al abrirla con wa.me (sent + sent_at + user).
 */
final class ReminderRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** Borra los pendientes de una cita (los enviados se conservan). */
    public function deletePending(int $appointmentId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM reminders WHERE appointment_id = ? AND status = 'pending'");
        $stmt->execute([$appointmentId]);
    }

    /** @return int id del recordatorio creado */
    public function insert(int $appointmentId, string $scheduledAt, string $phone, ?int $userId, string $channel = 'whatsapp'): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO reminders
                (appointment_id, scheduled_at, status, channel, recipient_phone, user_id, created_at, updated_at)
             VALUES (?, ?, \'pending\', ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$appointmentId, $scheduledAt, $channel, $phone, $userId, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Pendientes vencidos: la hora de envío ya pasó y la cita sigue activa
     * en el futuro (si la cita se canceló o ya pasó, no se recuerda).
     *
     * @return list<array<string, mixed>>
     */
    public function due(): array
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.appointment_id, r.scheduled_at, r.sent_at, r.status, r.recipient_phone, r.response, r.notes,
                    a.starts_at,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM reminders r
             JOIN appointments a ON a.id = r.appointment_id
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             WHERE r.status = \'pending\'
               AND r.scheduled_at <= ?
               AND a.status IN (\'scheduled\', \'confirmed\', \'rescheduled\')
               AND a.starts_at > ?
             ORDER BY r.scheduled_at ASC, a.starts_at ASC'
        );
        $stmt->execute([$now, $now]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Nombre de procedimientos por cita, para las filas de due(). */
    public function proceduresFor(array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($appointmentIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT ap.appointment_id, pr.name
             FROM appointment_procedure ap
             JOIN procedures pr ON pr.id = ap.procedure_id
             WHERE ap.appointment_id IN ($placeholders)
             ORDER BY pr.name"
        );
        $stmt->execute(array_values($appointmentIds));

        $grouped = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grouped[(int) $row['appointment_id']][] = (string) $row['name'];
        }

        $out = [];

        foreach ($grouped as $appointmentId => $names) {
            $out[$appointmentId] = implode(', ', $names);
        }

        return $out;
    }

    /** @return array<string, mixed>|null recordatorio con datos de la cita/dentista */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.appointment_id, r.scheduled_at, r.sent_at, r.status, r.recipient_phone, r.response, r.notes,
                    a.starts_at, a.status AS appointment_status,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM reminders r
             JOIN appointments a ON a.id = r.appointment_id
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             WHERE r.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** Solo un pendiente puede marcarse enviado (carrera entre sesiones). */
    public function markSent(int $id, ?int $userId = null): bool
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            "UPDATE reminders SET status = 'sent', sent_at = ?, user_id = ?, updated_at = ?
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$now, $userId, $now, $id]);

        return $stmt->rowCount() > 0;
    }

    /** Registra la contestación del paciente (confirmó / reprogramó / no asistirá). */
    public function recordResponse(int $id, string $response, ?string $notes, ?int $userId = null): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE reminders SET response = ?, notes = ?, user_id = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$response, $notes, $userId, date('Y-m-d H:i:s'), $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Busca el recordatorio activo más reciente asociado a un teléfono
     * (soporta formato 52+10 dígitos y 521+10 dígitos de WhatsApp/WAHA).
     *
     * @return array<string, mixed>|null
     */
    public function findLatestByPhone(string $normalizedPhone): ?array
    {
        $last10 = substr(preg_replace('/\D+/', '', $normalizedPhone) ?? '', -10);
        if (strlen($last10) !== 10) {
            return null;
        }

        $variant52 = '52' . $last10;
        $variant521 = '521' . $last10;

        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.appointment_id, r.scheduled_at, r.sent_at, r.status, r.recipient_phone, r.response, r.notes,
                    a.starts_at, a.status AS appointment_status,
                    CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                    pv.name AS provider_name
             FROM reminders r
             JOIN appointments a ON a.id = r.appointment_id
             JOIN patients p ON p.id = a.patient_id
             JOIN providers pv ON pv.id = a.provider_id
             WHERE r.recipient_phone IN (?, ?, ?)
               AND a.status IN (\'scheduled\', \'confirmed\', \'rescheduled\')
             ORDER BY
               CASE WHEN a.starts_at >= NOW() THEN 0 ELSE 1 END ASC,
               CASE WHEN a.status = \'scheduled\' THEN 0 ELSE 1 END ASC,
               r.id DESC
             LIMIT 1'
        );
        $stmt->execute([$last10, $variant52, $variant521]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}
