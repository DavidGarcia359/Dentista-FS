<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Services\AppointmentSeriesService;
use Dental\Services\ReminderService;

/**
 * Series de citas mensuales (ortodoncia): genera N visitas mensuales
 * (todo-o-nada) con el mismo dentista, sillón y procedimiento. Cada
 * visita es una cita normal, editable por su ficha.
 */
final class SeriesController extends Controller
{
    public function __construct(
        Auth $auth,
        private AppointmentSeriesService $service,
        private PatientRepository $patients,
        private ProviderRepository $providers,
        private ChairRepository $chairs,
        private ProcedureRepository $procedures,
        private ReminderService $reminders,
    ) {
        parent::__construct($auth);
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        $fecha = (string) $request->query('fecha', date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1 || $fecha < date('Y-m-d')) {
            $fecha = date('Y-m-d');
        }

        return $this->render('agenda/series_form', [
            'title' => 'Nueva serie de citas',
            'patients' => $this->patients->all(),
            'providers' => $this->active($this->providers->all()),
            'chairs' => $this->active($this->chairs->all()),
            'procedures' => $this->active($this->procedures->all()),
            'presets' => ['fecha' => $fecha],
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

        // Duración: la del formulario, o si viene vacía/inválida, la del
        // procedimiento elegido (una serie = un procedimiento).
        if ($data['duration'] < 15) {
            foreach ($this->procedures->all() as $pr) {
                if ((int) $pr['id'] === $data['procedure_id']) {
                    $data['duration'] = (int) $pr['default_duration_minutes'];
                    break;
                }
            }
        }

        if ($data['duration'] < 15 || $data['duration'] > 600) {
            $errors['duration'] = 'Indica la duración de cada visita (15-600 minutos).';
        }

        if ($errors !== []) {
            return $this->form($data, $errors);
        }

        $result = $this->service->create($data);

        if ($result['error'] !== null) {
            return $this->form($data, ['form' => $result['error']]);
        }

        // Recordatorio pendiente por visita (misma regla que las citas sueltas).
        $patient = $this->patients->find($data['patient_id']);
        $phone = (string) ($patient['phone'] ?? '');

        foreach ($result['visits'] as $visit) {
            $this->reminders->schedule((int) $visit['id'], $phone, $visit['starts_at'], (int) $this->auth->id());
        }

        $count = count($result['visits']);

        return $this->flashTo(
            '/dashboard?fecha=' . $data['fecha'],
            'Serie creada: ' . $count . ' visita' . ($count === 1 ? '' : 's') . ' mensual' . ($count === 1 ? '' : 'es') . '.',
        );
    }

    /** Re-render del formulario con errores y lo capturado. */
    private function form(array $data, array $errors): Response
    {
        return $this->render('agenda/series_form', [
            'title' => 'Nueva serie de citas',
            'patients' => $this->patients->all(),
            'providers' => $this->active($this->providers->all()),
            'chairs' => $this->active($this->chairs->all()),
            'procedures' => $this->active($this->procedures->all()),
            'presets' => $data,
            'errors' => $errors,
        ]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return [
            'patient_id' => (int) $request->input('patient_id', 0),
            'provider_id' => (int) $request->input('provider_id', 0),
            'chair_id' => (int) $request->input('chair_id', 0),
            'procedure_id' => (int) $request->input('procedure_id', 0),
            'duration' => max(0, (int) $request->input('duration', 0)),
            'fecha' => trim((string) $request->input('fecha', '')),
            'hora' => trim((string) $request->input('hora', '')),
            'visits' => (int) $request->input('visits', 0),
            'notes' => trim((string) $request->input('notes', '')) ?: null,
            'user_id' => (int) $this->auth->id(),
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

        if ($data['procedure_id'] <= 0) {
            $errors['procedure_id'] = 'Selecciona el procedimiento de la serie.';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['fecha']) !== 1) {
            $errors['fecha'] = 'Indica una fecha de inicio válida.';
        } elseif ($data['fecha'] < date('Y-m-d')) {
            $errors['fecha'] = 'No puedes agendar series en fechas pasadas.';
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data['hora']) !== 1) {
            $errors['hora'] = 'Indica una hora válida (HH:MM).';
        } elseif (! isset($errors['fecha']) && ($data['fecha'] . ' ' . $data['hora'] . ':00') <= date('Y-m-d H:i:s')) {
            $errors['hora'] = 'No puedes iniciar una serie en un horario que ya pasó.';
        }

        if ($data['visits'] < AppointmentSeriesService::MIN_VISITS || $data['visits'] > AppointmentSeriesService::MAX_VISITS) {
            $errors['visits'] = 'El número de visitas debe estar entre '
                . AppointmentSeriesService::MIN_VISITS . ' y ' . AppointmentSeriesService::MAX_VISITS . '.';
        }

        return $errors;
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function active(array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $r): bool => (bool) $r['is_active']));
    }
}
