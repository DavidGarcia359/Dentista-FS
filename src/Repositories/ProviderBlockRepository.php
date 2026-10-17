<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Acceso a datos de bloqueos de agenda (vacaciones, festivos, ausencias).
 * provider_id NULL = bloqueo global.
 */
final class ProviderBlockRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $sql = 'SELECT pb.*, p.name AS provider_name
                FROM provider_blocks pb
                LEFT JOIN providers p ON p.id = pb.provider_id
                ORDER BY pb.starts_at, pb.id';

        return $this->pdo->query($sql)->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM provider_blocks WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return int id nuevo */
    public function create(?int $providerId, string $startsAt, string $endsAt, ?string $reason, string $type): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        $now = date('Y-m-d H:i:s');
        $stmt->execute([$providerId, $startsAt, $endsAt, $reason, $type, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM provider_blocks WHERE id = ?');
        $stmt->execute([$id]);
    }

    /** ¿Existe algún bloqueo que solape [startsAt, endsAt) para el dentista dado (o global)? */
    public function overlaps(?int $providerId, string $startsAt, string $endsAt): bool
    {
        $sql = 'SELECT 1 FROM provider_blocks
                WHERE starts_at < ? AND ends_at > ?
                  AND (provider_id IS NULL';
        $params = [$endsAt, $startsAt];

        if ($providerId !== null) {
            $sql .= ' OR provider_id = ?';
            $params[] = $providerId;
        }

        $sql .= ') LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    /** Bloqueos que solapan el rango (para el buscador de disponibilidad). */
    public function inRange(string $startsBefore, string $endsAfter): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT provider_id, starts_at, ends_at
             FROM provider_blocks
             WHERE starts_at < ? AND ends_at > ?
             ORDER BY starts_at'
        );
        $stmt->execute([$endsAfter, $startsBefore]);

        return $stmt->fetchAll();
    }
}
