<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Historia clínica del paciente (1:1). Campos de texto libre y tres
 * estados sí/no/desconocido (null) para embarazo y tabaquismo.
 */
final class MedicalHistoryRepository
{
    public const MAX_TEXT = 2000;

    public function __construct(private PDO $pdo)
    {
    }

    public function forPatient(int $patientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM medical_histories WHERE patient_id = ? LIMIT 1');
        $stmt->execute([$patientId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Marca la aceptación del aviso de privacidad y/o consentimiento clínico. */
    public function stampConsent(int $patientId, bool $privacy, bool $consent): void
    {
        $now = date('Y-m-d H:i:s');

        // Asegura que exista la fila (1:1) antes de marcar.
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO medical_histories (patient_id, created_at, updated_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([$patientId, $now, $now]);

        if ($privacy) {
            $stmt = $this->pdo->prepare(
                'UPDATE medical_histories SET privacy_agreed_at = ?, updated_at = ? WHERE patient_id = ?'
            );
            $stmt->execute([$now, $now, $patientId]);
        }

        if ($consent) {
            $stmt = $this->pdo->prepare(
                'UPDATE medical_histories SET consent_agreed_at = ?, updated_at = ? WHERE patient_id = ?'
            );
            $stmt->execute([$now, $now, $patientId]);
        }
    }

    /** Inserta o actualiza la historia del paciente (upsert por patient_id unique). */
    public function save(int $patientId, array $data): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO medical_histories
                (patient_id, pathological_history, allergies, medications, pregnancy, smoking, dental_observations, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                pathological_history = VALUES(pathological_history),
                allergies = VALUES(allergies),
                medications = VALUES(medications),
                pregnancy = VALUES(pregnancy),
                smoking = VALUES(smoking),
                dental_observations = VALUES(dental_observations),
                updated_at = VALUES(updated_at)'
        );

        $stmt->execute([
            $patientId,
            $data['pathological_history'] ?: null,
            $data['allergies'] ?: null,
            $data['medications'] ?: null,
            $data['pregnancy'] === null || $data['pregnancy'] === '' ? null : (int) $data['pregnancy'],
            $data['smoking'] === null || $data['smoking'] === '' ? null : (int) $data['smoking'],
            $data['dental_observations'] ?: null,
            $now,
            $now,
        ]);
    }

    /**
     * Normaliza un select sí/no/desconocido a ?bool.
     * '' o ausente → null (desconocido); '1' → true; '0' → false.
     */
    public static function boolish(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
