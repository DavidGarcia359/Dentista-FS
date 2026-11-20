<?php

declare(strict_types=1);

namespace Dental\Services;

use Dental\Core\Env;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\BotConversationRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;

/**
 * Motor conversacional con memoria de contexto para WhatsApp (Dental FS).
 *
 * Maneja:
 * - Reconocimiento de paciente en BD por teléfono (saludo con {Nombre} o general).
 * - Opción 1: Consulta de horarios disponibles desglosados por dentista.
 * - Opción 2: Costo y duración de tratamientos (caso exploratorio y caso decidido).
 * - Apartado de horario con validación en tiempo real (avisa si la hora ya se ocupó),
 *   captura de Nombre Completo + Fecha de Nacimiento para clientes no registrados,
 *   solicitud de anticipo ($X) y pase a la ventana web del asistente/dentista.
 * - Opción 3: Confirmación / cancelación de citas programadas.
 * - Opción 4: Hablar directamente con el dentista.
 */
final class BotConversationService
{
    public function __construct(
        private BotConversationRepository $conversations,
        private PatientRepository $patients,
        private ProviderRepository $providers,
        private ChairRepository $chairs,
        private ProcedureRepository $procedures,
        private AppointmentRepository $appointments,
        private ProviderBlockRepository $blocks,
        private ScheduleService $schedule,
        private ReminderService $reminders,
    ) {
    }

    /**
     * Procesa un mensaje entrante de WhatsApp y devuelve la acción tomada y el texto de respuesta.
     *
     * @return array<string, mixed>
     */
    public function handleIncoming(string $rawPhone, string $rawMessage, string $aiHint = '', bool $sendWaha = true): array
    {
        $rawPhone = trim($rawPhone);
        $message = trim($rawMessage);

        // 1. Filtro de seguridad: ignorar grupos (@g.us), difusión/estados (@broadcast) o vacíos
        if (
            $rawPhone === ''
            || str_contains($rawPhone, '@g.us')
            || str_contains($rawPhone, '@broadcast')
            || str_starts_with($rawPhone, 'status@')
        ) {
            return [
                'ok' => true,
                'ignored' => true,
                'reason' => 'group_or_broadcast',
            ];
        }

        if ($message === '') {
            return [
                'ok' => true,
                'ignored' => true,
                'reason' => 'empty_message',
            ];
        }

        // 2. Resolver identificador @lid de WhatsApp si aplica y normalizar a 10 dígitos
        $resolvedPhone = $this->resolvePhone($rawPhone);
        $normalized = WhatsApp::normalize($resolvedPhone);
        if ($normalized === null) {
            return [
                'ok' => false,
                'error' => 'Número de teléfono no válido.',
            ];
        }

        $digits = preg_replace('/\D+/', '', $normalized) ?? '';
        $phone10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        // 3. Cargar contexto desde la base de datos
        $patient = $this->patients->findByPhone($phone10);
        $conv = $this->conversations->findByPhone($phone10) ?? [
            'phone' => $phone10,
            'state' => 'idle',
            'patient_id' => $patient !== null ? (int) $patient['id'] : null,
            'captured_name' => null,
            'captured_birth_date' => null,
            'provider_id' => null,
            'procedure_id' => null,
            'target_date' => null,
            'target_time' => null,
            'deposit_amount' => null,
            'request_type' => null,
            'pending_assistant' => 0,
            'context_json' => null,
        ];

        if ($patient !== null && empty($conv['patient_id'])) {
            $conv['patient_id'] = (int) $patient['id'];
        }

        $clean = $this->normalizeText($message);
        $currentState = (string) ($conv['state'] ?? 'idle');

        // 4. Si estamos esperando Nombre Completo y Fecha de Nacimiento de un cliente NO registrado
        if ($currentState === 'awaiting_new_patient_info' && ! $this->isResetOrMenuKeyword($clean)) {
            $result = $this->processNewPatientInfo($phone10, $message, $conv);
            if ($sendWaha && ! empty($result['reply'])) {
                $result['reply_sent'] = $this->sendWahaText($phone10, (string) $result['reply']);
            }

            return $result;
        }

        // 5. Detectar Opción 4: Hablar directamente con el dentista / atención personal
        if ($this->isTalkToDentistIntent($clean, $currentState)) {
            $firstName = $patient !== null ? trim((string) $patient['first_name']) : ((string) ($conv['captured_name'] ?? ''));
            $saludoNombre = $firstName !== '' ? ", *{$firstName}*" : '';

            $reply = "👨‍⚕️ ¡Con mucho gusto{$saludoNombre}! En un momento te pondremos en contacto directamente con el dentista para atenderte personalmente.\n\n"
                . "Si gustas dejar escrito el motivo de tu consulta o tu duda en este chat, adelante.";

            $this->conversations->upsert($phone10, [
                'state' => 'contact_dentist',
                'patient_id' => $patient !== null ? (int) $patient['id'] : null,
                'request_type' => 'talk_to_dentist',
                'pending_assistant' => 1,
                'last_message' => $message,
            ]);

            $sent = $sendWaha ? $this->sendWahaText($phone10, $reply) : false;

            return [
                'ok' => true,
                'intent' => 'talk_to_dentist',
                'state' => 'contact_dentist',
                'reply' => $reply,
                'reply_sent' => $sent,
            ];
        }

        // 6. Detectar solicitud de apartado / agendar hora ("me aparta para las 4 pm", "a las 10 am con Dr. Erick")
        $parsedTime = $this->extractTime($clean);
        $wantsToBook = $this->isBookingIntent($clean) || ($currentState === 'schedule_shown' && $parsedTime !== null);

        if ($wantsToBook && $parsedTime !== null) {
            $result = $this->processBookingRequest($phone10, $message, $clean, $parsedTime, $patient, $conv);
            if ($sendWaha && ! empty($result['reply'])) {
                $result['reply_sent'] = $this->sendWahaText($phone10, (string) $result['reply']);
            }

            return $result;
        }

        // 7. Detectar Opción 3: Confirmación / Cancelación / Reprogramación de cita existente
        //    (solo si no está cotizando/viendo horarios o si explícitamente menciona confirmar/cancelar su cita)
        if ($clean === '3' || $clean === 'opcion 3') {
            $reminder = $this->reminders->findLatestByPhone($phone10);
            if ($reminder !== null && in_array((string) $reminder['appointment_status'], ['scheduled', 'confirmed'], true)) {
                $fecha = date('d/m/Y', strtotime((string) $reminder['starts_at']));
                $hora = date('H:i', strtotime((string) $reminder['starts_at']));
                $dentista = (string) ($reminder['provider_name'] ?? 'su dentista');
                $reply = "📅 Tienes registrada una cita el *{$fecha}* a las *{$hora}* con *{$dentista}* en *Dental FS*.\n\n"
                    . "💡 Responde:\n"
                    . "• *\"Confirmar\"* si asistirás a tu cita.\n"
                    . "• *\"Cancelar\"* si no podrás asistir.\n"
                    . "• *\"Reprogramar\"* si necesitas cambiarla de horario.";
            } else {
                $reply = "Actualmente no encontramos una cita pendiente de confirmar con tu número.\n\n"
                    . "💡 Si deseas agendar una nueva cita, dime *\"ver horarios\"* o *\"ver precios de servicios\"*.";
            }

            $this->conversations->upsert($phone10, [
                'state' => 'idle',
                'last_message' => $message,
            ]);

            $sent = $sendWaha ? $this->sendWahaText($phone10, $reply) : false;

            return [
                'ok' => true,
                'intent' => 'check_existing_appointment',
                'state' => 'idle',
                'reply' => $reply,
                'reply_sent' => $sent,
            ];
        }

        $directReminderResponse = $this->detectAppointmentDecision($clean, $aiHint, $currentState);
        if ($directReminderResponse !== null) {
            $reminder = $this->reminders->findLatestByPhone($phone10);
            if ($reminder !== null) {
                $remId = (int) $reminder['id'];
                $alreadySame = ((string) ($reminder['response'] ?? '')) === $directReminderResponse;
                $this->reminders->recordResponse($remId, $directReminderResponse, 'WhatsApp: ' . $message, null);

                $appointmentCancelled = false;
                $appointmentConfirmed = false;

                if ($directReminderResponse === 'cannot_attend') {
                    $appointmentCancelled = $this->appointments->changeStatus(
                        (int) $reminder['appointment_id'],
                        (string) $reminder['appointment_status'],
                        'cancelled',
                        'El paciente indicó por WhatsApp que no asistirá.',
                        null,
                    );
                } elseif ($directReminderResponse === 'confirmed' && (string) $reminder['appointment_status'] === 'scheduled') {
                    $appointmentConfirmed = $this->appointments->changeStatus(
                        (int) $reminder['appointment_id'],
                        'scheduled',
                        'confirmed',
                        'Cita confirmada automáticamente por respuesta de WhatsApp.',
                        null,
                    );
                }

                $patientName = (string) ($reminder['patient_name'] ?? 'Paciente');
                $startsAt = (string) ($reminder['starts_at'] ?? '');
                $fecha = $startsAt !== '' ? date('d/m/Y', strtotime($startsAt)) : '';
                $hora = $startsAt !== '' ? date('H:i', strtotime($startsAt)) : '';
                $dentista = (string) ($reminder['provider_name'] ?? 'su dentista');

                $replyText = match ($directReminderResponse) {
                    'confirmed' => "✅ ¡Gracias {$patientName}! Tu cita del {$fecha} a las {$hora} con {$dentista} en Dental FS ha quedado *CONFIRMADA*. ¡Te esperamos!",
                    'cannot_attend' => "Entendido {$patientName}. Hemos registrado la *CANCELACIÓN* de tu cita del {$fecha} a las {$hora} en Dental FS. Cuando gustes reagendar estamos a tu disposición.",
                    'rescheduled' => "📅 Recibido {$patientName}. Hemos registrado tu solicitud para *REPROGRAMAR* tu cita del {$fecha} a las {$hora} en Dental FS. En breve te contactaremos para confirmar el nuevo horario.",
                    default => '',
                };

                $replySent = false;
                if ($sendWaha && ! $alreadySame) {
                    $replySent = $this->reminders->sendReplyViaWaha($reminder, $directReminderResponse);
                }

                $this->conversations->upsert($phone10, [
                    'state' => 'idle',
                    'last_message' => $message,
                ]);

                return [
                    'ok' => true,
                    'intent' => 'reminder_' . $directReminderResponse,
                    'reminder_id' => $remId,
                    'appointment_id' => (int) $reminder['appointment_id'],
                    'response' => $directReminderResponse,
                    'appointment_cancelled' => $appointmentCancelled,
                    'appointment_confirmed' => $appointmentConfirmed,
                    'reply' => ! $alreadySame ? $replyText : '',
                    'reply_sent' => $replySent,
                ];
            }
        }

        // 8. Detectar consulta de horarios (Opción 1) o respuesta con fecha cuando el bot preguntó el día
        $extractedDate = $this->extractDate($clean);
        $asksSchedule = $this->isScheduleIntent($clean);

        if ($asksSchedule || ($extractedDate !== null && in_array($currentState, ['awaiting_schedule_date', 'service_quoted', 'schedule_shown'], true))) {
            $result = $this->processScheduleQuery($phone10, $message, $clean, $extractedDate, $conv);
            if ($sendWaha && ! empty($result['reply'])) {
                $result['reply_sent'] = $this->sendWahaText($phone10, (string) $result['reply']);
            }

            return $result;
        }

        // 9. Detectar consulta de catálogo o precios/duración de tratamientos (Opción 2)
        if ($this->isCatalogListIntent($clean)) {
            $result = $this->processCatalogList($phone10, $message, $conv);
            if ($sendWaha && ! empty($result['reply'])) {
                $result['reply_sent'] = $this->sendWahaText($phone10, (string) $result['reply']);
            }

            return $result;
        }

        $matchedProcedures = $this->matchProcedures($clean);
        if ($matchedProcedures !== [] && ($this->isPriceOrDurationIntent($clean) || in_array($currentState, ['awaiting_service_selection', 'showing_service_catalog', 'service_quoted', 'idle'], true))) {
            $result = $this->processProcedureQuote($phone10, $message, $matchedProcedures, $conv);
            if ($sendWaha && ! empty($result['reply'])) {
                $result['reply_sent'] = $this->sendWahaText($phone10, (string) $result['reply']);
            }

            return $result;
        }

        if ($this->isGeneralPriceIntent($clean)) {
            $reply = "¡Claro! ¿Sobre qué servicio te gustaría saber? 🦷\n\n"
                . "💡 Puedes escribir el nombre del tratamiento (ej. *Limpieza*, *Extracción*, *Resina*) o preguntar *\"¿cuáles servicios ofrece?\"* para ver toda la lista.";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_service_selection',
                'last_message' => $message,
            ]);

            $sent = $sendWaha ? $this->sendWahaText($phone10, $reply) : false;

            return [
                'ok' => true,
                'intent' => 'ask_services_general',
                'state' => 'awaiting_service_selection',
                'reply' => $reply,
                'reply_sent' => $sent,
            ];
        }

        // 10. Si el cliente ya está esperando verificación de anticipo y avisa que ya transfirió
        if ($currentState === 'awaiting_deposit_assistant' && $this->isDepositFollowUp($clean)) {
            $reply = "🙌 ¡Muchas gracias! Hemos recibido tu aviso. En un momento el dentista o nuestro asistente verificará personalmente la transferencia y dejará registrada tu cita en la agenda.";
            $this->conversations->upsert($phone10, [
                'last_message' => $message,
                'pending_assistant' => 1,
            ]);
            $sent = $sendWaha ? $this->sendWahaText($phone10, $reply) : false;

            return [
                'ok' => true,
                'intent' => 'deposit_followup',
                'state' => 'awaiting_deposit_assistant',
                'reply' => $reply,
                'reply_sent' => $sent,
            ];
        }

        // 11. Despedida o agradecimiento ("Ahh okey, gracias", "Muchas gracias")
        if ($this->isCourtesyClosing($clean)) {
            $firstName = $patient !== null ? trim((string) $patient['first_name']) : '';
            $saludoNombre = $firstName !== '' ? ", *{$firstName}*" : '';
            $reply = "¡Con mucho gusto{$saludoNombre}! 😊 Quedamos a tu disposición en *Dental FS* para cuando gustes agendar tu cita. ¡Que tengas un excelente día!";

            $this->conversations->upsert($phone10, [
                'state' => 'idle',
                'last_message' => $message,
            ]);

            $sent = $sendWaha ? $this->sendWahaText($phone10, $reply) : false;

            return [
                'ok' => true,
                'intent' => 'courtesy_closing',
                'state' => 'idle',
                'reply' => $reply,
                'reply_sent' => $sent,
            ];
        }

        // 12. Saludo inicial ("Buenos días", "Hola", "Buenas tardes") o mensaje inicial general
        $reply = $this->buildGreetingReply($clean, $patient);

        $this->conversations->upsert($phone10, [
            'state' => 'idle',
            'patient_id' => $patient !== null ? (int) $patient['id'] : null,
            'last_message' => $message,
        ]);

        $sent = $sendWaha ? $this->sendWahaText($phone10, $reply) : false;

        return [
            'ok' => true,
            'intent' => 'greeting',
            'state' => 'idle',
            'patient_registered' => $patient !== null,
            'patient_name' => $patient !== null ? trim($patient['first_name'] . ' ' . $patient['last_name']) : null,
            'reply' => $reply,
            'reply_sent' => $sent,
        ];
    }

    /**
     * Construye el saludo personalizado verificando si el número está registrado en la BD.
     *
     * @param array<string, mixed>|null $patient
     */
    private function buildGreetingReply(string $cleanMessage, ?array $patient): string
    {
        $greetingPrefix = $this->detectGreetingPhrase($cleanMessage);
        $firstName = $patient !== null ? trim((string) ($patient['first_name'] ?? '')) : '';

        $head = $firstName !== ''
            ? "¡{$greetingPrefix}, *{$firstName}*! 🦷 Bienvenido(a) a *Dental FS*."
            : "¡{$greetingPrefix}! 🦷 Bienvenido(a) a *Dental FS*.";

        return $head . "\n\n"
            . "¿En qué te podemos apoyar hoy? Puedes elegir una opción o escribir tu consulta:\n"
            . "1️⃣ *Ver horarios disponibles* _(ej. \"horarios para mañana\")_\n"
            . "2️⃣ *Ver costo de los tratamientos* _(ej. \"precio de sus servicios\" o \"precio de limpieza\")_\n"
            . "3️⃣ *Confirmar o cancelar mi cita* _(si ya tienes una cita programada)_\n"
            . "4️⃣ *Hablar con el dentista* _(atención personal)_";
    }

    /**
     * Procesa la consulta de horarios disponibles (Opción 1 y continuación de Opción 2).
     *
     * @param array<string, mixed> $conv
     * @return array<string, mixed>
     */
    private function processScheduleQuery(string $phone10, string $rawMessage, string $clean, ?string $date, array $conv): array
    {
        if ($date === null) {
            $reply = "¡Con gusto! 📅 ¿Para qué día te gustaría consultar los horarios disponibles?\n\n"
                . "💡 Puedes responder por ejemplo: *\"para hoy\"*, *\"para mañana\"*, *\"para el jueves\"* o una fecha como *\"20/11/2026\"*.";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_schedule_date',
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'ask_schedule_no_day',
                'state' => 'awaiting_schedule_date',
                'reply' => $reply,
            ];
        }

        if ($date < date('Y-m-d')) {
            $reply = "⚠️ La fecha indicada (*" . date('d/m/Y', strtotime($date)) . "*) ya pasó.\n\n"
                . "💡 Por favor indícame un día a partir de hoy (ej. *\"para mañana\"* o *\"para el viernes\"*).";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_schedule_date',
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'ask_schedule_past_date',
                'state' => 'awaiting_schedule_date',
                'reply' => $reply,
            ];
        }

        $open = $this->schedule->openIntervalFor($date);
        $fechaBonita = $this->formatSpanishDate($date);

        if ($open === null) {
            $reply = "🏥 El *{$fechaBonita}* el consultorio permanece cerrado.\n\n"
                . "💡 ¿Para qué otro día (de lunes a sábado) te gustaría consultar horarios disponibles?";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_schedule_date',
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'ask_schedule_closed_day',
                'state' => 'awaiting_schedule_date',
                'target_date' => $date,
                'reply' => $reply,
            ];
        }

        $duration = $this->procedureDuration((int) ($conv['procedure_id'] ?? 0));
        $byProvider = $this->availableSlotsByProvider($date, $duration);

        if ($byProvider === []) {
            $reply = "😔 Para el *{$fechaBonita}* ya no contamos con horarios libres disponibles.\n\n"
                . "💡 ¿Te gustaría consultar disponibilidad para otro día (ej. *\"para el siguiente día\"* o *\"para el viernes\"*)?";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_schedule_date',
                'target_date' => $date,
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'ask_schedule_full',
                'state' => 'awaiting_schedule_date',
                'target_date' => $date,
                'reply' => $reply,
            ];
        }

        $lines = ["📅 Horarios disponibles para el *{$fechaBonita}*:"];
        $firstProviderName = '';
        $firstSlotAmPm = '04:00 PM';

        foreach ($byProvider as $item) {
            if ($firstProviderName === '') {
                $firstProviderName = $item['provider_name'];
                $firstSlotAmPm = $item['slots_ampm'][0] ?? '04:00 PM';
            }
            $spec = $item['specialty'] !== '' ? " ({$item['specialty']})" : '';
            $lines[] = "\n👨‍⚕️ *{$item['provider_name']}*{$spec}:\n• " . implode(', ', $item['slots_ampm']);
        }

        $lines[] = "\n💡 Para apartar tu cita, dime la hora y con qué dentista prefieres _(ej. \"Me aparta para las {$firstSlotAmPm} con {$firstProviderName}\")_.";

        $reply = implode("\n", $lines);

        $this->conversations->upsert($phone10, [
            'state' => 'schedule_shown',
            'target_date' => $date,
            'last_message' => $rawMessage,
        ]);

        return [
            'ok' => true,
            'intent' => 'ask_schedule_for_day',
            'state' => 'schedule_shown',
            'target_date' => $date,
            'reply' => $reply,
        ];
    }

    /**
     * Lista todos los servicios activos del catálogo (Opción 2 - "¿cuáles servicios ofrece?").
     *
     * @param array<string, mixed> $conv
     * @return array<string, mixed>
     */
    private function processCatalogList(string $phone10, string $rawMessage, array $conv): array
    {
        $active = $this->activeProcedures();
        $names = array_map(static fn (array $p): string => '• *' . (string) $p['name'] . '*', $active);

        $reply = "🦷 En *Dental FS* ofrecemos los siguientes servicios:\n"
            . implode("\n", $names) . "\n\n"
            . "💡 ¿De cuál servicio te gustaría conocer el precio y el tiempo aproximado?";

        $this->conversations->upsert($phone10, [
            'state' => 'showing_service_catalog',
            'last_message' => $rawMessage,
        ]);

        return [
            'ok' => true,
            'intent' => 'ask_service_list',
            'state' => 'showing_service_catalog',
            'reply' => $reply,
        ];
    }

    /**
     * Da el precio y tiempo aproximado de uno o varios servicios (Opción 2 - Ejemplos 1 y 2).
     *
     * @param list<array<string, mixed>> $matchedProcedures
     * @param array<string, mixed> $conv
     * @return array<string, mixed>
     */
    private function processProcedureQuote(string $phone10, string $rawMessage, array $matchedProcedures, array $conv): array
    {
        $mainProc = $matchedProcedures[0];

        if (count($matchedProcedures) === 1) {
            $name = (string) $mainProc['name'];
            $price = $this->formatPrice($mainProc);
            $mins = (int) $mainProc['default_duration_minutes'];

            $reply = "El servicio de *{$name}* tiene un costo de *{$price}* y se realiza en *{$mins} minutos* aproximadamente. 🦷\n\n"
                . "💡 Si deseas conocer los horarios disponibles para agendar, dime para qué día buscas espacio _(ej. \"¿qué horarios tienes disponibles para mañana?\")_.";
        } else {
            $lines = ["🦷 Aquí tienes el costo y tiempo aproximado de los servicios consultados:"];
            foreach ($matchedProcedures as $proc) {
                $pName = (string) $proc['name'];
                $pPrice = $this->formatPrice($proc);
                $pMins = (int) $proc['default_duration_minutes'];
                $lines[] = "• *{$pName}*: {$pPrice} _(aprox. {$pMins} minutos)_";
            }
            $lines[] = "\n💡 Si deseas ver horarios disponibles para algún día, dime por ejemplo: *\"¿qué horarios tienes disponibles para mañana?\"*.";
            $reply = implode("\n", $lines);
        }

        $this->conversations->upsert($phone10, [
            'state' => 'service_quoted',
            'procedure_id' => (int) $mainProc['id'],
            'last_message' => $rawMessage,
        ]);

        return [
            'ok' => true,
            'intent' => 'ask_service_price',
            'state' => 'service_quoted',
            'procedure_id' => (int) $mainProc['id'],
            'reply' => $reply,
        ];
    }

    /**
     * Procesa la solicitud de apartar un horario ("me aparta para las X pm").
     * Incluye validación en tiempo real si la hora ya se ocupó (p. ej. 30 min después)
     * y diferenciación entre cliente registrado y cliente nuevo.
     *
     * @param array<string, mixed>|null $patient
     * @param array<string, mixed> $conv
     * @return array<string, mixed>
     */
    private function processBookingRequest(
        string $phone10,
        string $rawMessage,
        string $clean,
        string $requestedTime,
        ?array $patient,
        array $conv,
    ): array {
        // 1. Determinar fecha objetivo
        $targetDate = $this->extractDate($clean) ?? ((string) ($conv['target_date'] ?? ''));
        if ($targetDate === '' || $targetDate < date('Y-m-d')) {
            $reply = "¡Con gusto! Para apartarte a las *" . $this->formatTimeAmPm($requestedTime) . "*, ¿para qué día buscas la cita? 📅\n\n"
                . "💡 Responde por ejemplo: *\"para mañana\"*, *\"para el jueves\"* o la fecha *\"20/11/2026\"*.";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_schedule_date',
                'target_time' => $requestedTime,
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'book_slot_missing_date',
                'state' => 'awaiting_schedule_date',
                'reply' => $reply,
            ];
        }

        // 2. Determinar procedimiento (el mencionado en este mensaje, el guardado en memoria, o Consulta por defecto)
        $matchedProcs = $this->matchProcedures($clean);
        $procedure = $matchedProcs[0] ?? null;
        if ($procedure === null && ! empty($conv['procedure_id'])) {
            $procedure = $this->procedures->find((int) $conv['procedure_id']);
        }
        if ($procedure === null) {
            $allActive = $this->activeProcedures();
            $procedure = $allActive[0] ?? [
                'id' => 1,
                'name' => 'Consulta',
                'default_duration_minutes' => 30,
                'base_price' => 300.00,
                'requires_deposit' => 0,
                'deposit_amount' => null,
            ];
        }

        $duration = max(15, (int) ($procedure['default_duration_minutes'] ?? 30));
        $procName = (string) ($procedure['name'] ?? 'Consulta');
        $procId = (int) ($procedure['id'] ?? 0);

        // 3. Determinar dentista mencionado por el cliente (si especificó alguno)
        $requestedProvider = $this->matchProvider($clean);
        if ($requestedProvider === null && ! empty($conv['provider_id'])) {
            $foundProv = $this->providers->find((int) $conv['provider_id']);
            if ($foundProv !== null && (bool) $foundProv['is_active']) {
                $requestedProvider = $foundProv;
            }
        }

        // 4. Validar en TIEMPO REAL si ese horario sigue disponible (en caso de que haya tardado media hora y ya se ocupó)
        $availableDentistsAtTime = $this->providersFreeAt($targetDate, $requestedTime, $duration);
        $chosenProvider = null;

        if ($requestedProvider !== null) {
            foreach ($availableDentistsAtTime as $freeProv) {
                if ((int) $freeProv['id'] === (int) $requestedProvider['id']) {
                    $chosenProvider = $freeProv;
                    break;
                }
            }
        } elseif ($availableDentistsAtTime !== []) {
            $chosenProvider = $availableDentistsAtTime[0];
        }

        $fechaBonita = $this->formatSpanishDate($targetDate);
        $horaAmPm = $this->formatTimeAmPm($requestedTime);

        if ($chosenProvider === null) {
            // ¡La hora ya está ocupada! Notificar al cliente y ofrecer los horarios que siguen libres
            $conQuien = $requestedProvider !== null ? " con *{$requestedProvider['name']}*" : '';
            $remainingByProvider = $this->availableSlotsByProvider($targetDate, $duration);

            $altLines = [];
            foreach ($remainingByProvider as $item) {
                $altLines[] = "• *{$item['provider_name']}*: " . implode(', ', $item['slots_ampm']);
            }

            $alternativesText = $altLines !== []
                ? "Para ese mismo día (*{$fechaBonita}*) aún tenemos disponibles estos horarios:\n" . implode("\n", $altLines) . "\n\n💡 ¿Te gustaría apartar alguno de estos horarios disponibles?"
                : "Por el momento ya no quedan espacios libres en ese horario para el *{$fechaBonita}*. 💡 ¿Para qué otro día te gustaría consultar horarios?";

            $reply = "⚠️ ¡Una disculpa! El horario de las *{$horaAmPm}* del *{$fechaBonita}*{$conQuien} ya fue ocupado.\n\n"
                . $alternativesText;

            $this->conversations->upsert($phone10, [
                'state' => 'schedule_shown',
                'target_date' => $targetDate,
                'procedure_id' => $procId,
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'slot_already_occupied',
                'state' => 'schedule_shown',
                'target_date' => $targetDate,
                'target_time' => $requestedTime,
                'reply' => $reply,
            ];
        }

        // 5. Calcular anticipo ($X)
        $depositAmount = $this->calculateDeposit($procedure);
        $depositFmt = number_format($depositAmount, 2);
        $providerName = (string) $chosenProvider['name'];
        $providerId = (int) $chosenProvider['id'];

        // 6. Verificar si el cliente YA está registrado en la base de datos o es un cliente NUEVO
        if ($patient === null) {
            $reply = "¡Perfecto! El horario de las *{$horaAmPm}* del *{$fechaBonita}* con *{$providerName}* (*{$procName}*) está disponible. 🦷\n\n"
                . "Como aún no estás registrado en nuestro sistema, por favor escríbeme tu *nombre completo* y tu *fecha de nacimiento* _(ejemplo: Juan Pérez López, 15/05/1999)_ para registrar tus datos.";

            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_new_patient_info',
                'patient_id' => null,
                'captured_name' => null,
                'captured_birth_date' => null,
                'provider_id' => $providerId,
                'procedure_id' => $procId,
                'target_date' => $targetDate,
                'target_time' => $requestedTime,
                'deposit_amount' => $depositAmount,
                'request_type' => 'booking',
                'pending_assistant' => 0,
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'ask_new_patient_info',
                'state' => 'awaiting_new_patient_info',
                'provider_id' => $providerId,
                'procedure_id' => $procId,
                'target_date' => $targetDate,
                'target_time' => $requestedTime,
                'deposit_amount' => $depositAmount,
                'reply' => $reply,
            ];
        }

        // Cliente YA registrado en la BD
        $patientFullName = trim($patient['first_name'] . ' ' . $patient['last_name']);
        $reply = "¡Perfecto, *{$patient['first_name']}*! Te pediría un *anticipo de \${$depositFmt} MXN* para programar tu cita de *{$procName}* el *{$fechaBonita} a las {$horaAmPm}* con *{$providerName}*, de lo contrario alguien más podría ocupar ese espacio en la agenda. 💳\n\n"
            . "En un momento te pondremos en contacto con el dentista o nuestro asistente para verificar tu transferencia y registrar tu cita.";

        $this->conversations->upsert($phone10, [
            'state' => 'awaiting_deposit_assistant',
            'patient_id' => (int) $patient['id'],
            'captured_name' => $patientFullName,
            'captured_birth_date' => $patient['birth_date'] ?: null,
            'provider_id' => $providerId,
            'procedure_id' => $procId,
            'target_date' => $targetDate,
            'target_time' => $requestedTime,
            'deposit_amount' => $depositAmount,
            'request_type' => 'booking',
            'pending_assistant' => 1,
            'last_message' => $rawMessage,
        ]);

        return [
            'ok' => true,
            'intent' => 'book_slot_deposit',
            'state' => 'awaiting_deposit_assistant',
            'patient_id' => (int) $patient['id'],
            'provider_id' => $providerId,
            'procedure_id' => $procId,
            'target_date' => $targetDate,
            'target_time' => $requestedTime,
            'deposit_amount' => $depositAmount,
            'reply' => $reply,
        ];
    }

    /**
     * Procesa la respuesta del cliente nuevo con su Nombre Completo y Fecha de Nacimiento.
     *
     * @param array<string, mixed> $conv
     * @return array<string, mixed>
     */
    private function processNewPatientInfo(string $phone10, string $rawMessage, array $conv): array
    {
        $parsed = $this->parseNameAndBirthDate(
            $rawMessage,
            (string) ($conv['captured_name'] ?? ''),
            (string) ($conv['captured_birth_date'] ?? '')
        );

        $name = $parsed['name'];
        $birthDate = $parsed['birth_date'];

        if ($name === '' && $birthDate === '') {
            $reply = "Por favor escríbeme tu *nombre completo* y tu *fecha de nacimiento* _(ejemplo: María López García, 15/05/1999)_ para poder apartar tu cita.";
            return [
                'ok' => true,
                'intent' => 'awaiting_new_patient_both',
                'state' => 'awaiting_new_patient_info',
                'reply' => $reply,
            ];
        }

        if ($name !== '' && $birthDate === '') {
            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_new_patient_info',
                'captured_name' => $name,
                'last_message' => $rawMessage,
            ]);
            $reply = "¡Gracias, *{$name}*! Solo me falta tu *fecha de nacimiento* _(ejemplo: 15/05/1999)_ para completar tus datos.";

            return [
                'ok' => true,
                'intent' => 'awaiting_new_patient_birthdate',
                'state' => 'awaiting_new_patient_info',
                'captured_name' => $name,
                'reply' => $reply,
            ];
        }

        if ($name === '' && $birthDate !== '') {
            $this->conversations->upsert($phone10, [
                'state' => 'awaiting_new_patient_info',
                'captured_birth_date' => $birthDate,
                'last_message' => $rawMessage,
            ]);
            $reply = "¡Gracias! Ahora por favor escríbeme tu *nombre completo* _(ejemplo: María López García)_.";

            return [
                'ok' => true,
                'intent' => 'awaiting_new_patient_name',
                'state' => 'awaiting_new_patient_info',
                'captured_birth_date' => $birthDate,
                'reply' => $reply,
            ];
        }

        // Ya tenemos Nombre Completo y Fecha de Nacimiento: re-verificar disponibilidad en tiempo real
        $targetDate = (string) ($conv['target_date'] ?? date('Y-m-d'));
        $targetTime = (string) ($conv['target_time'] ?? '09:00');
        $providerId = (int) ($conv['provider_id'] ?? 0);
        $procedureId = (int) ($conv['procedure_id'] ?? 0);
        $procedure = $procedureId > 0 ? $this->procedures->find($procedureId) : null;
        $duration = max(15, (int) ($procedure['default_duration_minutes'] ?? 30));
        $procName = (string) ($procedure['name'] ?? 'Consulta');
        $provider = $providerId > 0 ? $this->providers->find($providerId) : null;
        $providerName = (string) ($provider['name'] ?? 'su dentista');

        $freeProviders = $this->providersFreeAt($targetDate, $targetTime, $duration);
        $stillFree = false;
        foreach ($freeProviders as $fp) {
            if ($providerId <= 0 || (int) $fp['id'] === $providerId) {
                $stillFree = true;
                $providerId = (int) $fp['id'];
                $providerName = (string) $fp['name'];
                break;
            }
        }

        $fechaBonita = $this->formatSpanishDate($targetDate);
        $horaAmPm = $this->formatTimeAmPm($targetTime);

        if (! $stillFree) {
            $remaining = $this->availableSlotsByProvider($targetDate, $duration);
            $altLines = [];
            foreach ($remaining as $item) {
                $altLines[] = "• *{$item['provider_name']}*: " . implode(', ', $item['slots_ampm']);
            }
            $altText = $altLines !== []
                ? "Estos son los horarios que siguen disponibles para el *{$fechaBonita}*:\n" . implode("\n", $altLines) . "\n\n💡 Dime cuál de estos horarios prefieres para apartarlo."
                : "Ya no quedan horarios libres ese día. 💡 ¿Para qué otro día te gustaría consultar horarios?";

            $reply = "⚠️ ¡Gracias por tus datos, *{$name}*! Una disculpa: mientras tomábamos tus datos, el horario de las *{$horaAmPm}* con *{$providerName}* acaba de ser ocupado.\n\n" . $altText;

            $this->conversations->upsert($phone10, [
                'state' => 'schedule_shown',
                'captured_name' => $name,
                'captured_birth_date' => $birthDate,
                'last_message' => $rawMessage,
            ]);

            return [
                'ok' => true,
                'intent' => 'slot_occupied_during_registration',
                'state' => 'schedule_shown',
                'reply' => $reply,
            ];
        }

        $depositAmount = isset($conv['deposit_amount']) && (float) $conv['deposit_amount'] > 0
            ? (float) $conv['deposit_amount']
            : ($procedure !== null ? $this->calculateDeposit($procedure) : 150.00);
        $depositFmt = number_format($depositAmount, 2);

        $reply = "¡Muchas gracias, *{$name}*! Te pediría un *anticipo de \${$depositFmt} MXN* para programar tu cita de *{$procName}* el *{$fechaBonita} a las {$horaAmPm}* con *{$providerName}*, de lo contrario alguien más podría ocupar ese espacio en la agenda. 💳\n\n"
            . "En un momento te pondremos en contacto con el dentista o nuestro asistente para verificar tu transferencia y confirmar tu cita.";

        $this->conversations->upsert($phone10, [
            'state' => 'awaiting_deposit_assistant',
            'captured_name' => $name,
            'captured_birth_date' => $birthDate,
            'provider_id' => $providerId,
            'procedure_id' => $procedureId > 0 ? $procedureId : null,
            'target_date' => $targetDate,
            'target_time' => $targetTime,
            'deposit_amount' => $depositAmount,
            'request_type' => 'booking',
            'pending_assistant' => 1,
            'last_message' => $rawMessage,
        ]);

        return [
            'ok' => true,
            'intent' => 'new_patient_info_completed',
            'state' => 'awaiting_deposit_assistant',
            'captured_name' => $name,
            'captured_birth_date' => $birthDate,
            'provider_id' => $providerId,
            'procedure_id' => $procedureId,
            'target_date' => $targetDate,
            'target_time' => $targetTime,
            'deposit_amount' => $depositAmount,
            'reply' => $reply,
        ];
    }

    /**
     * Devuelve los horarios disponibles de una fecha agrupados por cada dentista activo.
     *
     * @return list<array{provider_id: int, provider_name: string, specialty: string, slots_24h: list<string>, slots_ampm: list<string>}>
     */
    public function availableSlotsByProvider(string $date, int $durationMinutes = 30): array
    {
        $open = $this->schedule->openIntervalFor($date);
        if ($open === null) {
            return [];
        }

        $startMin = ((int) substr($open['v'], 0, 2)) * 60 + (int) substr($open['v'], 3, 2);
        $endMin = ((int) substr($open['c'], 0, 2)) * 60 + (int) substr($open['c'], 3, 2);
        $duration = max(15, $durationMinutes);

        $activeProviders = $this->activeProviders();
        $activeChairs = $this->activeChairs();
        $totalChairs = max(1, count($activeChairs));

        $dayAppts = $this->appointments->byDate($date);
        $dayBlocks = $this->blocks->forDate($date);

        $isToday = $date === date('Y-m-d');
        $nowMin = ((int) date('G')) * 60 + (int) date('i');

        $result = [];

        foreach ($activeProviders as $prov) {
            $pid = (int) $prov['id'];
            $slots24 = [];
            $slotsAmPm = [];

            for ($m = $startMin - ($startMin % 30); $m + $duration <= $endMin; $m += 30) {
                if ($m < $startMin) {
                    continue;
                }
                if ($isToday && $m <= $nowMin) {
                    continue;
                }

                $sTime = str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
                $eMin = $m + $duration;
                $eTime = str_pad((string) intdiv($eMin, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($eMin % 60), 2, '0', STR_PAD_LEFT);
                $sDt = $date . ' ' . $sTime . ':00';
                $eDt = $date . ' ' . $eTime . ':00';

                if ($this->isProviderSlotFree($pid, $sDt, $eDt, $dayAppts, $dayBlocks, $totalChairs)) {
                    $slots24[] = $sTime;
                    $slotsAmPm[] = $this->formatTimeAmPm($sTime);
                }
            }

            if ($slots24 !== []) {
                $result[] = [
                    'provider_id' => $pid,
                    'provider_name' => (string) $prov['name'],
                    'specialty' => (string) ($prov['specialty'] ?? ''),
                    'slots_24h' => $slots24,
                    'slots_ampm' => $slotsAmPm,
                ];
            }
        }

        return $result;
    }

    /**
     * Lista qué dentistas están disponibles exactamente en una fecha, hora y duración.
     *
     * @return list<array<string, mixed>>
     */
    public function providersFreeAt(string $date, string $time24, int $durationMinutes = 30): array
    {
        $open = $this->schedule->openIntervalFor($date);
        if ($open === null) {
            return [];
        }

        $duration = max(15, $durationMinutes);
        $sTs = strtotime($date . ' ' . $time24 . ':00');
        if ($sTs === false) {
            return [];
        }

        $sDt = date('Y-m-d H:i:s', $sTs);
        $eDt = date('Y-m-d H:i:s', $sTs + $duration * 60);

        if ($sDt < $date . ' ' . $open['v'] . ':00' || $eDt > $date . ' ' . $open['c'] . ':00') {
            return [];
        }

        $dayAppts = $this->appointments->byDate($date);
        $dayBlocks = $this->blocks->forDate($date);
        $totalChairs = max(1, count($this->activeChairs()));

        $free = [];
        foreach ($this->activeProviders() as $prov) {
            $pid = (int) $prov['id'];
            if ($this->isProviderSlotFree($pid, $sDt, $eDt, $dayAppts, $dayBlocks, $totalChairs)) {
                $free[] = $prov;
            }
        }

        return $free;
    }

    /**
     * @param list<array<string, mixed>> $dayAppts
     * @param list<array<string, mixed>> $dayBlocks
     */
    private function isProviderSlotFree(
        int $providerId,
        string $startsAt,
        string $endsAt,
        array $dayAppts,
        array $dayBlocks,
        int $totalChairs,
    ): bool {
        $occupiedChairs = [];

        foreach ($dayAppts as $a) {
            if ((string) $a['starts_at'] < $endsAt && (string) $a['ends_at'] > $startsAt) {
                if ((int) $a['provider_id'] === $providerId) {
                    return false;
                }
                $occupiedChairs[(int) $a['chair_id']] = true;
            }
        }

        if (count($occupiedChairs) >= $totalChairs) {
            return false;
        }

        foreach ($dayBlocks as $b) {
            if ((string) $b['starts_at'] < $endsAt && (string) $b['ends_at'] > $startsAt) {
                if ($b['provider_id'] === null || (int) $b['provider_id'] === $providerId) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Calcula el monto de anticipo para apartar la cita.
     * Usa deposit_amount si está definido (> 0), o el 50% del precio base.
     *
     * @param array<string, mixed> $procedure
     */
    public function calculateDeposit(array $procedure): float
    {
        if (! empty($procedure['deposit_amount']) && (float) $procedure['deposit_amount'] > 0) {
            return round((float) $procedure['deposit_amount'], 2);
        }

        $base = (float) ($procedure['base_price'] ?? 0);
        if ($base > 0) {
            return round($base * 0.5, 2);
        }

        return 150.00;
    }

    /**
     * Extrae nombre completo y fecha de nacimiento desde un texto libre.
     *
     * @return array{name: string, birth_date: string}
     */
    public function parseNameAndBirthDate(string $rawText, string $existingName = '', string $existingBirthDate = ''): array
    {
        $text = trim($rawText);
        $birthDate = $existingBirthDate;
        $remaining = $text;

        // 1. Formato dd/mm/yyyy o dd-mm-yyyy o dd.mm.yyyy
        if (preg_match('/\b(0?[1-9]|[12]\d|3[01])[\/\-\.](0?[1-9]|1[0-2])[\/\-\.](\d{4}|\d{2})\b/u', $text, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += ($y > 30 ? 1900 : 2000);
            }
            if (checkdate($mo, $d, $y)) {
                $birthDate = sprintf('%04d-%02d-%02d', $y, $mo, $d);
                $remaining = str_replace($m[0], ' ', $remaining);
            }
        } elseif (preg_match('/\b(19\d{2}|20\d{2})[\/\-](0?[1-9]|1[0-2])[\/\-](0?[1-9]|[12]\d|3[01])\b/u', $text, $m)) {
            // 2. Formato yyyy-mm-dd
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                $birthDate = sprintf('%04d-%02d-%02d', $y, $mo, $d);
                $remaining = str_replace($m[0], ' ', $remaining);
            }
        } else {
            // 3. Formato "15 de mayo de 1999" o "15 mayo 1999"
            $months = [
                'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
                'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
                'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
            ];
            if (preg_match('/\b(0?[1-9]|[12]\d|3[01])\s*(?:de\s+)?(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)\s*(?:de\s+|del\s+)?(19\d{2}|20\d{2})\b/iu', $text, $m)) {
                $d = (int) $m[1];
                $mo = $months[mb_strtolower($m[2])] ?? 1;
                $y = (int) $m[3];
                if (checkdate($mo, $d, $y)) {
                    $birthDate = sprintf('%04d-%02d-%02d', $y, $mo, $d);
                    $remaining = str_replace($m[0], ' ', $remaining);
                }
            }
        }

        // Limpiar muletillas para extraer el nombre completo
        $nameCandidate = preg_replace(
            '/\b(mi nombre completo es|mi nombre es|me llamo|soy|nombre completo|nombre|fecha de nacimiento|naci el|nacido el|nacimiento|y mi fecha es|el dia)\b/iu',
            ' ',
            $remaining
        ) ?? $remaining;

        $nameCandidate = preg_replace('/[,;:\-\/]+/u', ' ', $nameCandidate) ?? $nameCandidate;
        $nameCandidate = trim((string) preg_replace('/\s+/u', ' ', $nameCandidate));

        // Validar que tenga letras reales
        $name = $existingName;
        if (preg_match('/[\p{L}]{2,}/u', $nameCandidate)) {
            $name = mb_convert_case($nameCandidate, MB_CASE_TITLE, 'UTF-8');
        }

        return [
            'name' => $name,
            'birth_date' => $birthDate,
        ];
    }

    /**
     * Extrae una fecha YYYY-MM-DD desde expresiones en español ("hoy", "mañana", "jueves", "20/11/2026").
     */
    public function extractDate(string $cleanText): ?string
    {
        if (str_contains($cleanText, 'pasado manana')) {
            return date('Y-m-d', strtotime('+2 days'));
        }
        if (preg_match('/\b(manana|dia siguiente|siguiente dia)\b/', $cleanText)) {
            return date('Y-m-d', strtotime('+1 day'));
        }
        if (preg_match('/\b(hoy|este dia)\b/', $cleanText)) {
            return date('Y-m-d');
        }

        // Fecha explícita dd/mm/yyyy o dd-mm-yyyy
        if (preg_match('/\b(0?[1-9]|[12]\d|3[01])[\/\-](0?[1-9]|1[0-2])(?:[\/\-](\d{4}|\d{2}))?\b/', $cleanText, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) date('Y');
            if ($y < 100) {
                $y += 2000;
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        // Fecha ISO yyyy-mm-dd
        if (preg_match('/\b(20\d{2})-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])\b/', $cleanText, $m)) {
            return $m[0];
        }

        // "18 de noviembre"
        $months = [
            'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
            'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
            'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
        ];
        if (preg_match('/\b(0?[1-9]|[12]\d|3[01])\s+de\s+(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\b/', $cleanText, $m)) {
            $d = (int) $m[1];
            $mo = $months[$m[2]] ?? (int) date('n');
            $y = (int) date('Y');
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        // Día de la semana ("lunes", "martes", "miercoles", "jueves", "viernes", "sabado", "domingo")
        $weekdays = [
            'domingo' => 0,
            'lunes' => 1,
            'martes' => 2,
            'miercoles' => 3,
            'jueves' => 4,
            'viernes' => 5,
            'sabado' => 6,
        ];

        foreach ($weekdays as $dayName => $targetDow) {
            if (preg_match('/\b' . $dayName . '\b/', $cleanText)) {
                $todayDow = (int) date('w');
                $diff = ($targetDow - $todayDow + 7) % 7;
                if ($diff === 0) {
                    $diff = 7; // Si dice "el martes" estando en martes, suele referirse al próximo o si dice "hoy martes" ya entró arriba
                }
                return date('Y-m-d', strtotime("+{$diff} days"));
            }
        }

        return null;
    }

    /**
     * Extrae una hora en formato HH:MM (24h) desde expresiones como "4 pm", "a las 10:30 am", "16:00".
     */
    public function extractTime(string $cleanText): ?string
    {
        // 1. Formato con AM/PM explícito: "4 pm", "4:30 pm", "10 am", "10:00 a.m."
        if (preg_match('/\b(1[0-2]|0?[1-9])(?::([0-5]\d))?\s*(am|pm|a\.m\.|p\.m\.)\b/', $cleanText, $m)) {
            $h = (int) $m[1];
            $min = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
            $meridiem = str_replace('.', '', $m[3]);

            if ($meridiem === 'pm' && $h < 12) {
                $h += 12;
            } elseif ($meridiem === 'am' && $h === 12) {
                $h = 0;
            }

            return sprintf('%02d:%02d', $h, $min);
        }

        // 2. Formato 24h con dos puntos: "16:00", "09:30", "a las 11:00"
        if (preg_match('/\b([01]?\d|2[0-3]):([0-5]\d)\b/', $cleanText, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            // Si escribe "4:30" (horario vespertino de consultorio entre 1 y 7), asumir tarde (16:30)
            if ($h >= 1 && $h <= 7) {
                $h += 12;
            }
            return sprintf('%02d:%02d', $h, $min);
        }

        // 3. "a las 4", "para las 5", "a las 10"
        if (preg_match('/\b(?:a las|para las|de las)\s+(1[0-9]|2[0-3]|[1-9])\b/', $cleanText, $m)) {
            $h = (int) $m[1];
            if ($h >= 1 && $h <= 7) {
                $h += 12;
            }
            return sprintf('%02d:00', $h);
        }

        return null;
    }

    /**
     * Busca procedimientos del catálogo que coincidan con el mensaje del cliente.
     *
     * @return list<array<string, mixed>>
     */
    public function matchProcedures(string $cleanText): array
    {
        $matched = [];
        foreach ($this->activeProcedures() as $proc) {
            $pName = $this->normalizeText((string) $proc['name']);
            if ($pName === '') {
                continue;
            }

            if (str_contains($cleanText, $pName)) {
                $matched[(int) $proc['id']] = $proc;
                continue;
            }

            // Palabras clave de al menos 4 letras del nombre del procedimiento (ej. "radiografia", "placa", "limpieza")
            $words = preg_split('/\s+/', $pName) ?: [];
            foreach ($words as $w) {
                if (strlen($w) >= 4 && ! in_array($w, ['dental', 'para'], true) && str_contains($cleanText, $w)) {
                    $matched[(int) $proc['id']] = $proc;
                    break;
                }
            }
        }

        return array_values($matched);
    }

    /**
     * Busca si el cliente mencionó a un dentista específico en el mensaje.
     *
     * @return array<string, mixed>|null
     */
    public function matchProvider(string $cleanText): ?array
    {
        // Si menciona "erik" (sin c), normalizar también a "erick"
        $normalizedSearch = str_replace('erik', 'erick', $cleanText);

        foreach ($this->activeProviders() as $prov) {
            $pName = $this->normalizeText((string) $prov['name']);
            if (str_contains($normalizedSearch, $pName)) {
                return $prov;
            }

            $words = preg_split('/\s+/', $pName) ?: [];
            foreach ($words as $w) {
                $wClean = trim($w, '.');
                if (strlen($wClean) >= 4 && ! in_array($wClean, ['doctora', 'doctor', 'especialista'], true)) {
                    if (str_contains($normalizedSearch, $wClean)) {
                        return $prov;
                    }
                }
            }
        }

        return null;
    }

    private function isScheduleIntent(string $clean): bool
    {
        if ($clean === '1' || $clean === 'opcion 1') {
            return true;
        }

        foreach (['horario', 'horarios', 'disponible', 'disponibles', 'disponibilidad', 'espacio libre', 'que horas tiene', 'tienes cita para'] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isCatalogListIntent(string $clean): bool
    {
        foreach ([
            'cuales servicios', 'que servicios ofrece', 'que servicios tiene', 'que tratamientos',
            'cuales tratamientos', 'lista de servicios', 'catalogo', 'todos los servicios', 'ver todos',
        ] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isGeneralPriceIntent(string $clean): bool
    {
        if ($clean === '2' || $clean === 'opcion 2') {
            return true;
        }

        foreach (['precio', 'precios', 'costo', 'costos', 'cuanto cuesta', 'cuanto cobran', 'tarifa', 'servicios', 'cotizar'] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isPriceOrDurationIntent(string $clean): bool
    {
        foreach (['precio', 'costo', 'cuanto cuesta', 'cuanto sale', 'cuanto tiempo', 'duracion', 'cuanto dura', 'cuanto tarda', 'en cuanto'] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isBookingIntent(string $clean): bool
    {
        foreach (['aparta', 'apartame', 'apartar', 'agendame', 'agendar', 'reservar', 'reservame', 'programar', 'quiero cita a las', 'me anota'] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isTalkToDentistIntent(string $clean, string $currentState): bool
    {
        if ($clean === '4' || $clean === 'opcion 4') {
            return true;
        }

        foreach ([
            'hablar con el dentista', 'hablar con dentista', 'hablar con el doctor',
            'hablar con una persona', 'atencion personal', 'hablar con asistente',
            'ninguna de las opciones', 'ninguna opcion', 'comunicarme con el dentista',
        ] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isCourtesyClosing(string $clean): bool
    {
        if (in_array($clean, ['gracias', 'muchas gracias', 'ok gracias', 'okey gracias', 'ahh okey gracias', 'ah ok gracias', 'esta bien gracias', 'perfecto gracias'], true)) {
            return true;
        }

        if ((str_contains($clean, 'gracias') || str_contains($clean, 'okey') || str_contains($clean, 'ok')) && strlen($clean) <= 35 && ! $this->isBookingIntent($clean) && ! $this->isScheduleIntent($clean)) {
            return true;
        }

        return false;
    }

    private function isDepositFollowUp(string $clean): bool
    {
        foreach (['ya transferi', 'ya deposite', 'ya pague', 'comprobante', 'listo el pago', 'ya hice la transferencia'] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function isResetOrMenuKeyword(string $clean): bool
    {
        return in_array($clean, ['menu', 'inicio', 'cancelar', 'buenos dias', 'buenas tardes', 'buenas noches', 'hola'], true);
    }

    private function detectAppointmentDecision(string $clean, string $aiHint, string $currentState): ?string
    {
        // Si el cliente está en medio de ver horarios o cotizar servicios, no confundir "perfecto" con confirmar recordatorio
        if (in_array($currentState, ['awaiting_schedule_date', 'schedule_shown', 'awaiting_service_selection', 'showing_service_catalog', 'service_quoted', 'awaiting_new_patient_info'], true)) {
            foreach (['cancelar mi cita', 'no podre asistir', 'no voy a poder ir', 'confirmar mi cita', 'confirmo mi cita'] as $explicit) {
                if (str_contains($clean, $explicit)) {
                    return str_contains($explicit, 'confirm') ? 'confirmed' : 'cannot_attend';
                }
            }
            return null;
        }

        foreach (['no podre', 'no voy a poder', 'no asistire', 'cancelar', 'cancelo', 'no puedo ir', 'no ire', 'no voy a ir'] as $kw) {
            if (str_contains($clean, $kw)) {
                return 'cannot_attend';
            }
        }

        foreach (['reprogram', 'reagend', 'mover la cita', 'cambiar mi cita'] as $kw) {
            if (str_contains($clean, $kw)) {
                return 'rescheduled';
            }
        }

        foreach (['confirmo', 'confirmar', 'si asistire', 'si voy', 'ahi estare', 'asistire', 'claro que si', 'si ire', 'enterado'] as $kw) {
            if (str_contains($clean, $kw)) {
                return 'confirmed';
            }
        }

        if (in_array($aiHint, ['confirmed', 'cannot_attend', 'rescheduled'], true) && ! $this->isGreeting($clean)) {
            return $aiHint;
        }

        return null;
    }

    private function isGreeting(string $clean): bool
    {
        foreach (['buenos dias', 'buen dia', 'buenas tardes', 'buenas noches', 'hola', 'que tal'] as $kw) {
            if (str_contains($clean, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function detectGreetingPhrase(string $clean): string
    {
        if (str_contains($clean, 'buenas tardes')) {
            return 'Buenas tardes';
        }
        if (str_contains($clean, 'buenas noches')) {
            return 'Buenas noches';
        }
        if (str_contains($clean, 'buenos dias') || str_contains($clean, 'buen dia')) {
            return 'Buenos días';
        }

        $hour = (int) date('G');
        if ($hour < 12) {
            return 'Buenos días';
        }
        if ($hour < 19) {
            return 'Buenas tardes';
        }

        return 'Buenas noches';
    }

    private function normalizeText(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $clean = strtr($lower, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
            '¿' => ' ', '?' => ' ', '¡' => ' ', '!' => ' ',
        ]);

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    private function formatSpanishDate(string $date): string
    {
        $days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }

        return $days[(int) date('w', $ts)] . ' ' . date('d/m/Y', $ts);
    }

    public function formatTimeAmPm(string $time24): string
    {
        $parts = explode(':', $time24);
        $h = (int) ($parts[0] ?? 9);
        $m = (int) ($parts[1] ?? 0);
        $ampm = $h >= 12 ? 'PM' : 'AM';
        $h12 = $h % 12;
        if ($h12 === 0) {
            $h12 = 12;
        }

        return sprintf('%02d:%02d %s', $h12, $m, $ampm);
    }

    /** @param array<string, mixed> $proc */
    private function formatPrice(array $proc): string
    {
        $min = (float) ($proc['base_price'] ?? 0);
        $max = isset($proc['base_price_max']) && $proc['base_price_max'] !== null ? (float) $proc['base_price_max'] : 0.0;

        if ($max > $min) {
            return '$' . number_format($min, 2) . ' a $' . number_format($max, 2) . ' MXN';
        }

        return '$' . number_format($min, 2) . ' MXN';
    }

    private function procedureDuration(int $procedureId): int
    {
        if ($procedureId <= 0) {
            return 30;
        }
        $proc = $this->procedures->find($procedureId);

        return $proc !== null ? max(15, (int) $proc['default_duration_minutes']) : 30;
    }

    /** @return list<array<string, mixed>> */
    private function activeProcedures(): array
    {
        return array_values(array_filter(
            $this->procedures->all(),
            static fn (array $p): bool => (bool) $p['is_active'],
        ));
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

    private function resolvePhone(string $rawPhone): string
    {
        if (! str_contains($rawPhone, '@lid')) {
            return $rawPhone;
        }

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

        $raw = @file_get_contents($wahaUrl . '/api/default/lids/' . rawurlencode(trim($rawPhone)), false, $ctx);
        if ($raw === false) {
            return $rawPhone;
        }

        $data = json_decode($raw, true);
        if (is_array($data) && ! empty($data['pn']) && is_string($data['pn'])) {
            return $data['pn'];
        }

        return $rawPhone;
    }

    public function sendWahaText(string $phone10, string $text): bool
    {
        $chatId = WhatsApp::chatId($phone10);
        if ($chatId === null || trim($text) === '') {
            return false;
        }

        $wahaUrl = rtrim((string) Env::get('WAHA_API_URL', 'http://localhost:3000'), '/');
        $wahaKey = (string) Env::get('WAHA_API_KEY', 'dentalfs_waha_key_12345');

        $payload = json_encode([
            'session' => 'default',
            'chatId' => $chatId,
            'text' => $text,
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
}
