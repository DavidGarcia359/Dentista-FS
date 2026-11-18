<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Contracts\ReminderSender;
use Dental\Controllers\SettingsController;
use Dental\Core\Env;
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
            'clinica' => $this->settings->get('clinic_name') ?? 'Dental FS',
            'procedimientos' => (string) ($reminder['procedures'] ?? 'Consulta'),
            'reglamento' => $this->settings->get('appointment_policy') ?? SettingsController::DEFAULT_POLICY,
            'confirmar_antes' => $confirmBy->format('d/m/Y') . ' a las ' . $confirmBy->format('H:i'),
        ]);
    }

    /** Enlace del proveedor (wa.me en el MVP); null si el teléfono no sirve. */
    public function waLink(array $reminder): ?string
    {
        return $this->sender->link((string) $reminder['recipient_phone'], $this->message($reminder));
    }

    /**
     * Envía el recordatorio directamente mediante el servidor local de WAHA.
     * Utiliza el formato JID de México (521 + 10 dígitos + @c.us).
     */
    public function sendViaWaha(array $reminder): bool
    {
        $chatId = WhatsApp::chatId((string) ($reminder['recipient_phone'] ?? ''));
        if ($chatId === null) {
            return false;
        }

        $wahaUrl = rtrim((string) Env::get('WAHA_API_URL', 'http://localhost:3000'), '/');
        $wahaKey = (string) Env::get('WAHA_API_KEY', 'c934b9d4ff764930af1bd10b1e16ff01');

        $payload = json_encode([
            'session' => 'default',
            'chatId' => $chatId,
            'text' => $this->message($reminder),
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return false;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-Api-Key: {$wahaKey}\r\n",
                'content' => $payload,
                'timeout' => 8,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($wahaUrl . '/api/sendText', false, $ctx);
        if ($raw === false) {
            return false;
        }

        $statusLine = $http_response_header[0] ?? '';

        return str_contains($statusLine, ' 200 ') || str_contains($statusLine, ' 201 ');
    }

    /**
     * Envía un mensaje automático de respuesta por WhatsApp (WAHA) al paciente
     * tras procesar su confirmación, cancelación o solicitud de reprogramación.
     */
    public function sendReplyViaWaha(array $reminder, string $response): bool
    {
        $chatId = WhatsApp::chatId((string) ($reminder['recipient_phone'] ?? ''));
        if ($chatId === null) {
            return false;
        }

        $patient = (string) ($reminder['patient_name'] ?? 'Paciente');
        $startsAt = (string) ($reminder['starts_at'] ?? '');
        $fecha = $startsAt !== '' ? date('d/m/Y', strtotime($startsAt)) : '';
        $hora = $startsAt !== '' ? date('H:i', strtotime($startsAt)) : '';
        $dentista = (string) ($reminder['provider_name'] ?? 'su dentista');

        $replyText = match ($response) {
            'confirmed' => "✅ ¡Gracias {$patient}! Tu cita del {$fecha} a las {$hora} con {$dentista} en Dental FS ha quedado *CONFIRMADA*. ¡Te esperamos!",
            'cannot_attend' => "Entendido {$patient}. Hemos registrado la *CANCELACIÓN* de tu cita del {$fecha} a las {$hora} en Dental FS. Cuando gustes reagendar estamos a tu disposición.",
            'rescheduled' => "📅 Recibido {$patient}. Hemos registrado tu solicitud para *REPROGRAMAR* tu cita del {$fecha} a las {$hora} en Dental FS. En breve te contactaremos para confirmar el nuevo horario.",
            default => '',
        };

        if ($replyText === '') {
            return false;
        }

        $wahaUrl = rtrim((string) Env::get('WAHA_API_URL', 'http://localhost:3000'), '/');
        $wahaKey = (string) Env::get('WAHA_API_KEY', 'c934b9d4ff764930af1bd10b1e16ff01');

        $payload = json_encode([
            'session' => 'default',
            'chatId' => $chatId,
            'text' => $replyText,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return false;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-Api-Key: {$wahaKey}\r\n",
                'content' => $payload,
                'timeout' => 8,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($wahaUrl . '/api/sendText', false, $ctx);
        if ($raw === false) {
            return false;
        }

        $statusLine = $http_response_header[0] ?? '';

        return str_contains($statusLine, ' 200 ') || str_contains($statusLine, ' 201 ');
    }

    public function markSent(int $reminderId, ?int $userId = null): bool
    {
        return $this->reminders->markSent($reminderId, $userId);
    }

    /** Guarda la contestación del paciente (notas opciones, hasta 500). */
    public function recordResponse(int $reminderId, string $response, ?string $notes, ?int $userId = null): bool
    {
        $notes = $notes !== null ? trim($notes) : null;

        return $this->reminders->recordResponse($reminderId, $response, $notes !== '' ? $notes : null, $userId);
    }

    /** @return array<string, mixed>|null */
    public function findLatestByPhone(string $rawPhone): ?array
    {
        if (str_contains($rawPhone, '@lid')) {
            $resolved = $this->resolveWahaLid($rawPhone);
            if ($resolved !== null) {
                $rawPhone = $resolved;
            }
        }

        $normalized = WhatsApp::normalize($rawPhone);
        if ($normalized === null) {
            return null;
        }

        return $this->reminders->findLatestByPhone($normalized);
    }

    /** Resuelve un identificador @lid de WhatsApp 2026 al número de teléfono real vía WAHA. */
    private function resolveWahaLid(string $lid): ?string
    {
        $wahaUrl = rtrim((string) Env::get('WAHA_API_URL', 'http://localhost:3000'), '/');
        $wahaKey = (string) Env::get('WAHA_API_KEY', 'c934b9d4ff764930af1bd10b1e16ff01');

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "X-Api-Key: {$wahaKey}\r\n",
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($wahaUrl . '/api/default/lids/' . rawurlencode(trim($lid)), false, $ctx);
        if ($raw === false) {
            return null;
        }

        $data = json_decode($raw, true);
        if (is_array($data) && ! empty($data['pn']) && is_string($data['pn'])) {
            return $data['pn'];
        }

        return null;
    }
}
