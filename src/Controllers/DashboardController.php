<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Controller;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;

final class DashboardController extends Controller
{
    public function __construct(Auth $auth, private AppointmentRepository $appointments)
    {
        parent::__construct($auth);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->guard('view.dashboard')) {
            return $deny;
        }

        return $this->render('dashboard', [
            'title' => 'Dashboard',
            'can' => fn (string $ability): bool => $this->auth->can($ability),
            'todayAppts' => $this->appointments->byDate(date('Y-m-d')),
        ]);
    }
}
