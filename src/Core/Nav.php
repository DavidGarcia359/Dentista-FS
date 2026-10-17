<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Navegación del layout principal, filtrada por permisos.
 * Cada entrada se muestra SIEMPRE que el backend autorice la habilidad.
 */
final class Nav
{
    /** @return list<array{label: string, href: string}> */
    public static function for(Auth $auth): array
    {
        if ($auth->user() === null) {
            return [];
        }

        $items = [
            ['label' => 'Inicio', 'href' => '/dashboard'],
        ];

        if ($auth->can('view.appointments')) {
            $items[] = ['label' => 'Agenda', 'href' => '/agenda'];
            $items[] = ['label' => 'Buscador', 'href' => '/agenda/buscador'];
        }

        if ($auth->can('view.reminders')) {
            $items[] = ['label' => 'Recordatorios', 'href' => '/recordatorios'];
        }

        if ($auth->can('view.patients') || $auth->can('view.patients.contact')) {
            $items[] = ['label' => 'Pacientes', 'href' => '/pacientes'];
        }

        if ($auth->can('manage.providers')) {
            $items[] = ['label' => 'Dentistas', 'href' => '/dentistas'];
        }

        if ($auth->can('manage.chairs')) {
            $items[] = ['label' => 'Sillones', 'href' => '/sillones'];
        }

        if ($auth->can('manage.procedures')) {
            $items[] = ['label' => 'Procedimientos', 'href' => '/procedimientos'];
        }

        if ($auth->can('manage.users')) {
            $items[] = ['label' => 'Usuarios', 'href' => '/usuarios'];
        }

        if ($auth->can('manage.settings')) {
            $items[] = ['label' => 'Configuración', 'href' => '/configuracion'];
        }

        if ($auth->can('view.audit_log')) {
            $items[] = ['label' => 'Bitácora', 'href' => '/bitacora'];
        }

        if ($auth->can('view.reports')) {
            $items[] = ['label' => 'Reportes', 'href' => '/reportes'];
        }

        return $items;
    }
}
