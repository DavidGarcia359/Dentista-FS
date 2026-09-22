<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Provider;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\ReminderService;
use App\Services\ScheduleService;
use App\Support\Dates;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Agenda de citas: vista de día y semana, alta rápida, reprogramación,
 * estatus, "agendar siguiente" y series de ortodoncia.
 */
class AppointmentController extends Controller
{
    public function __construct(
        protected AppointmentService $appointments,
        protected AvailabilityService $availability,
        protected ReminderService $reminders,
        protected ScheduleService $schedule,
    ) {}

    public function day(Request $request): View
    {
        $date = $this->requestedDate($request);

        $providers = $this->schedule->providers();

        $appointments = Appointment::query()
            ->with(['patient', 'provider', 'chair', 'procedures'])
            ->whereDate('starts_at', $date->toDateString())
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->orderBy('starts_at')
            ->get()
            ->groupBy('provider_id');

        $open = $this->schedule->openInterval($date);
        $closed = $open === null;
        $dayOpen = $open['start'] ?? null;
        $dayEnd = $open['end'] ?? null;

        return view('agenda.day', compact('date', 'providers', 'appointments', 'open', 'closed', 'dayOpen', 'dayEnd'));
    }

    public function week(Request $request): View
    {
        $weekStart = $this->weekStart($request);
        $days = collect(range(0, 6))
            ->map(fn (int $offset) => $weekStart->copy()->addDays($offset));

        $appointments = Appointment::query()
            ->with(['patient', 'provider'])
            ->whereBetween('starts_at', [
                $days->first()->copy()->startOfDay(),
                $days->last()->copy()->endOfDay(),
            ])
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (Appointment $a) => $a->starts_at->toDateString());

        return view('agenda.week', compact('days', 'appointments'));
    }

    /**
     * Formulario de nueva cita. Acepta pre-selecciones vía query (?fecha=&hora=&procedimiento=&dentista=&paciente=).
     */
    public function create(Request $request): View
    {
        $this->authorize('manage.appointments');

        $patients = Patient::orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone']);
        $providers = $this->schedule->providers();
        $procedures = Procedure::orderBy('name')->get();
        $chairs = \App\Models\Chair::query()->orderBy('sort')->get();

        $presets = [
            'fecha' => $request->input('fecha', today()->format('Y-m-d')),
            'hora' => $request->input('hora', '09:00'),
            'provider_id' => (int) $request->input('dentista'),
            'procedure_id' => (int) $request->input('procedimiento'),
            'patient_id' => (int) $request->input('paciente'),
            'duration' => (int) $request->input('duracion'),
        ];

        return view('agenda.form', compact('patients', 'providers', 'procedures', 'chairs', 'presets'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage.appointments');

        $data = $this->validateCreate($request);
        $patient = $this->resolvePatient($request);

        $duration = (int) ($data['duration'] ?? $this->autoDuration($data['procedures'] ?? []));

        if ($duration < 15) {
            return back()->withErrors(['duration' => 'Indica la duración de la cita o elige un procedimiento.'])->withInput();
        }

        $start = $this->buildDateTime($data['fecha'], $data['hora'], $data['timezone'] ?? '');
        $end = $start->copy()->addMinutes($duration);

        $chair = $this->resolveChair((int) $data['chair_id'], $start, $end);
        if (! $chair) {
            return back()->withErrors(['chair_id' => 'No hay sillón libre para ese horario.'])->withInput();
        }

        $conflict = $this->appointments->validate($data['provider_id'], $chair, $start, $end);
        if ($conflict) {
            return back()
                ->withErrors(['empalme' => $conflict['error']])
                ->with('alternatives', $conflict['alternatives'])
                ->withInput();
        }

        return DB::transaction(function () use ($request, $patient, $data, $start, $end, $chair, $duration) {
            $appointment = Appointment::create([
                'patient_id' => $patient->id,
                'provider_id' => $data['provider_id'],
                'chair_id' => $chair,
                'starts_at' => $start,
                'ends_at' => $end,
                'duration_minutes' => $duration,
                'status' => AppointmentStatus::Scheduled,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['procedures'])) {
                $appointment->procedures()->attach($data['procedures']);
            }

            $appointment->statusHistory()->create([
                'from_status' => null,
                'to_status' => AppointmentStatus::Scheduled,
                'user_id' => auth()->id(),
            ]);

            $this->reminders->scheduleForAppointment($appointment);

            AuditLog::log('appointment.created', $appointment, ['patient' => $patient->full_name]);

            return redirect()
                ->route('appointments.index', ['fecha' => $start->format('Y-m-d')])
                ->with('success', "Cita de {$patient->full_name} registrada.");
        });
    }

    public function edit(Request $request, Appointment $appointment): View
    {
        $this->authorize('manage.appointments');

        $appointment->load(['patient', 'provider', 'chair', 'procedures', 'statusHistory.user']);

        $patients = Patient::orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone']);
        $providers = $this->schedule->providers();
        $procedures = Procedure::orderBy('name')->get();
        $chairs = \App\Models\Chair::query()->orderBy('sort')->get();

        $selectedProcedures = $appointment->procedures->pluck('id')->map(fn ($id) => (int) $id)->all();
        $alternatives = $request->session()->pull('alternatives', []);

        return view('agenda.form', compact('appointment', 'patients', 'providers', 'procedures', 'chairs', 'selectedProcedures', 'alternatives'));
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage.appointments');

        $data = $this->validateCreate($request);

        $dirty = [];
        $wasRescheduled = false;

        $duration = (int) ($data['duration'] ?? $appointment->duration_minutes ?? $this->autoDuration($data['procedures'] ?? []));
        if ($duration < 15) {
            return back()->withErrors(['duration' => 'La duración debe ser de al menos 15 minutos.'])->withInput();
        }

        // Reprogramación
        if (isset($data['fecha'], $data['hora'])) {
$start = $this->buildDateTime($data['fecha'], $data['hora'], $data['timezone'] ?? '');
            $end = $start->copy()->addMinutes($duration);
            $chair = $this->resolveChair((int) $data['chair_id'], $start, $end, $appointment->id);

            if (! $chair && $appointment->chair_id) {
                return back()->withErrors(['chair_id' => 'El sillón no está libre en el nuevo horario.'])->withInput();
            }

            $conflict = $this->appointments->validate($data['provider_id'], $chair ?? $appointment->chair_id, $start, $end, $appointment->id);
            if ($conflict) {
                return back()
                    ->withErrors(['empalme' => $conflict['error']])
                    ->with('alternatives', $conflict['alternatives'])
                    ->withInput();
            }

            $wasRescheduled = ! $appointment->starts_at->eq($start) || $appointment->provider_id !== $data['provider_id'];
            $dirty['starts_at'] = $start;
            $dirty['ends_at'] = $end;
            $dirty['provider_id'] = $data['provider_id'];
            if ($chair) {
                $dirty['chair_id'] = $chair;
            }
        }

        $dirty['duration_minutes'] = $duration;
        $dirty['notes'] = $data['notes'] ?? null;

        DB::transaction(function () use ($appointment, $request, $data, $dirty, $wasRescheduled) {
            $appointment->update($dirty);

            $appointment->procedures()->sync($data['procedures'] ?? []);

            if (! empty($wasRescheduled)) {
                $this->appointments->changeStatus($appointment, AppointmentStatus::Rescheduled, 'Reprogramada: '.$appointment->starts_at->format('d/m/Y H:i'));
                $this->reminders->scheduleForAppointment($appointment);
            }

            AuditLog::log('appointment.updated', $appointment);
        });

        return redirect()
            ->route('appointments.index', ['fecha' => ($dirty['starts_at'] ?? $appointment->starts_at)->format('Y-m-d')])
            ->with('success', 'Cita actualizada.');
    }

    /**
     * Cambio rápido de estatus desde la ficha de la cita.
     */
    public function status(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage.appointments');

        $request->validate(['new_status' => ['required', 'in:confirmed,in_attention,completed,cancelled,no_show']]);

        $new = AppointmentStatus::from($request->input('new_status'));

        DB::transaction(function () use ($appointment, $new, $request) {
            $this->appointments->changeStatus($appointment, $new, $request->input('notes') ?: null);

            if ($new === AppointmentStatus::Cancelled) {
                $appointment->reminders()->where('status', 'pending')->delete();
            }
        });

        return redirect()
            ->route('appointments.edit', $appointment)
            ->with('success', 'Estatus actualizado a '.$new->label().'.');
    }

    /**
     * Formulario: agendar la siguiente cita tras una completada.
     */
    public function nextForm(Appointment $appointment): View
    {
        $this->authorize('manage.appointments');

        $offsets = $this->followUpOffsets();

        return view('agenda.next', compact('appointment', 'offsets'));
    }

    /**
     * Crea la siguiente cita en un solo paso (mismo paciente y dentista).
     */
    public function storeNext(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage.appointments');

        $request->validate(['offset' => ['required', 'array', 'min:1'], 'offset.*' => ['string']]);

        $base = $appointment->starts_at;

        $created = [];

        DB::transaction(function () use ($appointment, $request, $base, &$created) {
            foreach ($request->input('offset') as $key => $offset) {
                $start = $this->applyOffset($base, $offset, (int) $key);
                $end = $start->copy()->addMinutes(max(15, (int) $appointment->duration_minutes));

                $chair = $this->resolveChair($appointment->chair_id, $start, $end);
                if (! $chair) {
                    continue;
                }

                $conflict = $this->appointments->validate($appointment->provider_id, $chair, $start, $end);
                if ($conflict) {
                    continue;
                }

                $next = Appointment::create([
                    'patient_id' => $appointment->patient_id,
                    'provider_id' => $appointment->provider_id,
                    'chair_id' => $chair,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'duration_minutes' => max(15, (int) $appointment->duration_minutes),
                    'status' => AppointmentStatus::Scheduled,
                    'notes' => $request->input('notes') ?: null,
                ]);

                $next->procedures()->sync($appointment->procedures->pluck('id')->all());
                $next->statusHistory()->create([
                    'from_status' => null,
                    'to_status' => AppointmentStatus::Scheduled,
                    'user_id' => auth()->id(),
                ]);
                $this->reminders->scheduleForAppointment($next);
                AuditLog::log('appointment.created', $next, ['origin' => "siguiente de {$appointment->id}"]);
                $created[] = $next;
            }

            $this->appointments->changeStatus($appointment, AppointmentStatus::Completed);
        });

        if (! $created) {
            return back()->withErrors(['offset' => 'No se pudo agendar ninguna cita (horario ocupado). Elige otro día u horario.']);
        }

        return redirect()
            ->route('appointments.index', ['fecha' => $created[0]->starts_at->format('Y-m-d')])
            ->with('success', count($created).' cita(s) siguiente(s) agendada(s).');
    }

    /**
     * Genera una serie mensual (ortodoncia): N visitas a intervalos de un mes.
     */
    public function storeSeries(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage.appointments');

        $request->validate([
            'months' => ['required', 'integer', 'min:2', 'max:24'],
        ]);

        $created = [];

        DB::transaction(function () use ($appointment, $request, &$created) {
            for ($i = 1; $i <= (int) $request->input('months'); $i++) {
                $start = $appointment->starts_at->copy()->addMonths($i);
                $end = $start->copy()->addMinutes(max(15, (int) $appointment->duration_minutes));

                $chair = $this->resolveChair($appointment->chair_id, $start, $end);
                if (! $chair) {
                    continue;
                }

                $conflict = $this->appointments->validate($appointment->provider_id, $chair, $start, $end);
                if ($conflict) {
                    continue;
                }

                $series = Appointment::create([
                    'patient_id' => $appointment->patient_id,
                    'provider_id' => $appointment->provider_id,
                    'chair_id' => $chair,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'duration_minutes' => max(15, (int) $appointment->duration_minutes),
                    'status' => AppointmentStatus::Scheduled,
                    'notes' => 'Serie mensual ('.$i.'/'.$request->input('months').')',
                ]);

                $series->procedures()->sync($appointment->procedures->pluck('id')->all());
                $series->statusHistory()->create([
                    'from_status' => null,
                    'to_status' => AppointmentStatus::Scheduled,
                    'user_id' => auth()->id(),
                ]);
                $this->reminders->scheduleForAppointment($series);
                $created[] = $series;
            }
        });

        return redirect()
            ->route('appointments.index', ['fecha' => $created[0]?->starts_at->format('Y-m-d') ?? $appointment->starts_at->format('Y-m-d')])
            ->with('success', 'Serie de '.count($created).' cita(s) mensual(es) generada(s). Cada una se puede editar o cancelar individualmente.');
    }

    public function destroy(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage.appointments');

        $date = $appointment->starts_at->format('Y-m-d');

        DB::transaction(function () use ($appointment) {
            $appointment->reminders()->where('status', 'pending')->delete();
            AuditLog::log('appointment.deleted', $appointment, ['reason' => request()->input('notes')]);
            $appointment->delete();
        });

        return redirect()->route('appointments.index', ['fecha' => $date])->with('success', 'Cita eliminada.');
    }

    // ------------------------------------------------------------------ helpers

    protected function validateCreate(Request $request): array
    {
        return $request->validate([
            'fecha' => ['sometimes', 'required', 'date'],
            'hora' => ['sometimes', 'required', 'date_format:H:i'],
            'timezone' => ['sometimes', 'required', 'string'],
            'provider_id' => ['required', 'exists:providers,id'],
            'chair_id' => ['nullable', 'integer'],
            'procedures' => ['nullable', 'array'],
            'procedures.*' => ['integer', 'exists:procedures,id'],
            'duration' => ['nullable', 'integer', 'min:15', 'max:600'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'new_patient_name' => ['nullable', 'string', 'max:120', 'min:2', 'required_without:patient_id'],
            'new_patient_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() .-]{8,20}$/', 'required_with:new_patient_name'],
            'patient_id' => ['nullable', 'integer', 'exists:patients,id', 'required_without:new_patient_name'],
        ]);
    }

    protected function resolvePatient(Request $request): Patient
    {
        if ($request->filled('patient_id')) {
            return Patient::findOrFail((int) $request->input('patient_id'));
        }

        $name = trim((string) $request->input('new_patient_name'));
        $parts = preg_split('/\s+/', $name, 2);

        return Patient::create([
            'first_name' => $parts[0] ?: 'Paciente',
            'last_name' => $parts[1] ?? '',
            'phone' => \App\Support\Phones::normalize((string) $request->input('new_patient_phone')) ?? (string) $request->input('new_patient_phone'),
        ]);
    }

    protected function buildDateTime(string $date, string $time, string $timezone): Carbon
    {
        $parsed = Carbon::createFromFormat('Y-m-d', $date, config('app.timezone'))->setTimeFromTimeString($time);

        // El cliente puede ser de otra zona horaria; se interpreta allí y se convierte.
        $clientTz = trim($timezone) !== '' ? trim($timezone) : null;

        if ($clientTz && $clientTz !== config('app.timezone')) {
            return Carbon::createFromFormat('Y-m-d H:i', $date.' '.$time, $clientTz)
                ->setTimezone(config('app.timezone'));
        }

        return $parsed;
    }

    protected function autoDuration(array $procedureIds): int
    {
        if (! $procedureIds) {
            return 30;
        }

        return (int) Procedure::query()->whereIn('id', $procedureIds)->sum('default_duration_minutes') ?: 30;
    }

    protected function resolveChair(int $preferred, Carbon $start, Carbon $end, ?int $ignoreId = null): ?int
    {
        $chairs = \App\Models\Chair::query()->orderBy('sort')->pluck('id')->all();

        if ($preferred) {
            return $preferred;
        }

        foreach ($chairs as $chairId) {
            $busy = \App\Models\Appointment::query()
                ->where('chair_id', $chairId)
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if (! $busy) {
                return $chairId;
            }
        }

        return null;
    }

    protected function requestedDate(Request $request): Carbon
    {
        $date = $request->input('fecha');
        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return Carbon::createFromFormat('Y-m-d', $date, config('app.timezone'))->startOfDay();
        }

        return today();
    }

    protected function weekStart(Request $request): Carbon
    {
        $date = $this->requestedDate($request);
        $dow = (int) $date->isoWeekday();

        return $date->copy()->startOfDay()->subDays($dow - 1);
    }

    protected function followUpOffsets(): array
    {
        return [
            '1 semana' => '+1 week',
            '2 semanas' => '+2 weeks',
            '1 mes' => '+1 month',
            '3 meses' => '+3 months',
            '6 meses' => '+6 months',
            '1 año' => '+1 year',
        ];
    }

    protected function applyOffset(Carbon $base, string $offset, int $index): Carbon
    {
        $next = $base->copy()->modify($offset);

        // Conserva el horario original de la cita madre.
        return $next->setTimeFrom($base);
    }
}
