<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Bitácora de auditoría: registro estático invocable desde cualquier
 * controller (incluido AuthController, que no extiende Controller base).
 * No lanza excepciones: un fallo de log no debe romper la operación real.
 */
final class Audit
{
    /** Guarda un evento en audit_logs. $details se serializa a JSON. */
    public static function log(
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $details = null,
        ?int $userId = null,
        ?string $userName = null,
    ): void {
        try {
            $pdo = Database::instance();

            // Si no se pasó usuario, toma el de la sesión actual.
            if ($userId === null && isset($_SESSION['user_id']) && is_int($_SESSION['user_id'])) {
                $userId = $_SESSION['user_id'];
            }

            // Si no se pasó nombre, lo busca en la BD (snapshot).
            if ($userName === null && $userId !== null) {
                $stmt = $pdo->prepare('SELECT name FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $row = $stmt->fetch();
                $userName = $row['name'] ?? null;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (user_id, user_name, action, entity_type, entity_id, details, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $userId,
                $userName,
                $action,
                $entityType,
                $entityId,
                $details !== null ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                self::ip(),
            ]);
        } catch (\Throwable) {
            // La bitácora nunca debe tumbar la operación principal.
        }
    }

    private static function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}
