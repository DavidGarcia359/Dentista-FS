<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de dentistas (providers): interno o invitado.
 * No se eliminan (conservan historial de citas); se activan/desactivan.
 */
final class ProviderRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM providers ORDER BY is_active DESC, name')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM providers WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $data @return int id nuevo */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO providers (name, type, specialty, phone, email, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            $data['name'],
            $data['type'],
            $data['specialty'] ?: null,
            $data['phone'] ?: null,
            $data['email'] ?: null,
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE providers SET name = ?, type = ?, specialty = ?, phone = ?, email = ?, updated_at = ?
             WHERE id = ?'
        );

        $stmt->execute([
            $data['name'],
            $data['type'],
            $data['specialty'] ?: null,
            $data['phone'] ?: null,
            $data['email'] ?: null,
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE providers SET is_active = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, date('Y-m-d H:i:s'), $id]);
    }
}
