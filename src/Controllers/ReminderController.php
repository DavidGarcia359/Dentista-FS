<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\BotConversationRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\ReminderRules;
use Dental\Services\ReminderService;

/**
 * Casilla "Recordatorios pendientes de hoy": lista los pendientes
 * vencidos, abre WhatsApp (wa.me) marcando el recordatorio como enviado
 * y registra la contestación del paciente (confirmó / reprogramó /
 * no asistirá, que cancela la cita).
 */
final class ReminderController extends Controller
{
    public function __construct(
        Auth $auth,
        private ReminderService $reminders,
        private AppointmentRepository $appointments,
        private SettingRepository $settings,
        private ?BotConversationRepository $botConversations = null,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.reminders')) {
            return $deny;
        }

        $due = $this->reminders->due();
        foreach ($due as &$row) {
            $row['wa_link'] = $this->reminders->waLink($row);
        }
        unset($row);

        $times = ReminderRules::fromSetting($this->settings->get('reminder_rule'));
        $waRequests = $this->botConversations !== null ? $this->botConversations->pendingAssistantRequests() : [];

        return $this->render('reminders/index', [
            'title' => 'Recordatorios pendientes',
            'due' => $due,
            'dueCount' => count($due),
            'confirmHours' => (int) $times['confirm'],
            'whatsappRequests' => $waRequests,
        ]);
    }

    /** Elimina / descarta una solicitud de cita o contacto por WhatsApp. */
    public function dismissWhatsapp(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.reminders')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) ($params['id'] ?? 0);
        if ($id > 0 && $this->botConversations !== null) {
            $this->botConversations->dismiss($id);
        }

        $redirectTo = trim((string) $request->input('redirect_to', '/recordatorios'));
        if (! str_starts_with($redirectTo, '/dashboard') && ! str_starts_with($redirectTo, '/agenda') && ! str_starts_with($redirectTo, '/recordatorios')) {
            $redirectTo = '/recordatorios';
        }

        return $this->flashTo($redirectTo, 'Solicitud de WhatsApp descartada.');
    }

    /** Envía el mensaje por WAHA (o redirige a wa.me como respaldo) y marca como enviado. */
    public function send(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.reminders')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $reminder = $this->reminders->find((int) ($params['id'] ?? 0));

        if ($reminder === null) {
            return Response::html('Recordatorio no encontrado.', 404);
        }

        if ((string) $reminder['status'] !== 'pending') {
            return $this->flashTo('/recordatorios', 'Este recordatorio ya fue enviado.', 'error');
        }

        $link = $this->reminders->waLink($reminder);

        if ($link === null) {
            return $this->flashTo('/recordatorios', 'El paciente no tiene teléfono válido para WhatsApp.', 'error');
        }

        if ($this->reminders->sendViaWaha($reminder)) {
            $this->reminders->markSent((int) $reminder['id'], (int) $this->auth->id());

            return $this->flashTo(
                '/recordatorios',
                'Recordatorio enviado por WhatsApp (WAHA) a ' . (string) $reminder['patient_name'] . '.'
            );
        }

        if ((string) $request->input('mode', '') === 'waha') {
            return $this->flashTo(
                '/recordatorios',
                'No se pudo enviar por WAHA (localhost:3000). Verifica que la sesión default esté en WORKING.',
                'error'
            );
        }

        $this->reminders->markSent((int) $reminder['id'], (int) $this->auth->id());

        return Response::redirect($link);
    }

    /**
     * Registra la contestación del paciente. "No asistirá" cancela la
     * cita con la guarda optimista habitual (estatus obsoleto = se queda
     * como estaba; la respuesta ya quedó registrada).
     */
    public function respond(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.reminders')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $reminder = $this->reminders->find((int) ($params['id'] ?? 0));

        if ($reminder === null) {
            return Response::html('Recordatorio no encontrado.', 404);
        }

        $response = (string) $request->input('response', '');

        if (! isset(ReminderService::RESPONSES[$response])) {
            return $this->flashTo('/recordatorios', 'Respuesta no válida.', 'error');
        }

        $notes = (string) $request->input('notes', '');

        if (mb_strlen($notes) > 500) {
            return $this->flashTo('/recordatorios', 'Las notas no pueden pasar de 500 caracteres.', 'error');
        }

        $this->reminders->recordResponse((int) $reminder['id'], $response, $notes, (int) $this->auth->id());

        if ($response === 'cannot_attend') {
            $this->appointments->changeStatus(
                (int) $reminder['appointment_id'],
                (string) $reminder['appointment_status'],
                'cancelled',
                'El paciente indicó en el recordatorio que no asistirá.',
                (int) $this->auth->id(),
            );
        }

        $label = ReminderService::RESPONSES[$response];

        return $this->flashTo(
            '/recordatorios',
            $response === 'cannot_attend'
                ? 'Respuesta registrada: ' . $label . ' (la cita se canceló).'
                : 'Respuesta registrada: ' . $label . '.',
        );
    }
}
