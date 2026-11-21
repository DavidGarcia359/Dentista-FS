<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\View;
use Dental\Repositories\AuditLogRepository;
use Dental\Repositories\SettingRepository;
use Dental\Support\AuditPresenter;

/**
 * Bitácora de auditoría (solo admin): desglose detallado de movimientos
 * con filtros avanzados, resumen ejecutivo y exportación a documento
 * imprimible/guardable (HTML/PDF) y hoja de cálculo (CSV).
 */
final class AuditLogController extends Controller
{
    public function __construct(
        Auth $auth,
        private AuditLogRepository $logs,
        private ?SettingRepository $settings = null,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.audit_log')) {
            return $deny;
        }

        $filters = $this->readFilters($request);
        $page = max(1, (int) $request->query('page', '1'));
        $result = $this->logs->paginateFiltered($filters, $page, 50);

        $enriched = AuditPresenter::enrich($this->logs->pdo(), $result['items']);
        $moduleSummary = $this->moduleSummaryFromActionCounts($result['action_counts']);

        return $this->render('audit/index', [
            'title' => 'Bitácora de auditoría',
            'result' => $result,
            'items' => $enriched,
            'moduleSummary' => $moduleSummary,
            'actions' => $this->logs->distinctActions(),
            'users' => $this->logs->distinctUsers(),
            'filters' => $filters,
            'queryString' => $this->filterQueryString($filters),
        ]);
    }

    /**
     * Documento completo y detallado listo para imprimir / guardar como PDF
     * o descargar como archivo HTML autocontenido (?descargar=1).
     */
    public function document(Request $request): Response
    {
        if ($deny = $this->guard('view.audit_log')) {
            return $deny;
        }

        $filters = $this->readFilters($request);
        $rawRows = $this->logs->exportFiltered($filters, 5000);
        $items = AuditPresenter::enrich($this->logs->pdo(), $rawRows);
        $moduleSummary = AuditPresenter::summarizeByModule($items);
        $userSummary = AuditPresenter::summarizeByUser($items);
        $clinicName = $this->settings !== null
            ? (string) ($this->settings->get('clinic_name') ?: 'Dental FS')
            : 'Dental FS';

        $download = (string) $request->query('descargar', '') === '1';

        $html = View::partial('audit/document', [
            'clinicName' => $clinicName,
            'generatedAt' => date('d/m/Y H:i:s'),
            'generatedBy' => (string) (($this->auth->user()['name'] ?? '') ?: 'Administrador'),
            'filters' => $filters,
            'filterSummary' => $this->describeFilters($filters),
            'items' => $items,
            'totalCount' => count($items),
            'moduleSummary' => $moduleSummary,
            'userSummary' => $userSummary,
            'isDownload' => $download,
            'queryString' => $this->filterQueryString($filters),
        ]);

        if ($download) {
            $filename = 'bitacora-auditoria-' . date('Y-m-d-His') . '.html';

            return new Response($html, 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        return Response::html($html);
    }

    /** Descarga del desglose completo de movimientos en formato CSV (compatible con Excel). */
    public function exportCsv(Request $request): Response
    {
        if ($deny = $this->guard('view.audit_log')) {
            return $deny;
        }

        $filters = $this->readFilters($request);
        $rawRows = $this->logs->exportFiltered($filters, 5000);
        $items = AuditPresenter::enrich($this->logs->pdo(), $rawRows);

        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return Response::text('No se pudo generar el archivo CSV.', 500);
        }

        // BOM UTF-8 para que Excel muestre acentos y símbolos correctamente.
        fwrite($fh, "\xEF\xBB\xBF");

        fputcsv($fh, [
            'ID',
            'Fecha',
            'Hora',
            'Usuario',
            'Rol',
            'Módulo',
            'Acción',
            'Código acción',
            'Entidad',
            'Referencia',
            'Resumen del movimiento',
            'Desglose detallado',
            'Dirección IP',
        ]);

        foreach ($items as $item) {
            $detailParts = [];
            foreach ($item['fields'] as $f) {
                $detailParts[] = $f['label'] . ': ' . $f['value'];
            }

            fputcsv($fh, [
                $item['id'],
                $item['date_formatted'],
                $item['time_formatted'],
                $item['user_name'],
                $item['user_role'] !== '' ? $item['user_role'] : '—',
                $item['module_label'],
                $item['action_label'],
                $item['action'],
                $item['entity_label'],
                $item['entity_reference'] !== '' ? $item['entity_reference'] : '—',
                $item['summary'],
                implode(' | ', $detailParts),
                $item['ip_address'],
            ]);
        }

        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);

        $filename = 'bitacora-auditoria-' . date('Y-m-d-His') . '.csv';

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * @return array{action: string, module: string, user_id: int|null, date_from: string, date_to: string, search: string}
     */
    private function readFilters(Request $request): array
    {
        $action = trim((string) $request->query('action', ''));
        $module = trim((string) $request->query('modulo', ''));
        if ($module !== '' && ! isset(AuditPresenter::MODULES[$module])) {
            $module = '';
        }

        $rawUser = (int) $request->query('usuario', '0');
        $dateFrom = trim((string) $request->query('desde', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) !== 1) {
            $dateFrom = '';
        }

        $dateTo = trim((string) $request->query('hasta', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) !== 1) {
            $dateTo = '';
        }

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 120);

        return [
            'action' => $action,
            'module' => $module,
            'user_id' => $rawUser > 0 ? $rawUser : null,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'search' => $search,
        ];
    }

    /**
     * @param array<string, int> $actionCounts
     * @return array<string, array{key: string, label: string, count: int, badge: string}>
     */
    private function moduleSummaryFromActionCounts(array $actionCounts): array
    {
        $summary = [];
        foreach (AuditPresenter::MODULES as $key => $meta) {
            $summary[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'count' => 0,
                'badge' => $meta['badge'],
            ];
        }

        foreach ($actionCounts as $action => $cnt) {
            $modKey = AuditPresenter::moduleKeyFor($action);
            if (! isset($summary[$modKey])) {
                $modKey = 'administracion';
            }
            $summary[$modKey]['count'] += $cnt;
        }

        return $summary;
    }

    /** @param array{action: string, module: string, user_id: int|null, date_from: string, date_to: string, search: string} $filters */
    private function filterQueryString(array $filters): string
    {
        $params = array_filter([
            'desde' => $filters['date_from'],
            'hasta' => $filters['date_to'],
            'modulo' => $filters['module'],
            'action' => $filters['action'],
            'usuario' => $filters['user_id'] !== null ? (string) $filters['user_id'] : '',
            'q' => $filters['search'],
        ], static fn (string $v): bool => $v !== '');

        return http_build_query($params);
    }

    /**
     * @param array{action: string, module: string, user_id: int|null, date_from: string, date_to: string, search: string} $filters
     * @return list<string>
     */
    private function describeFilters(array $filters): array
    {
        $parts = [];
        if ($filters['date_from'] !== '' && $filters['date_to'] !== '') {
            $parts[] = 'Periodo: ' . date('d/m/Y', strtotime($filters['date_from'])) . ' al ' . date('d/m/Y', strtotime($filters['date_to']));
        } elseif ($filters['date_from'] !== '') {
            $parts[] = 'Desde: ' . date('d/m/Y', strtotime($filters['date_from']));
        } elseif ($filters['date_to'] !== '') {
            $parts[] = 'Hasta: ' . date('d/m/Y', strtotime($filters['date_to']));
        } else {
            $parts[] = 'Periodo: Todo el historial';
        }

        if ($filters['module'] !== '' && isset(AuditPresenter::MODULES[$filters['module']])) {
            $parts[] = 'Módulo: ' . AuditPresenter::MODULES[$filters['module']]['label'];
        }
        if ($filters['action'] !== '') {
            $parts[] = 'Acción: ' . AuditPresenter::actionLabel($filters['action']);
        }
        if ($filters['user_id'] !== null) {
            $parts[] = 'Usuario ID #' . $filters['user_id'];
        }
        if ($filters['search'] !== '') {
            $parts[] = 'Búsqueda: "' . $filters['search'] . '"';
        }

        return $parts;
    }
}
