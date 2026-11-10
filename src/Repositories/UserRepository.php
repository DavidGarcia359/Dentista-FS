<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de usuarios con PDO y sentencias preparadas (sin ORM).
 * No se eliminan usuarios (se desactivan) para conservar la bitácora.
 */
final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT id, name, email, role, is_active, created_at, updated_at FROM users ORDER BY name')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return int id nuevo */
    public function create(string $name, string $email, string $hash, string $role): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, 1, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([$name, $email, $hash, $role, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, string $email, string $role, ?string $hash = null): void
    {
        if ($hash !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE users SET name = ?, email = ?, role = ?, password = ?, updated_at = ? WHERE id = ?'
            );
            $stmt->execute([$name, $email, $role, $hash, date('Y-m-d H:i:s'), $id]);

            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users SET name = ?, email = ?, role = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$name, $email, $role, date('Y-m-d H:i:s'), $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, date('Y-m-d H:i:s'), $id]);
    }

    public function updatePassword(int $id, string $hash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$hash, date('Y-m-d H:i:s'), $id]);
    }
}
