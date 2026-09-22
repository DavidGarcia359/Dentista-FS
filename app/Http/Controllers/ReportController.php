<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Provider;
use App\Models\TreatmentPlanItem;
use App\Support\Dates;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes financieros y clínicos del consultorio (solo administrador).
 */
class ReportController extends Controller
{
    protected array $range = [];

    public function index(Request $request)
    {
        $this->authorize('view.reports');

        [$from, $to] = $this->parseRange($request);

        $reports = [
            'income' => $this->income($from, $to),
            'sources' => $this->newPatientsBySource($from, $to),
            'procedures' => $this->topProcedures($from, $to),
            'pricing' => $this->priceVsBase(),
            'attendance' => $this->attendance($from, $to),
        ];

        return view('reportes.index', compact('reports', 'from', 'to'));
    }

    public function export(Request $request, string $report, int $year = 0): StreamedResponse
    {
        $this->authorize('view.reports');

        if ($year > 0) {
            $request = $request->merge(['anio' => $year]);
        }

        [$from, $to] = $this->parseRange($request);

        $headers = [
            'income' => ['Fecha', 'Monto', 'Método', 'Cantidad'],
            'sources' => ['Fuente de referencia', 'Pacientes nuevos'],
            'procedures' => ['Procedimiento', 'Veces solicitado'],
            'pricing' => ['Procedimiento', 'Precio cobrado (total)', 'Precio base del catálogo', 'Diferencia'],
            'attendance' => ['Estatus', 'Citas'],
        ];

        $data = match ($report) {
            'income' => collect($this->income($from, $to)['byDay'])->map(fn ($r, $k) => [$k, number_format((float) $r['total'], 2), '—', $r['count']]),
            'sources' => collect($this->newPatientsBySource($from, $to))->map(fn ($v, $k) => [$k, $v]),
            'procedures' => collect($this->topProcedures($from, $to))->map(fn ($r) => [$r->name, $r->total]),
            'pricing' => collect($this->priceVsBase())->map(fn ($r) => [$r['name'], number_format($r['cobrado'], 2), number_format($r['base'], 2), number_format($r['diferencia'], 2)]),
            'attendance' => collect($this->attendance($from, $to))->map(fn ($r) => [$r['label'], $r['count']]),
            default => abort(404),
        };

        return $this->csv($report, $headers[$report], $data);
    }

    /**
     * Ingresos por día, método y total del periodo.
     */
    protected function income(Carbon $from, Carbon $to): array
    {
        $rows = Payment::query()
            ->whereDate('received_at', '>=', $from->toDateString())
            ->whereDate('received_at', '<=', $to->toDateString())
            ->get();

        $byDay = $rows->groupBy(fn ($p) => $p->received_at->format('d/m/Y'))
            ->map(fn ($group) => ['count' => $group->count(), 'total' => $group->sum('amount')]);

        $byMethod = collect(PaymentMethod::cases())->mapWithKeys(function (PaymentMethod $m) use ($rows) {
            $subset = $rows->where('method', $m);

            return [$m->value => ['count' => $subset->count(), 'total' => $subset->sum('amount')]];
        });

        return [
            'total' => $rows->sum('amount'),
            'count' => $rows->count(),
            'byDay' => $byDay,
            'byMethod' => $byMethod,
        ];
    }

    /**
     * Pacientes nuevos por fuente de referencia.
     */
    protected function newPatientsBySource(Carbon $from, Carbon $to): array
    {
        return Patient::query()
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString())
            ->get()
            ->groupBy(fn (Patient $p) => trim($p->referred_by) ?: 'Sin referencia')
            ->map->count()
            ->sortDesc()
            ->all();
    }

    /**
     * Tratamientos más solicitados en el periodo.
     */
    protected function topProcedures(Carbon $from, Carbon $to)
    {
        return DB::table('appointment_procedure')
            ->join('appointments', 'appointments.id', '=', 'appointment_procedure.appointment_id')
            ->join('procedures', 'procedures.id', '=', 'appointment_procedure.procedure_id')
            ->whereDate('appointments.starts_at', '>=', $from->toDateString())
            ->whereDate('appointments.starts_at', '<=', $to->toDateString())
            ->whereNotIn('appointments.status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->select('procedures.name', DB::raw('COUNT(*) as total'))
            ->groupBy('procedures.name')
            ->orderByDesc('total')
            ->get();
    }

    /**
     * Precio cobrado en presupuestos vs precio base del catálogo (firma = valor).
     */
    protected function priceVsBase(): array
    {
        return collect($this->priceVsBaseRows())->values()->all();
    }

    protected function priceVsBaseRows(): array
    {
        $rows = DB::table('treatment_plan_items as tpi')
            ->join('treatment_plans', 'treatment_plans.id', '=', 'tpi.treatment_plan_id')
            ->join('procedures as p', 'p.id', '=', 'tpi.procedure_id')
            ->whereIn('treatment_plans.status', ['accepted', 'completed'])
            ->selectRaw(
                'p.name as name,
                 SUM(tpi.price * tpi.quantity) as cobrado,
                 SUM(p.base_price * tpi.quantity) as base'
            )
            ->groupBy('p.name')
            ->get();

        return $rows
            ->map(function ($r) {
                $d = (float) $r->cobrado - (float) $r->base;

                return [
                    'name' => $r->name,
                    'cobrado' => (float) $r->cobrado,
                    'base' => (float) $r->base,
                    'diferencia' => $d,
                ];
            })
            ->sortByDesc('diferencia')
            ->all();
    }

    /**
     * Asistencia/Cancelaciones por estatus en el periodo.
     */
    protected function attendance(Carbon $from, Carbon $to): array
    {
        $counts = Appointment::query()
            ->whereDate('starts_at', '>=', $from->toDateString())
            ->whereDate('starts_at', '<=', $to->toDateString())
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return collect(AppointmentStatus::cases())
            ->map(function (AppointmentStatus $s) use ($counts) {
                return ['status' => $s->value, 'label' => $s->label(), 'count' => (int) ($counts[$s->value] ?? 0)];
            })
            ->all();
    }

    protected function parseRange(Request $request): array
    {
        $from = $this->inputDate($request, 'desde') ?? today()->startOfMonth();
        $to = $this->inputDate($request, 'hasta')?->endOfDay() ?? today()->endOfDay();

        return [$from, $to];
    }

    protected function inputDate(Request $request, string $key): ?Carbon
    {
        $raw = trim((string) $request->input($key));
        if ($raw === '') {
            return null;
        }

        try {
            return Dates::date($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function csv(string $name, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                fputcsv($out, array_values($row));
            }

            fclose($out);
        }, 'reporte-'.$name.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }
}