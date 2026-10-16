<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Services\AppointmentService;
use Dental\Services\ScheduleService;

/**
 * Agenda: vista del día (lista) y alta de citas.
 * La vista de columnas por dentista y la semana son tarjetas propias.
 */
final class AppointmentController extends Controller
{
    /** @var array<string, string> etiquetas en español de los 7 estatus */
    public const STATUS_LABELS = [
        'scheduled' => 'Programada',
        'confirmed' => 'Confirmada',
        'in_attention' => 'En atención',
        'completed' => 'Completada',
        'cancelled' => 'Cancelada',
        'no_show' => 'No asistió',
        'rescheduled' => 'Reprogramada',
    ];

    public function __construct(
        Auth $auth,
        private AppointmentService $service,
        private AppointmentRepository $appointments,
        private ScheduleService $schedule,
        private PatientRepository $patients,
        private ProviderRepository $providers,
        private ChairRepository $chairs,
        private ProcedureRepository $procedures,
    ) {
        parent::__construct($auth);
    }

    public function day(Request $request): Response
    {
        if ($deny = $this->guard('view.appointments')) {
            return $deny;
        }

        $date = (string) $request->query('fecha', date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $date = date('Y-m-d');
        }

        $open = $this->schedule->openIntervalFor($date);
        $byProvider = [];

        foreach ($this->appointments->byDate($date) as $row) {
            $byProvider[(int) $row['provider_id']][] = $row;
        }

        return $this->render('agenda/day', [
            'title' => 'Agenda del día',
            'date' => $date,
            'open' => $open,
            'closed' => $open === null,
            'providers' => $this->activeProviders(),
            'byProvider' => $byProvider,
            'statuses' => self::STATUS_LABELS,
        ]);
    }

    public function week(Request $request): Response
    {
        if ($deny = $this->guard('view.appointments')) {
            return $deny;
        }

        $fecha = (string) $request->query('fecha', date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            $fecha = date('Y-m-d');
        }

        // Lunes de la semana que contiene $fecha (0=domingo … 6=sábado).
        $offset = ((int) date('w', strtotime($fecha)) + 6) % 7;
        $weekStart = date('Y-m-d', strtotime($fecha) - $offset * 86400);
        $weekEnd = date('Y-m-d', strtotime($weekStart . ' +7 days'));

        $byDate = [];

        foreach ($this->appointments->byWeek($weekStart, $weekEnd) as $row) {
            $byDate[substr((string) $row['starts_at'], 0, 10)][] = $row;
        }

        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $days[] = date('Y-m-d', strtotime($weekStart) + $i * 86400);
        }

        return $this->render('agenda/week', [
            'title' => 'Agenda de la semana',
            'days' => $days,
            'byDate' => $byDate,
            'statuses' => self::STATUS_LABELS,
        ]);
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        $fecha = (string) $request->query('fecha', date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            $fecha = date('Y-m-d');
        }

        $hora = (string) $request->query('hora', '09:00');

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) !== 1) {
            $hora = '09:00';
        }

        return $this->render('agenda/form', [
            'title' => 'Nueva cita',
            'appointment' => null,
            'patients' => $this->activePatients(),
            'providers' => $this->activeProviders(),
            'chairs' => $this->activeChairs(),
            'procedures' => $this->activeProcedures(),
            'selectedProcedures' => [],
            'presets' => [
                'fecha' => $fecha,
                'hora' => $hora,
                'provider_id' => (int) $request->query('dentista', 0),
            ],
            'errors' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $data = $this->data($request);
        $errors = $this->validate($data);

        $procedureRows = $this->activeProcedures();

        // Duración: la del formulario, o si viene vacía/inválida, la suma de los procedimientos.
        if ($data['duration'] < 15) {
            $data['duration'] = $this->autoDuration($data['procedures'], $procedureRows);
        }

        if ($data['duration'] < 15) {
            $errors['duration'] = 'Indica la duración de la cita (mínimo 15 minutos).';
        }

        if ($errors !== []) {
            return $this->form($data, $errors);
        }

        $startsAt = $data['fecha'] . ' ' . $data['hora'] . ':00';
        $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + $data['duration'] * 60);

        $conflict = $this->service->validate($data['provider_id'], $data['chair_id'], $startsAt, $endsAt);

        if ($conflict !== null) {
            return $this->form($data, ['form' => $conflict]);
        }

        $this->appointments->create(
            $data['patient_id'],
            $data['provider_id'],
            $data['chair_id'],
            $startsAt,
            $endsAt,
            $data['duration'],
            $data['notes'],
            $data['procedures'],
            (int) $this->auth->id(),
        );

        $patient = $this->patients->find($data['patient_id']);
        $name = $patient !== null
            ? trim($patient['first_name'] . ' ' . $patient['last_name'])
            : '';

        return $this->flashTo('/agenda?fecha=' . $data['fecha'], 'Cita de ' . $name . ' registrada.');
    }

    /** Re-render del formulario con errores y lo capturado. */
    private function form(array $data, array $errors): Response
    {
        return $this->render('agenda/form', [
            'title' => 'Nueva cita',
            'appointment' => null,
            'patients' => $this->activePatients(),
            'providers' => $this->activeProviders(),
            'chairs' => $this->activeChairs(),
            'procedures' => $this->activeProcedures(),
            'selectedProcedures' => $data['procedures'],
            'presets' => $data,
            'errors' => $errors,
        ]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $procedures = $request->input('procedures', []);
        $procedures = is_array($procedures) ? array_map('intval', $procedures) : [];
        $procedures = array_values(array_filter($procedures, static fn (int $p): bool => $p > 0));

        return [
            'patient_id' => (int) $request->input('patient_id', 0),
            'provider_id' => (int) $request->input('provider_id', 0),
            'chair_id' => (int) $request->input('chair_id', 0),
            'fecha' => trim((string) $request->input('fecha', '')),
            'hora' => trim((string) $request->input('hora', '')),
            'duration' => max(0, (int) $request->input('duration', 0)),
            'notes' => trim((string) $request->input('notes', '')) ?: null,
            'procedures' => $procedures,
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data): array
    {
        $errors = [];

        if ($data['patient_id'] <= 0 || $this->patients->find($data['patient_id']) === null) {
            $errors['patient_id'] = 'Selecciona un paciente.';
        }

        if ($data['provider_id'] <= 0) {
            $errors['provider_id'] = 'Selecciona un dentista.';
        }

        if ($data['chair_id'] <= 0) {
            $errors['chair_id'] = 'Selecciona un sillón.';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['fecha']) !== 1) {
            $errors['fecha'] = 'Indica una fecha válida.';
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data['hora']) !== 1) {
            $errors['hora'] = 'Indica una hora válida (HH:MM).';
        }

        if ($data['procedures'] === []) {
            $errors['procedures'] = 'Selecciona al menos un procedimiento.';
        }

        return $errors;
    }

    /** @param list<int> $selected @param list<array<string, mixed>> $rows */
    private function autoDuration(array $selected, array $rows): int
    {
        $byId = [];

        foreach ($rows as $row) {
            $byId[(int) $row['id']] = (int) $row['default_duration_minutes'];
        }

        $total = 0;

        foreach ($selected as $id) {
            $total += $byId[$id] ?? 0;
        }

        return $total;
    }

    /** @return list<array<string, mixed>> */
    private function activePatients(): array
    {
        return $this->patients->all();
    }

    /** @return list<array<string, mixed>> */
    private function activeProviders(): array
    {
        return array_values(array_filter(
            $this->providers->all(),
            static fn (array $p): bool => (bool) $p['is_active'],
        ));
    }

    /** @return list<array<string, mixed>> */
    private function activeChairs(): array
    {
        return array_values(array_filter(
            $this->chairs->all(),
            static fn (array $c): bool => (bool) $c['is_active'],
        ));
    }

    /** @return list<array<string, mixed>> */
    private function activeProcedures(): array
    {
        return array_values(array_filter(
            $this->procedures->all(),
            static fn (array $p): bool => (bool) $p['is_active'],
        ));
    }
}
