<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\View;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\ReportRepository;
use Dental\Repositories\SettingRepository;

/**
 * Reportes del consultorio: ingresos, pacientes nuevos, tratamientos
 * y asistencia. Cada vista permite exportar a CSV y a documento PDF/HTML.
 */
final class ReportController extends Controller
{
    public function __construct(
        Auth $auth,
        private ReportRepository $reports,
        private PaymentRepository $payments,
        private ?SettingRepository $settings = null,
    ) {
        parent::__construct($auth);
    }

    /** Página principal con selector de rango. */
    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.reports')) {
            return $deny;
        }

        [$from, $to] = $this->range($request);

        return $this->render('reports/index', [
            'title' => 'Reportes',
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** Ingresos por día, por método y por dentista. */
    public function income(Request $request): Response
    {
        if ($deny = $this->guard('view.reports')) {
            return $deny;
        }

        [$from, $to] = $this->range($request);
        $format = (string) $request->query('format', '');

        if ($format === 'csv') {
            return $this->csvIncome($from, $to);
        }

        if ($format === 'pdf') {
            return $this->documentIncome($request, $from, $to);
        }

        return $this->render('reports/income', [
            'title' => 'Ingresos',
            'from' => $from,
            'to' => $to,
            'rows' => $this->reports->incomeByDay($from, $to),
            'totals' => $this->reports->incomeTotals($from, $to),
            'byProvider' => $this->reports->incomeByProvider($from, $to),
            'payments' => $this->payments->forRange($from, $to),
            'methods' => PaymentRepository::METHODS,
        ]);
    }

    /** Pacientes nuevos en el rango, con desglose por fuente. */
    public function patients(Request $request): Response
    {
        if ($deny = $this->guard('view.reports')) {
            return $deny;
        }

        [$from, $to] = $this->range($request);
        $format = (string) $request->query('format', '');

        if ($format === 'csv') {
            return $this->csvPatients($from, $to);
        }

        if ($format === 'pdf') {
            return $this->documentPatients($request, $from, $to);
        }

        return $this->render('reports/patients', [
            'title' => 'Pacientes nuevos',
            'from' => $from,
            'to' => $to,
            'rows' => $this->reports->newPatients($from, $to),
            'total' => $this->reports->newPatientsTotal($from, $to),
            'bySource' => $this->reports->newPatientsBySource($from, $to),
        ]);
    }

    /** Tratamientos completados en el rango. */
    public function treatments(Request $request): Response
    {
        if ($deny = $this->guard('view.reports')) {
            return $deny;
        }

        [$from, $to] = $this->range($request);
        $format = (string) $request->query('format', '');

        if ($format === 'csv') {
            return $this->csvTreatments($from, $to);
        }

        if ($format === 'pdf') {
            return $this->documentTreatments($request, $from, $to);
        }

        return $this->render('reports/treatments', [
            'title' => 'Tratamientos',
            'from' => $from,
            'to' => $to,
            'rows' => $this->reports->treatments($from, $to),
        ]);
    }

    /** Asistencia (estatus de citas) en el rango. */
    public function attendance(Request $request): Response
    {
        if ($deny = $this->guard('view.reports')) {
            return $deny;
        }

        [$from, $to] = $this->range($request);
        $format = (string) $request->query('format', '');

        if ($format === 'csv') {
            return $this->csvAttendance($from, $to);
        }

        if ($format === 'pdf') {
            return $this->documentAttendance($request, $from, $to);
        }

        $statusLabels = [
            'scheduled' => 'Programada',
            'confirmed' => 'Confirmada',
            'in_attention' => 'En atención',
            'completed' => 'Completada',
            'cancelled' => 'Cancelada',
            'no_show' => 'No asistió',
            'rescheduled' => 'Reprogramada',
        ];

        return $this->render('reports/attendance', [
            'title' => 'Asistencia',
            'from' => $from,
            'to' => $to,
            'rows' => $this->reports->attendance($from, $to),
            'statusLabels' => $statusLabels,
        ]);
    }

    // --- documentos PDF/HTML ---

    private function documentIncome(Request $request, string $from, string $to): Response
    {
        $rows = $this->reports->incomeByDay($from, $to);
        $totals = $this->reports->incomeTotals($from, $to);
        $byProvider = $this->reports->incomeByProvider($from, $to);
        $payments = $this->payments->forRange($from, $to);
        $methods = PaymentRepository::METHODS;

        $summary = [
            ['label' => 'Total', 'value' => '$' . number_format((float) ($totals['total'] ?? 0), 2)],
            ['label' => 'Pagos', 'value' => (string) (int) ($totals['payments_count'] ?? 0)],
            ['label' => 'Efectivo', 'value' => '$' . number_format((float) ($totals['cash'] ?? 0), 2)],
            ['label' => 'Transferencia', 'value' => '$' . number_format((float) ($totals['transfer'] ?? 0), 2)],
            ['label' => 'Tarjeta', 'value' => '$' . number_format((float) ($totals['card'] ?? 0), 2)],
        ];

        $sections = [];
        $sections[] = [
            'title' => 'Ingresos por día',
            'columns' => ['Fecha', 'Efectivo', 'Transferencia', 'Tarjeta', 'Total'],
            'rows' => array_map(static fn (array $r): array => [
                date('d/m/Y', strtotime((string) $r['day'])),
                '$' . number_format((float) $r['cash'], 2),
                '$' . number_format((float) $r['transfer'], 2),
                '$' . number_format((float) $r['card'], 2),
                '$' . number_format((float) $r['total'], 2),
            ], $rows),
            'empty' => 'Sin ingresos en el rango seleccionado.',
        ];

        $sections[] = [
            'title' => 'Ingresos por dentista',
            'columns' => ['Dentista', 'Pagos', 'Total'],
            'rows' => array_map(static fn (array $p): array => [
                (string) $p['provider'],
                (string) (int) $p['payments'],
                '$' . number_format((float) $p['total'], 2),
            ], $byProvider),
            'empty' => 'Sin ingresos por dentista en el rango.',
        ];

        $sections[] = [
            'title' => 'Detalle de pagos',
            'columns' => ['Fecha', 'Paciente', 'Método', 'Monto', 'Registró'],
            'rows' => array_map(static function (array $p) use ($methods): array {
                return [
                    date('d/m/Y H:i', strtotime((string) $p['received_at'])),
                    (string) ($p['patient_name'] ?? ''),
                    (string) ($methods[$p['method']] ?? $p['method']),
                    '$' . number_format((float) $p['amount'], 2),
                    (string) ($p['recorded_by_name'] ?? '—'),
                ];
            }, $payments),
            'empty' => 'No hay pagos registrados en el rango.',
        ];

        return $this->reportDocument($request, 'Reporte de Ingresos', $from, $to, $summary, $sections, 'reporte-ingresos');
    }

    private function documentPatients(Request $request, string $from, string $to): Response
    {
        $rows = $this->reports->newPatients($from, $to);
        $total = $this->reports->newPatientsTotal($from, $to);
        $bySource = $this->reports->newPatientsBySource($from, $to);

        $summary = [
            ['label' => 'Total pacientes nuevos', 'value' => (string) (int) $total],
        ];

        $sections = [];
        $sections[] = [
            'title' => 'Por fuente',
            'columns' => ['Fuente', 'Pacientes', '%'],
            'rows' => array_map(static function (array $s) use ($total): array {
                $qty = (int) $s['qty'];
                $pct = $total > 0 ? round($qty / $total * 100, 1) : 0;
                return [(string) $s['source'], (string) $qty, $pct . '%'];
            }, $bySource),
            'empty' => 'Sin datos por fuente.',
        ];

        $sections[] = [
            'title' => 'Por día',
            'columns' => ['Fecha', 'Pacientes nuevos'],
            'rows' => array_map(static fn (array $r): array => [
                date('d/m/Y', strtotime((string) $r['day'])),
                (string) (int) $r['qty'],
            ], $rows),
            'empty' => 'Sin pacientes nuevos en el rango.',
        ];

        return $this->reportDocument($request, 'Reporte de Pacientes Nuevos', $from, $to, $summary, $sections, 'reporte-pacientes-nuevos');
    }

    private function documentTreatments(Request $request, string $from, string $to): Response
    {
        $rows = $this->reports->treatments($from, $to);
        $totalQty = 0;
        $totalRevenue = 0.0;
        foreach ($rows as $r) {
            $totalQty += (int) $r['qty'];
            $totalRevenue += (float) $r['revenue'];
        }

        $summary = [
            ['label' => 'Procedimientos distintos', 'value' => (string) count($rows)],
            ['label' => 'Tratamientos completados', 'value' => (string) $totalQty],
            ['label' => 'Ingresos', 'value' => '$' . number_format($totalRevenue, 2)],
        ];

        $sections = [[
            'title' => 'Tratamientos completados',
            'columns' => ['Procedimiento', 'Categoría', 'Cantidad', 'Ingresos'],
            'rows' => array_map(static fn (array $r): array => [
                (string) $r['name'],
                (string) $r['category'],
                (string) (int) $r['qty'],
                '$' . number_format((float) $r['revenue'], 2),
            ], $rows),
            'empty' => 'Sin tratamientos completados en el rango.',
        ]];

        return $this->reportDocument($request, 'Reporte de Tratamientos', $from, $to, $summary, $sections, 'reporte-tratamientos');
    }

    private function documentAttendance(Request $request, string $from, string $to): Response
    {
        $rows = $this->reports->attendance($from, $to);
        $statusLabels = [
            'scheduled' => 'Programada',
            'confirmed' => 'Confirmada',
            'in_attention' => 'En atención',
            'completed' => 'Completada',
            'cancelled' => 'Cancelada',
            'no_show' => 'No asistió',
            'rescheduled' => 'Reprogramada',
        ];
        $total = 0;
        foreach ($rows as $r) {
            $total += (int) $r['qty'];
        }

        $summary = [
            ['label' => 'Total de citas', 'value' => (string) $total],
        ];

        $sections = [[
            'title' => 'Asistencia por estatus',
            'columns' => ['Estatus', 'Citas', '%'],
            'rows' => array_map(static function (array $r) use ($total, $statusLabels): array {
                $qty = (int) $r['qty'];
                $pct = $total > 0 ? round($qty / $total * 100, 1) : 0;
                return [
                    (string) ($statusLabels[$r['status']] ?? $r['status']),
                    (string) $qty,
                    $pct . '%',
                ];
            }, $rows),
            'empty' => 'Sin citas en el rango.',
        ]];

        return $this->reportDocument($request, 'Reporte de Asistencia', $from, $to, $summary, $sections, 'reporte-asistencia');
    }

    /**
     * @param list<array{label:string,value:string}> $summary
     * @param list<array{title:string,columns:list<string>,rows:list<list<string>>,empty:string}> $sections
     */
    private function reportDocument(Request $request, string $title, string $from, string $to, array $summary, array $sections, string $filenameBase): Response
    {
        $clinicName = $this->settings !== null
            ? (string) ($this->settings->get('clinic_name') ?: 'Dental FS')
            : 'Dental FS';
        $download = (string) $request->query('descargar', '') === '1';
        $qs = http_build_query(['from' => $from, 'to' => $to, 'format' => 'pdf']);

        $html = View::partial('reports/document', [
            'clinicName' => $clinicName,
            'generatedAt' => date('d/m/Y H:i:s'),
            'generatedBy' => (string) (($this->auth->user()['name'] ?? '') ?: 'Administrador'),
            'title' => $title,
            'from' => $from,
            'to' => $to,
            'summary' => $summary,
            'sections' => $sections,
            'isDownload' => $download,
            'queryString' => $qs,
            'filenameBase' => $filenameBase,
        ]);

        if ($download) {
            $filename = $filenameBase . '-' . date('Y-m-d-His') . '.html';
            return new Response($html, 200, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        return Response::html($html);
    }

    // --- helpers ---

    /** @return array{0:string, 1:string} [from, to] validados. */
    private function range(Request $request): array
    {
        $from = (string) $request->query('from', date('Y-m-01'));
        $to = (string) $request->query('to', date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1) {
            $from = date('Y-m-01');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) !== 1) {
            $to = date('Y-m-d');
        }

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function csvIncome(string $from, string $to): Response
    {
        $rows = $this->reports->incomeByDay($from, $to);
        $byProvider = $this->reports->incomeByProvider($from, $to);
        $lines = ['Sección,Dato,Efectivo,Transferencia,Tarjeta,Total'];

        foreach ($rows as $r) {
            $lines[] = 'Por día,' . $r['day'] . ','
                . number_format((float) $r['cash'], 2, '.', '') . ','
                . number_format((float) $r['transfer'], 2, '.', '') . ','
                . number_format((float) $r['card'], 2, '.', '') . ','
                . number_format((float) $r['total'], 2, '.', '');
        }

        foreach ($byProvider as $p) {
            $lines[] = 'Por dentista,"' . str_replace('"', '""', (string) $p['provider']) . '",,,,'.
                number_format((float) $p['total'], 2, '.', '');
        }

        return $this->csvResponse('ingresos_' . $from . '_' . $to . '.csv', $lines);
    }

    private function csvPatients(string $from, string $to): Response
    {
        $rows = $this->reports->newPatients($from, $to);
        $bySource = $this->reports->newPatientsBySource($from, $to);
        $lines = ['Sección,Fecha o Fuente,Pacientes nuevos'];

        foreach ($rows as $r) {
            $lines[] = 'Por día,' . $r['day'] . ',' . (int) $r['qty'];
        }

        foreach ($bySource as $s) {
            $lines[] = 'Por fuente,"' . str_replace('"', '""', (string) $s['source']) . '",' . (int) $s['qty'];
        }

        return $this->csvResponse('pacientes_nuevos_' . $from . '_' . $to . '.csv', $lines);
    }

    private function csvTreatments(string $from, string $to): Response
    {
        $rows = $this->reports->treatments($from, $to);
        $lines = ['Procedimiento,Categoría,Cantidad,Ingresos'];

        foreach ($rows as $r) {
            $lines[] = '"' . str_replace('"', '""', (string) $r['name']) . '",'
                . '"' . str_replace('"', '""', (string) $r['category']) . '",'
                . (int) $r['qty'] . ','
                . number_format((float) $r['revenue'], 2, '.', '');
        }

        return $this->csvResponse('tratamientos_' . $from . '_' . $to . '.csv', $lines);
    }

    private function csvAttendance(string $from, string $to): Response
    {
        $rows = $this->reports->appointmentsInRange($from, $to);
        $labels = [
            'scheduled' => 'Programada',
            'confirmed' => 'Confirmada',
            'in_attention' => 'En atención',
            'completed' => 'Completada',
            'cancelled' => 'Cancelada',
            'no_show' => 'No asistió',
            'rescheduled' => 'Reprogramada',
        ];
        $lines = ['ID,Fecha,Paciente,Dentista,Estatus'];

        foreach ($rows as $r) {
            $lines[] = (int) $r['id'] . ','
                . '"' . $r['starts_at'] . '",'
                . '"' . str_replace('"', '""', (string) $r['patient_name']) . '",'
                . '"' . str_replace('"', '""', (string) $r['provider_name']) . '",'
                . '"' . ($labels[$r['status']] ?? $r['status']) . '"';
        }

        return $this->csvResponse('asistencia_' . $from . '_' . $to . '.csv', $lines);
    }

    private function csvResponse(string $filename, array $lines): Response
    {
        $content = "\xEF\xBB\xBF" . implode("\r\n", $lines);

        return new Response($content, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
