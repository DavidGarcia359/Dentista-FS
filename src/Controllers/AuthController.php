<?php

declare(strict_types=1);

namespace Dental\Controllers;

use Dental\Core\Audit;
use Dental\Core\Auth;
use Dental\Core\Csrf;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\Session;
use Dental\Core\View;
use Dental\Repositories\LoginAttemptRepository;

final class AuthController
{
    public function __construct(
        private Auth $auth,
        private ?LoginAttemptRepository $loginAttempts = null,
    ) {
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
        $ip = $this->ip($request);

        // Rate limiting: demasiados fallos recientes para este email+IP.
        if ($this->loginAttempts !== null && $this->loginAttempts->isBlocked($email, $ip)) {
            Audit::log('login_blocked', 'user', null, ['email' => $email, 'ip' => $ip]);
            Session::flash(
                'error',
                'Demasiados intentos fallidos. Espera unos minutos antes de volver a intentar.'
            );

            return Response::redirect('/login');
        }

        if ($this->auth->attempt($email, $password)) {
            $this->loginAttempts?->clear($email, $ip);
            Audit::log('login', 'user', $this->auth->id(), ['email' => $email]);

            return Response::redirect('/dashboard');
        }

        $this->loginAttempts?->recordFailure($email, $ip);
        Audit::log('login_failed', 'user', null, ['email' => $email, 'ip' => $ip]);
        Session::flash('error', 'Credenciales incorrectas o usuario desactivado.');

        return Response::redirect('/login');
    }

    public function logout(Request $request): Response
    {
        if (!Csrf::verify($request->input('_token'))) {
            return Response::text('Token CSRF inválido o caducado.', 419);
        }

        Audit::log('logout', 'user', $this->auth->id());
        $this->auth->logout();

        return Response::redirect('/login');
    }

    private function ip(Request $request): string
    {
        // En local/dev el cliente puede ser 127.0.0.1 o ::1; se usa REMOTE_ADDR.
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}
