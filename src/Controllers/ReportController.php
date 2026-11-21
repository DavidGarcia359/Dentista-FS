<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\ReportRepository;

/**
 * Reportes del consultorio: ingresos, pacientes nuevos, tratamientos
 * y asistencia. Cada vista permite exportar a CSV.
 */
final class ReportController extends Controller
{
    public function __construct(
        Auth $auth,
        private ReportRepository $reports,
        private PaymentRepository $payments,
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

        if ($request->query('format') === 'csv') {
            return $this->csvIncome($from, $to);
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

        if ($request->query('format') === 'csv') {
            return $this->csvPatients($from, $to);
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

        if ($request->query('format') === 'csv') {
            return $this->csvTreatments($from, $to);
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

        if ($request->query('format') === 'csv') {
            return $this->csvAttendance($from, $to);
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
