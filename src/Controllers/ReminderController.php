<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Services\ReminderService;

/**
 * Casilla "Recordatorios pendientes de hoy": lista los pendientes
 * vencidos y abre WhatsApp (wa.me) marcando el recordatorio como enviado.
 * La contestación del paciente es la tarjeta "Registrar respuesta".
 */
final class ReminderController extends Controller
{
    public function __construct(
        Auth $auth,
        private ReminderService $reminders,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.reminders')) {
            return $deny;
        }

        $due = $this->reminders->due();

        return $this->render('reminders/index', [
            'title' => 'Recordatorios pendientes',
            'due' => $due,
            'dueCount' => count($due),
        ]);
    }

    /** Abre WhatsApp con el mensaje y marca el recordatorio como enviado. */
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

        $this->reminders->markSent((int) $reminder['id'], (int) $this->auth->id());

        return Response::redirect($link);
    }
}
