<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$canFn = $can ?? static fn (string $ability): bool => false;
$statusLabels = \Dental\Controllers\AppointmentController::STATUS_LABELS;
?>
<h1 class="section-title mb-4">Inicio</h1>

<p class="text-gray-600 dark:text-night-muted">
    Hola <strong class="text-navy dark:text-white"><?= $e($user['name'] ?? '') ?></strong>,
    has iniciado sesión con el rol <strong class="text-navy dark:text-white"><?= $e(\Dental\Core\Role::label($user['role'] ?? '')) ?></strong>.
</p>

<!-- Calendario del día: lo primero que se ve al entrar (pantalla inicial). -->
<div id="home-agenda" class="mt-6"
     hx-get="/agenda"
     hx-trigger="load"
     hx-target="this"
     hx-swap="innerHTML">
    <div class="card p-8 text-center text-sm text-gray-500 dark:text-night-muted">Cargando agenda de hoy…</div>
</div>

<!-- Clientes a atender hoy -->
<h2 class="mb-3 mt-8 text-lg font-semibold text-navy dark:text-white">Clientes a atender hoy</h2>
<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Hora</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Paciente</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Teléfono</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Dentista</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Sillón</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estado</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($todayAppts ?? [])): ?>
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay citas programadas para hoy.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach (($todayAppts ?? []) as $a): ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm font-semibold text-navy dark:text-white"><?= $e(date('H:i', strtotime((string) $a['starts_at']))) ?></td>
                    <td class="px-4 py-3 text-sm">
                        <a class="font-medium text-navy underline hover:text-gold dark:text-white"
                           href="/agenda/citas/<?= (int) $a['id'] ?>"><?= $e($a['patient_name']) ?></a>
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($a['patient_phone']) ?></td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($a['provider_name']) ?></td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($a['chair_name']) ?></td>
                    <td class="px-4 py-3 text-sm"><?= $e($statusLabels[(string) $a['status']] ?? $a['status']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<h2 class="mb-3 mt-8 text-lg font-semibold text-navy dark:text-white">Accesos rápidos</h2>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?php if ($canFn('view.appointments')): ?>
        <a href="/agenda" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Citas</p>
            <p class="font-semibold text-navy dark:text-white">Agenda (día y semana)</p>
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
        <a href="/pagos" class="card p-4 transition hover:bg-gold/10">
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

    <a href="/configuracion/accesibilidad" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Apariencia</p>
        <p class="font-semibold text-navy dark:text-white">Accesibilidad</p>
    </a>

    <?php if ($canFn('view.audit_log')): ?>
        <a href="/bitacora" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Seguridad</p>
            <p class="font-semibold text-navy dark:text-white">Bitácora</p>
        </a>
    <?php endif; ?>
</div>
