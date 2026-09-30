<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Auth;
use Dental\Core\Csrf;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\Session;
use Dental\Core\View;

final class AuthController
{
    public function __construct(private Auth $auth)
    {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
            return Response::redirect('/dashboard');
        }

        return Response::html(View::render('auth/login', [
            'title' => 'Iniciar sesión',
            'error' => Session::pull('error'),
        ], 'layouts/guest'));
    }

    public function login(Request $request): Response
    {
        if (!Csrf::verify($request->input('_token'))) {
            return Response::text('Token CSRF inválido o caducado.', 419);
        }

        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        if ($this->auth->attempt($email, $password)) {
            return Response::redirect('/dashboard');
        }

        Session::flash('error', 'Credenciales incorrectas o usuario desactivado.');

        return Response::redirect('/login');
    }

    public function logout(Request $request): Response
    {
        if (!Csrf::verify($request->input('_token'))) {
            return Response::text('Token CSRF inválido o caducado.', 419);
        }

        $this->auth->logout();

        return Response::redirect('/login');
    }
}
