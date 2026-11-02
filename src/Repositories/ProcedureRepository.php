<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos del catálogo de procedimientos.
 * No se eliminan (pueden estar en presupuestos/historial); se activan/desactivan.
 */
final class ProcedureRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM procedures ORDER BY is_active DESC, category, name')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procedures WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $data @return int id nuevo */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procedures (name, category, default_duration_minutes, base_price, base_price_max, requires_deposit, deposit_amount, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            $data['name'],
            $data['category'],
            (int) $data['default_duration_minutes'],
            $data['base_price'] ?? null,
            $data['base_price_max'] ?? null,
            $data['requires_deposit'] ? 1 : 0,
            $data['deposit_amount'] ?? null,
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE procedures
             SET name = ?, category = ?, default_duration_minutes = ?, base_price = ?,
                 base_price_max = ?, requires_deposit = ?, deposit_amount = ?, updated_at = ?
             WHERE id = ?'
        );

        $stmt->execute([
            $data['name'],
            $data['category'],
            (int) $data['default_duration_minutes'],
            $data['base_price'] ?? null,
            $data['base_price_max'] ?? null,
            $data['requires_deposit'] ? 1 : 0,
            $data['deposit_amount'] ?? null,
            date('Y-m-d H:i:s'),
            $id,
        ]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE procedures SET is_active = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, date('Y-m-d H:i:s'), $id]);
    }
}
