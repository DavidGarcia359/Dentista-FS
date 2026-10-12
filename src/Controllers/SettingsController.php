<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\ScheduleService;

/** Configuración del consultorio: horario de atención y bloqueos de agenda. */
final class SettingsController extends Controller
{
    private const DAYS = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
    private const TYPES = ['vacation' => 'Vacaciones', 'holiday' => 'Festivo', 'absence' => 'Ausencia'];

    public function __construct(
        Auth $auth,
        private SettingRepository $settings,
        private ProviderBlockRepository $blocks,
        private ProviderRepository $providers,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('manage.settings')) {
            return $deny;
        }

        $service = new ScheduleService($this->settings, $this->blocks);

        return $this->render('settings/index', [
            'title' => 'Configuración',
            'days' => self::DAYS,
            'hours' => $service->businessHours(),
            'blocks' => $this->blocks->all(),
            'providers' => $this->providers->all(),
            'types' => self::TYPES,
            'errors' => [],
        ]);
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
            $service = new ScheduleService($this->settings, $this->blocks);

            return $this->render('settings/index', [
                'title' => 'Configuración',
                'days' => self::DAYS,
                'hours' => $service->businessHours(),
                'blocks' => $this->blocks->all(),
                'providers' => $this->providers->all(),
                'types' => self::TYPES,
                'errors' => $errors,
                'old' => $hours,
            ]);
        }

        $this->settings->set('business_hours', json_encode($hours, JSON_UNESCAPED_UNICODE));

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
            $service = new ScheduleService($this->settings, $this->blocks);

            return $this->render('settings/index', [
                'title' => 'Configuración',
                'days' => self::DAYS,
                'hours' => $service->businessHours(),
                'blocks' => $this->blocks->all(),
                'providers' => $this->providers->all(),
                'types' => self::TYPES,
                'errors' => $errors,
                'old_block' => compact('providerId', 'type', 'reason', 'startDate', 'startTime', 'endDate', 'endTime'),
            ]);
        }

        $startsAt = $startDate . ' ' . $startTime . ':00';
        $endsAt = $endDate . ' ' . $endTime . ':00';

        $this->blocks->create($providerId, $startsAt, $endsAt, $reason, $type);

        $label = self::TYPES[$type];

        return $this->flashTo('/configuracion', "Bloqueo ($label) registrado.");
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

        return $this->flashTo('/configuracion', 'Bloqueo eliminado.');
    }

    private function validTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }
}
