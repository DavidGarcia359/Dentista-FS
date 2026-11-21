<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\SettingRepository;
use Dental\Support\ColorPalette;

final class DashboardController extends Controller
{
    public function __construct(
        Auth $auth,
        private AppointmentRepository $appointments,
        private ?SettingRepository $settings = null,
    ) {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.dashboard')) {
            return $deny;
        }

        $agendaDate = trim((string) $request->query('fecha', date('Y-m-d')));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $agendaDate) !== 1) {
            $agendaDate = date('Y-m-d');
        }

        $providerColors = $this->settings !== null
            ? ColorPalette::parseColorMap($this->settings->get('provider_colors'))
            : [];
        $chairColors = $this->settings !== null
            ? ColorPalette::parseColorMap($this->settings->get('chair_colors'))
            : [];

        return $this->render('dashboard', [
            'title' => 'Inicio',
            'can' => fn (string $ability): bool => $this->auth->can($ability),
            'agendaDate' => $agendaDate,
            'todayAppts' => $this->appointments->byDate(date('Y-m-d')),
            'providerColors' => $providerColors,
            'chairColors' => $chairColors,
            'canManageAppointments' => $this->auth->can('manage.appointments'),
            'canManagePayments' => $this->auth->can('manage.payments'),
            'canUploadFiles' => $this->auth->can('manage.patients') || $this->auth->can('manage.medical_history'),
            'canWriteNotes' => $this->auth->can('manage.medical_history'),
        ]);
    }
}
