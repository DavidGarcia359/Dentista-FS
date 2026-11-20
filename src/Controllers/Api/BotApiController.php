<?php

declare(strict_types=1);

namespace Dental\Controllers\Api;

use Dental\Core\Env;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\BotConversationRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\ReminderService;
use Dental\Services\ScheduleService;
use Dental\Services\WhatsApp;

/**
 * API JSON de herramientas (Tools) para el Agente de IA en n8n + Gemini.
 *
 * No genera textos pre-escritos: solo expone datos reales de la clínica
 * (paciente, catálogo, disponibilidad por dentista) y ejecuta acciones en BD
 * (guardar solicitud para la ventana de WhatsApp, confirmar/cancelar citas).
 */
final class BotApiController
{
    public function __construct(
        private BotConversationRepository $conversations,
        private PatientRepository $patients,
        private ProviderRepository $providers,
        private ChairRepository $chairs,
        private ProcedureRepository $procedures,
        private AppointmentRepository $appointments,
        private ProviderBlockRepository $blocks,
        private SettingRepository $settings,
        private ScheduleService $schedule,
        private ReminderService $reminders,
        private string $apiKey = '',
    ) {
    }

    /**
     * GET /api/bot/context?phone=...
     * Devuelve el contexto real del paciente y de la clínica para el prompt de la IA.
     */
    public function context(Request $request): Response
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }

        $rawPhone = trim((string) ($request->query('phone') ?? $request->input('phone') ?? ''));
        $phone10 = $this->resolvePhone10($rawPhone);

        $patient = $phone10 !== null ? $this->patients->findByPhone($phone10) : null;
        $latestReminder = $phone10 !== null ? $this->reminders->findLatestByPhone($phone10) : null;

        $activeAppointment = null;
        if ($latestReminder !== null && in_array((string) ($latestReminder['appointment_status'] ?? ''), ['scheduled', 'confirmed'], true)) {
            $activeAppointment = [
                'reminder_id' => (int) $latestReminder['id'],
                'appointment_id' => (int) $latestReminder['appointment_id'],
                'starts_at' => (string) $latestReminder['starts_at'],
                'date' => date('d/m/Y', strtotime((string) $latestReminder['starts_at'])),
                'time' => date('H:i', strtotime((string) $latestReminder['starts_at'])),
                'provider_name' => (string) ($latestReminder['provider_name'] ?? ''),
                'status' => (string) ($latestReminder['appointment_status'] ?? ''),
                'reminder_response' => $latestReminder['response'] ?? null,
            ];
        }

        $activeProviders = [];
        foreach ($this->providers->all() as $p) {
            if (! (bool) ($p['is_active'] ?? false)) {
                continue;
            }
            $activeProviders[] = [
                'id' => (int) $p['id'],
                'name' => (string) $p['name'],
                'specialty' => (string) ($p['specialty'] ?? ''),
            ];
        }

        $activeProcedures = [];
        foreach ($this->procedures->all() as $proc) {
            if (! (bool) ($proc['is_active'] ?? false)) {
                continue;
            }
            $basePrice = (float) ($proc['base_price'] ?? 0);
            $maxPrice = (float) ($proc['base_price_max'] ?? 0);
            $requiresDeposit = (bool) ($proc['requires_deposit'] ?? false);
            $depositAmount = (float) ($proc['deposit_amount'] ?? 0);
            if ($depositAmount <= 0 && $basePrice > 0) {
                $depositAmount = round($basePrice * 0.5, 2);
            }

            $activeProcedures[] = [
                'id' => (int) $proc['id'],
                'name' => (string) $proc['name'],
                'category' => (string) ($proc['category'] ?? ''),
                'duration_minutes' => (int) ($proc['default_duration_minutes'] ?? 30),
                'base_price' => $basePrice,
                'base_price_max' => $maxPrice > 0 ? $maxPrice : null,
                'requires_deposit' => $requiresDeposit,
                'deposit_amount' => $depositAmount,
            ];
        }

        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $nowTs = time();
        $todayDate = date('Y-m-d', $nowTs);
        $tomorrowDate = date('Y-m-d', strtotime('+1 day', $nowTs));

        $availabilityToday = $this->computeAvailabilityByProvider($todayDate, 30, null);
        $availabilityTomorrow = $this->computeAvailabilityByProvider($tomorrowDate, 30, null);

        $rawMessage = trim((string) ($request->query('message') ?? $request->input('message') ?? ''));
        $fastResult = $rawMessage !== ''
            ? $this->resolveFastReply($rawMessage, $phone10, $patient, $activeAppointment, $activeProviders, $activeProcedures, $todayDate, $tomorrowDate)
            : ['handled' => false, 'intent' => null, 'reply' => null];

        // Refrescar activeAppointment si el filtro rápido acaba de confirmarla o cancelarla
        if ($fastResult['handled'] && in_array($fastResult['intent'], ['confirm_appointment', 'cancel_appointment'], true) && $phone10 !== null) {
            $latestReminder = $this->reminders->findLatestByPhone($phone10);
            if ($latestReminder !== null && in_array((string) ($latestReminder['appointment_status'] ?? ''), ['scheduled', 'confirmed'], true)) {
                $activeAppointment = [
                    'reminder_id' => (int) $latestReminder['id'],
                    'appointment_id' => (int) $latestReminder['appointment_id'],
                    'starts_at' => (string) $latestReminder['starts_at'],
                    'date' => date('d/m/Y', strtotime((string) $latestReminder['starts_at'])),
                    'time' => date('H:i', strtotime((string) $latestReminder['starts_at'])),
                    'provider_name' => (string) ($latestReminder['provider_name'] ?? ''),
                    'status' => (string) ($latestReminder['appointment_status'] ?? ''),
                    'reminder_response' => $latestReminder['response'] ?? null,
                ];
            } else {
                $activeAppointment = null;
            }
        }

        return Response::json([
            'ok' => true,
            'fast_handled' => $fastResult['handled'],
            'fast_intent' => $fastResult['intent'],
            'fast_reply' => $fastResult['reply'],
            'current_time' => [
                'date' => $todayDate,
                'date_mx' => date('d/m/Y', $nowTs),
                'time' => date('H:i', $nowTs),
                'day_of_week' => $dias[(int) date('w', $nowTs)],
                'hour' => (int) date('G', $nowTs),
                'tomorrow_date' => $tomorrowDate,
                'tomorrow_date_mx' => date('d/m/Y', strtotime('+1 day', $nowTs)),
                'tomorrow_day_of_week' => $dias[(int) date('w', strtotime('+1 day', $nowTs))],
            ],
            'clinic' => [
                'name' => (string) ($this->settings->get('clinic_name') ?: 'Dental FS'),
                'address' => (string) ($this->settings->get('clinic_address') ?: 'Navojoa, Sonora'),
                'deposit_policy' => (string) ($this->settings->get('deposit_policy') ?: 'Se requiere anticipo para apartar el espacio en agenda.'),
                'business_hours' => $this->schedule->businessHours(),
            ],
            'patient' => [
                'phone' => $phone10,
                'registered' => $patient !== null,
                'id' => $patient !== null ? (int) $patient['id'] : null,
                'first_name' => $patient !== null ? trim((string) $patient['first_name']) : null,
                'full_name' => $patient !== null ? trim($patient['first_name'] . ' ' . $patient['last_name']) : null,
                'birth_date' => $patient !== null ? ($patient['birth_date'] ?? null) : null,
            ],
            'active_appointment' => $activeAppointment,
            'providers' => $activeProviders,
            'procedures' => $activeProcedures,
            'availability_today' => $availabilityToday,
            'availability_tomorrow' => $availabilityTomorrow,
        ]);
    }

    /**
     * GET /api/bot/availability?date=YYYY-MM-DD&duration=30&provider_id=
     * Devuelve los horarios libres reales por dentista para una fecha dada.
     */
    public function availability(Request $request): Response
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }

        $rawDate = trim((string) ($request->query('date') ?? $request->input('date') ?? ''));
        $date = $this->normalizeRequestedDate($rawDate);
        if ($date === null) {
            return Response::json([
                'ok' => false,
                'error' => 'Parámetro date inválido. Usa formato YYYY-MM-DD.',
            ], 422);
        }

        if ($date < date('Y-m-d')) {
            return Response::json([
                'ok' => true,
                'date' => $date,
                'is_open' => false,
                'reason' => 'past_date',
                'providers' => [],
            ]);
        }

        $duration = max(15, min(240, (int) ($request->query('duration') ?? $request->input('duration') ?? 30)));
        $filterProviderId = $this->resolveProviderId($request->query('provider_id') ?? $request->input('provider_id') ?? '');

        $open = $this->schedule->openIntervalFor($date);
        if ($open === null) {
            return Response::json([
                'ok' => true,
                'date' => $date,
                'date_mx' => date('d/m/Y', strtotime($date)),
                'is_open' => false,
                'reason' => 'closed_day',
                'providers' => [],
                'summary_all_dentists' => 'La clínica permanece cerrada en esta fecha.',
            ]);
        }

        $providersAvailability = $this->computeAvailabilityByProvider($date, $duration, null);
        $summaryLines = [];
        foreach ($providersAvailability as $pa) {
            $slotsList = $pa['slots'] !== [] ? implode(', ', $pa['slots']) : 'Sin espacios libres';
            $summaryLines[] = "- {$pa['provider_name']} (ID {$pa['provider_id']}): {$slotsList}";
        }

        // Auto-registro determinista desde Filtro 5 cuando el paciente ya eligió hora en su mensaje
        $autoBooked = null;
        $autoBookTime = $this->normalizeRequestedTime(trim((string) ($request->query('auto_book_time') ?? $request->input('auto_book_time') ?? '')));
        $autoBookPhone = $this->resolvePhone10(trim((string) ($request->query('phone') ?? $request->input('phone') ?? '')));

        if ($autoBookTime !== null && $autoBookPhone !== null) {
            $candidateProviders = $filterProviderId > 0
                ? array_values(array_filter($providersAvailability, static fn (array $p): bool => (int) $p['provider_id'] === $filterProviderId))
                : $providersAvailability;

            $chosenProv = null;
            foreach ($candidateProviders as $cp) {
                if (in_array($autoBookTime, $cp['slots'], true)) {
                    $chosenProv = $cp;
                    break;
                }
            }

            if ($chosenProv !== null) {
                $patient = $this->patients->findByPhone($autoBookPhone);
                $rawNotes = trim((string) ($request->query('notes') ?? $request->input('notes') ?? ''));
                $capturedName = trim((string) ($request->query('patient_name') ?? $request->input('patient_name') ?? ''));
                if (in_array(strtolower($capturedName), ['undefined', 'null'], true)) {
                    $capturedName = '';
                }
                $depositAmount = 200.0;

                $reqId = $this->conversations->upsert($autoBookPhone, [
                    'state' => 'awaiting_deposit_assistant',
                    'patient_id' => $patient !== null ? (int) $patient['id'] : null,
                    'captured_name' => $patient === null && $capturedName !== '' ? $capturedName : null,
                    'provider_id' => (int) $chosenProv['provider_id'],
                    'target_date' => $date,
                    'target_time' => $autoBookTime,
                    'deposit_amount' => $depositAmount,
                    'request_type' => 'appointment',
                    'pending_assistant' => 1,
                    'last_message' => $rawNotes !== '' ? mb_substr($rawNotes, 0, 500) : "Cita solicitada para {$date} {$autoBookTime}",
                ]);

                $autoBooked = [
                    'saved' => true,
                    'available' => true,
                    'request_id' => $reqId,
                    'date' => $date,
                    'date_mx' => date('d/m/Y', strtotime($date)),
                    'time' => $autoBookTime,
                    'provider_id' => (int) $chosenProv['provider_id'],
                    'provider_name' => (string) $chosenProv['provider_name'],
                    'deposit_amount' => $depositAmount,
                ];
            } else {
                $autoBooked = [
                    'saved' => false,
                    'available' => false,
                    'requested_time' => $autoBookTime,
                ];
            }
        }

        return Response::json([
            'ok' => true,
            'date' => $date,
            'date_mx' => date('d/m/Y', strtotime($date)),
            'is_open' => true,
            'open_hours' => $open,
            'duration_minutes' => $duration,
            'providers' => $providersAvailability,
            'summary_all_dentists' => implode("\n", $summaryLines),
            'auto_booked' => $autoBooked,
        ]);
    }

    /**
     * POST /api/bot/request
     * Registra una solicitud de cita (validando en tiempo real si la hora sigue libre)
     * o una solicitud para hablar directamente con el dentista, para que aparezca
     * en la ventana "Citas WhatsApp" de la interfaz web.
     */
    public function createRequest(Request $request): Response
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }

        $rawPhone = trim((string) ($request->input('phone') ?? ''));
        $phone10 = $this->resolvePhone10($rawPhone);
        if ($phone10 === null) {
            return Response::json([
                'ok' => false,
                'error' => 'Teléfono inválido o ausente.',
            ], 422);
        }

        $requestType = trim((string) $request->input('request_type', 'appointment'));
        if (! in_array($requestType, ['appointment', 'talk_to_dentist'], true)) {
            $requestType = 'appointment';
        }

        $patient = $this->patients->findByPhone($phone10);
        $rawNotes = trim((string) $request->input('notes', ''));
        if (in_array(strtolower($rawNotes), ['undefined', 'null'], true)) {
            $rawNotes = '';
        }
        $notes = mb_substr($rawNotes, 0, 500);

        if ($requestType === 'talk_to_dentist') {
            $rawPName = trim((string) $request->input('patient_name', ''));
            if (in_array(strtolower($rawPName), ['undefined', 'null'], true)) {
                $rawPName = '';
            }
            $id = $this->conversations->upsert($phone10, [
                'state' => 'contact_dentist',
                'patient_id' => $patient !== null ? (int) $patient['id'] : null,
                'captured_name' => $rawPName !== '' ? $rawPName : null,
                'request_type' => 'talk_to_dentist',
                'pending_assistant' => 1,
                'last_message' => $notes !== '' ? $notes : 'Solicitó hablar con el dentista',
            ]);

            return Response::json([
                'ok' => true,
                'saved' => true,
                'request_id' => $id,
                'request_type' => 'talk_to_dentist',
            ]);
        }

        // Solicitud de cita: validar fecha y hora (tolerante a formatos de IA)
        $date = $this->normalizeRequestedDate(trim((string) $request->input('date', '')));
        $time = $this->normalizeRequestedTime(trim((string) $request->input('time', '')));
        if ($date === null && $time !== null) {
            $date = date('Y-m-d', strtotime('+1 day'));
        }
        if ($date === null || $time === null) {
            return Response::json([
                'ok' => false,
                'error' => 'Debes indicar date (YYYY-MM-DD) y time (HH:MM) para apartar la cita.',
            ], 422);
        }

        $procedure = $this->resolveProcedure($request->input('procedure_id', ''));
        $duration = $procedure !== null ? max(15, (int) $procedure['default_duration_minutes']) : 30;

        $providerId = $this->resolveProviderId($request->input('provider_id', ''));

        // Validar disponibilidad en tiempo real (evita empalmes si alguien más tomó la hora hace 30 min)
        $availability = $this->computeAvailabilityByProvider($date, $duration, $providerId > 0 ? $providerId : null);
        $chosenProvider = null;
        foreach ($availability as $prov) {
            if (in_array($time, $prov['slots'], true)) {
                $chosenProvider = $prov;
                break;
            }
        }

        if ($chosenProvider === null) {
            $allAlternatives = $this->computeAvailabilityByProvider($date, $duration, null);

            return Response::json([
                'ok' => true,
                'available' => false,
                'saved' => false,
                'reason' => 'slot_taken_or_unavailable',
                'requested_date' => $date,
                'requested_time' => $time,
                'alternatives' => $allAlternatives,
            ]);
        }

        // Si el paciente NO está registrado, verificamos si faltan datos pero IGUALMENTE guardamos la solicitud en la bandeja WhatsApp
        $capturedName = trim((string) $request->input('patient_name', ''));
        if (in_array(strtolower($capturedName), ['undefined', 'null'], true)) {
            $capturedName = '';
        }
        $capturedBirthDate = $this->parseBirthDate(trim((string) $request->input('patient_birth_date', '')));

        $missing = [];
        if ($patient === null) {
            if ($capturedName === '') {
                $missing[] = 'patient_name (nombre completo)';
            }
            if ($capturedBirthDate === null) {
                $missing[] = 'patient_birth_date (fecha de nacimiento YYYY-MM-DD)';
            }
        }

        // Calcular anticipo
        $depositAmount = 200.0;
        if ($procedure !== null) {
            $procDeposit = (float) ($procedure['deposit_amount'] ?? 0);
            $procPrice = (float) ($procedure['base_price'] ?? 0);
            if ($procDeposit > 0) {
                $depositAmount = $procDeposit;
            } elseif ($procPrice > 0) {
                $depositAmount = round($procPrice * 0.5, 2);
            }
        }

        $id = $this->conversations->upsert($phone10, [
            'state' => 'awaiting_deposit_assistant',
            'patient_id' => $patient !== null ? (int) $patient['id'] : null,
            'captured_name' => $patient === null && $capturedName !== '' ? $capturedName : null,
            'captured_birth_date' => $patient === null ? $capturedBirthDate : null,
            'provider_id' => (int) $chosenProvider['provider_id'],
            'procedure_id' => $procedure !== null ? (int) $procedure['id'] : null,
            'target_date' => $date,
            'target_time' => $time,
            'deposit_amount' => $depositAmount,
            'request_type' => 'appointment',
            'pending_assistant' => 1,
            'last_message' => $notes !== '' ? $notes : "Cita solicitada para {$date} {$time}",
        ]);

        return Response::json([
            'ok' => true,
            'available' => true,
            'saved' => true,
            'needs_patient_info' => $missing !== [],
            'missing' => $missing,
            'request_id' => $id,
            'date' => $date,
            'date_mx' => date('d/m/Y', strtotime($date)),
            'time' => $time,
            'provider_id' => (int) $chosenProvider['provider_id'],
            'provider_name' => $chosenProvider['provider_name'],
            'procedure_name' => $procedure !== null ? (string) $procedure['name'] : null,
            'deposit_amount' => $depositAmount,
        ]);
    }

    /**
     * POST /api/bot/appointment-action
     * Permite a la IA confirmar, cancelar o marcar reprogramación de una cita existente.
     */
    public function appointmentAction(Request $request): Response
    {
        if ($deny = $this->authorize($request)) {
            return $deny;
        }

        $rawPhone = trim((string) ($request->input('phone') ?? ''));
        $phone10 = $this->resolvePhone10($rawPhone);
        $action = strtolower(trim((string) $request->input('action', '')));
        $notes = mb_substr(trim((string) $request->input('notes', '')), 0, 500);

        if ($phone10 === null || ! in_array($action, ['confirmed', 'cannot_attend', 'rescheduled'], true)) {
            return Response::json([
                'ok' => false,
                'error' => 'Indica phone válido y action (confirmed | cannot_attend | rescheduled).',
            ], 422);
        }

        $reminder = $this->reminders->findLatestByPhone($phone10);
        if ($reminder === null) {
            return Response::json([
                'ok' => false,
                'found' => false,
                'error' => 'No se encontró una cita pendiente para este número.',
            ], 404);
        }

        $remId = (int) $reminder['id'];
        $this->reminders->recordResponse($remId, $action, 'WhatsApp IA: ' . $notes, null);

        $appointmentConfirmed = false;
        $appointmentCancelled = false;

        if ($action === 'cannot_attend') {
            $appointmentCancelled = $this->appointments->changeStatus(
                (int) $reminder['appointment_id'],
                (string) $reminder['appointment_status'],
                'cancelled',
                'El paciente canceló su cita vía WhatsApp IA.',
                null,
            );
        } elseif ($action === 'confirmed' && (string) $reminder['appointment_status'] === 'scheduled') {
            $appointmentConfirmed = $this->appointments->changeStatus(
                (int) $reminder['appointment_id'],
                'scheduled',
                'confirmed',
                'Cita confirmada vía WhatsApp IA.',
                null,
            );
        }

        return Response::json([
            'ok' => true,
            'found' => true,
            'action' => $action,
            'appointment_id' => (int) $reminder['appointment_id'],
            'starts_at' => (string) $reminder['starts_at'],
            'date_mx' => date('d/m/Y', strtotime((string) $reminder['starts_at'])),
            'time' => date('H:i', strtotime((string) $reminder['starts_at'])),
            'provider_name' => (string) ($reminder['provider_name'] ?? ''),
            'appointment_confirmed' => $appointmentConfirmed,
            'appointment_cancelled' => $appointmentCancelled,
        ]);
    }

    /** @return list<array{provider_id: int, provider_name: string, slots: list<string>}> */
    private function computeAvailabilityByProvider(string $date, int $durationMinutes, ?int $filterProviderId = null): array
    {
        $open = $this->schedule->openIntervalFor($date);
        if ($open === null) {
            return [];
        }

        $startMin = ((int) substr($open['v'], 0, 2)) * 60 + (int) substr($open['v'], 3, 2);
        $endMin = ((int) substr($open['c'], 0, 2)) * 60 + (int) substr($open['c'], 3, 2);

        $isToday = $date === date('Y-m-d');
        $nowMin = ((int) date('G')) * 60 + (int) date('i') + 30;

        $chairs = array_values(array_filter($this->chairs->all(), static fn (array $c): bool => (bool) $c['is_active']));
        $providers = array_values(array_filter($this->providers->all(), static fn (array $p): bool => (bool) $p['is_active']));

        $dayAppointments = $this->appointments->byDate($date);
        $dayBlocks = $this->blocks->forDate($date);

        $result = [];

        foreach ($providers as $prov) {
            $pid = (int) $prov['id'];
            if ($filterProviderId !== null && $pid !== $filterProviderId) {
                continue;
            }

            $slots = [];
            for ($m = $startMin; $m + $durationMinutes <= $endMin; $m += 30) {
                if ($isToday && $m < $nowMin) {
                    continue;
                }

                $sTime = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                $eMin = $m + $durationMinutes;
                $eTime = sprintf('%02d:%02d', intdiv($eMin, 60), $eMin % 60);
                $sDt = "{$date} {$sTime}:00";
                $eDt = "{$date} {$eTime}:00";

                // 1. Bloqueos de horario (ignorar horas muertas que son reemplazables por citas)
                $blocked = false;
                foreach ($dayBlocks as $b) {
                    if (($b['type'] ?? '') === 'dead_time') {
                        continue;
                    }
                    $bPid = $b['provider_id'] !== null ? (int) $b['provider_id'] : null;
                    if (($bPid === null || $bPid === $pid) && (string) $b['starts_at'] < $eDt && (string) $b['ends_at'] > $sDt) {
                        $blocked = true;
                        break;
                    }
                }
                if ($blocked) {
                    continue;
                }

                // 2. Citas del dentista
                $providerBusy = false;
                foreach ($dayAppointments as $a) {
                    if (in_array((string) $a['status'], ['cancelled', 'no_show'], true)) {
                        continue;
                    }
                    if ((int) $a['provider_id'] === $pid && (string) $a['starts_at'] < $eDt && (string) $a['ends_at'] > $sDt) {
                        $providerBusy = true;
                        break;
                    }
                }
                if ($providerBusy) {
                    continue;
                }

                // 3. Al menos un sillón libre
                $chairFree = $chairs === [];
                foreach ($chairs as $ch) {
                    $cid = (int) $ch['id'];
                    $chairBusy = false;
                    foreach ($dayAppointments as $a) {
                        if (in_array((string) $a['status'], ['cancelled', 'no_show'], true)) {
                            continue;
                        }
                        if ((int) $a['chair_id'] === $cid && (string) $a['starts_at'] < $eDt && (string) $a['ends_at'] > $sDt) {
                            $chairBusy = true;
                            break;
                        }
                    }
                    if (! $chairBusy) {
                        $chairFree = true;
                        break;
                    }
                }

                if ($chairFree) {
                    $slots[] = $sTime;
                }
            }

            $result[] = [
                'provider_id' => $pid,
                'provider_name' => (string) $prov['name'],
                'slots' => $slots,
            ];
        }

        return $result;
    }

    private function resolvePhone10(string $rawPhone): ?string
    {
        if ($rawPhone === '') {
            return null;
        }

        if (str_contains($rawPhone, '@lid')) {
            $wahaUrl = rtrim((string) Env::get('WAHA_API_URL', 'http://localhost:3000'), '/');
            $wahaKey = (string) Env::get('WAHA_API_KEY', 'dentalfs_waha_key_12345');
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "X-Api-Key: {$wahaKey}\r\n",
                    'timeout' => 5,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = @file_get_contents($wahaUrl . '/api/default/lids/' . rawurlencode($rawPhone), false, $ctx);
            if ($raw !== false) {
                $data = json_decode($raw, true);
                if (is_array($data) && ! empty($data['pn']) && is_string($data['pn'])) {
                    $rawPhone = $data['pn'];
                }
            }
        }

        $normalized = WhatsApp::normalize($rawPhone);
        if ($normalized === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $normalized) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }

    /**
     * Motor rápido de coincidencias en código (< 0.1s) con plantillas reales de la BD.
     * Ayuda a la IA resolviendo al instante confirmaciones, consultas de horarios de todos los dentistas
     * y registro de citas en "Citas WhatsApp". Si no hay coincidencia clara, cede el turno a Ollama.
     *
     * @return array{handled: bool, intent: ?string, reply: ?string}
     */
    private function resolveFastReply(
        string $rawMessage,
        ?string $phone10,
        ?array $patient,
        ?array $activeAppointment,
        array $activeProviders,
        array $activeProcedures,
        string $todayDate,
        string $tomorrowDate,
    ): array {
        $text = trim($rawMessage);
        $lower = mb_strtolower($text);
        $firstName = $patient !== null ? trim((string) ($patient['first_name'] ?? '')) : '';
        $fullName = $patient !== null ? trim(($patient['first_name'] ?? '') . ' ' . ($patient['last_name'] ?? '')) : '';
        $nameGreeting = $firstName !== '' ? ", {$firstName}" : '';
        $existingConv = $phone10 !== null ? $this->conversations->findByPhone($phone10) : null;

        // 1. Filtro anti-código y temas ajenos
        if (preg_match('/\b(hola\s+mundo|java|python|javascript|html|css|c\+\+|php|sql|c[oó]digo|programar|script|algoritmo|receta\s+de\s+cocina)\b/iu', $lower) === 1) {
            return [
                'handled' => true,
                'intent' => 'blocked_offtopic',
                'reply' => "Hola{$nameGreeting}, soy *Derk*, asistente virtual de Dental FS 🦷. Solo puedo ayudarte con información, horarios y citas de nuestro consultorio dental. ¿Te gustaría consultar los horarios disponibles o agendar una cita?",
            ];
        }

        // 2. Confirmación o Cancelación rápida de cita activa (respuesta a recordatorio)
        if ($activeAppointment !== null && $phone10 !== null) {
            $isConfirm = preg_match('/^(s[ií]|1|ok|claro|confirmo|confirmado|confirmar|asistir[eé])$/iu', $lower) === 1
                || preg_match('/\b(s[ií]\s+voy|si\s+voy|s[ií]\s+asistir[eé]|si\s+asistire|voy\s+a\s+asistir|ah[ií]\s+estar[eé]|ahi\s+estare|s[ií]\s+ir[eé]|confirmo\s+mi\s+cita|claro\s+que\s+s[ií])\b/iu', $lower) === 1;

            // Evitar confundir "quiero confirmar una cita nueva para el 20 a las 11" con confirmación de recordatorio si menciona una hora nueva distinta
            $mentionsNewSlot = $this->extractTimeFromMessage($lower) !== null;

            if ($isConfirm && ! $mentionsNewSlot) {
                $remId = (int) $activeAppointment['reminder_id'];
                $appId = (int) $activeAppointment['appointment_id'];
                $this->reminders->recordResponse($remId, 'confirmed', 'WhatsApp Rápido: ' . mb_substr($text, 0, 200), null);
                if ((string) $activeAppointment['status'] === 'scheduled') {
                    $this->appointments->changeStatus($appId, 'scheduled', 'confirmed', 'Confirmada por el paciente vía WhatsApp.', null);
                }

                return [
                    'handled' => true,
                    'intent' => 'confirm_appointment',
                    'reply' => "✅ ¡Excelente{$nameGreeting}! Tu cita del *{$activeAppointment['date']} a las {$activeAppointment['time']} hrs* con *{$activeAppointment['provider_name']}* en Dental FS ha quedado *CONFIRMADA* en nuestro sistema. ¡Te esperamos! 🦷",
                ];
            }

            $isCancel = preg_match('/\b(no\s+voy\s+a\s+poder|no\s+podr[eé]|no\s+asistir[eé]|no\s+puedo\s+ir|no\s+puedo\s+asistir|cancelar\s+cita|cancelar\s+mi\s+cita|cancelo)\b/iu', $lower) === 1
                || preg_match('/^(cancelar|no\s+asistir[eé]|no\s+puedo)$/iu', $lower) === 1;

            if ($isCancel) {
                $remId = (int) $activeAppointment['reminder_id'];
                $appId = (int) $activeAppointment['appointment_id'];
                $this->reminders->recordResponse($remId, 'cannot_attend', 'WhatsApp Rápido: ' . mb_substr($text, 0, 200), null);
                $this->appointments->changeStatus($appId, (string) $activeAppointment['status'], 'cancelled', 'Cancelada por el paciente vía WhatsApp.', null);

                return [
                    'handled' => true,
                    'intent' => 'cancel_appointment',
                    'reply' => "Entendido{$nameGreeting}. ❌ Hemos registrado la *CANCELACIÓN* de tu cita del *{$activeAppointment['date']} a las {$activeAppointment['time']} hrs* con *{$activeAppointment['provider_name']}*. Cuando gustes reagendar, escríbeme por aquí y te muestro los horarios disponibles.",
                ];
            }
        }

        // 3. Hablar con el dentista
        if ($phone10 !== null && preg_match('/\b(hablar\s+con\s+el\s+dentista|hablar\s+con\s+el\s+doctor|comunicarme\s+con\s+el\s+doctor|comunicarme\s+con\s+el\s+dentista|atenci[oó]n\s+personal)\b/iu', $lower) === 1) {
            $this->conversations->upsert($phone10, [
                'state' => 'contact_dentist',
                'patient_id' => $patient !== null ? (int) $patient['id'] : null,
                'request_type' => 'talk_to_dentist',
                'pending_assistant' => 1,
                'last_message' => mb_substr($text, 0, 500),
            ]);

            return [
                'handled' => true,
                'intent' => 'talk_to_dentist',
                'reply' => "👨‍⚕️ ¡Con gusto{$nameGreeting}! Ya registré tu solicitud en nuestro sistema para que el dentista se ponga en contacto contigo personalmente a la brevedad por este medio.",
            ];
        }

        // 4. Paciente nuevo enviando su fecha de nacimiento y nombre para completar una cita ya pre-apartada
        if ($patient === null && $phone10 !== null && $existingConv !== null && ! empty($existingConv['target_date']) && ! empty($existingConv['target_time'])) {
            if (preg_match('/\b(\d{1,2}[\/\-]\d{1,2}[\/\-](?:19|20)\d{2}|(?:19|20)\d{2}[\/\-]\d{1,2}[\/\-]\d{1,2})\b/', $text, $bm) === 1) {
                $bDate = $this->parseBirthDate($bm[1]);
                $cleanName = trim((string) preg_replace('/\b(\d{1,2}[\/\-]\d{1,2}[\/\-](?:19|20)\d{2}|(?:19|20)\d{2}[\/\-]\d{1,2}[\/\-]\d{1,2})\b|me\s+llamo|mi\s+nombre\s+es|soy|nac[ií]\s+el|fecha\s+de\s+nacimiento|[:,]/iu', ' ', $text));
                $cleanName = trim((string) preg_replace('/\s+/', ' ', $cleanName));
                if ($cleanName === '' && ! empty($existingConv['captured_name'])) {
                    $cleanName = (string) $existingConv['captured_name'];
                }

                if ($bDate !== null && $cleanName !== '') {
                    $this->conversations->upsert($phone10, [
                        'state' => 'awaiting_deposit_assistant',
                        'captured_name' => $cleanName,
                        'captured_birth_date' => $bDate,
                        'provider_id' => $existingConv['provider_id'] ? (int) $existingConv['provider_id'] : null,
                        'procedure_id' => $existingConv['procedure_id'] ? (int) $existingConv['procedure_id'] : null,
                        'target_date' => (string) $existingConv['target_date'],
                        'target_time' => (string) $existingConv['target_time'],
                        'deposit_amount' => (float) ($existingConv['deposit_amount'] ?: 200),
                        'request_type' => 'appointment',
                        'pending_assistant' => 1,
                        'last_message' => mb_substr($text, 0, 500),
                    ]);

                    $fMx = date('d/m/Y', strtotime((string) $existingConv['target_date']));
                    $dep = number_format((float) ($existingConv['deposit_amount'] ?: 200), 2);

                    return [
                        'handled' => true,
                        'intent' => 'complete_new_patient_booking',
                        'reply' => "✅ ¡Muchas gracias, *{$cleanName}*! Tu solicitud de cita ha quedado registrada en nuestro sistema:\n\n📅 *Fecha:* {$fMx}\n⏰ *Hora:* {$existingConv['target_time']} hrs\n💳 *Anticipo requerido:* \${$dep} MXN (para asegurar tu espacio en agenda).\n\nEn un momento nuestro asistente o el dentista te contactará para verificar tu anticipo y dejar confirmada tu cita. 🦷",
                    ];
                }
            }
        }

        // 5. Detectar Fecha, Hora y Dentista en el mensaje
        $extractedDate = $this->extractDateFromMessage($lower, $todayDate, $tomorrowDate);
        $extractedTime = $this->extractTimeFromMessage($lower);
        $extractedProvider = $this->extractProviderFromMessage($lower, $activeProviders);

        // Si el paciente indicó una HORA específica (ej. "Con Dr. Erick a las 11:00", "El 20 de noviembre a las 2:00 PM")
        if ($extractedTime !== null && $phone10 !== null) {
            $targetDate = $extractedDate
                ?? (! empty($existingConv['target_date']) && (string) $existingConv['target_date'] >= $todayDate ? (string) $existingConv['target_date'] : $tomorrowDate);

            $allAvail = $this->computeAvailabilityByProvider($targetDate, 30, null);
            $candidates = $extractedProvider !== null
                ? array_values(array_filter($allAvail, static fn (array $p): bool => (int) $p['provider_id'] === (int) $extractedProvider['id']))
                : $allAvail;

            $chosenProv = null;
            foreach ($candidates as $cp) {
                if (in_array($extractedTime, $cp['slots'], true)) {
                    $chosenProv = $cp;
                    break;
                }
            }

            $dateMx = date('d/m/Y', strtotime($targetDate));
            $dayName = $this->dayNameEs($targetDate);

            if ($chosenProv === null) {
                // La hora pedida no está disponible: devolver plantilla con los horarios reales de todos los dentistas
                $template = $this->buildScheduleTemplate($targetDate, $allAvail);
                return [
                    'handled' => true,
                    'intent' => 'slot_unavailable_show_schedule',
                    'reply' => "⚠️ Lo siento{$nameGreeting}, el horario de las *{$extractedTime} hrs* para el *{$dayName} {$dateMx}* no está disponible.\n\n{$template}",
                ];
            }

            // Extraer nombre si dijo "soy Juan Pérez" o similar
            $capturedName = '';
            if ($patient === null) {
                if (preg_match('/(?:soy|me\s+llamo|mi\s+nombre\s+es)\s+([a-záéíóúñ]+(?:\s+[a-záéíóúñ]+){1,3})/iu', $text, $nm) === 1) {
                    $stopWords = ['quisiera', 'quiero', 'para', 'el', 'cita', 'agendar', 'pedir', 'con', 'mañana', 'hoy'];
                    $words = preg_split('/\s+/', trim($nm[1])) ?: [];
                    $kept = [];
                    foreach ($words as $w) {
                        if (in_array(mb_strtolower($w), $stopWords, true)) {
                            break;
                        }
                        $kept[] = $w;
                    }
                    $capturedName = implode(' ', $kept);
                }
                if ($capturedName === '' && ! empty($existingConv['captured_name'])) {
                    $capturedName = (string) $existingConv['captured_name'];
                }
            }

            $depositAmount = 200.0;
            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_deposit_assistant',
                'patient_id' => $patient !== null ? (int) $patient['id'] : null,
                'captured_name' => $patient === null && $capturedName !== '' ? $capturedName : null,
                'captured_birth_date' => $patient === null ? ($existingConv['captured_birth_date'] ?? null) : null,
                'provider_id' => (int) $chosenProv['provider_id'],
                'target_date' => $targetDate,
                'target_time' => $extractedTime,
                'deposit_amount' => $depositAmount,
                'request_type' => 'appointment',
                'pending_assistant' => 1,
                'last_message' => mb_substr($text, 0, 500),
            ]);

            if ($patient !== null) {
                return [
                    'handled' => true,
                    'intent' => 'booked_registered_patient',
                    'reply' => "✅ ¡Listo, *{$fullName}*! Ya registré tu solicitud de cita en nuestro sistema:\n\n📅 *Fecha:* {$dayName} {$dateMx}\n⏰ *Hora:* {$extractedTime} hrs\n👨‍⚕️ *Dentista:* {$chosenProv['provider_name']}\n💳 *Anticipo requerido:* \$200.00 MXN (para asegurar tu lugar en la agenda).\n\nEn un momento nuestro asistente o el doctor se pondrá en contacto contigo para verificar tu transferencia y confirmar tu cita. 🦷",
                ];
            }

            return [
                'handled' => true,
                'intent' => 'booked_new_patient_needs_info',
                'reply' => "🗓️ ¡Perfecto! Ya registré tu solicitud para el *{$dayName} {$dateMx} a las {$extractedTime} hrs* con *{$chosenProv['provider_name']}* (Anticipo requerido: \$200.00 MXN).\n\n📝 Como tu número celular aún no está registrado en expediente, por favor envíame tu *nombre completo* y *fecha de nacimiento* (DD/MM/AAAA), por ejemplo:\n_Juan Pérez 15/05/1990_",
            ];
        }

        // 6. Consulta de Horarios Disponibles (Plantilla pre-hecha de la BD con TODOS los dentistas)
        $asksSchedule = preg_match('/\b(horarios?|disponibles?|disponibilidad|qu[eé]\s+horas?|a\s+qu[eé]\s+hora|tienen\s+lugar|tienen\s+espacio|tienen\s+cita|espacios?\s+libres?|abren)\b/iu', $lower) === 1
            || ($extractedDate !== null && preg_match('/\b(cita|consulta|atender|agenda|agendar|viernes|lunes|martes|mi[eé]rcoles|jueves|s[aá]bado|ma[ñn]ana|hoy|noviembre|diciembre)\b/iu', $lower) === 1);

        if ($asksSchedule) {
            $targetDate = $extractedDate ?? $tomorrowDate;
            if ($phone10 !== null) {
                // Guardar la fecha que está consultando para recordarla cuando elija la hora en el siguiente mensaje
                $this->conversations->upsert($phone10, [
                    'state' => 'browsing_schedule',
                    'patient_id' => $patient !== null ? (int) $patient['id'] : null,
                    'target_date' => $targetDate,
                    'last_message' => mb_substr($text, 0, 500),
                ]);
            }

            $allAvail = $this->computeAvailabilityByProvider($targetDate, 30, null);
            $template = $this->buildScheduleTemplate($targetDate, $allAvail);

            return [
                'handled' => true,
                'intent' => 'show_schedule_template',
                'reply' => "Hola{$nameGreeting}, soy *Derk* de Dental FS 🦷.\n{$template}",
            ];
        }

        // 7. Consulta rápida de precios / servicios del catálogo
        if (preg_match('/\b(precios?|costos?|cu[aá]nto\s+cuesta|cu[aá]nto\s+cobran|cat[aá]logo|servicios?|tratamientos?)\b/iu', $lower) === 1) {
            $lines = ["Hola{$nameGreeting}, soy *Derk* de Dental FS 🦷. Estos son nuestros servicios y precios:"];
            foreach ($activeProcedures as $pr) {
                $price = number_format((float) $pr['base_price'], 0);
                $dep = number_format((float) $pr['deposit_amount'], 0);
                $lines[] = "• *{$pr['name']}:* \${$price} MXN ({$pr['duration_minutes']} min) — Anticipo: \${$dep} MXN";
            }
            $lines[] = "\n¿Te gustaría ver los horarios disponibles de nuestros dentistas para agendar una cita?";

            return [
                'handled' => true,
                'intent' => 'show_prices_template',
                'reply' => implode("\n", $lines),
            ];
        }

        return [
            'handled' => false,
            'intent' => null,
            'reply' => null,
        ];
    }

    /**
     * Genera la plantilla pre-hecha de horarios disponibles de TODOS los dentistas en la BD.
     *
     * @param list<array{provider_id: int, provider_name: string, slots: list<string>}> $providersAvailability
     */
    private function buildScheduleTemplate(string $date, array $providersAvailability): string
    {
        $dateMx = date('d/m/Y', strtotime($date));
        $dayName = $this->dayNameEs($date);

        $open = $this->schedule->openIntervalFor($date);
        if ($open === null) {
            return "El *{$dayName} {$dateMx}* nuestro consultorio permanece cerrado. Nuestro horario es de Lunes a Viernes de 09:00 a 19:00 hrs y Sábados de 09:00 a 14:00 hrs. ¿Para qué otro día te gustaría consultar horarios?";
        }

        $lines = ["Para el *{$dayName} {$dateMx}*, estos son los horarios disponibles en tiempo real con nuestros dentistas:\n"];
        foreach ($providersAvailability as $pa) {
            $slots = $pa['slots'] !== [] ? implode(', ', $pa['slots']) : 'Sin horarios disponibles';
            $lines[] = "👨‍⚕️ *{$pa['provider_name']}:*\n{$slots}\n";
        }
        $lines[] = "¿Con cuál dentista y a qué hora te gustaría agendar tu cita? (Ejemplo: _\"Con Dr. Erick a las 11:00\"_)";

        return implode("\n", $lines);
    }

    private function dayNameEs(string $date): string
    {
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        return $dias[(int) date('w', strtotime($date))] ?? '';
    }

    private function extractDateFromMessage(string $lowerMsg, string $todayDate, string $tomorrowDate): ?string
    {
        $curY = (int) substr($todayDate, 0, 4);
        $curM = (int) substr($todayDate, 5, 2);

        $months = [
            'enero' => 1, 'ene' => 1,
            'febrero' => 2, 'feb' => 2,
            'marzo' => 3, 'mar' => 3,
            'abril' => 4, 'abr' => 4,
            'mayo' => 5, 'may' => 5,
            'junio' => 6, 'jun' => 6,
            'julio' => 7, 'jul' => 7,
            'agosto' => 8, 'ago' => 8,
            'septiembre' => 9, 'sep' => 9, 'setiembre' => 9,
            'octubre' => 10, 'oct' => 10,
            'noviembre' => 11, 'nov' => 11,
            'diciembre' => 12, 'dic' => 12,
        ];

        if (preg_match('/\b(20\d{2})[\/\-](\d{1,2})[\/\-](\d{1,2})\b/', $lowerMsg, $m) === 1) {
            $y = max($curY, (int) $m[1]);
            if (checkdate((int) $m[2], (int) $m[3], $y)) {
                return sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[3]);
            }
        }

        if (preg_match('/\b(\d{1,2})\s*(?:de\s*)?(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre|ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic)\b/iu', $lowerMsg, $m) === 1) {
            $d = (int) $m[1];
            $mo = $months[mb_strtolower($m[2])] ?? $curM;
            if (checkdate($mo, $d, $curY)) {
                return sprintf('%04d-%02d-%02d', $curY, $mo, $d);
            }
        }

        // DD/MM/YYYY o DD/MM (cuando no es fecha de nacimiento con año < 2025)
        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](202[5-9]))?\b/', $lowerMsg, $m) === 1) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $curY;
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        if (preg_match('/\bpasado\s+ma[ñn]ana\b/iu', $lowerMsg) === 1) {
            return date('Y-m-d', strtotime($todayDate . ' +2 days'));
        }
        if (preg_match('/\bma[ñn]ana\b/iu', $lowerMsg) === 1) {
            return $tomorrowDate;
        }
        if (preg_match('/\bhoy\b/iu', $lowerMsg) === 1) {
            return $todayDate;
        }

        $dayMap = [
            'domingo' => 0,
            'lunes' => 1,
            'martes' => 2,
            'miércoles' => 3,
            'miercoles' => 3,
            'jueves' => 4,
            'viernes' => 5,
            'sábado' => 6,
            'sabado' => 6,
        ];
        foreach ($dayMap as $dName => $dIdx) {
            if (str_contains($lowerMsg, $dName)) {
                $curDow = (int) date('w', strtotime($todayDate));
                $diff = ($dIdx - $curDow + 7) % 7;
                if ($diff === 0) {
                    $diff = 7;
                }
                return date('Y-m-d', strtotime($todayDate . " +{$diff} days"));
            }
        }

        return null;
    }

    private function extractTimeFromMessage(string $lowerMsg): ?string
    {
        if (preg_match_all('/(?:a\s+las\s+|hora\s+)?(\d{1,2})(?::(\d{2}))?\s*(a\.?m\.?|p\.?m\.?|hrs?|horas?)?\b/iu', $lowerMsg, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                $full = $m[0];
                $hasColon = isset($m[2]) && $m[2] !== '';
                $hasIndicator = preg_match('/a\s+las|hora|am|pm|a\.m|p\.m|hrs|horas/iu', $full) === 1;
                if (! $hasColon && ! $hasIndicator) {
                    continue;
                }
                $hh = (int) $m[1];
                $mm = $hasColon ? (int) $m[2] : 0;
                $ampm = isset($m[3]) ? str_replace('.', '', mb_strtolower($m[3])) : '';

                if ($ampm === 'pm' && $hh < 12) {
                    $hh += 12;
                } elseif ($ampm === 'am' && $hh === 12) {
                    $hh = 0;
                } elseif ($ampm === '' && $hh >= 1 && $hh <= 7) {
                    $hh += 12;
                }

                if ($hh >= 8 && $hh <= 20 && in_array($mm, [0, 30], true)) {
                    return sprintf('%02d:%02d', $hh, $mm);
                }
            }
        }

        return null;
    }

    private function extractProviderFromMessage(string $lowerMsg, array $activeProviders): ?array
    {
        foreach ($activeProviders as $p) {
            $pName = mb_strtolower((string) ($p['name'] ?? ''));
            if ($pName !== '' && str_contains($lowerMsg, $pName)) {
                return $p;
            }
            $clean = trim((string) preg_replace('/\b(dr\.?|dra\.?)\b/iu', '', $pName));
            foreach (preg_split('/\s+/', $clean) ?: [] as $tk) {
                if (mb_strlen($tk) >= 3 && str_contains($lowerMsg, $tk)) {
                    return $p;
                }
            }
            if (str_contains($pName, 'erick') && preg_match('/\beric\b/iu', $lowerMsg) === 1) {
                return $p;
            }
        }

        return null;
    }

    private function normalizeRequestedDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        $currentYear = (int) date('Y');

        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $raw, $m) === 1) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            // Si el modelo local alucinó un año pasado (ej. 2023 o 2024), corregir al año actual
            if ($y < $currentYear) {
                $y = $currentYear;
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $raw, $m) === 1) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < $currentYear) {
                $y = $currentYear;
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        return null;
    }

    private function normalizeRequestedTime(string $raw): ?string
    {
        $raw = strtolower(trim($raw));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})(?::(\d{2}))?(?::\d{2})?\s*(a\.?m\.?|p\.?m\.?|hrs?)?$/i', $raw, $m) === 1) {
            $hour = (int) $m[1];
            $min = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
            $ampm = isset($m[3]) ? str_replace('.', '', strtolower($m[3])) : '';

            if ($ampm === 'pm' && $hour < 12) {
                $hour += 12;
            } elseif ($ampm === 'am' && $hour === 12) {
                $hour = 0;
            } elseif ($ampm === '' && $hour >= 1 && $hour <= 7) {
                // Si dice "a las 2" o "4:30" sin AM/PM en horario dental (09:00 a 19:00), es por la tarde (14:00 - 19:00)
                $hour += 12;
            }

            if ($hour >= 0 && $hour <= 23 && $min >= 0 && $min <= 59) {
                return sprintf('%02d:%02d', $hour, $min);
            }
        }

        return null;
    }

    private function resolveProviderId(mixed $raw): int
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '0' || strtolower($val) === 'null') {
            return 0;
        }

        if (ctype_digit($val)) {
            return (int) $val;
        }

        $needle = mb_strtolower($val);
        foreach ($this->providers->all() as $p) {
            if (! (bool) ($p['is_active'] ?? false)) {
                continue;
            }
            $name = mb_strtolower((string) $p['name']);
            if ($name === $needle || str_contains($name, $needle) || str_contains($needle, $name)) {
                return (int) $p['id'];
            }
        }

        return 0;
    }

    private function resolveProcedure(mixed $raw): ?array
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '0' || strtolower($val) === 'null') {
            return null;
        }

        if (ctype_digit($val)) {
            return $this->procedures->find((int) $val);
        }

        $needle = mb_strtolower($val);
        foreach ($this->procedures->all() as $proc) {
            if (! (bool) ($proc['is_active'] ?? false)) {
                continue;
            }
            $name = mb_strtolower((string) $proc['name']);
            if ($name === $needle || str_contains($name, $needle) || str_contains($needle, $name)) {
                return $proc;
            }
        }

        return null;
    }

    private function parseBirthDate(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $raw;
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $raw, $m) === 1 && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return null;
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

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return Response::json([
                'ok' => false,
                'error' => 'No autorizado. Verifica la cabecera X-Api-Key.',
            ], 401);
        }

        return null;
    }
}
