<?php

declare(strict_types=1);

namespace Dental\Controllers\Api;

use Dental\Core\Env;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Services\ReminderService;
use Dental\Services\WhatsApp;

/**
 * Endpoints JSON para automatización externa con n8n + WAHA + Gemini.
 * Protegido mediante INTERNAL_API_KEY (cabecera X-Api-Key o Bearer token).
 */
final class ReminderApiController
{
    public function __construct(
        private ReminderService $reminders,
        private AppointmentRepository $appointments,
        private string $apiKey = '',
    ) {
    }

    /**
     * GET /api/reminders/due
     * Lista los recordatorios pendientes cuya hora programada ya llegó,
     * con el mensaje ya renderizado para enviar por WAHA.
     */
    public function due(Request $request): Response
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }

        $rows = $this->reminders->due();
        $items = [];

        foreach ($rows as $row) {
            $phone = (string) $row['recipient_phone'];
            $items[] = [
                'reminder_id' => (int) $row['id'],
                'appointment_id' => (int) $row['appointment_id'],
                'patient_name' => (string) $row['patient_name'],
                'provider_name' => (string) $row['provider_name'],
                'starts_at' => (string) $row['starts_at'],
                'scheduled_at' => (string) $row['scheduled_at'],
                'phone' => $phone,
                'chat_id' => WhatsApp::chatId($phone) ?? ($phone . '@c.us'),
                'procedures' => (string) ($row['procedures'] ?? ''),
                'message' => $this->reminders->message($row),
            ];
        }

        return Response::json([
            'ok' => true,
            'count' => count($items),
            'items' => $items,
        ]);
    }

    /**
     * POST /api/reminders/status
     * Marca un recordatorio como enviado (status=sent) o registra la respuesta
     * del paciente clasificada por Gemini (confirmed | rescheduled | cannot_attend).
     * Permite identificar el recordatorio por reminder_id o por phone/chat_id.
     */
    public function updateStatus(Request $request): Response
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }

        $reminderId = (int) $request->input('reminder_id', 0);
        $rawPhone = trim((string) ($request->input('phone') ?? $request->input('chat_id') ?? ''));
        $status = strtolower(trim((string) $request->input('status', '')));
        $rawResponse = strtolower(trim((string) $request->input('response', '')));
        $response = (string) preg_replace('/[^a-z_]/', '', $rawResponse);
        $notes = mb_substr(trim((string) $request->input('notes', '')), 0, 500);

        if (
            $rawPhone !== ''
            && (str_contains($rawPhone, '@g.us') || str_contains($rawPhone, '@broadcast') || str_starts_with($rawPhone, 'status@'))
        ) {
            return Response::json([
                'ok' => true,
                'ignored' => true,
                'reason' => 'group_or_broadcast',
            ]);
        }

        $reminder = null;
        if ($reminderId > 0) {
            $reminder = $this->reminders->find($reminderId);
        } elseif ($rawPhone !== '') {
            $reminder = $this->reminders->findLatestByPhone($rawPhone);
        }

        if ($reminder === null) {
            return Response::json([
                'ok' => false,
                'error' => 'Recordatorio activo no encontrado para el identificador o teléfono proporcionado.',
            ], 404);
        }

        $id = (int) $reminder['id'];

        if ($status === 'sent' && $response === '' && $notes === '') {
            $marked = $this->reminders->markSent($id, null);

            return Response::json([
                'ok' => true,
                'reminder_id' => $id,
                'appointment_id' => (int) $reminder['appointment_id'],
                'status' => 'sent',
                'updated' => $marked,
            ]);
        }

        if ($status === 'sent' && $response === '') {
            $marked = $this->reminders->markSent($id, null);

            return Response::json([
                'ok' => true,
                'reminder_id' => $id,
                'appointment_id' => (int) $reminder['appointment_id'],
                'status' => 'sent',
                'updated' => $marked,
            ]);
        }

        if (($response === '' || $response === 'other' || !isset(ReminderService::RESPONSES[$response])) && $notes !== '') {
            $inferred = $this->inferResponseFromText($notes);
            if ($inferred !== null) {
                $response = $inferred;
            }
        }

        if ($response === 'other') {
            return Response::json([
                'ok' => true,
                'ignored' => true,
                'reminder_id' => $id,
                'appointment_id' => (int) $reminder['appointment_id'],
                'response' => 'other',
            ]);
        }

        if ($response !== '') {
            if (!isset(ReminderService::RESPONSES[$response])) {
                return Response::json([
                    'ok' => false,
                    'error' => 'Respuesta no válida. Valores permitidos: ' . implode(', ', array_keys(ReminderService::RESPONSES)),
                ], 422);
            }

            $alreadySameResponse = ((string) ($reminder['response'] ?? '')) === $response;
            if ($status === 'sent') {
                $this->reminders->markSent($id, null);
            }

            $this->reminders->recordResponse($id, $response, $notes !== '' ? $notes : null, null);

            $appointmentCancelled = false;
            $appointmentConfirmed = false;

            if ($response === 'cannot_attend') {
                $appointmentCancelled = $this->appointments->changeStatus(
                    (int) $reminder['appointment_id'],
                    (string) $reminder['appointment_status'],
                    'cancelled',
                    'El paciente indicó por WhatsApp que no asistirá.',
                    null,
                );
            } elseif ($response === 'confirmed' && (string) $reminder['appointment_status'] === 'scheduled') {
                $appointmentConfirmed = $this->appointments->changeStatus(
                    (int) $reminder['appointment_id'],
                    'scheduled',
                    'confirmed',
                    'Cita confirmada automáticamente por respuesta de WhatsApp.',
                    null,
                );
            }

            $replySent = false;
            if (! $alreadySameResponse) {
                $replySent = $this->reminders->sendReplyViaWaha($reminder, $response);
            }

            return Response::json([
                'ok' => true,
                'reminder_id' => $id,
                'appointment_id' => (int) $reminder['appointment_id'],
                'response' => $response,
                'appointment_cancelled' => $appointmentCancelled,
                'appointment_confirmed' => $appointmentConfirmed,
                'reply_sent' => $replySent,
            ]);
        }

        return Response::json([
            'ok' => false,
            'error' => 'Debes indicar status="sent" o un valor en response (confirmed, rescheduled, cannot_attend).',
        ], 422);
    }

    private function authorize(Request $request): ?Response
    {
        $expected = $this->apiKey !== ''
            ? $this->apiKey
            : trim((string) Env::get('INTERNAL_API_KEY', ''));

        if ($expected === '') {
            return Response::json([
                'ok' => false,
                'error' => 'INTERNAL_API_KEY no está configurada en el servidor.',
            ], 503);
        }

        $provided = trim((string) $request->header('X-Api-Key', ''));

        if ($provided === '') {
            $authHeader = trim((string) $request->header('Authorization', ''));
            if (stripos($authHeader, 'Bearer ') === 0) {
                $provided = trim(substr($authHeader, 7));
            }
        }

        if ($provided === '') {
            $provided = trim((string) $request->input('api_key', ''));
        }

        if ($provided === '' || !hash_equals($expected, $provided)) {
            return Response::json([
                'ok' => false,
                'error' => 'No autorizado. Verifica la cabecera X-Api-Key.',
            ], 401);
        }

        return null;
    }

    /**
     * Respaldo de clasificación en español cuando el modelo externo devuelve
     * 'other' o experimenta saturación temporal (429/503).
     */
    private function inferResponseFromText(string $text): ?string
    {
        $clean = mb_strtolower($text);
        $clean = strtr($clean, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        ]);

        foreach (['no podre', 'no voy a poder', 'no asistire', 'cancelar', 'cancelo', 'no puedo ir', 'no ire', 'no voy a ir'] as $kw) {
            if (str_contains($clean, $kw)) {
                return 'cannot_attend';
            }
        }

        foreach (['reprogram', 'reagend', 'cambiar', 'otro dia', 'otra hora', 'otra fecha', 'mover la cita'] as $kw) {
            if (str_contains($clean, $kw)) {
                return 'rescheduled';
            }
        }

        foreach (['confirm', 'si asistire', 'si voy', 'ahi estare', 'asistire', 'claro que si', 'si ire', 'enterado', 'de acuerdo'] as $kw) {
            if (str_contains($clean, $kw)) {
                return 'confirmed';
            }
        }

        return null;
    }
}
