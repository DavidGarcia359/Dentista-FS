<?php

declare(strict_types=1);

namespace Dental\Core;

use Dental\Core\Response;

/**
 * Controlador base: guard de sesión+permisos, CSRF, render con
 * usuario y navegación ya inyectados, y flashes de éxito/error.
 */
abstract class Controller
{
    public function __construct(protected Auth $auth)
    {
    }

    /** Requiere sesión y al menos una de las habilidades dadas. */
    protected function guard(string ...$abilities): ?Response
    {
        if (!$this->auth->check()) {
            return Response::redirect('/login');
        }

        foreach ($abilities as $ability) {
            if ($this->auth->can($ability)) {
                return null;
            }
        }

        return $this->forbidden();
    }

    protected function forbidden(): Response
    {
        return Response::html(View::render('errors/403', [
            'title' => 'Sin permiso',
            'user' => $this->auth->user(),
            'nav' => Nav::for($this->auth),
        ]), 403);
    }

    protected function verifyCsrf(Request $request): ?Response
    {
        return Csrf::verify($request->input('_token'))
            ? null
            : Response::text('Token CSRF inválido o caducado.', 419);
    }

    /** Render con usuario, navegación, estado de memoria de BD y mensaje flash (si lo hay). */
    protected function render(string $template, array $data = []): Response
    {
        $user = $this->auth->user();

        $data += [
            'user' => $user,
            'nav' => Nav::for($this->auth),
            'status' => Session::pull('status'),
            'dbStorage' => $user !== null ? \Dental\Services\DatabaseStorageService::current() : null,
        ];

        return Response::html(View::render($template, $data));
    }

    /** Render solo el partial (sin layout) para respuestas HTMX. */
    protected function renderFragment(string $template, array $data = []): Response
    {
        $data += [
            'user' => $this->auth->user(),
            'nav' => Nav::for($this->auth),
            'status' => Session::pull('status'),
        ];

        return Response::html(View::partial($template, $data));
    }

    /** Redirige conservando el mensaje flash para el siguiente request. */
    protected function flashTo(string $to, string $message, string $type = 'success'): Response
    {
        Session::flash('status', ['type' => $type, 'message' => $message]);

        return Response::redirect($to);
    }
}
