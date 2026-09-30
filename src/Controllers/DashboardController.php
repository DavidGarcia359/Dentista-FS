<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\View;

final class DashboardController
{
    public function __construct(private Auth $auth)
    {
    }

    public function index(Request $request): Response
    {
        if (!$this->auth->check()) {
            return Response::redirect('/login');
        }

        if (!$this->auth->can('view.dashboard')) {
            return Response::html('403 — No tienes permiso para esta sección.', 403);
        }

        return Response::html(View::render('dashboard', [
            'title' => 'Dashboard',
            'user' => $this->auth->user(),
        ]));
    }
}
