<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\AttachmentRepository;
use Dental\Repositories\BotConversationRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\ClinicalNoteRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Repositories\TreatmentPlanRepository;
use Dental\Services\AppointmentService;
use Dental\Services\AttachmentService;
use Dental\Services\MessageTemplate;
use Dental\Services\ReminderRules;
use Dental\Services\ReminderService;
use Dental\Services\ScheduleService;
use Dental\Services\WhatsApp;
use Dental\Support\ColorPalette;
use RuntimeException;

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

    /** @var list<string> estatus alcanzables desde el formulario de la ficha */
    public const CHANGABLE = ['confirmed', 'in_attention', 'completed', 'cancelled', 'no_show'];

    public function __construct(
        Auth $auth,
        private AppointmentService $service,
        private AppointmentRepository $appointments,
        private ScheduleService $schedule,
        private PatientRepository $patients,
        private ProviderRepository $providers,
        private ChairRepository $chairs,
        private ProcedureRepository $procedures,
        private SettingRepository $settings,
        private ReminderService $reminders,
        private ClinicalNoteRepository $clinicalNotes,
        private TreatmentPlanRepository $plans,
        private ProviderBlockRepository $blocks,
        private ?BotConversationRepository $botConversations = null,
        private ?PaymentRepository $payments = null,
        private ?AttachmentRepository $attachments = null,
        private ?AttachmentService $attachmentService = null,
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

        // La ventana independiente de Agenda fue eliminada: esta ruta solo
        // sirve el fragmento del calendario embebido dentro de Inicio (/dashboard).
        $isHtmx = (string) $request->header('HX-Request', '') === 'true'
            && (string) $request->header('HX-Boosted', '') !== 'true';

        if (! $isHtmx) {
            $target = $date !== date('Y-m-d')
                ? '/dashboard?fecha=' . rawurlencode($date)
                : '/dashboard';

            return Response::redirect($target);
        }

        $open = $this->schedule->openIntervalFor($date);
        $byProvider = [];

        foreach ($this->appointments->byDate($date) as $row) {
            $byProvider[(int) $row['provider_id']][] = $row;
        }

        $blocksByProvider = [];
        $globalBlocks = [];

        foreach ($this->blocks->forDate($date) as $block) {
            if ($block['provider_id'] === null) {
                $globalBlocks[] = $block;
            } else {
                $blocksByProvider[(int) $block['provider_id']][] = $block;
            }
        }

        $data = [
            'title' => 'Agenda del día',
            'date' => $date,
            'open' => $open,
            'closed' => $open === null,
            'providers' => $this->activeProviders(),
            'byProvider' => $byProvider,
            'blocksByProvider' => $blocksByProvider,
            'globalBlocks' => $globalBlocks,
            'statuses' => self::STATUS_LABELS,
            'providerColors' => ColorPalette::parseColorMap($this->settings->get('provider_colors')),
            'chairColors' => ColorPalette::parseColorMap($this->settings->get('chair_colors')),
            'clinicName' => (string) ($this->settings->get('clinic_name') ?: 'Dental FS'),
            'whatsappRequests' => $this->botConversations !== null ? $this->botConversations->pendingAssistantRequests() : [],
        ];

        return $this->renderFragment('agenda/day', $data);
    }

    public function week(Request $request): Response
    {
        if ($deny = $this->guard('view.appointments')) {
            return $deny;
        }

        $isHtmx = (string) $request->header('HX-Request', '') === 'true'
            && (string) $request->header('HX-Boosted', '') !== 'true';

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

        $data = [
            'title' => 'Agenda de la semana',
            'days' => $days,
            'byDate' => $byDate,
            'statuses' => self::STATUS_LABELS,
            'providerColors' => ColorPalette::parseColorMap($this->settings->get('provider_colors')),
            'chairColors' => ColorPalette::parseColorMap($this->settings->get('chair_colors')),
        ];

        return $isHtmx ? $this->renderFragment('agenda/week', $data) : $this->render('agenda/week', $data);
    }

    public function show(Request $request, array $params): Response
    {
        if ($deny = $this->guard('view.appointments')) {
            return $deny;
        }

        $appointment = $this->appointments->find((int) ($params['id'] ?? 0));

        if ($appointment === null) {
            return Response::html('Cita no encontrada.', 404);
        }

        // Confirmación del paciente: debe confirmar hasta N horas antes de la cita.
        $times = ReminderRules::fromSetting($this->settings->get('reminder_rule'));
        $confirmBy = ReminderRules::confirmBy((string) $appointment['starts_at'], (int) $times['confirm']);
        $apptStatus = (string) $appointment['status'];

        $confirmState = match (true) {
            in_array($apptStatus, ['cancelled', 'no_show', 'rescheduled'], true) => 'none',
            in_array($apptStatus, ['confirmed', 'in_attention', 'completed'], true) => 'ok',
            new \DateTimeImmutable('now') > $confirmBy => 'late',
            default => 'pending',
        };

        $apptDate = date('Y-m-d', strtotime((string) $appointment['starts_at']));
        $rescheduleDate = $apptDate < date('Y-m-d') ? date('Y-m-d') : $apptDate;

        $canViewPayments = $this->auth->can('view.payments') || $this->auth->can('manage.payments');
        $canManagePayments = $this->auth->can('manage.payments');
        $canUploadFiles = $this->auth->can('manage.patients') || $this->auth->can('manage.medical_history');

        return $this->render('agenda/show', [
            'title' => 'Cita de ' . $appointment['patient_name'],
            'appointment' => $appointment,
            'confirmBy' => $confirmBy->format('d/m/Y H:i'),
            'confirmHours' => (int) $times['confirm'],
            'confirmState' => $confirmState,
            'statuses' => self::STATUS_LABELS,
            'changable' => self::CHANGABLE,
            'history' => $this->appointments->statusHistory((int) $appointment['id']),
            'desde' => $this->backTo($request),
            'waLink' => $this->whatsappLink($appointment),
            'series' => $this->seriesInfo($appointment),
            'rescheduleDate' => $rescheduleDate,
            'rescheduleTimeline' => $this->buildTimeline(
                $rescheduleDate,
                (int) $appointment['provider_id'],
                (int) $appointment['chair_id'],
                (int) $appointment['id'],
            ),
            'clinicalNotes' => $this->auth->can('view.medical_history')
                ? $this->clinicalNotes->forAppointment((int) $appointment['id'])
                : [],
            'canWriteNotes' => $this->auth->can('manage.medical_history'),
            'providerColors' => ColorPalette::parseColorMap($this->settings->get('provider_colors')),
            'chairColors' => ColorPalette::parseColorMap($this->settings->get('chair_colors')),
            'appointmentPayments' => ($canViewPayments && $this->payments !== null)
                ? $this->payments->forAppointment((int) $appointment['id'])
                : [],
            'appointmentAttachments' => $this->attachments !== null
                ? $this->attachments->forAppointment((int) $appointment['id'])
                : [],
            'canViewPayments' => $canViewPayments,
            'canManagePayments' => $canManagePayments,
            'canUploadFiles' => $canUploadFiles,
            'canManageAppointments' => $this->auth->can('manage.appointments'),
        ]);
    }

    /** Nota de evolución por cita (registro clínico; permiso manage.medical_history). */
    public function addNote(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.medical_history')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $appointment = $this->appointments->find((int) ($params['id'] ?? 0));
        $ficha = '/agenda/citas/' . (int) ($params['id'] ?? 0);

        if ($appointment === null) {
            return Response::html('Cita no encontrada.', 404);
        }

        $body = trim((string) $request->input('body', ''));

        if ($body === '') {
            return $this->flashTo($ficha, 'Escribe la nota de evolución.', 'error');
        }

        if (mb_strlen($body) > ClinicalNoteRepository::MAX_BODY) {
            return $this->flashTo(
                $ficha,
                'La nota no puede superar ' . ClinicalNoteRepository::MAX_BODY . ' caracteres.',
                'error',
            );
        }

        $this->clinicalNotes->create((int) $appointment['id'], (int) $this->auth->id(), $body);
        Audit::log('clinical_note_add', 'appointment', (int) $appointment['id']);

        return $this->flashTo($ficha, 'Nota de evolución registrada.');
    }

    /** Etiqueta de la serie a la que pertenece la cita, o null si es suelta. */
    private function seriesInfo(array $appointment): ?string
    {
        $seriesId = (int) ($appointment['series_id'] ?? 0);

        if ($seriesId <= 0) {
            return null;
        }

        $row = $this->appointments->seriesVisit($seriesId, (int) $appointment['id']);

        if ($row === null) {
            return null;
        }

        return 'Serie #' . $seriesId . ' · visita ' . (int) $row['position'] . ' de ' . (int) $row['total'];
    }

    /** Enlace wa.me con la plantilla renderizada; null sin teléfono válido. */
    private function whatsappLink(array $appointment): ?string
    {
        $number = WhatsApp::normalize((string) ($appointment['patient_phone'] ?? ''));

        if ($number === null) {
            return null;
        }

        $template = $this->settings->get('whatsapp_template') ?? MessageTemplate::DEFAULT;
        $startsAt = (string) $appointment['starts_at'];

        $message = MessageTemplate::render($template, [
            'paciente' => $appointment['patient_name'],
            'fecha' => date('d/m/Y', strtotime($startsAt)),
            'hora' => date('H:i', strtotime($startsAt)),
            'dentista' => $appointment['provider_name'],
            'reglamento' => $this->settings->get('appointment_policy') ?? SettingsController::DEFAULT_POLICY,
        ]);

        return WhatsApp::link($number, $message);
    }

    public function status(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $back = $this->backTo($request);
        $stay = (string) $request->input('stay', '') === '1';
        $appointment = $this->appointments->find((int) ($params['id'] ?? 0));

        if ($appointment === null) {
            return Response::html('Cita no encontrada.', 404);
        }

        $new = (string) $request->input('new_status', '');

        if (! in_array($new, self::CHANGABLE, true)) {
            return $this->flashTo($back, 'Estatus no válido.', 'error');
        }

        // Una vez cerrada la cita (completada, cancelada o no asistió) su estatus queda bloqueado.
        if (in_array((string) $appointment['status'], ['completed', 'cancelled', 'no_show'], true)) {
            return $this->flashTo($back, 'Esta cita ya fue cerrada y su estatus no puede modificarse.', 'error');
        }

        $label = self::STATUS_LABELS[$new] ?? $new;

        if ($new === (string) $appointment['status']) {
            return $this->flashTo($back, 'La cita ya está en ' . $label . '.');
        }

        $rawNotes = trim((string) $request->input('notes', ''));

        if ($new !== 'completed') {
            $notes = $rawNotes !== '' ? $rawNotes : null;

            if ($notes !== null && mb_strlen($notes) > 200) {
                return $this->flashTo($back, 'El motivo no puede pasar de 200 caracteres.', 'error');
            }

            $changed = $this->appointments->changeStatus(
                (int) $appointment['id'],
                (string) $appointment['status'],
                $new,
                $notes,
                (int) $this->auth->id(),
            );

            if (! $changed) {
                return $this->flashTo($back, 'La cita cambió con otro usuario; recarga la página.', 'error');
            }

            Audit::log('appointment_status', 'appointment', (int) $appointment['id'], [
                'patient_id' => (int) $appointment['patient_id'],
                'from' => (string) $appointment['status'],
                'to' => $new,
                'notes' => $notes,
            ]);

            return $this->flashTo($back, 'Estatus actualizado a ' . $label . '.');
        }

        // ---- Finalizar cita (completed): pago opcional, nota clínica y adjuntos (imagen / documento PDF) ----
        if (mb_strlen($rawNotes) > ClinicalNoteRepository::MAX_BODY) {
            return $this->flashTo(
                $back,
                'La nota no puede superar ' . ClinicalNoteRepository::MAX_BODY . ' caracteres.',
                'error',
            );
        }

        $canManagePayments = $this->auth->can('manage.payments') && $this->payments !== null;
        $paymentMethod = trim((string) $request->input('payment_method', 'none'));
        $paymentAmount = (float) $request->input('payment_amount', 0);
        $recordPayment = false;

        if ($canManagePayments && $paymentMethod !== '' && $paymentMethod !== 'none') {
            if (! isset(PaymentRepository::METHODS[$paymentMethod])) {
                return $this->flashTo($back, 'Método de pago no válido.', 'error');
            }

            if ($paymentAmount <= 0 || $paymentAmount > PaymentRepository::MAX_AMOUNT) {
                return $this->flashTo(
                    $back,
                    'Indica un importe válido mayor a $0.00 para registrar el pago, o elige "Sin cobro ahora".',
                    'error',
                );
            }

            $recordPayment = true;
        }

        $canUploadFiles = ($this->auth->can('manage.patients') || $this->auth->can('manage.medical_history'))
            && $this->attachments !== null
            && $this->attachmentService !== null;
        $uploadedFiles = $canUploadFiles ? $this->normalizeUploadedFiles($_FILES['files'] ?? null) : [];

        if (count($uploadedFiles) > AttachmentService::MAX_FILES) {
            return $this->flashTo(
                $back,
                'Máximo ' . AttachmentService::MAX_FILES . ' archivos por carga.',
                'error',
            );
        }

        $historyParts = [];
        if ($recordPayment) {
            $methodName = PaymentRepository::METHODS[$paymentMethod] ?? $paymentMethod;
            $historyParts[] = 'Pago: ' . $methodName . ' ($' . number_format($paymentAmount, 2) . ')';
        }
        if ($rawNotes !== '') {
            $historyParts[] = $rawNotes;
        }
        $historyNote = $historyParts !== [] ? mb_substr(implode(' · ', $historyParts), 0, 200) : null;

        $changed = $this->appointments->changeStatus(
            (int) $appointment['id'],
            (string) $appointment['status'],
            $new,
            $historyNote,
            (int) $this->auth->id(),
        );

        if (! $changed) {
            return $this->flashTo($back, 'La cita cambió con otro usuario; recarga la página.', 'error');
        }

        $summaryParts = ['Cita finalizada'];

        if ($recordPayment) {
            $planId = ! empty($appointment['treatment_plan_id']) ? (int) $appointment['treatment_plan_id'] : null;
            $paymentNotes = $rawNotes !== ''
                ? mb_substr($rawNotes, 0, 1000)
                : ('Pago al finalizar cita #' . (int) $appointment['id']);

            $paymentId = $this->payments->create([
                'patient_id' => (int) $appointment['patient_id'],
                'appointment_id' => (int) $appointment['id'],
                'treatment_plan_id' => $planId,
                'amount' => $paymentAmount,
                'method' => $paymentMethod,
                'received_at' => date('Y-m-d H:i:s'),
                'notes' => $paymentNotes,
                'user_id' => $this->auth->id(),
            ]);

            if ($planId !== null) {
                $this->plans->completeIfPaid($planId);
            }

            Audit::log('payment_create', 'payment', $paymentId, [
                'patient_id' => (int) $appointment['patient_id'],
                'appointment_id' => (int) $appointment['id'],
                'amount' => $paymentAmount,
                'method' => $paymentMethod,
                'treatment_plan_id' => $planId,
            ]);

            $summaryParts[] = 'Pago: ' . (PaymentRepository::METHODS[$paymentMethod] ?? $paymentMethod)
                . ' ($' . number_format($paymentAmount, 2) . ')';
        }

        if ($rawNotes !== '' && $this->auth->can('manage.medical_history')) {
            $this->clinicalNotes->create((int) $appointment['id'], (int) $this->auth->id(), $rawNotes);
            Audit::log('clinical_note_add', 'appointment', (int) $appointment['id'], [
                'patient_id' => (int) $appointment['patient_id'],
            ]);
            $summaryParts[] = 'Nota registrada';
        }

        $savedFiles = 0;
        $fileErrors = [];

        if ($uploadedFiles !== [] && $this->attachmentService !== null && $this->attachments !== null) {
            foreach ($uploadedFiles as $file) {
                try {
                    $meta = $this->attachmentService->validateAndStore((int) $appointment['patient_id'], $file);
                    $this->attachments->create([
                        'patient_id' => (int) $appointment['patient_id'],
                        'appointment_id' => (int) $appointment['id'],
                        'original_name' => $meta['original_name'],
                        'stored_name' => $meta['stored_name'],
                        'mime' => $meta['mime'],
                        'size' => $meta['size'],
                        'created_by' => $this->auth->id(),
                    ]);
                    $savedFiles++;
                } catch (RuntimeException $e) {
                    $fileErrors[] = $file['name'] . ': ' . $e->getMessage();
                }
            }

            if ($savedFiles > 0) {
                Audit::log('attachment_upload', 'patient', (int) $appointment['patient_id'], [
                    'appointment_id' => (int) $appointment['id'],
                    'count' => $savedFiles,
                ]);
                $summaryParts[] = $savedFiles . ' archivo(s) adjunto(s)';
            }
        }

        Audit::log('appointment_status', 'appointment', (int) $appointment['id'], [
            'patient_id' => (int) $appointment['patient_id'],
            'from' => (string) $appointment['status'],
            'to' => $new,
            'payment_method' => $recordPayment ? $paymentMethod : null,
            'payment_amount' => $recordPayment ? $paymentAmount : null,
            'files_count' => $savedFiles,
            'notes' => $historyNote,
        ]);

        $target = $stay ? $back : ('/agenda/citas/' . (int) $appointment['id']);
        $message = implode(' · ', $summaryParts) . '.';

        if ($fileErrors !== []) {
            return $this->flashTo($target, $message . ' Aviso en archivos: ' . implode(' | ', $fileErrors), 'error');
        }

        return $this->flashTo($target, $message);
    }

    /** Mueve la cita a otra fecha/hora: valida horario, bloqueos y empalmes
     *  (excluyéndose a sí misma) y deja constancia en el historial. */
    public function reschedule(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $appointment = $this->appointments->find((int) ($params['id'] ?? 0));

        if ($appointment === null) {
            return Response::html('Cita no encontrada.', 404);
        }

        $ficha = '/agenda/citas/' . (int) $appointment['id'];

        if (in_array((string) $appointment['status'], ['completed', 'cancelled', 'no_show'], true)) {
            return $this->flashTo($ficha, 'No se puede reprogramar una cita que ya fue cerrada.', 'error');
        }

        if (strtotime((string) $appointment['starts_at']) <= time()) {
            return $this->flashTo($ficha, 'No se puede reprogramar una cita cuya fecha y hora ya pasaron.', 'error');
        }

        $fecha = trim((string) $request->input('fecha', ''));
        $hora = trim((string) $request->input('hora', ''));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1
            || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) !== 1) {
            return $this->flashTo($ficha, 'Indica una fecha y una hora válidas.', 'error');
        }

        if ($fecha < date('Y-m-d')) {
            return $this->flashTo($ficha, 'No se puede reprogramar una cita a una fecha pasada.', 'error');
        }

        $newStart = $fecha . ' ' . $hora . ':00';

        if ($newStart <= date('Y-m-d H:i:s')) {
            return $this->flashTo($ficha, 'No se puede reprogramar una cita a un horario que ya pasó.', 'error');
        }

        if ($newStart === (string) $appointment['starts_at']) {
            return $this->flashTo($ficha, 'La cita ya está en esa fecha y hora.');
        }

        $duration = max(15, (int) $appointment['duration_minutes']);
        $newEnd = date('Y-m-d H:i:s', strtotime($newStart) + $duration * 60);

        $conflict = $this->service->validate(
            (int) $appointment['provider_id'],
            (int) $appointment['chair_id'],
            $newStart,
            $newEnd,
            (int) $appointment['id'],
            false,
        );

        if ($conflict !== null) {
            return $this->flashTo($ficha, $conflict, 'error');
        }

        $note = 'Reprogramada: de ' . date('d/m/Y H:i', strtotime($appointment['starts_at']))
            . ' a ' . date('d/m/Y H:i', strtotime($newStart));

        $moved = $this->appointments->reschedule(
            (int) $appointment['id'],
            (string) $appointment['status'],
            $newStart,
            $newEnd,
            $note,
            (int) $this->auth->id(),
        );

        if (! $moved) {
            return $this->flashTo($ficha, 'La cita cambió con otro usuario; recarga la página.', 'error');
        }

        $this->blocks->supplantDeadTime((int) $appointment['provider_id'], $newStart, $newEnd);

        Audit::log('appointment_reschedule', 'appointment', (int) $appointment['id'], [
            'from' => (string) $appointment['starts_at'],
            'to' => $newStart,
        ]);

        // Regenera el recordatorio pendiente para la nueva fecha/hora
        // (los ya enviados se conservan en la fila original).
        $movedAppointment = $this->appointments->find((int) $appointment['id']);

        if ($movedAppointment !== null) {
            $this->reminders->schedule(
                (int) $movedAppointment['id'],
                (string) ($movedAppointment['patient_phone'] ?? ''),
                (string) $movedAppointment['starts_at'],
                (int) $this->auth->id(),
            );
        }

        return $this->flashTo(
            '/dashboard?fecha=' . $fecha,
            'Cita reprogramada al ' . date('d/m/Y', strtotime($newStart)) . ' a las ' . $hora . '.',
        );
    }

    /** URL de vuelta segura: rutas internas permitidas (por defecto /dashboard). */
    private function backTo(Request $request): string
    {
        $desde = trim((string) $request->input('desde', ''));

        if ($desde !== ''
            && ! str_starts_with($desde, '//')
            && (str_starts_with($desde, '/dashboard') || str_starts_with($desde, '/agenda/semana') || str_starts_with($desde, '/agenda/citas/'))
        ) {
            return $desde;
        }

        return '/dashboard';
    }

    public function create(Request $request): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        $waRequestId = (int) $request->query('wa_request_id', 0);
        $waReq = ($waRequestId > 0 && $this->botConversations !== null)
            ? $this->botConversations->find($waRequestId)
            : null;

        $fecha = (string) $request->query('fecha', (string) ($waReq['target_date'] ?? date('Y-m-d')));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1 || $fecha < date('Y-m-d')) {
            $fecha = date('Y-m-d');
        }

        $hora = (string) $request->query('hora', (string) ($waReq['target_time'] ?? '09:00'));

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) !== 1) {
            $hora = '09:00';
        }

        // Prefills opcionales (p. ej. "Agendar siguiente" o "Solicitud por WhatsApp"):
        // paciente, sillón y duración solo si vienen sanos; 0 = vacío.
        $duracion = (int) $request->query('duracion', 0);

        // Procedimiento prellenado desde el buscador de disponibilidad o solicitud WhatsApp.
        $procedures = $this->activeProcedures();
        $procedureId = (int) $request->query('procedimiento', (int) ($waReq['procedure_id'] ?? 0));
        $selectedProcedures = [];

        foreach ($procedures as $pr) {
            if ((int) $pr['id'] === $procedureId) {
                $selectedProcedures = [$procedureId];
                if ($duracion <= 0) {
                    $duracion = (int) $pr['default_duration_minutes'];
                }
                break;
            }
        }

        $providers = $this->activeProviders();
        $chairs = $this->activeChairs();
        $defaultProviderId = (int) $request->query('dentista', (int) ($waReq['provider_id'] ?? 0));
        if ($defaultProviderId <= 0 && $providers !== []) {
            $defaultProviderId = (int) $providers[0]['id'];
        }
        $defaultChairId = (int) $request->query('sillon', 0);
        if ($defaultChairId <= 0 && $chairs !== []) {
            $defaultChairId = (int) $chairs[0]['id'];

            // Selección inteligente: si el sillón 1 está ocupado a la hora elegida,
            // preseleccionar automáticamente el primer sillón disponible.
            $slotDur = $duracion >= 15 && $duracion <= 600 ? $duracion : 30;
            $probeStart = $fecha . ' ' . $hora . ':00';
            $probeEnd = date('Y-m-d H:i:s', strtotime($probeStart) + $slotDur * 60);
            $overlapping = $this->appointments->overlapping($probeStart, $probeEnd);
            $busyChairs = [];
            foreach ($overlapping as $ov) {
                $busyChairs[(int) $ov['chair_id']] = true;
            }
            if (isset($busyChairs[$defaultChairId])) {
                foreach ($chairs as $ch) {
                    $cid = (int) $ch['id'];
                    if (! isset($busyChairs[$cid])) {
                        $defaultChairId = $cid;
                        break;
                    }
                }
            }
        }

        $patientId = (int) $request->query('paciente', (int) ($waReq['patient_id'] ?? 0));
        $newPatientName = trim((string) $request->query('nuevo_nombre', ''));
        $newPatientPhone = trim((string) $request->query('nuevo_telefono', ''));
        $newPatientBirthDate = trim((string) $request->query('nuevo_nacimiento', ''));
        $defaultNotes = trim((string) $request->query('notas', ''));

        if ($waReq !== null) {
            if ($patientId <= 0 && ! empty($waReq['captured_name'])) {
                $newPatientName = $newPatientName !== '' ? $newPatientName : (string) $waReq['captured_name'];
                $newPatientPhone = $newPatientPhone !== '' ? $newPatientPhone : (string) ($waReq['phone'] ?? '');
                $newPatientBirthDate = $newPatientBirthDate !== '' ? $newPatientBirthDate : (string) ($waReq['captured_birth_date'] ?? '');
            }
            if ($defaultNotes === '' && ! empty($waReq['deposit_amount'])) {
                $defaultNotes = 'Solicitada por WhatsApp (Anticipo requerido: $' . number_format((float) $waReq['deposit_amount'], 2) . ' MXN).';
            }
        }

        $initialTimeline = $this->buildTimeline($fecha, $defaultProviderId, $defaultChairId);

        // Si la hora prellenada ya pasó (ej. hoy a las 09:00), mover al primer bloque libre futuro.
        if (($fecha . ' ' . $hora . ':00') <= date('Y-m-d H:i:s')) {
            $hora = '';
            foreach ($initialTimeline['slots'] ?? [] as $sl) {
                if (($sl['state'] ?? '') === 'free') {
                    $hora = (string) $sl['start'];
                    break;
                }
            }
        }

        return $this->render('agenda/form', [
            'title' => 'Nueva cita',
            'appointment' => null,
            'patients' => $this->activePatients(),
            'providers' => $providers,
            'chairs' => $chairs,
            'procedures' => $procedures,
            'selectedProcedures' => $selectedProcedures,
            'plans' => $this->activePlans(),
            'initialTimeline' => $initialTimeline,
            'presets' => [
                'wa_request_id' => $waRequestId,
                'fecha' => $fecha,
                'hora' => $hora,
                'patient_id' => $patientId,
                'new_patient_name' => $newPatientName,
                'new_patient_phone' => $newPatientPhone,
                'new_patient_birth_date' => $newPatientBirthDate,
                'provider_id' => $defaultProviderId,
                'chair_id' => $defaultChairId,
                'duration' => $duracion >= 15 && $duracion <= 600 ? (string) $duracion : '30',
                'treatment_plan_id' => (int) $request->query('presupuesto', 0),
                'notes' => $defaultNotes,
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

        $conflict = $this->service->validate($data['provider_id'], $data['chair_id'], $startsAt, $endsAt, null, false);

        if ($conflict !== null) {
            return $this->form($data, ['form' => $conflict]);
        }

        // El paciente nuevo se crea solo cuando la cita ya superó todas las
        // validaciones: así nunca queda un paciente huérfano en la BD.
        $patientId = $data['patient_id'];
        $isNewPatient = false;

        if ($patientId <= 0) {
            $patientId = $this->patients->create($this->newPatientData($data));
            $isNewPatient = true;
        }

        $appointmentId = $this->appointments->create(
            $patientId,
            $data['provider_id'],
            $data['chair_id'],
            $startsAt,
            $endsAt,
            $data['duration'],
            $data['notes'],
            $data['procedures'],
            (int) $this->auth->id(),
            null,
            $data['treatment_plan_id'] > 0 ? $data['treatment_plan_id'] : null,
        );

        $this->blocks->supplantDeadTime((int) $data['provider_id'], $startsAt, $endsAt);

        if (! empty($data['wa_request_id']) && $this->botConversations !== null) {
            $this->botConversations->dismiss((int) $data['wa_request_id']);
        }

        Audit::log('appointment_create', 'appointment', $appointmentId, [
            'patient_id' => $patientId,
            'provider_id' => (int) $data['provider_id'],
            'chair_id' => (int) $data['chair_id'],
            'starts_at' => $startsAt,
            'duration_minutes' => (int) $data['duration'],
        ]);

        $patient = $this->patients->find($patientId);

        // Recordatorio pendiente con la regla configurable (tarjeta
        // "Recordatorios pendientes de hoy").
        $this->reminders->schedule(
            $appointmentId,
            (string) ($patient['phone'] ?? ''),
            $startsAt,
            (int) $this->auth->id(),
        );
        $name = $patient !== null
            ? trim($patient['first_name'] . ' ' . $patient['last_name'])
            : '';

        $message = 'Cita de ' . $name . ' registrada.';

        if ($isNewPatient) {
            $message = 'Paciente ' . $name . ' creado. ' . $message;
        }

        return $this->flashTo('/dashboard?fecha=' . $data['fecha'], $message);
    }

    /** Parte "Nombre Apellido" y arma el payload de PatientRepository::create(). */
    private function newPatientData(array $data): array
    {
        $parts = preg_split('/\s+/', $data['new_patient_name'], 2);

        return [
            'first_name' => $parts[0] !== '' ? $parts[0] : 'Paciente',
            'last_name' => $parts[1] ?? '',
            'phone' => $data['new_patient_phone'],
            'email' => '',
            'birth_date' => $data['new_patient_birth_date'] ?? '',
            'referred_by' => '',
            'notes' => 'Alta rápida desde la agenda.',
        ];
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
            'plans' => $this->activePlans(),
            'initialTimeline' => $this->buildTimeline(
                (string) ($data['fecha'] ?? date('Y-m-d')),
                (int) ($data['provider_id'] ?? 0),
                (int) ($data['chair_id'] ?? 0),
            ),
            'presets' => $data,
            'errors' => $errors,
        ]);
    }

    /** Presupuestos activos (borrador/aceptado) con nombre de paciente. */
    private function activePlans(): array
    {
        return array_values(array_filter(
            $this->plans->allActive(),
            static fn (array $p): bool => in_array($p['status'], ['draft', 'accepted'], true),
        ));
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $procedures = $request->input('procedures', []);
        $procedures = is_array($procedures) ? array_map('intval', $procedures) : [];
        $procedures = array_values(array_filter($procedures, static fn (int $p): bool => $p > 0));
        $birthDate = trim((string) $request->input('new_patient_birth_date', ''));

        return [
            'wa_request_id' => (int) $request->input('wa_request_id', 0),
            'patient_id' => (int) $request->input('patient_id', 0),
            'new_patient_name' => trim((string) $request->input('new_patient_name', '')),
            'new_patient_phone' => trim((string) $request->input('new_patient_phone', '')),
            'new_patient_birth_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) === 1 ? $birthDate : '',
            'provider_id' => (int) $request->input('provider_id', 0),
            'chair_id' => (int) $request->input('chair_id', 0),
            'fecha' => trim((string) $request->input('fecha', '')),
            'hora' => trim((string) $request->input('hora', '')),
            'duration' => max(0, (int) $request->input('duration', 0)),
            'notes' => trim((string) $request->input('notes', '')) ?: null,
            'procedures' => $procedures,
            'treatment_plan_id' => (int) $request->input('treatment_plan_id', 0),
        ];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validate(array $data): array
    {
        $errors = [];

        if ($data['patient_id'] <= 0) {
            // Alta rápida: o se elige un paciente existente, o se dan de alta
            // en el mismo formulario (nombre + teléfono de 10 dígitos).
            if ($data['new_patient_name'] === '') {
                $errors['patient_id'] = 'Selecciona un paciente o marca "¿Es un paciente nuevo?".';
            } else {
                if (mb_strlen($data['new_patient_name']) < 2) {
                    $errors['new_patient_name'] = 'Escribe el nombre completo del paciente (mínimo 2 caracteres).';
                }

                if (preg_match('/^\d{10}$/', $data['new_patient_phone']) !== 1) {
                    $errors['new_patient_phone'] = 'El teléfono debe tener 10 dígitos.';
                }
            }
        } elseif ($this->patients->find($data['patient_id']) === null) {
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
        } elseif ($data['fecha'] < date('Y-m-d')) {
            $errors['fecha'] = 'No puedes agendar citas en fechas pasadas.';
        }

        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data['hora']) !== 1) {
            $errors['hora'] = 'Indica una hora válida (HH:MM).';
        } elseif (! isset($errors['fecha']) && ($data['fecha'] . ' ' . $data['hora'] . ':00') <= date('Y-m-d H:i:s')) {
            $errors['hora'] = 'No puedes agendar citas en un horario que ya pasó.';
        }

        if ($data['procedures'] === []) {
            $errors['procedures'] = 'Selecciona al menos un procedimiento.';
        }

        return $errors;
    }

    /** JSON con los bloques de 30 min del día para un dentista y sillón (usado por Nueva Cita y Reprogramar). */
    public function timeline(Request $request): Response
    {
        if ($deny = $this->guard('view.appointments')) {
            return $deny;
        }

        $date = trim((string) $request->query('fecha', date('Y-m-d')));
        $providerId = (int) $request->query('dentista', 0);
        $chairId = (int) $request->query('sillon', 0);
        $excludeId = (int) $request->query('excluir', 0);

        return Response::json($this->buildTimeline($date, $providerId, $chairId, $excludeId));
    }

    /**
     * Construye los bloques de 30 min para la fecha, dentista y sillón dados.
     *
     * @return array{closed: bool, open?: array{v: string, c: string}, slots: list<array{start: string, end: string, state: string, label: string}>}
     */
    private function buildTimeline(string $date, int $providerId, int $chairId = 0, int $excludeAppointmentId = 0): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return ['closed' => true, 'slots' => []];
        }

        $open = $this->schedule->openIntervalFor($date);

        if ($open === null) {
            return ['closed' => true, 'slots' => []];
        }

        $startMin = ((int) substr($open['v'], 0, 2)) * 60 + (int) substr($open['v'], 3, 2);
        $endMin = ((int) substr($open['c'], 0, 2)) * 60 + (int) substr($open['c'], 3, 2);

        $dayAppts = $this->appointments->byDate($date);
        $blocks = array_values(array_filter(
            $this->blocks->forDate($date),
            static fn (array $b): bool => $b['provider_id'] === null || $providerId <= 0 || (int) $b['provider_id'] === $providerId,
        ));

        $slots = [];
        $nowDt = date('Y-m-d H:i:s');

        for ($m = $startMin - ($startMin % 30); $m + 30 <= $endMin; $m += 30) {
            if ($m < $startMin) {
                continue;
            }

            $sTime = str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
            $eMin = $m + 30;
            $eTime = str_pad((string) intdiv($eMin, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($eMin % 60), 2, '0', STR_PAD_LEFT);
            $sDt = $date . ' ' . $sTime . ':00';
            $eDt = $date . ' ' . $eTime . ':00';

            $state = 'free';
            $label = 'Libre';

            foreach ($dayAppts as $a) {
                if ((string) ($a['status'] ?? '') === 'no_show') {
                    continue;
                }
                if ($excludeAppointmentId > 0 && (int) $a['id'] === $excludeAppointmentId) {
                    continue;
                }
                if ((string) $a['starts_at'] < $eDt && (string) $a['ends_at'] > $sDt) {
                    if ($providerId <= 0 || (int) $a['provider_id'] === $providerId) {
                        $state = 'appointment';
                        $label = 'Cita';
                        break;
                    }
                    if ($chairId > 0 && (int) $a['chair_id'] === $chairId) {
                        $state = 'appointment';
                        $label = 'Sillón ocupado';
                        break;
                    }
                }
            }

            if ($state === 'free') {
                foreach ($blocks as $b) {
                    if ((string) $b['starts_at'] < $eDt && (string) $b['ends_at'] > $sDt) {
                        if ((string) ($b['type'] ?? '') === 'dead_time') {
                            $state = 'dead_time';
                            $label = 'Ocupado';
                        } else {
                            $state = 'hard_block';
                            $label = 'Bloqueado';
                        }
                        break;
                    }
                }
            }

            // Bloquear horarios cuya hora ya pasó (hoy o días anteriores).
            if ($sDt <= $nowDt && ($state === 'free' || $state === 'dead_time')) {
                $state = 'past';
                $label = 'Pasado';
            }

            $slots[] = ['start' => $sTime, 'end' => $eTime, 'state' => $state, 'label' => $label];
        }

        return ['closed' => false, 'open' => $open, 'slots' => $slots];
    }

    /** Registro rápido de hora muerta / espacio ocupado desde la vista de agenda. */
    public function storeBlock(Request $request): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $date = trim((string) $request->input('date', date('Y-m-d')));
        $providerId = (int) $request->input('provider_id', 0) ?: null;
        $reason = trim((string) $request->input('reason', '')) ?: 'Hora muerta / espacio reservado';
        $redirectTo = '/dashboard?fecha=' . rawurlencode(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return $this->flashTo($redirectTo, 'Indica una fecha válida.', 'error');
        }

        if ($date < date('Y-m-d')) {
            return $this->flashTo($redirectTo, 'No se pueden registrar horas muertas en fechas pasadas.', 'error');
        }

        $open = $this->schedule->openIntervalFor($date);

        if ($open === null) {
            return $this->flashTo($redirectTo, 'El consultorio está cerrado ese día.', 'error');
        }

        $ranges = [];
        $slotsJson = trim((string) $request->input('slots_json', ''));

        if ($slotsJson !== '') {
            $decoded = json_decode($slotsJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    $s = (string) ($item['start'] ?? '');
                    $e = (string) ($item['end'] ?? '');
                    if (preg_match('/^\d{2}:\d{2}$/', $s) === 1 && preg_match('/^\d{2}:\d{2}$/', $e) === 1 && $e > $s) {
                        $ranges[] = [$s, $e];
                    }
                }
            }
        } else {
            $startTime = trim((string) $request->input('start_time', ''));
            $endTime = trim((string) $request->input('end_time', ''));
            $duration = (int) $request->input('duration_minutes', 0);

            if (preg_match('/^\d{2}:\d{2}$/', $startTime) === 1) {
                if ($duration > 0) {
                    $duration = max(15, min(480, $duration));
                    $endTime = date('H:i', strtotime($date . ' ' . $startTime . ':00') + $duration * 60);
                    $ranges[] = [$startTime, $endTime];
                } elseif (preg_match('/^\d{2}:\d{2}$/', $endTime) === 1 && $endTime > $startTime) {
                    $ranges[] = [$startTime, $endTime];
                }
            }
        }

        if ($ranges === []) {
            return $this->flashTo($redirectTo, 'Selecciona al menos un bloque de horario válido.', 'error');
        }

        // Desglosar cualquier rango en bloques individuales de 30 minutos.
        $slots30 = [];
        foreach ($ranges as [$s, $e]) {
            $cur = strtotime($date . ' ' . $s . ':00');
            $endTs = strtotime($date . ' ' . $e . ':00');
            while ($cur + 1800 <= $endTs) {
                $slots30[] = [date('H:i', $cur), date('H:i', $cur + 1800)];
                $cur += 1800;
            }
        }

        if ($slots30 === []) {
            return $this->flashTo($redirectTo, 'Selecciona al menos un bloque de 30 minutos.', 'error');
        }

        foreach ($slots30 as [$s, $e]) {
            $startsAt = $date . ' ' . $s . ':00';
            $endsAt = $date . ' ' . $e . ':00';

            if ($startsAt <= date('Y-m-d H:i:s')) {
                return $this->flashTo($redirectTo, 'No se puede marcar hora muerta en un horario que ya pasó (' . $s . '–' . $e . ').', 'error');
            }

            if ($startsAt < $date . ' ' . $open['v'] . ':00' || $endsAt > $date . ' ' . $open['c'] . ':00') {
                return $this->flashTo($redirectTo, 'Las horas muertas deben quedar dentro del horario de atención (' . $open['v'] . '–' . $open['c'] . ').', 'error');
            }

            foreach ($this->appointments->overlapping($startsAt, $endsAt) as $row) {
                if ($providerId === null || (int) $row['provider_id'] === $providerId) {
                    return $this->flashTo($redirectTo, 'No se puede marcar hora muerta: el bloque ' . $s . '–' . $e . ' se cruza con una cita.', 'error');
                }
            }

            if ($this->blocks->overlaps($providerId, $startsAt, $endsAt, true)) {
                return $this->flashTo($redirectTo, 'El bloque ' . $s . '–' . $e . ' ya está ocupado.', 'error');
            }
        }

        foreach ($slots30 as [$s, $e]) {
            $startsAt = $date . ' ' . $s . ':00';
            $endsAt = $date . ' ' . $e . ':00';
            $id = $this->blocks->create($providerId, $startsAt, $endsAt, mb_substr($reason, 0, 255), 'dead_time');
            Audit::log('appointment_block_create', 'provider_blocks', $id, [
                'provider_id' => $providerId,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'reason' => $reason,
            ]);
        }

        return $this->flashTo($redirectTo, count($slots30) === 1
            ? 'Hora muerta registrada (' . $slots30[0][0] . '–' . $slots30[0][1] . ').'
            : count($slots30) . ' bloques de 30 min marcados como hora muerta.');
    }

    /** Libera únicamente un bloque de 30 min de hora muerta (desde Agenda del día o Nueva Cita). */
    public function releaseSlot(Request $request): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $date = trim((string) $request->input('date', date('Y-m-d')));
        $startTime = trim((string) $request->input('start_time', ''));
        $endTime = trim((string) $request->input('end_time', ''));
        $providerId = (int) $request->input('provider_id', 0);
        $chairId = (int) $request->input('chair_id', 0);
        $excludeId = (int) $request->input('exclude_appointment_id', 0);
        $wantsJson = (string) $request->input('json', '0') === '1';

        $redirectTo = '/dashboard?fecha=' . rawurlencode(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            && preg_match('/^\d{2}:\d{2}$/', $startTime) === 1
            && preg_match('/^\d{2}:\d{2}$/', $endTime) === 1
            && $endTime > $startTime) {
            $startsAt = $date . ' ' . $startTime . ':00';
            $endsAt = $date . ' ' . $endTime . ':00';
            $this->blocks->supplantDeadTime($providerId, $startsAt, $endsAt);
            Audit::log('appointment_block_release_slot', 'provider_blocks', null, [
                'provider_id' => $providerId,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);
        }

        if ($wantsJson) {
            return Response::json($this->buildTimeline($date, $providerId, $chairId, $excludeId));
        }

        return $this->flashTo($redirectTo, 'Bloque ' . $startTime . '–' . $endTime . ' liberado.');
    }

    /** Elimina un bloqueo rápido / hora muerta desde la agenda. */
    public function destroyBlock(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.appointments')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) ($params['id'] ?? 0);
        $date = trim((string) $request->input('date', date('Y-m-d')));
        $redirectTo = '/dashboard?fecha=' . rawurlencode(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d'));

        if ($id > 0 && ($existing = $this->blocks->find($id)) !== null) {
            $this->blocks->delete($id);
            Audit::log('appointment_block_delete', 'provider_blocks', $id, [
                'provider_id' => $existing['provider_id'] !== null ? (int) $existing['provider_id'] : null,
                'type' => (string) ($existing['type'] ?? ''),
                'starts_at' => (string) ($existing['starts_at'] ?? ''),
                'ends_at' => (string) ($existing['ends_at'] ?? ''),
                'reason' => $existing['reason'] ?? null,
            ]);
        }

        return $this->flashTo($redirectTo, 'Espacio liberado en la agenda.');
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

    /**
     * Convierte $_FILES['files'] (estructura paralela de PHP para multiple)
     * en una lista plana de archivos realmente seleccionados.
     *
     * @return list<array{name: string, tmp_name: string, error: int, size: int}>
     */
    private function normalizeUploadedFiles(mixed $bag): array
    {
        if (! is_array($bag) || ! isset($bag['name'])) {
            return [];
        }

        if (! is_array($bag['name'])) {
            if ((int) ($bag['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                return [];
            }

            return [[
                'name' => (string) ($bag['name'] ?? ''),
                'tmp_name' => (string) ($bag['tmp_name'] ?? ''),
                'error' => (int) ($bag['error'] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int) ($bag['size'] ?? 0),
            ]];
        }

        $out = [];
        $count = count($bag['name']);

        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($bag['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $out[] = [
                'name' => (string) ($bag['name'][$i] ?? ''),
                'tmp_name' => (string) ($bag['tmp_name'][$i] ?? ''),
                'error' => $err,
                'size' => (int) ($bag['size'][$i] ?? 0),
            ];
        }

        return $out;
    }
}
