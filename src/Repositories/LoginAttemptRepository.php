<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Rate limiting de login: fallos recientes por email+IP.
 * 5 fallos en 15 min bloquean el intento; entrar bien limpia el contador.
 */
final class LoginAttemptRepository
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_MINUTES = 15;

    public function __construct(private PDO $pdo)
    {
    }

    /** ¿Se superó el límite de fallos en la ventana? */
    public function isBlocked(string $email, string $ip): bool
    {
        // El intervalo se calcula en PHP para no depender del dialecto SQL.
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = ? AND ip = ? AND attempted_at > ?'
        );
        $stmt->execute([$email, $ip, $since]);

        return (int) $stmt->fetchColumn() >= self::MAX_ATTEMPTS;
    }

    public function recordFailure(string $email, string $ip): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([$email, $ip, date('Y-m-d H:i:s')]);
    }

    /** Limpia los fallos de ese usuario (al autenticarse bien). */
    public function clear(string $email, string $ip): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?');
        $stmt->execute([$email, $ip]);
    }

    /** Borra intentos viejos (mantenimiento opcional). */
    public function prune(): void
    {
        $before = date('Y-m-d H:i:s', time() - 86400);

        $stmt = $this->pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
        $stmt->execute([$before]);
    }
}
