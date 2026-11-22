<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProcedureCategoryRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\DatabaseStorageService;
use Dental\Services\MessageTemplate;
use Dental\Services\ReminderRules;
use Dental\Services\ScheduleService;

/** Configuración del consultorio: horario de atención y bloqueos de agenda. */
final class SettingsController extends Controller
{
    private const DAYS = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
    private const TYPES = ['vacation' => 'Vacaciones', 'holiday' => 'Festivo', 'absence' => 'Ausencia', 'dead_time' => 'Hora muerta'];
    public const DEFAULT_POLICY = 'Por favor, si no puede asistir avísenos con al menos 24 horas de anticipación para reprogramar. Las cancelaciones con menos de 24 horas pueden sujetarse a la política del consultorio. ¡Gracias por su comprensión!';
    public const DEFAULT_PRIVACY = 'Sus datos personales y clínicos se usan únicamente para su atención dental en este consultorio. No se comparten con terceros salvo obligación legal. Puede solicitar acceso o corrección de su expediente en cualquier momento.';
    public const DEFAULT_DEPOSIT_POLICY = 'El anticipo no es reembolsable y se descuenta del total del tratamiento. El saldo se cubre al finalizar el servicio. Los trabajos que requieren anticipo no se inician hasta cubrirlo.';
    private const POLICY_MAX = 2000;

    public function __construct(
        Auth $auth,
        private SettingRepository $settings,
        private ProviderBlockRepository $blocks,
        private ProviderRepository $providers,
        private ProcedureCategoryRepository $categories,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        return $this->renderIndex();
    }

    /** Pestaña de accesibilidad (tonos, fuente y zoom) disponible para cualquier usuario autenticado. */
    public function accessibility(Request $request): Response
    {
        if (!$this->auth->check()) {
            return Response::redirect('/login');
        }

        return $this->render('settings/accessibility', [
            'title' => 'Accesibilidad — Configuración',
            'canManageSettings' => $this->auth->can('manage.settings'),
        ]);
    }

    /** Reglamento/política de cancelación del consultorio (texto libre). */
    public function updateRules(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $text = trim((string) $request->input('appointment_policy', ''));

        if (mb_strlen($text) > self::POLICY_MAX) {
            return $this->renderIndex(
                ['policy' => 'El reglamento no puede exceder ' . self::POLICY_MAX . ' caracteres.'],
                ['policy' => $text],
            );
        }

        $this->settings->set('appointment_policy', $text);
        Audit::log('settings_update', 'settings', null, ['key' => 'appointment_policy']);

        return $this->flashTo('/configuracion', 'Reglamento actualizado.');
    }

    /** Aviso de privacidad (texto editable, como el reglamento). */
    public function updatePrivacy(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $text = trim((string) $request->input('privacy_notice', ''));

        if (mb_strlen($text) > self::POLICY_MAX) {
            return $this->renderIndex(
                ['privacy' => 'El aviso no puede exceder ' . self::POLICY_MAX . ' caracteres.'],
                ['privacy' => $text],
            );
        }

        $this->settings->set('privacy_notice', $text);
        Audit::log('settings_update', 'settings', null, ['key' => 'privacy_notice']);

        return $this->flashTo('/configuracion', 'Aviso de privacidad actualizado.');
    }

    /** Políticas de anticipo (texto editable que se muestra en presupuestos y recibos). */
    public function updateDepositPolicy(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $text = trim((string) $request->input('deposit_policy', ''));

        if (mb_strlen($text) > self::POLICY_MAX) {
            return $this->renderIndex(
                ['depositPolicy' => 'Las políticas de anticipo no pueden exceder ' . self::POLICY_MAX . ' caracteres.'],
                ['depositPolicy' => $text],
            );
        }

        $this->settings->set('deposit_policy', $text);
        Audit::log('settings_update', 'settings', null, ['key' => 'deposit_policy']);

        return $this->flashTo('/configuracion', 'Políticas de anticipo actualizadas.');
    }

    /** Plantilla del mensaje de WhatsApp (variables {paciente}, {fecha}…). */
    public function updateTemplate(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $text = trim((string) $request->input('whatsapp_template', ''));

        if ($error = MessageTemplate::validate($text)) {
            return $this->renderIndex(['waTemplate' => $error], ['waTemplate' => $text]);
        }

        $this->settings->set('whatsapp_template', $text);
        Audit::log('settings_update', 'settings', null, ['key' => 'whatsapp_template']);

        return $this->flashTo('/configuracion', 'Plantilla de mensaje actualizada.');
    }

    /** Reglas de recordatorio: corte y horas de envío (ver ReminderRules).
     *  Se guardan en la llave legada `reminder_rule` (JSON) que ya usaba
     *  el historial del proyecto. */
    public function updateReminder(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $posted = $this->postedTimes($request);
        $values = [];
        $error = null;

        foreach (['cutoff' => 'cutoff_time', 'before' => 'previous_day_send_at', 'after' => 'same_day_send_at'] as $field => $jsonKey) {
            $value = $posted[$field];

            if (! $this->validTime($value)) {
                $error = 'Las horas del recordatorio deben tener formato HH:MM (ej. 12:00).';
                break;
            }

            $values[$jsonKey] = $value;
        }

        if ($error === null) {
            if (! preg_match('/^\d{1,2}$/', $posted['confirm']) || (int) $posted['confirm'] < 1 || (int) $posted['confirm'] > 48) {
                $error = 'La anticipación para confirmar debe ser de 1 a 48 horas.';
            } else {
                $values['confirm_hours'] = (int) $posted['confirm'];
            }
        }

        if ($error !== null) {
            return $this->renderIndex(['reminder' => $error], ['reminder' => $posted]);
        }

        $this->settings->set('reminder_rule', json_encode($values, JSON_UNESCAPED_UNICODE));
        Audit::log('settings_update', 'settings', null, ['key' => 'reminder_rule']);

        return $this->flashTo('/configuracion', 'Reglas de recordatorio actualizadas.');
    }

    /** @return array{cutoff: string, before: string, after: string, confirm: string} horas del form */
    private function postedTimes(Request $request): array
    {
        return [
            'cutoff' => trim((string) $request->input('reminder_cutoff', '')),
            'before' => trim((string) $request->input('reminder_before', '')),
            'after' => trim((string) $request->input('reminder_after', '')),
            'confirm' => trim((string) $request->input('reminder_confirm_hours', '')),
        ];
    }

    /** @return array{cutoff: string, before: string, after: string, confirm: int} horas vigentes */
    private function reminderTimes(): array
    {
        return ReminderRules::fromSetting($this->settings->get('reminder_rule'));
    }

    /** Render común de la página de configuración. */
    private function renderIndex(array $errors = [], array $old = [], array $extra = []): Response
    {
        $service = new ScheduleService($this->settings, $this->blocks);

        $data = [
            'title' => 'Configuración',
            'days' => self::DAYS,
            'hours' => $service->businessHours(),
            'blocks' => $this->blocks->all(),
            'providers' => $this->providers->all(),
            'types' => self::TYPES,
            'errors' => $errors,
            'policy' => $old['policy'] ?? $this->settings->get('appointment_policy') ?? self::DEFAULT_POLICY,
            'privacy' => $old['privacy'] ?? $this->settings->get('privacy_notice') ?? self::DEFAULT_PRIVACY,
            'waTemplate' => $old['waTemplate'] ?? $this->settings->get('whatsapp_template') ?? MessageTemplate::DEFAULT,
            'templateVars' => MessageTemplate::VARIABLES,
            'reminder' => $old['reminder'] ?? $this->reminderTimes(),
            'categories' => $this->categories->all(),
            'depositPolicy' => $old['depositPolicy'] ?? $this->settings->get('deposit_policy') ?? self::DEFAULT_DEPOSIT_POLICY,
            'dbStorage' => DatabaseStorageService::current(true),
        ] + $extra;

        if ($old !== []) {
            $data['old'] = $old;
        }

        return $this->render('settings/index', $data);
    }

    public function updateHours(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $hours = [];
        $errors = [];

        foreach (self::DAYS as $day) {
            if ((string) $request->input('closed_' . $day, '') === '1') {
                $hours[$day] = null;
                continue;
            }

            $open = trim((string) $request->input('open_' . $day, '09:00'));
            $close = trim((string) $request->input('close_' . $day, '19:00'));

            if (! $this->validTime($open) || ! $this->validTime($close) || $open >= $close) {
                $errors[$day] = 'La apertura debe ser antes del cierre.';
                continue;
            }

            $hours[$day] = ['v' => $open, 'c' => $close];
        }

        if ($errors !== []) {
            return $this->renderIndex($errors, $hours);
        }

        $this->settings->set('business_hours', json_encode($hours, JSON_UNESCAPED_UNICODE));
        Audit::log('settings_update', 'settings', null, ['key' => 'business_hours']);

        return $this->flashTo('/configuracion', 'Horario de atención actualizado.');
    }

    public function storeBlock(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $providerId = (int) $request->input('provider_id', 0) ?: null;
        $type = (string) $request->input('type', 'absence');
        $reason = trim((string) $request->input('reason', '')) ?: null;
        $startDate = trim((string) $request->input('start_date', ''));
        $startTime = trim((string) $request->input('start_time', '09:00')) ?: '09:00';
        $endDate = trim((string) $request->input('end_date', ''));
        $endTime = trim((string) $request->input('end_time', '19:00')) ?: '19:00';

        $errors = [];

        if ($startDate === '' || $endDate === '') {
            $errors['fecha'] = 'Las fechas de inicio y fin son obligatorias.';
        } elseif ($startDate > $endDate) {
            $errors['fecha'] = 'La fecha fin debe ser igual o posterior a la fecha inicio.';
        } elseif ($startDate === $endDate && $startTime >= $endTime) {
            $errors['fecha'] = 'En el mismo día, la hora de fin debe ser posterior a la de inicio.';
        }

        if (! isset(self::TYPES[$type])) {
            $errors['type'] = 'Tipo de bloqueo no válido.';
        }

        if ($errors !== []) {
            return $this->renderIndex($errors, [], ['old_block' => compact('providerId', 'type', 'reason', 'startDate', 'startTime', 'endDate', 'endTime')]);
        }

        $startsAt = $startDate . ' ' . $startTime . ':00';
        $endsAt = $endDate . ' ' . $endTime . ':00';

        $this->blocks->create($providerId, $startsAt, $endsAt, $reason, $type);
        Audit::log('settings_update', 'settings', null, ['key' => 'provider_block', 'type' => $type]);

        $label = self::TYPES[$type];

        return $this->flashTo('/configuracion#bloqueos-registrados', "Bloqueo ($label) registrado.");
    }

    public function updateBlock(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) ($params['id'] ?? 0);
        $existing = $this->blocks->find($id);

        if ($existing === null) {
            return $this->flashTo('/configuracion#bloqueos-registrados', 'Bloqueo no encontrado.', 'error');
        }

        $providerId = (int) $request->input('provider_id', 0) ?: null;
        $type = (string) $request->input('type', (string) ($existing['type'] ?? 'absence'));
        $reason = trim((string) $request->input('reason', '')) ?: null;
        $startDate = trim((string) $request->input('start_date', ''));
        $startTime = trim((string) $request->input('start_time', '09:00')) ?: '09:00';
        $endDate = trim((string) $request->input('end_date', ''));
        $endTime = trim((string) $request->input('end_time', '19:00')) ?: '19:00';

        $allowedTypes = self::TYPES + ['dead_time' => 'Hora muerta'];

        if ($startDate === '' || $endDate === '') {
            return $this->flashTo('/configuracion#bloqueos-registrados', 'Las fechas de inicio y fin son obligatorias.', 'error');
        }
        if ($startDate > $endDate) {
            return $this->flashTo('/configuracion#bloqueos-registrados', 'La fecha fin debe ser igual o posterior a la fecha inicio.', 'error');
        }
        if ($startDate === $endDate && $startTime >= $endTime) {
            return $this->flashTo('/configuracion#bloqueos-registrados', 'En el mismo día, la hora de fin debe ser posterior a la de inicio.', 'error');
        }
        if (! isset($allowedTypes[$type])) {
            return $this->flashTo('/configuracion#bloqueos-registrados', 'Tipo de bloqueo no válido.', 'error');
        }

        $startsAt = $startDate . ' ' . $startTime . ':00';
        $endsAt = $endDate . ' ' . $endTime . ':00';

        $this->blocks->update($id, $providerId, $startsAt, $endsAt, $reason !== null ? mb_substr($reason, 0, 255) : null, $type);
        Audit::log('settings_update', 'settings', null, [
            'key' => 'provider_block_update',
            'block_id' => $id,
            'provider_id' => $providerId,
            'type' => $type,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        $label = $allowedTypes[$type];

        return $this->flashTo('/configuracion#bloqueos-registrados', "Bloqueo ($label) actualizado.");
    }

    public function destroyBlock(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $this->blocks->delete((int) $params['id']);
        Audit::log('settings_update', 'settings', null, ['key' => 'provider_block_delete', 'block_id' => (int) $params['id']]);

        return $this->flashTo('/configuracion#bloqueos-registrados', 'Bloqueo cancelado y eliminado.');
    }

    /** Alta de categoría de procedimientos (catálogo editable). */
    public function storeCategory(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $name = trim((string) $request->input('name', ''));

        if ($error = $this->validateCategoryName($name)) {
            return $this->flashTo('/configuracion', $error, 'error');
        }

        $this->categories->create($name);
        Audit::log('settings_update', 'settings', null, ['key' => 'procedure_category_create', 'name' => $name]);

        return $this->flashTo('/configuracion', "Categoría \"$name\" creada.");
    }

    /** Renombra una categoría. Los procedimientos que la usan se actualizan. */
    public function updateCategory(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $current = $this->categories->find($id);

        if ($current === null) {
            return $this->flashTo('/configuracion', 'Categoría no encontrada.', 'error');
        }

        $name = trim((string) $request->input('name', ''));

        if ($error = $this->validateCategoryName($name, $id)) {
            return $this->flashTo('/configuracion', $error, 'error');
        }

        if ($name !== (string) $current['name']) {
            $this->categories->rename($id, $name);
            Audit::log('settings_update', 'settings', null, [
                'key' => 'procedure_category_rename',
                'from' => (string) $current['name'],
                'to' => $name,
            ]);
        }

        return $this->flashTo('/configuracion', 'Categoría actualizada.');
    }

    /** Elimina una categoría sin procedimientos asignados. */
    public function destroyCategory(Request $request, array $params): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $id = (int) $params['id'];
        $category = $this->categories->find($id);

        if ($category === null) {
            return $this->flashTo('/configuracion', 'Categoría no encontrada.', 'error');
        }

        $usage = $this->categories->usage((string) $category['name']);

        if ($usage > 0) {
            return $this->flashTo(
                '/configuracion',
                "No se puede eliminar \"{$category['name']}\": la usan {$usage} procedimiento(s).",
                'error'
            );
        }

        $this->categories->delete($id);
        Audit::log('settings_update', 'settings', null, ['key' => 'procedure_category_delete', 'name' => (string) $category['name']]);

        return $this->flashTo('/configuracion', 'Categoría eliminada.');
    }

    /** Actualiza el límite de memoria (MB) de la base de datos o refresca la medición. */
    public function updateStorageLimit(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        if ($deny = $this->verifyCsrf($request)) {
            return $deny;
        }

        $action = trim((string) $request->input('action', 'save'));

        if ($action === 'refresh') {
            DatabaseStorageService::clearCache();

            return $this->flashTo('/configuracion#memoria-bd', 'Medición de memoria de la base de datos actualizada.');
        }

        $rawLimit = trim((string) $request->input('db_storage_limit_mb', ''));

        if (! preg_match('/^\d+$/', $rawLimit) || (int) $rawLimit < 10 || (int) $rawLimit > 1048576) {
            return $this->renderIndex(['storageLimit' => 'El límite de memoria debe ser un número entero entre 10 y 1,048,576 MB.']);
        }

        $limitMb = (int) $rawLimit;
        $this->settings->set(DatabaseStorageService::SETTING_KEY, (string) $limitMb);
        DatabaseStorageService::clearCache();
        Audit::log('settings_update', 'settings', null, ['key' => DatabaseStorageService::SETTING_KEY, 'limit_mb' => $limitMb]);

        return $this->flashTo('/configuracion#memoria-bd', "Límite de memoria de la base de datos actualizado a {$limitMb} MB.");
    }

    /** @return string|null mensaje de error o null si el nombre es válido */
    private function validateCategoryName(string $name, int $exceptId = 0): ?string
    {
        if ($name === '') {
            return 'El nombre de la categoría es obligatorio.';
        }

        if (mb_strlen($name) > 50) {
            return 'El nombre de la categoría no puede superar 50 caracteres.';
        }

        $existing = $this->categories->findByName($name);

        if ($existing !== null && (int) $existing['id'] !== $exceptId) {
            return "Ya existe una categoría llamada \"$name\".";
        }

        return null;
    }

    private function validTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }
}
