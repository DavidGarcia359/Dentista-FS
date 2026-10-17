<?php

/*
|--------------------------------------------------------------------------
| Matriz de roles y permisos (único lugar de configuración)
|--------------------------------------------------------------------------
|
| Cada habilidad se verifica SIEMPRE en el backend (Gate).
| El rol 'admin' no necesita estar listado: tiene acceso a todo.
|
*/

return [
    'abilities' => [
        'view.dashboard',
        'view.appointments',
        'manage.appointments',
        'view.reminders',
        'manage.reminders',
        'view.patients',
        'view.patients.contact',
        'manage.patients',
        'view.medical_history',
        'manage.medical_history',
        'view.presupuestos',
        'manage.presupuestos',
        'view.payments',
        'manage.payments',
        'view.reports',
        'manage.users',
        'manage.settings',
        'manage.providers',
        'manage.chairs',
        'manage.procedures',
        'view.audit_log',
    ],

    'roles' => [
        // Dentista: su agenda, la agenda general, expedientes completos y presupuestos.
        'dentist' => [
            'view.dashboard',
            'view.appointments',
            'manage.appointments',
            'view.reminders',
            'manage.reminders',
            'view.patients',
            'manage.patients',
            'view.medical_history',
            'manage.medical_history',
            'view.presupuestos',
            'manage.presupuestos',
            'view.payments',
            'manage.payments',
        ],

        // Asistente: agenda completa, recordatorios y datos de contacto.
        // Sin historia clínica, pagos ni reportes financieros.
        'assistant' => [
            'view.dashboard',
            'view.appointments',
            'manage.appointments',
            'view.reminders',
            'manage.reminders',
            'view.patients.contact',
            'manage.patients',
        ],
    ],
];
