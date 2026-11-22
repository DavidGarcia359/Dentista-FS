<?php

declare(strict_types=1);

namespace Dental\Support;

use Dental\Core\Role;
use PDO;

/**
 * Presentador detallado de la bitácora de auditoría.
 * Traduce acciones, módulos, entidades y JSON de detalles a un desglose
 * legible en español (para la interfaz y para el documento descargable/imprimible).
 */
final class AuditPresenter
{
    /** @var array<string, array{label: string, badge: string, printBg: string, printText: string}> */
    public const MODULES = [
        'citas' => [
            'label' => 'Citas y agenda',
            'badge' => 'border border-sky-300 bg-sky-100 text-sky-800 dark:border-sky-400/40 dark:bg-sky-500/20 dark:text-sky-200',
            'printBg' => '#E0F2FE',
            'printText' => '#075985',
        ],
        'pagos' => [
            'label' => 'Pagos y presupuestos',
            'badge' => 'border border-emerald-300 bg-emerald-100 text-emerald-800 dark:border-emerald-400/40 dark:bg-emerald-500/20 dark:text-emerald-200',
            'printBg' => '#D1FAE5',
            'printText' => '#065F46',
        ],
        'pacientes' => [
            'label' => 'Pacientes y expediente',
            'badge' => 'border border-teal-300 bg-teal-100 text-teal-800 dark:border-teal-400/40 dark:bg-teal-500/20 dark:text-teal-200',
            'printBg' => '#CCFBF1',
            'printText' => '#115E59',
        ],
        'seguridad' => [
            'label' => 'Acceso y seguridad',
            'badge' => 'border border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-400/40 dark:bg-amber-500/20 dark:text-amber-200',
            'printBg' => '#FEF3C7',
            'printText' => '#92400E',
        ],
        'administracion' => [
            'label' => 'Administración y catálogo',
            'badge' => 'border border-purple-300 bg-purple-100 text-purple-800 dark:border-purple-400/40 dark:bg-purple-500/20 dark:text-purple-200',
            'printBg' => '#F3E8FF',
            'printText' => '#6B21A8',
        ],
    ];

    /** @var array<string, array{label: string, module: string}> */
    public const ACTIONS = [
        // Acceso y seguridad
        'login' => ['label' => 'Inicio de sesión', 'module' => 'seguridad'],
        'logout' => ['label' => 'Cierre de sesión', 'module' => 'seguridad'],
        'login_failed' => ['label' => 'Intento de acceso fallido', 'module' => 'seguridad'],
        'login_blocked' => ['label' => 'Acceso bloqueado por límite de intentos', 'module' => 'seguridad'],

        // Citas y agenda
        'appointment_create' => ['label' => 'Cita creada', 'module' => 'citas'],
        'appointment_status' => ['label' => 'Estatus de cita cambiado', 'module' => 'citas'],
        'appointment_reschedule' => ['label' => 'Cita reprogramada', 'module' => 'citas'],
        'clinical_note_add' => ['label' => 'Nota de evolución registrada', 'module' => 'citas'],
        'appointment_block_create' => ['label' => 'Hora muerta / bloqueo marcado', 'module' => 'citas'],
        'appointment_block_release_slot' => ['label' => 'Tramo de hora muerta liberado', 'module' => 'citas'],
        'appointment_block_delete' => ['label' => 'Bloqueo de horario eliminado', 'module' => 'citas'],

        // Pagos y presupuestos
        'payment_create' => ['label' => 'Pago registrado', 'module' => 'pagos'],
        'payment_delete' => ['label' => 'Pago eliminado', 'module' => 'pagos'],
        'treatment_plan_create' => ['label' => 'Presupuesto creado', 'module' => 'pagos'],
        'treatment_plan_update' => ['label' => 'Presupuesto actualizado', 'module' => 'pagos'],
        'treatment_plan_status' => ['label' => 'Estatus de presupuesto cambiado', 'module' => 'pagos'],
        'treatment_plan_delete' => ['label' => 'Presupuesto eliminado', 'module' => 'pagos'],

        // Pacientes y expediente
        'patient_create' => ['label' => 'Paciente registrado', 'module' => 'pacientes'],
        'patient_update' => ['label' => 'Datos de paciente editados', 'module' => 'pacientes'],
        'patient_delete' => ['label' => 'Paciente eliminado (borrado lógico)', 'module' => 'pacientes'],
        'medical_history_update' => ['label' => 'Historia clínica actualizada', 'module' => 'pacientes'],
        'consent_stamp' => ['label' => 'Privacidad / consentimiento registrado', 'module' => 'pacientes'],
        'attachment_upload' => ['label' => 'Archivo adjunto subido', 'module' => 'pacientes'],
        'attachment_delete' => ['label' => 'Archivo adjunto eliminado', 'module' => 'pacientes'],

        // Administración y catálogo
        'settings_update' => ['label' => 'Configuración modificada', 'module' => 'administracion'],
        'user_create' => ['label' => 'Usuario creado', 'module' => 'administracion'],
        'user_update' => ['label' => 'Usuario editado', 'module' => 'administracion'],
        'user_toggle' => ['label' => 'Usuario activado / desactivado', 'module' => 'administracion'],
        'provider_create' => ['label' => 'Dentista registrado', 'module' => 'administracion'],
        'provider_update' => ['label' => 'Dentista editado', 'module' => 'administracion'],
        'provider_toggle' => ['label' => 'Dentista activado / desactivado', 'module' => 'administracion'],
        'chair_create' => ['label' => 'Sillón registrado', 'module' => 'administracion'],
        'chair_update' => ['label' => 'Sillón editado', 'module' => 'administracion'],
        'chair_delete' => ['label' => 'Sillón eliminado', 'module' => 'administracion'],
    ];

    /** @var array<string, string> */
    private const ENTITY_LABELS = [
        'appointment' => 'Cita',
        'patient' => 'Paciente',
        'payment' => 'Pago',
        'treatment_plan' => 'Presupuesto',
        'user' => 'Usuario',
        'settings' => 'Configuración',
        'provider_blocks' => 'Bloqueo de horario',
        'provider' => 'Dentista',
        'chair' => 'Sillón',
    ];

    /** @var array<string, string> */
    private const STATUS_LABELS = [
        'scheduled' => 'Programada',
        'confirmed' => 'Confirmada',
        'in_attention' => 'En atención',
        'completed' => 'Completada',
        'cancelled' => 'Cancelada',
        'no_show' => 'No asistió',
        'rescheduled' => 'Reprogramada',
        'draft' => 'Borrador',
        'accepted' => 'Aceptado',
        'rejected' => 'Rechazado',
    ];

    /** @var array<string, string> */
    private const PAYMENT_METHODS = [
        'cash' => 'Efectivo',
        'transfer' => 'Transferencia',
        'card' => 'Tarjeta',
        'none' => 'Sin cobro',
    ];

    /** @var array<string, string> */
    private const SETTING_KEYS = [
        'appointment_policy' => 'Reglamento de citas',
        'privacy_notice' => 'Aviso de privacidad',
        'deposit_policy' => 'Políticas de anticipo',
        'whatsapp_template' => 'Plantilla de WhatsApp',
        'reminder_rule' => 'Reglas de recordatorio',
        'business_hours' => 'Horario de atención',
        'provider_block' => 'Bloqueo de dentista',
        'provider_block_update' => 'Modificación de bloqueo / vacaciones',
        'provider_block_delete' => 'Eliminación de bloqueo',
        'procedure_category_create' => 'Alta de categoría de procedimiento',
        'procedure_category_rename' => 'Renombrado de categoría de procedimiento',
        'procedure_category_delete' => 'Eliminación de categoría de procedimiento',
        'db_storage_limit_mb' => 'Límite de memoria de base de datos',
    ];

    /** @return list<string> acciones que pertenecen a un módulo dado */
    public static function actionsForModule(string $module): array
    {
        $out = [];
        foreach (self::ACTIONS as $action => $meta) {
            if ($meta['module'] === $module) {
                $out[] = $action;
            }
        }

        return $out;
    }

    public static function actionLabel(string $action): string
    {
        return self::ACTIONS[$action]['label'] ?? ucfirst(str_replace('_', ' ', $action));
    }

    public static function moduleKeyFor(string $action): string
    {
        return self::ACTIONS[$action]['module'] ?? 'administracion';
    }

    /**
     * Enriquece una lista de filas crudas de `audit_logs` con nombres resueltos,
     * módulo, resumen narrativo y desglose completo campo por campo.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function enrich(PDO $pdo, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $decodedList = [];
        $patientIds = [];
        $appointmentIds = [];
        $providerIds = [];
        $chairIds = [];
        $userIds = [];

        foreach ($rows as $i => $row) {
            $details = self::decodeDetails($row['details'] ?? null);
            $decodedList[$i] = $details;

            if (! empty($row['user_id'])) {
                $userIds[(int) $row['user_id']] = true;
            }

            $eType = (string) ($row['entity_type'] ?? '');
            $eId = isset($row['entity_id']) ? (int) $row['entity_id'] : 0;

            if ($eId > 0) {
                if ($eType === 'patient') {
                    $patientIds[$eId] = true;
                } elseif ($eType === 'appointment') {
                    $appointmentIds[$eId] = true;
                } elseif ($eType === 'provider') {
                    $providerIds[$eId] = true;
                } elseif ($eType === 'chair') {
                    $chairIds[$eId] = true;
                } elseif ($eType === 'user') {
                    $userIds[$eId] = true;
                }
            }

            if (! empty($details['patient_id'])) {
                $patientIds[(int) $details['patient_id']] = true;
            }
            if (! empty($details['appointment_id'])) {
                $appointmentIds[(int) $details['appointment_id']] = true;
            }
            if (! empty($details['provider_id'])) {
                $providerIds[(int) $details['provider_id']] = true;
            }
            if (! empty($details['chair_id'])) {
                $chairIds[(int) $details['chair_id']] = true;
            }
        }

        $patients = self::fetchPatients($pdo, array_keys($patientIds));
        $appointments = self::fetchAppointments($pdo, array_keys($appointmentIds));
        $providers = self::fetchSimpleNames($pdo, 'providers', array_keys($providerIds));
        $chairs = self::fetchSimpleNames($pdo, 'chairs', array_keys($chairIds));
        $users = self::fetchUsers($pdo, array_keys($userIds));

        $enriched = [];

        foreach ($rows as $i => $row) {
            $action = (string) ($row['action'] ?? '');
            $moduleKey = self::moduleKeyFor($action);
            $module = self::MODULES[$moduleKey] ?? self::MODULES['administracion'];
            $actionLabel = self::actionLabel($action);
            $details = $decodedList[$i];

            $ts = strtotime((string) ($row['created_at'] ?? '')) ?: time();
            $uid = isset($row['user_id']) ? (int) $row['user_id'] : 0;
            $uInfo = $uid > 0 ? ($users[$uid] ?? null) : null;
            $userName = trim((string) ($row['user_name'] ?? ''));
            if ($userName === '' && $uInfo !== null) {
                $userName = (string) $uInfo['name'];
            }
            if ($userName === '') {
                $userName = 'Sistema / Sin sesión';
            }
            $userRoleLabel = $uInfo !== null ? Role::label((string) $uInfo['role']) : '';

            $eType = (string) ($row['entity_type'] ?? '');
            $eId = isset($row['entity_id']) && $row['entity_id'] !== null ? (int) $row['entity_id'] : null;
            $entityTypeLabel = $eType !== '' ? (self::ENTITY_LABELS[$eType] ?? ucfirst($eType)) : 'Sistema';
            $entityLabel = $eId !== null ? ($entityTypeLabel . ' #' . $eId) : $entityTypeLabel;

            $entityRef = '';
            $entityUrl = null;

            if ($eType === 'patient' && $eId !== null) {
                $entityRef = $patients[$eId] ?? (string) ($details['name'] ?? '');
                $entityUrl = '/pacientes/' . $eId;
            } elseif ($eType === 'appointment' && $eId !== null) {
                $entityUrl = '/dashboard/agenda/citas/' . $eId;
                if (isset($appointments[$eId])) {
                    $ap = $appointments[$eId];
                    $entityRef = $ap['patient_name']
                        . ' · ' . date('d/m/Y H:i', strtotime((string) $ap['starts_at']))
                        . ($ap['provider_name'] !== '' ? ' con ' . $ap['provider_name'] : '');
                } elseif (! empty($details['patient_id']) && isset($patients[(int) $details['patient_id']])) {
                    $entityRef = $patients[(int) $details['patient_id']];
                }
            } elseif ($eType === 'payment' && ! empty($details['patient_id'])) {
                $pid = (int) $details['patient_id'];
                $entityRef = $patients[$pid] ?? ('Paciente #' . $pid);
                $entityUrl = '/pacientes/' . $pid;
            } elseif ($eType === 'treatment_plan' && ! empty($details['patient_id'])) {
                $pid = (int) $details['patient_id'];
                $entityRef = $patients[$pid] ?? ('Paciente #' . $pid);
                $entityUrl = '/pacientes/' . $pid . '/presupuestos';
            } elseif ($eType === 'provider' && $eId !== null) {
                $entityRef = $providers[$eId] ?? (string) ($details['name'] ?? '');
                $entityUrl = '/dentistas';
            } elseif ($eType === 'chair' && $eId !== null) {
                $entityRef = $chairs[$eId] ?? (string) ($details['name'] ?? '');
                $entityUrl = '/sillones';
            } elseif ($eType === 'user') {
                if ($eId !== null && isset($users[$eId])) {
                    $entityRef = $users[$eId]['name'] . ' (' . $users[$eId]['email'] . ')';
                } elseif (! empty($details['email'])) {
                    $entityRef = (string) $details['email'];
                }
            } elseif ($eType === 'provider_blocks') {
                $pvId = (int) ($details['provider_id'] ?? 0);
                $entityRef = $pvId > 0 ? ($providers[$pvId] ?? ('Dentista #' . $pvId)) : 'Todos los dentistas';
            } elseif ($eType === 'settings' && ! empty($details['key'])) {
                $entityRef = self::SETTING_KEYS[(string) $details['key']] ?? (string) $details['key'];
            }

            $fields = self::buildFields($action, $details, $eType, $eId, $patients, $appointments, $providers, $chairs);
            $summary = self::buildSummary($action, $actionLabel, $entityLabel, $entityRef, $details, $patients, $providers, $chairs);

            $enriched[] = [
                'id' => (int) ($row['id'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'date_formatted' => date('d/m/Y', $ts),
                'time_formatted' => date('H:i:s', $ts),
                'datetime_formatted' => date('d/m/Y H:i:s', $ts),
                'user_id' => $uid > 0 ? $uid : null,
                'user_name' => $userName,
                'user_role' => $userRoleLabel,
                'action' => $action,
                'action_label' => $actionLabel,
                'module_key' => $moduleKey,
                'module_label' => $module['label'],
                'module_badge' => $module['badge'],
                'module_print_bg' => $module['printBg'],
                'module_print_text' => $module['printText'],
                'entity_type' => $eType,
                'entity_id' => $eId,
                'entity_label' => $entityLabel,
                'entity_reference' => $entityRef,
                'entity_url' => $entityUrl,
                'summary' => $summary,
                'fields' => $fields,
                'ip_address' => (string) ($row['ip_address'] ?? '—'),
                'raw_json' => $details !== []
                    ? (string) json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                    : '',
            ];
        }

        return $enriched;
    }

    /**
     * Resumen agregado por módulo para tarjetas KPI y portada del documento.
     *
     * @param list<array<string, mixed>> $enriched
     * @return array<string, array{key: string, label: string, count: int, badge: string}>
     */
    public static function summarizeByModule(array $enriched): array
    {
        $counts = [];
        foreach (self::MODULES as $key => $meta) {
            $counts[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'count' => 0,
                'badge' => $meta['badge'],
            ];
        }

        foreach ($enriched as $item) {
            $k = (string) ($item['module_key'] ?? 'administracion');
            if (! isset($counts[$k])) {
                $k = 'administracion';
            }
            $counts[$k]['count']++;
        }

        return $counts;
    }

    /**
     * Resumen agregado por usuario para el documento descargable.
     *
     * @param list<array<string, mixed>> $enriched
     * @return list<array{name: string, role: string, count: int}>
     */
    public static function summarizeByUser(array $enriched): array
    {
        $map = [];
        foreach ($enriched as $item) {
            $name = (string) ($item['user_name'] ?? 'Sistema');
            if (! isset($map[$name])) {
                $map[$name] = [
                    'name' => $name,
                    'role' => (string) ($item['user_role'] ?? ''),
                    'count' => 0,
                ];
            }
            $map[$name]['count']++;
        }

        uasort($map, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_values($map);
    }

    /** @return array<string, mixed> */
    private static function decodeDetails(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : ['detalle' => $raw];
    }

    /**
     * @param array<string, mixed> $details
     * @param array<int, string> $patients
     * @param array<int, array<string, mixed>> $appointments
     * @param array<int, string> $providers
     * @param array<int, string> $chairs
     * @return list<array{label: string, value: string}>
     */
    private static function buildFields(
        string $action,
        array $details,
        string $entityType,
        ?int $entityId,
        array $patients,
        array $appointments,
        array $providers,
        array $chairs,
    ): array {
        $fields = [];

        // Si es una cita, añadir contexto resuelto desde la BD.
        if ($entityType === 'appointment' && $entityId !== null && isset($appointments[$entityId])) {
            $ap = $appointments[$entityId];
            $fields[] = ['label' => 'Paciente', 'value' => (string) $ap['patient_name']];
            if (! empty($ap['provider_name'])) {
                $fields[] = ['label' => 'Dentista', 'value' => (string) $ap['provider_name']];
            }
            if (! empty($ap['chair_name'])) {
                $fields[] = ['label' => 'Sillón', 'value' => (string) $ap['chair_name']];
            }
            if (! empty($ap['starts_at'])) {
                $fields[] = ['label' => 'Fecha de cita', 'value' => self::formatDateTime((string) $ap['starts_at'])];
            }
        }

        $handled = [];

        if (isset($details['from'], $details['to'])) {
            $handled['from'] = true;
            $handled['to'] = true;
            if ($action === 'appointment_status' || $action === 'treatment_plan_status') {
                $fields[] = ['label' => 'Estado anterior', 'value' => self::statusLabel((string) $details['from'])];
                $fields[] = ['label' => 'Nuevo estado', 'value' => self::statusLabel((string) $details['to'])];
            } elseif ($action === 'appointment_reschedule') {
                $fields[] = ['label' => 'Horario anterior', 'value' => self::formatDateTime((string) $details['from'])];
                $fields[] = ['label' => 'Nuevo horario', 'value' => self::formatDateTime((string) $details['to'])];
            } else {
                $fields[] = ['label' => 'Valor anterior', 'value' => (string) $details['from']];
                $fields[] = ['label' => 'Valor nuevo', 'value' => (string) $details['to']];
            }
        }

        if (isset($details['amount'])) {
            $handled['amount'] = true;
            $fields[] = ['label' => 'Importe', 'value' => '$' . number_format((float) $details['amount'], 2) . ' MXN'];
        }
        if (isset($details['payment_amount']) && (float) $details['payment_amount'] > 0) {
            $handled['payment_amount'] = true;
            $fields[] = ['label' => 'Importe cobrado', 'value' => '$' . number_format((float) $details['payment_amount'], 2) . ' MXN'];
        }
        if (isset($details['method'])) {
            $handled['method'] = true;
            $fields[] = ['label' => 'Método de pago', 'value' => self::PAYMENT_METHODS[(string) $details['method']] ?? (string) $details['method']];
        }
        if (isset($details['payment_method'])) {
            $handled['payment_method'] = true;
            $fields[] = ['label' => 'Método de pago', 'value' => self::PAYMENT_METHODS[(string) $details['payment_method']] ?? (string) $details['payment_method']];
        }
        if (isset($details['total'])) {
            $handled['total'] = true;
            $fields[] = ['label' => 'Total presupuesto', 'value' => '$' . number_format((float) $details['total'], 2) . ' MXN'];
        }

        if (isset($details['patient_id']) && $entityType !== 'appointment') {
            $handled['patient_id'] = true;
            $pid = (int) $details['patient_id'];
            $fields[] = ['label' => 'Paciente', 'value' => isset($patients[$pid]) ? ($patients[$pid] . ' (#' . $pid . ')') : ('#' . $pid)];
        } else {
            $handled['patient_id'] = true;
        }

        if (isset($details['provider_id']) && $entityType !== 'appointment') {
            $handled['provider_id'] = true;
            $pvid = (int) $details['provider_id'];
            $fields[] = ['label' => 'Dentista', 'value' => $pvid > 0 ? ($providers[$pvid] ?? ('#' . $pvid)) : 'Todos'];
        } else {
            $handled['provider_id'] = true;
        }

        if (isset($details['chair_id']) && $entityType !== 'appointment') {
            $handled['chair_id'] = true;
            $cid = (int) $details['chair_id'];
            $fields[] = ['label' => 'Sillón', 'value' => $chairs[$cid] ?? ('#' . $cid)];
        } else {
            $handled['chair_id'] = true;
        }

        if (isset($details['appointment_id'])) {
            $handled['appointment_id'] = true;
            $fields[] = ['label' => 'Cita vinculada', 'value' => 'Cita #' . (int) $details['appointment_id']];
        }
        if (isset($details['payment_id'])) {
            $handled['payment_id'] = true;
            $fields[] = ['label' => 'Pago vinculado', 'value' => 'Pago #' . (int) $details['payment_id']];
        }
        if (isset($details['treatment_plan_id']) && $details['treatment_plan_id'] !== null) {
            $handled['treatment_plan_id'] = true;
            $fields[] = ['label' => 'Presupuesto', 'value' => 'Presupuesto #' . (int) $details['treatment_plan_id']];
        } else {
            $handled['treatment_plan_id'] = true;
        }

        if (isset($details['starts_at']) && $entityType !== 'appointment') {
            $handled['starts_at'] = true;
            $fields[] = ['label' => 'Inicio', 'value' => self::formatDateTime((string) $details['starts_at'])];
        } else {
            $handled['starts_at'] = true;
        }
        if (isset($details['ends_at'])) {
            $handled['ends_at'] = true;
            $fields[] = ['label' => 'Fin', 'value' => self::formatDateTime((string) $details['ends_at'])];
        }
        if (isset($details['duration_minutes'])) {
            $handled['duration_minutes'] = true;
            $fields[] = ['label' => 'Duración', 'value' => (int) $details['duration_minutes'] . ' min'];
        }

        if (isset($details['count'])) {
            $handled['count'] = true;
            $fields[] = ['label' => 'Cantidad de archivos', 'value' => (string) (int) $details['count']];
        }
        if (isset($details['files_count']) && (int) $details['files_count'] > 0) {
            $handled['files_count'] = true;
            $fields[] = ['label' => 'Archivos adjuntados', 'value' => (string) (int) $details['files_count']];
        } else {
            $handled['files_count'] = true;
        }
        if (isset($details['errors']) && (int) $details['errors'] > 0) {
            $handled['errors'] = true;
            $fields[] = ['label' => 'Archivos con error', 'value' => (string) (int) $details['errors']];
        } else {
            $handled['errors'] = true;
        }

        if (isset($details['key'])) {
            $handled['key'] = true;
            $k = (string) $details['key'];
            $fields[] = ['label' => 'Ajuste', 'value' => self::SETTING_KEYS[$k] ?? $k];
        }
        if (isset($details['limit_mb'])) {
            $handled['limit_mb'] = true;
            $fields[] = ['label' => 'Límite configurado', 'value' => (int) $details['limit_mb'] . ' MB'];
        }
        if (isset($details['email'])) {
            $handled['email'] = true;
            $fields[] = ['label' => 'Correo', 'value' => (string) $details['email']];
        }
        if (isset($details['role'])) {
            $handled['role'] = true;
            $fields[] = ['label' => 'Rol', 'value' => Role::label((string) $details['role'])];
        }
        if (isset($details['activated'])) {
            $handled['activated'] = true;
            $fields[] = ['label' => 'Nuevo estado', 'value' => $details['activated'] ? 'Activado' : 'Desactivado'];
        }
        if (isset($details['privacy']) || isset($details['consent'])) {
            $handled['privacy'] = true;
            $handled['consent'] = true;
            $accepted = [];
            if (! empty($details['privacy'])) {
                $accepted[] = 'Aviso de privacidad';
            }
            if (! empty($details['consent'])) {
                $accepted[] = 'Consentimiento clínico';
            }
            if ($accepted !== []) {
                $fields[] = ['label' => 'Aceptaciones', 'value' => implode(' + ', $accepted)];
            }
        }
        if (isset($details['name']) && trim((string) $details['name']) !== '') {
            $handled['name'] = true;
            $label = $action === 'attachment_delete' ? 'Archivo' : 'Nombre';
            $fields[] = ['label' => $label, 'value' => (string) $details['name']];
        }
        if (isset($details['reason']) && trim((string) $details['reason']) !== '') {
            $handled['reason'] = true;
            $fields[] = ['label' => 'Motivo', 'value' => (string) $details['reason']];
        }
        if (isset($details['notes']) && trim((string) $details['notes']) !== '') {
            $handled['notes'] = true;
            $fields[] = ['label' => 'Nota / Observación', 'value' => (string) $details['notes']];
        }

        // Resto de campos personalizados si existen.
        foreach ($details as $k => $v) {
            if (isset($handled[$k]) || $k === 'ip' || $v === null || $v === '') {
                continue;
            }
            $val = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
            $fields[] = [
                'label' => ucfirst(str_replace('_', ' ', (string) $k)),
                'value' => $val,
            ];
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $details
     * @param array<int, string> $patients
     * @param array<int, string> $providers
     * @param array<int, string> $chairs
     */
    private static function buildSummary(
        string $action,
        string $actionLabel,
        string $entityLabel,
        string $entityRef,
        array $details,
        array $patients,
        array $providers,
        array $chairs,
    ): string {
        $refText = $entityRef !== '' ? ' (' . $entityRef . ')' : '';

        return match ($action) {
            'appointment_status' => sprintf(
                'Cambió %s%s de %s a %s%s.',
                $entityLabel,
                $refText,
                self::statusLabel((string) ($details['from'] ?? '')),
                self::statusLabel((string) ($details['to'] ?? '')),
                ! empty($details['notes']) ? ' · ' . (string) $details['notes'] : '',
            ),
            'appointment_reschedule' => sprintf(
                'Reprogramó %s%s de %s a %s.',
                $entityLabel,
                $refText,
                self::formatDateTime((string) ($details['from'] ?? '')),
                self::formatDateTime((string) ($details['to'] ?? '')),
            ),
            'appointment_create' => sprintf(
                'Agendó %s%s%s.',
                $entityLabel,
                $refText,
                ! empty($details['starts_at']) ? ' para el ' . self::formatDateTime((string) $details['starts_at']) : '',
            ),
            'clinical_note_add' => sprintf('Agregó nota de evolución clínica en %s%s.', $entityLabel, $refText),
            'payment_create' => sprintf(
                'Registró %s por $%s MXN (%s)%s.',
                $entityLabel,
                number_format((float) ($details['amount'] ?? 0), 2),
                self::PAYMENT_METHODS[(string) ($details['method'] ?? '')] ?? (string) ($details['method'] ?? '—'),
                $refText !== '' ? ' para ' . $entityRef : '',
            ),
            'payment_delete' => sprintf(
                'Eliminó %s por $%s MXN%s.',
                $entityLabel,
                number_format((float) ($details['amount'] ?? 0), 2),
                $refText !== '' ? ' de ' . $entityRef : '',
            ),
            'treatment_plan_create' => sprintf(
                'Creó %s por $%s MXN%s.',
                $entityLabel,
                number_format((float) ($details['total'] ?? 0), 2),
                $refText !== '' ? ' para ' . $entityRef : '',
            ),
            'treatment_plan_update' => sprintf(
                'Actualizó %s (nuevo total: $%s MXN)%s.',
                $entityLabel,
                number_format((float) ($details['total'] ?? 0), 2),
                $refText,
            ),
            'treatment_plan_status' => sprintf(
                'Cambió %s de %s a %s.',
                $entityLabel,
                self::statusLabel((string) ($details['from'] ?? '')),
                self::statusLabel((string) ($details['to'] ?? '')),
            ),
            'attachment_upload' => sprintf(
                'Subió %d archivo(s) adjunto(s) en %s%s.',
                (int) ($details['count'] ?? 1),
                $entityLabel,
                $refText,
            ),
            'attachment_delete' => sprintf(
                'Eliminó el archivo "%s" de %s%s.',
                (string) ($details['name'] ?? 'adjunto'),
                $entityLabel,
                $refText,
            ),
            'appointment_block_create' => sprintf(
                'Bloqueó horario (%s → %s) para %s%s.',
                self::formatDateTime((string) ($details['starts_at'] ?? '')),
                self::formatDateTime((string) ($details['ends_at'] ?? '')),
                $entityRef !== '' ? $entityRef : 'consultorio',
                ! empty($details['reason']) ? ' · Motivo: ' . (string) $details['reason'] : '',
            ),
            'appointment_block_release_slot' => sprintf(
                'Liberó tramo de hora muerta (%s → %s) de %s.',
                self::formatDateTime((string) ($details['starts_at'] ?? '')),
                self::formatDateTime((string) ($details['ends_at'] ?? '')),
                $entityRef !== '' ? $entityRef : 'dentista',
            ),
            'login' => 'Inició sesión correctamente' . (! empty($details['email']) ? ' (' . (string) $details['email'] . ')' : '') . '.',
            'logout' => 'Cerró su sesión en el sistema.',
            'login_failed' => 'Intento fallido de inicio de sesión' . (! empty($details['email']) ? ' con ' . (string) $details['email'] : '') . '.',
            'login_blocked' => 'Bloqueo automático por demasiados intentos fallidos' . (! empty($details['email']) ? ' (' . (string) $details['email'] . ')' : '') . '.',
            'settings_update' => 'Actualizó la configuración: ' . ($entityRef !== '' ? $entityRef : 'ajustes generales') . '.',
            'user_toggle' => sprintf(
                '%s el acceso de %s%s.',
                ! empty($details['activated']) ? 'Activó' : 'Desactivó',
                $entityLabel,
                $refText,
            ),
            default => $actionLabel . ($entityLabel !== 'Sistema' ? ' — ' . $entityLabel . $refText : '') . '.',
        };
    }

    private static function statusLabel(string $code): string
    {
        return self::STATUS_LABELS[$code] ?? ($code !== '' ? $code : '—');
    }

    private static function formatDateTime(string $raw): string
    {
        if ($raw === '') {
            return '—';
        }
        $ts = strtotime($raw);

        return $ts !== false ? date('d/m/Y H:i', $ts) : $raw;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private static function fetchPatients(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_filter(array_unique($ids), static fn (int $v): bool => $v > 0));
        if ($ids === []) {
            return [];
        }

        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT id, first_name, last_name FROM patients WHERE id IN ($ph)");
            $stmt->execute($ids);
            $out = [];
            foreach ($stmt->fetchAll() as $r) {
                $out[(int) $r['id']] = trim(((string) ($r['first_name'] ?? '')) . ' ' . ((string) ($r['last_name'] ?? '')));
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{patient_name: string, provider_name: string, chair_name: string, starts_at: string}>
     */
    private static function fetchAppointments(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_filter(array_unique($ids), static fn (int $v): bool => $v > 0));
        if ($ids === []) {
            return [];
        }

        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare(
                "SELECT a.id, a.starts_at,
                        p.first_name, p.last_name,
                        pv.name AS provider_name,
                        ch.name AS chair_name
                 FROM appointments a
                 LEFT JOIN patients p ON p.id = a.patient_id
                 LEFT JOIN providers pv ON pv.id = a.provider_id
                 LEFT JOIN chairs ch ON ch.id = a.chair_id
                 WHERE a.id IN ($ph)"
            );
            $stmt->execute($ids);
            $out = [];
            foreach ($stmt->fetchAll() as $r) {
                $out[(int) $r['id']] = [
                    'patient_name' => trim(((string) ($r['first_name'] ?? '')) . ' ' . ((string) ($r['last_name'] ?? ''))),
                    'provider_name' => (string) ($r['provider_name'] ?? ''),
                    'chair_name' => (string) ($r['chair_name'] ?? ''),
                    'starts_at' => (string) ($r['starts_at'] ?? ''),
                ];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private static function fetchSimpleNames(PDO $pdo, string $table, array $ids): array
    {
        if (! in_array($table, ['providers', 'chairs'], true)) {
            return [];
        }
        $ids = array_values(array_filter(array_unique($ids), static fn (int $v): bool => $v > 0));
        if ($ids === []) {
            return [];
        }

        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT id, name FROM {$table} WHERE id IN ($ph)");
            $stmt->execute($ids);
            $out = [];
            foreach ($stmt->fetchAll() as $r) {
                $out[(int) $r['id']] = (string) ($r['name'] ?? '');
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{name: string, email: string, role: string}>
     */
    private static function fetchUsers(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_filter(array_unique($ids), static fn (int $v): bool => $v > 0));
        if ($ids === []) {
            return [];
        }

        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE id IN ($ph)");
            $stmt->execute($ids);
            $out = [];
            foreach ($stmt->fetchAll() as $r) {
                $out[(int) $r['id']] = [
                    'name' => (string) ($r['name'] ?? ''),
                    'email' => (string) ($r['email'] ?? ''),
                    'role' => (string) ($r['role'] ?? ''),
                ];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }
}
