<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Navegación del layout principal, filtrada por permisos.
 * Se divide en items principales (inline) y secundarios (dropdown "Más")
 * para que la barra no se desborde en tablet/PC.
 */
final class Nav
{
    /**
     * @return array{primary: list<array{label: string, href: string}>, secondary: list<array{label: string, href: string}>}
     */
    public static function for(Auth $auth): array
    {
        if ($auth->user() === null) {
            return ['primary' => [], 'secondary' => []];
        }

        $primary = [
            ['label' => 'Inicio', 'href' => '/dashboard'],
        ];

        if ($auth->can('view.appointments')) {
            $primary[] = ['label' => 'Agenda', 'href' => '/agenda'];
        }

        if ($auth->can('view.reminders')) {
            $primary[] = ['label' => 'Recordatorios', 'href' => '/recordatorios'];
        }

        if ($auth->can('view.patients') || $auth->can('view.patients.contact')) {
            $primary[] = ['label' => 'Pacientes', 'href' => '/pacientes'];
        }

        if ($auth->can('view.reports')) {
            $primary[] = ['label' => 'Reportes', 'href' => '/reportes'];
        }

        $secondary = [];

        if ($auth->can('manage.providers')) {
            $secondary[] = ['label' => 'Dentistas', 'href' => '/dentistas'];
        }

        if ($auth->can('manage.chairs')) {
            $secondary[] = ['label' => 'Sillones', 'href' => '/sillones'];
        }

        if ($auth->can('manage.procedures')) {
            $secondary[] = ['label' => 'Procedimientos', 'href' => '/procedimientos'];
        }

        if ($auth->can('manage.users')) {
            $secondary[] = ['label' => 'Usuarios', 'href' => '/usuarios'];
        }

        if ($auth->can('manage.settings')) {
            $secondary[] = ['label' => 'Configuración', 'href' => '/configuracion'];
        }

        if ($auth->check()) {
            $secondary[] = ['label' => 'Accesibilidad', 'href' => '/configuracion/accesibilidad'];
        }

        if ($auth->can('view.audit_log')) {
            $secondary[] = ['label' => 'Bitácora', 'href' => '/bitacora'];
        }

        return ['primary' => $primary, 'secondary' => $secondary];
    }
}
