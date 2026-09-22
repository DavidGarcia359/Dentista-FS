<?php

namespace App\Services;

use App\Contracts\ReminderSender;
use App\Enums\ReminderResponse;
use App\Enums\ReminderStatus;
use App\Models\Appointment;
use App\Models\Reminder;
use App\Support\Dates;
use App\Support\Phones;
use Illuminate\Support\Collection;

/**
 * Programación, mensajes y envío de recordatorios de citas.
 */
class ReminderService
{
    public function __construct(
        protected ReminderSender $sender,
        protected ScheduleService $schedule,
    ) {}

    /**
     * Regla (MVP): citas antes de 12:00 => recordatorio la tarde anterior (17:00);
     * citas de 12:00 o después => recordatorio esa misma mañana (08:00).
     */
    public function scheduledAtFor(Appointment $appointment): \Carbon\Carbon
    {
        $starts = $appointment->starts_at->copy()->tz(config('app.timezone'));

        if ($starts->format('H:i') < '12:00') {
            return $starts->copy()->startOfDay()->subDay()->setTime(17, 0);
        }

        return $starts->copy()->startOfDay()->setTime(8, 0);
    }

    /**
     * (Re)genera el recordatorio pendiente de una cita.
     * Se conservan los ya enviados y se descartan los pendientes previos.
     */
    public function scheduleForAppointment(Appointment $appointment): void
    {
        $appointment->reminders()
            ->where('status', ReminderStatus::Pending->value)
            ->delete();

        $phone = Phones::normalize($appointment->patient?->phone);

        if (! $phone) {
            return;
        }

        $appointment->reminders()->create([
            'scheduled_at' => $this->scheduledAtFor($appointment),
            'channel' => $this->sender->channel(),
            'recipient_phone' => $phone,
            'status' => ReminderStatus::Pending,
        ]);
    }

    /**
     * Recordatorios venidos/por enviar (pendientes cuyo momento llegó).
     */
    public function due(): Collection
    {
        return Reminder::query()
            ->with(['appointment.patient', 'appointment.provider'])
            ->where('status', ReminderStatus::Pending->value)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->get();
    }

    /**
     * Mensaje final con las variables del template.
     */
    public function message(Reminder $reminder): string
    {
        $appointment = $reminder->appointment;
        $patient = $appointment?->patient;

        $template = (string) setting('reminder_template', self::defaultTemplate());
        $policy = (string) setting('appointment_policy', '');

        $data = [
            '{nombre}' => $patient?->name ?? '',
            '{fecha}' => $appointment ? Dates::show($appointment->starts_at) : '',
            '{hora}' => $appointment ? Dates::time($appointment->starts_at) : '',
            '{dentista}' => $appointment?->provider?->name ?? '',
            '{reglamento}' => $policy,
        ];

        $message = strtr($template, $data);

        return trim(preg_replace('/ +/', ' ', $message));
    }

    public static function defaultTemplate(): string
    {
        return "Hola {nombre}! Te recuerdo tu cita en Dental FS el {fecha} a las {hora} con {dentista}. Si no puedes asistir avísanos por este medio. {reglamento}";
    }

    public function waLink(Reminder $reminder): ?string
    {
        return $this->sender->link($reminder);
    }

    public function markSent(Reminder $reminder, ?int $userId = null): void
    {
        $reminder->update([
            'status' => ReminderStatus::Sent,
            'sent_at' => now(),
            'user_id' => $userId ?? auth()->id(),
        ]);
    }

    public function recordResponse(Reminder $reminder, ReminderResponse $response, ?string $notes, ?int $userId = null): void
    {
        $reminder->update([
            'response' => $response,
            'notes' => $notes ? trim($notes) : null,
            'user_id' => $userId ?? auth()->id(),
        ]);
    }
}