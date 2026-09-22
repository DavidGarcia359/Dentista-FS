<?php

namespace App\Http\Controllers;

use App\Enums\ReminderResponse;
use App\Models\AuditLog;
use App\Models\Reminder;
use App\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReminderController extends Controller
{
    public function __construct(
        protected ReminderService $reminders,
    ) {}

    /**
     * Recordatorios vencidos pendientes por enviar.
     */
    public function index(): View
    {
        $due = $this->reminders->due();
        $dueCount = $due->count();

        return view('recordatorios.index', compact('due', 'dueCount'));
    }

    /**
     * Abre WhatsApp con el mensaje y marca el recordatorio como enviado.
     */
    public function openAndSend(Reminder $reminder): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('manage.reminders');

        $link = $this->reminders->waLink($reminder);

        if (! $link) {
            return back()->withErrors(['telefono' => 'El paciente no tiene teléfono válido para WhatsApp.']);
        }

        $this->reminders->markSent($reminder);
        AuditLog::log('reminder.sent', $reminder);

        return redirect()->away($link);
    }

    /**
     * Registra la respuesta del paciente al recordatorio.
     */
    public function respond(Request $request, Reminder $reminder): RedirectResponse
    {
        $this->authorize('manage.reminders');

        $valid = ['confirmed', 'rescheduled', 'cannot_attend'];
        $request->validate([
            'response' => ['required', 'in:'.implode(',', $valid)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $response = ReminderResponse::from($request->input('response'));

        $this->reminders->recordResponse($reminder, $response, $request->input('notes'));

        if ($response === ReminderResponse::CannotAttend && $reminder->appointment) {
            $this->appointmentService()->changeStatus($reminder->appointment, \App\Enums\AppointmentStatus::Cancelled);
        }

        AuditLog::log('reminder.responded', $reminder, ['response' => $response->value]);

        return back()->with('success', 'Respuesta registrada: '.$response->label().'.');
    }

    protected function appointmentService(): \App\Services\AppointmentService
    {
        return app(\App\Services\AppointmentService::class);
    }
}