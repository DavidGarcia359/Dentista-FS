<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Catálogo de categorías de procedimientos (antes eran texto libre).
 * El nombre es único; procedures.category guarda el nombre vigente.
 */
final class ProcedureCategoryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array{id: int, name: string, usage_count: int}> */
    public function all(): array
    {
        $sql = 'SELECT c.id, c.name,
                       (SELECT COUNT(*) FROM procedures p WHERE p.category = c.name) AS usage_count
                FROM procedure_categories c
                ORDER BY c.name';

        return $this->pdo->query($sql)->fetchAll() ?: [];
    }

    /** @return list<string> nombres para el select de procedimientos */
    public function names(): array
    {
        $rows = $this->pdo->query('SELECT name FROM procedure_categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);

        return $rows === false ? [] : array_map('strval', $rows);
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procedure_categories WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procedure_categories WHERE name = ? LIMIT 1');
        $stmt->execute([$name]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return int id nuevo */
    public function create(string $name): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procedure_categories (name, created_at, updated_at) VALUES (?, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([$name, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Renombra la categoría y arrastra el cambio a los procedimientos que la
     * usan (procedures.category guarda el nombre vigente).
     */
    public function rename(int $id, string $name): void
    {
        $current = $this->find($id);

        if ($current === null) {
            return;
        }

        $oldName = (string) $current['name'];

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare('UPDATE procedures SET category = ? WHERE category = ?');
            $stmt->execute([$name, $oldName]);

            $stmt = $this->pdo->prepare(
                'UPDATE procedure_categories SET name = ?, updated_at = ? WHERE id = ?'
            );
            $stmt->execute([$name, date('Y-m-d H:i:s'), $id]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM procedure_categories WHERE id = ?');
        $stmt->execute([$id]);
    }

    /** Cuántos procedimientos usan esta categoría (no se puede borrar si > 0). */
    public function usage(string $name): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM procedures WHERE category = ?');
        $stmt->execute([$name]);

        return (int) $stmt->fetchColumn();
    }
}
