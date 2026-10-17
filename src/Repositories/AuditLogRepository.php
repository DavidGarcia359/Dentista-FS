<?php

declare(strict_types=1);

namespace Dental\Repositories;

use PDO;

/**
 * Lectura de la bitácora de auditoría (escritura vía Audit::log).
 */
final class AuditLogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param string|null $action Filtra por acción exacta.
     * @param int $page Página (1-based).
     * @param int $perPage Registros por página.
     * @return array{items: list<array>, total: int, page: int, pages: int}
     */
    public function paginate(?string $action = null, int $page = 1, int $perPage = 50): array
    {
        $page = max(1, $page);

        $where = '';
        $params = [];

        if ($action !== null && $action !== '') {
            $where = 'WHERE action = ?';
            $params[] = $action;
        }

        if ($params !== []) {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM audit_logs ' . $where);
            $stmt->execute($params);
            $total = (int) $stmt->fetchColumn();
        } else {
            $total = (int) $this->pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
        }

        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT * FROM audit_logs ' . $where . ' ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset;
        if ($params !== []) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $items = $stmt->fetchAll();
        } else {
            $items = $this->pdo->query($sql)->fetchAll();
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /** @return list<string> acciones distintas presentes en la bitácora (para el filtro). */
    public function distinctActions(): array
    {
        $rows = $this->pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll();

        return array_map(static fn (array $r): string => (string) $r['action'], $rows);
    }
}
