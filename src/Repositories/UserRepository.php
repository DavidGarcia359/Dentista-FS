<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de usuarios con PDO y sentencias preparadas (sin ORM).
 * Solo lectura + actualización de contraseña: el CRUD completo llega en la
 * semana 2 del plan (Fase 0 completa).
 */
final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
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
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function updatePassword(int $id, string $hash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$hash, date('Y-m-d H:i:s'), $id]);
    }
}
