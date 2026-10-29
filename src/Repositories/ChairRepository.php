<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/** Acceso a datos de sillones. El orden (sort) define las columnas de la agenda. */
final class ChairRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM chairs ORDER BY sort, id')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM chairs WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return int id nuevo */
    public function create(string $name, int $sort, bool $active = true): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([$name, $active ? 1 : 0, $sort, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, int $sort, bool $active): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE chairs SET name = ?, sort = ?, is_active = ?, updated_at = ? WHERE id = ?'
        );

        $stmt->execute([$name, $sort, $active ? 1 : 0, date('Y-m-d H:i:s'), $id]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM chairs WHERE id = ?');
        $stmt->execute([$id]);
    }

    /** ¿Ya hay un sillón con ese orden? (el orden define las columnas de la agenda) */
    public function sortExists(int $sort, int $exceptId = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM chairs WHERE sort = ? AND id <> ?');
        $stmt->execute([$sort, $exceptId]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
