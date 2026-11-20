<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Persistencia del contexto conversacional del bot de WhatsApp y
 * solicitudes pendientes de atención del asistente / dentista.
 */
final class BotConversationRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findByPhone(string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $clean = strlen($digits) >= 10 ? substr($digits, -10) : $phone;

        $stmt = $this->pdo->prepare('SELECT * FROM bot_conversations WHERE phone = ? LIMIT 1');
        $stmt->execute([$clean]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM bot_conversations WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Crea o actualiza el estado conversacional de un número de teléfono.
     *
     * @param array<string, mixed> $data
     */
    public function upsert(string $phone, array $data): int
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $clean = strlen($digits) >= 10 ? substr($digits, -10) : $phone;
        $now = date('Y-m-d H:i:s');

        $existing = $this->findByPhone($clean);

        if ($existing === null) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO bot_conversations
                    (phone, state, patient_id, captured_name, captured_birth_date, provider_id, procedure_id,
                     target_date, target_time, deposit_amount, request_type, pending_assistant, last_message,
                     context_json, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $clean,
                (string) ($data['state'] ?? 'idle'),
                isset($data['patient_id']) && (int) $data['patient_id'] > 0 ? (int) $data['patient_id'] : null,
                $data['captured_name'] ?? null,
                $data['captured_birth_date'] ?? null,
                isset($data['provider_id']) && (int) $data['provider_id'] > 0 ? (int) $data['provider_id'] : null,
                isset($data['procedure_id']) && (int) $data['procedure_id'] > 0 ? (int) $data['procedure_id'] : null,
                $data['target_date'] ?? null,
                $data['target_time'] ?? null,
                $data['deposit_amount'] ?? null,
                $data['request_type'] ?? null,
                ! empty($data['pending_assistant']) ? 1 : 0,
                isset($data['last_message']) ? mb_substr((string) $data['last_message'], 0, 500) : null,
                $data['context_json'] ?? null,
                $now,
                $now,
            ]);

            return (int) $this->pdo->lastInsertId();
        }

        $merged = array_merge($existing, $data);
        $stmt = $this->pdo->prepare(
            'UPDATE bot_conversations
             SET state = ?,
                 patient_id = ?,
                 captured_name = ?,
                 captured_birth_date = ?,
                 provider_id = ?,
                 procedure_id = ?,
                 target_date = ?,
                 target_time = ?,
                 deposit_amount = ?,
                 request_type = ?,
                 pending_assistant = ?,
                 last_message = ?,
                 context_json = ?,
                 updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            (string) ($merged['state'] ?? 'idle'),
            isset($merged['patient_id']) && (int) $merged['patient_id'] > 0 ? (int) $merged['patient_id'] : null,
            $merged['captured_name'] ?: null,
            $merged['captured_birth_date'] ?: null,
            isset($merged['provider_id']) && (int) $merged['provider_id'] > 0 ? (int) $merged['provider_id'] : null,
            isset($merged['procedure_id']) && (int) $merged['procedure_id'] > 0 ? (int) $merged['procedure_id'] : null,
            $merged['target_date'] ?: null,
            $merged['target_time'] ?: null,
            $merged['deposit_amount'] !== null && $merged['deposit_amount'] !== '' ? $merged['deposit_amount'] : null,
            $merged['request_type'] ?: null,
            ! empty($merged['pending_assistant']) ? 1 : 0,
            isset($merged['last_message']) && $merged['last_message'] !== null ? mb_substr((string) $merged['last_message'], 0, 500) : null,
            $merged['context_json'] ?: null,
            $now,
            (int) $existing['id'],
        ]);

        return (int) $existing['id'];
    }

    /**
     * Lista todas las solicitudes de cita / atención personal que esperan al asistente.
     *
     * @return list<array<string, mixed>>
     */
    public function pendingAssistantRequests(): array
    {
        $sql = 'SELECT bc.*,
                       CONCAT(p.first_name, \' \', p.last_name) AS registered_patient_name,
                       p.birth_date AS registered_birth_date,
                       pv.name AS provider_name,
                       pr.name AS procedure_name,
                       pr.default_duration_minutes AS procedure_duration,
                       pr.base_price AS procedure_price
                FROM bot_conversations bc
                LEFT JOIN patients p ON p.id = bc.patient_id AND p.deleted_at IS NULL
                LEFT JOIN providers pv ON pv.id = bc.provider_id
                LEFT JOIN procedures pr ON pr.id = bc.procedure_id
                WHERE bc.pending_assistant = 1
                ORDER BY bc.updated_at DESC';

        return $this->pdo->query($sql)->fetchAll();
    }

    /** Descarta o marca como atendida una solicitud de WhatsApp. */
    public function dismiss(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE bot_conversations
             SET pending_assistant = 0,
                 state = \'idle\',
                 request_type = NULL,
                 updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([date('Y-m-d H:i:s'), $id]);

        return $stmt->rowCount() > 0;
    }
}
