<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Contracts\ReminderSender;
use Dental\Repositories\ReminderRepository;
use Dental\Repositories\SettingRepository;

/**
 * Programación y envío manual de recordatorios (MVP WhatsApp wa.me, ver
 * WhatsAppManualSender / Contracts\ReminderSender): se genera el
 * recordatorio al agendar/reprogramar con la regla configurable
 * (ReminderRules) y se marca como enviado cuando el usuario abre el enlace.
 */
final class ReminderService
{
    /** Respuestas válidas del paciente (valor de la BD => etiqueta). */
    public const RESPONSES = [
        'confirmed' => 'Confirmó',
        'rescheduled' => 'Reprogramó',
        'cannot_attend' => 'No asistirá',
    ];

    public function __construct(
        private ReminderRepository $reminders,
        private SettingRepository $settings,
        private ReminderSender $sender,
    ) {
    }

    /**
     * (Re)genera el recordatorio pendiente de una cita. Se conservan los
     * ya enviados; sin teléfono utilizable no se crea fila.
     *
     * @return int|null id creado (null si no hay teléfono válido)
     */
    public function schedule(int $appointmentId, string $patientPhone, string $startsAt, ?int $userId = null): ?int
    {
        $this->reminders->deletePending($appointmentId);

        $phone = WhatsApp::normalize($patientPhone);

        if ($phone === null) {
            return null;
        }

        $times = ReminderRules::fromSetting($this->settings->get('reminder_rule'));
        $due = ReminderRules::dueAt($startsAt, $times['cutoff'], $times['before'], $times['after']);

        return $this->reminders->insert($appointmentId, $due->format('Y-m-d H:i:s'), $phone, $userId, $this->sender->channel());
    }

    /** Pendientes vencidos con procedimientos de la cita agregados. */
    public function due(): array
    {
        $rows = $this->reminders->due();
        $procedures = $this->reminders->proceduresFor(array_map(static fn (array $r): int => (int) $r['appointment_id'], $rows));

        foreach ($rows as &$row) {
            $row['procedures'] = $procedures[(int) $row['appointment_id']] ?? '';
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->reminders->find($id);
    }

    /** Mensaje final con la plantilla de WhatsApp y el reglamento. */
    public function message(array $reminder): string
    {
        $template = $this->settings->get('whatsapp_template') ?? MessageTemplate::DEFAULT;
        $startsAt = (string) $reminder['starts_at'];
        $times = ReminderRules::fromSetting($this->settings->get('reminder_rule'));
        $confirmBy = ReminderRules::confirmBy($startsAt, (int) $times['confirm']);

        return MessageTemplate::render($template, [
            'paciente' => (string) $reminder['patient_name'],
            'fecha' => date('d/m/Y', strtotime($startsAt)),
            'hora' => date('H:i', strtotime($startsAt)),
            'dentista' => (string) $reminder['provider_name'],
            'reglamento' => $this->settings->get('appointment_policy') ?? SettingsController::DEFAULT_POLICY,
            'confirmar_antes' => $confirmBy->format('d/m/Y') . ' a las ' . $confirmBy->format('H:i'),
        ]);
    }

    /** Enlace del proveedor (wa.me en el MVP); null si el teléfono no sirve. */
    public function waLink(array $reminder): ?string
    {
        return $this->sender->link((string) $reminder['recipient_phone'], $this->message($reminder));
    }

    public function markSent(int $reminderId, int $userId): bool
    {
        return $this->reminders->markSent($reminderId, $userId);
    }

    /** Guarda la contestación del paciente (notas opciones, hasta 500). */
    public function recordResponse(int $reminderId, string $response, ?string $notes, int $userId): bool
    {
        $notes = $notes !== null ? trim($notes) : null;

        return $this->reminders->recordResponse($reminderId, $response, $notes !== '' ? $notes : null, $userId);
    }
}
