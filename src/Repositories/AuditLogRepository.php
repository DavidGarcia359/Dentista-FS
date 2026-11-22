<?php

declare(strict_types=1);

namespace Dental\Repositories;

use Dental\Support\AuditPresenter;
use PDO;

/**
 * Lectura y consulta filtrada de la bitácora de auditoría (escritura vía Audit::log).
 * SQL portable entre MySQL/MariaDB y PostgreSQL (Supabase).
 */
final class AuditLogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Compatibilidad con llamadas existentes por acción simple.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function paginate(?string $action = null, int $page = 1, int $perPage = 50): array
    {
        $res = $this->paginateFiltered(['action' => (string) ($action ?? '')], $page, $perPage);

        return [
            'items' => $res['items'],
            'total' => $res['total'],
            'page' => $res['page'],
            'pages' => $res['pages'],
        ];
    }

    /**
     * Consulta paginada con filtros combinados (acción, módulo, usuario, rango de fechas y texto).
     *
     * @param array{action?: string, module?: string, user_id?: int|null, date_from?: string, date_to?: string, search?: string} $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int, action_counts: array<string, int>}
     */
    public function paginateFiltered(array $filters, int $page = 1, int $perPage = 50): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        [$whereSql, $params] = $this->buildWhere($filters);

        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM audit_logs' . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT * FROM audit_logs' . $whereSql . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        // Conteo por acción sobre todo el filtro (para tarjetas KPI exactas).
        $groupStmt = $this->pdo->prepare('SELECT action, COUNT(*) AS cnt FROM audit_logs' . $whereSql . ' GROUP BY action');
        $groupStmt->execute($params);
        $actionCounts = [];
        foreach ($groupStmt->fetchAll() as $r) {
            $actionCounts[(string) $r['action']] = (int) $r['cnt'];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'action_counts' => $actionCounts,
        ];
    }

    /**
     * Lista completa filtrada para documento descargable/imprimible y CSV.
     *
     * @param array{action?: string, module?: string, user_id?: int|null, date_from?: string, date_to?: string, search?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function exportFiltered(array $filters, int $limit = 5000): array
    {
        $limit = max(1, min(10000, $limit));
        [$whereSql, $params] = $this->buildWhere($filters);

        $stmt = $this->pdo->prepare(
            'SELECT * FROM audit_logs' . $whereSql . ' ORDER BY id DESC LIMIT ' . $limit
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return list<string> acciones distintas presentes en la bitácora (para el filtro). */
    public function distinctActions(): array
    {
        $rows = $this->pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll();

        return array_map(static fn (array $r): string => (string) $r['action'], $rows);
    }

    /** @return list<array{user_id: int, user_name: string}> usuarios presentes en la bitácora */
    public function distinctUsers(): array
    {
        $rows = $this->pdo->query(
            'SELECT user_id, MAX(user_name) AS user_name
             FROM audit_logs
             WHERE user_id IS NOT NULL
             GROUP BY user_id
             ORDER BY MAX(user_name)'
        )->fetchAll();

        $out = [];
        foreach ($rows as $r) {
            $uid = (int) ($r['user_id'] ?? 0);
            if ($uid > 0) {
                $out[] = [
                    'user_id' => $uid,
                    'user_name' => trim((string) ($r['user_name'] ?? '')) ?: ('Usuario #' . $uid),
                ];
            }
        }

        return $out;
    }

    /**
     * @param array{action?: string, module?: string, user_id?: int|null, date_from?: string, date_to?: string, search?: string} $filters
     * @return array{0: string, 1: list<mixed>}
     */
    private function buildWhere(array $filters): array
    {
        $clauses = [];
        $params = [];

        $action = trim((string) ($filters['action'] ?? ''));
        if ($action !== '') {
            $clauses[] = 'action = ?';
            $params[] = $action;
        }

        $module = trim((string) ($filters['module'] ?? ''));
        if ($module !== '' && isset(AuditPresenter::MODULES[$module])) {
            $modActions = AuditPresenter::actionsForModule($module);
            if ($modActions !== []) {
                $ph = implode(',', array_fill(0, count($modActions), '?'));
                $clauses[] = "action IN ($ph)";
                foreach ($modActions as $ma) {
                    $params[] = $ma;
                }
            }
        }

        $userId = isset($filters['user_id']) && (int) $filters['user_id'] > 0 ? (int) $filters['user_id'] : null;
        if ($userId !== null) {
            $clauses[] = 'user_id = ?';
            $params[] = $userId;
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
            $clauses[] = 'created_at >= ?';
            $params[] = $dateFrom . ' 00:00:00';
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            $nextDay = date('Y-m-d', strtotime($dateTo . ' +1 day'));
            $clauses[] = 'created_at < ?';
            $params[] = $nextDay . ' 00:00:00';
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . mb_strtolower($search) . '%';
            $clauses[] = "(LOWER(COALESCE(user_name, '')) LIKE ? OR LOWER(COALESCE(action, '')) LIKE ? OR LOWER(COALESCE(entity_type, '')) LIKE ? OR LOWER(COALESCE(details, '')) LIKE ? OR LOWER(COALESCE(ip_address, '')) LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = $clauses !== [] ? (' WHERE ' . implode(' AND ', $clauses)) : '';

        return [$whereSql, $params];
    }
}
