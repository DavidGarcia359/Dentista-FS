<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$canFn = $can ?? static fn (string $ability): bool => false;
?>
<h1 class="section-title mb-4">Dashboard</h1>

<p class="text-gray-600 dark:text-night-muted">
    Hola <strong class="text-navy dark:text-white"><?= $e($user['name'] ?? '') ?></strong>,
    has iniciado sesión con el rol <strong class="text-navy dark:text-white"><?= $e($user['role'] ?? '') ?></strong>.
</p>

<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?php if ($canFn('view.appointments')): ?>
        <a href="/agenda" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Citas</p>
            <p class="font-semibold text-navy dark:text-white">Agenda del día</p>
        </a>
        <a href="/agenda/semana" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Planeación</p>
            <p class="font-semibold text-navy dark:text-white">Vista semanal</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.patients') || $canFn('view.patients.contact')): ?>
        <a href="/pacientes" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Expediente</p>
            <p class="font-semibold text-navy dark:text-white">Pacientes</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.reminders')): ?>
        <a href="/recordatorios" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Seguimiento</p>
            <p class="font-semibold text-navy dark:text-white">Recordatorios</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.presupuestos') || $canFn('manage.presupuestos')): ?>
        <a href="/pacientes" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Finanzas</p>
            <p class="font-semibold text-navy dark:text-white">Presupuestos y pagos</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.reports')): ?>
        <a href="/reportes" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Análisis</p>
            <p class="font-semibold text-navy dark:text-white">Reportes</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.providers')): ?>
        <a href="/dentistas" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Equipo</p>
            <p class="font-semibold text-navy dark:text-white">Dentistas</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.chairs')): ?>
        <a href="/sillones" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Consultorio</p>
            <p class="font-semibold text-navy dark:text-white">Sillones</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.procedures')): ?>
        <a href="/procedimientos" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Catálogo</p>
            <p class="font-semibold text-navy dark:text-white">Procedimientos</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.users')): ?>
        <a href="/usuarios" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Administración</p>
            <p class="font-semibold text-navy dark:text-white">Usuarios</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.settings')): ?>
        <a href="/configuracion" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Ajustes</p>
            <p class="font-semibold text-navy dark:text-white">Configuración</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.audit_log')): ?>
        <a href="/bitacora" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Seguridad</p>
            <p class="font-semibold text-navy dark:text-white">Bitácora</p>
        </a>
    <?php endif; ?>
</div>
