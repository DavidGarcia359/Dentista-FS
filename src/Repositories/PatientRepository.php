<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de pacientes con PDO y sentencias preparadas (sin ORM).
 * Borrado lógico vía deleted_at (los registros clínicos nunca se eliminan).
 */
final class PatientRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(?string $search = null): array
    {
        if ($search !== null && $search !== '') {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM patients
                 WHERE deleted_at IS NULL
                   AND (LOWER(first_name) LIKE ? OR LOWER(last_name) LIKE ? OR phone LIKE ?)
                 ORDER BY first_name, last_name'
            );
            $like = '%' . mb_strtolower($search) . '%';
            $stmt->execute([$like, $like, $like]);

            return $stmt->fetchAll();
        }

        return $this->pdo
            ->query('SELECT * FROM patients WHERE deleted_at IS NULL ORDER BY first_name, last_name')
            ->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM patients WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Busca un paciente activo por los últimos 10 dígitos de su teléfono.
     *
     * @return array<string, mixed>|null
     */
    public function findByPhone(string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 10) {
            return null;
        }

        $last10 = substr($digits, -10);
        $stmt = $this->pdo->prepare(
            'SELECT * FROM patients
             WHERE deleted_at IS NULL
               AND (phone = ? OR phone = ? OR phone LIKE ?)
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([$last10, '52' . $last10, '%' . $last10]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $data @return int id nuevo */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO patients (first_name, last_name, phone, email, birth_date, referred_by, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['phone'],
            $data['email'] ?: null,
            $data['birth_date'] ?: null,
            ($data['referred_by'] ?? '') ?: null,
            $data['notes'] ?: null,
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE patients
             SET first_name = ?, last_name = ?, phone = ?, email = ?, birth_date = ?,
                 referred_by = ?, notes = ?, updated_at = ?
             WHERE id = ? AND deleted_at IS NULL'
        );

        $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['phone'],
            $data['email'] ?: null,
            $data['birth_date'] ?: null,
            ($data['referred_by'] ?? '') ?: null,
            $data['notes'] ?: null,
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE patients SET deleted_at = ?, updated_at = ? WHERE id = ?');
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$now, $now, $id]);
    }
}
