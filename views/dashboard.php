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

<?php if (is_array($dbStorage ?? null)):
    $dbLevel = (string) ($dbStorage['level'] ?? 'ok');
    $barColor = match ($dbLevel) {
        'critical' => 'bg-red-500',
        'warning' => 'bg-amber-500',
        default => 'bg-emerald-500',
    };
    $badgeClass = match ($dbLevel) {
        'critical' => 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-300',
        'warning' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300',
        default => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300',
    };
?>
<div id="memoria-bd" class="card mt-4 p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-navy/10 text-navy dark:bg-white/10 dark:text-gold-light">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                    <ellipse cx="12" cy="5" rx="8" ry="3"></ellipse>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 5v6c0 1.66 3.58 3 8 3s8-1.34 8-3V5M4 11v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6"></path>
                </svg>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm font-semibold text-navy dark:text-white">Memoria de la base de datos</h2>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $badgeClass ?>">
                        <?= $e($dbStorage['status_label'] ?? '') ?>
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-gray-600 dark:text-night-muted">
                    Quedan <strong class="text-navy dark:text-white"><?= $e($dbStorage['remaining_formatted'] ?? '') ?> disponibles</strong>
                    de <?= $e($dbStorage['limit_formatted'] ?? '') ?>
                    (<?= $e($dbStorage['used_formatted'] ?? '') ?> ocupados · <?= $e($dbStorage['engine_label'] ?? '') ?>)
                    <?php if (!empty($dbStorage['size_is_estimate'])): ?>
                        <span title="MySQL estima el tamaño de las tablas InnoDB">(≈)</span>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4">
            <div class="text-right">
                <p class="text-lg font-bold text-navy dark:text-white"><?= $e($dbStorage['remaining_percent'] ?? '100') ?>% libre</p>
                <p class="text-xs text-gray-500 dark:text-night-muted"><?= $e($dbStorage['raw_used_percent'] ?? '0') ?>% en uso</p>
            </div>
            <?php if ($canFn('manage.settings')): ?>
                <a href="/configuracion#memoria-bd"
                   class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-navy transition hover:bg-gold/10 dark:border-white/15 dark:text-night-text dark:hover:bg-white/5">
                    Detalles
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="mt-3">
        <div class="h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">
            <div class="h-full rounded-full transition-all duration-300 <?= $barColor ?>"
                 style="width: <?= max(2, (float) ($dbStorage['used_percent'] ?? 0)) ?>%"></div>
        </div>
        <?php if (!empty($dbStorage['is_alert'])): ?>
            <p class="mt-2 text-xs font-medium <?= $dbLevel === 'critical' ? 'text-red-600 dark:text-red-400' : 'text-amber-700 dark:text-amber-300' ?>">
                <?= $e($dbStorage['alert_message'] ?? '') ?>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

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
