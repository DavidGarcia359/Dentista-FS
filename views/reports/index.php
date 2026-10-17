<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$qs = static fn (array $extra = []): string => '?' . http_build_query(array_merge(['from' => $from, 'to' => $to], $extra));
?>
<div class="mb-4">
    <h1 class="section-title">Reportes</h1>
    <p class="text-sm text-gray-500 dark:text-night-muted">Rango: <?= $e(date('d/m/Y', strtotime($from))) ?> — <?= $e(date('d/m/Y', strtotime($to))) ?></p>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<!-- Selector de rango -->
<form method="get" action="/reportes" class="card mb-6 flex flex-wrap items-end gap-3 p-4">
    <label class="block">
        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Desde</span>
        <input type="date" name="from" value="<?= $e($from) ?>"
               class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
    </label>
    <label class="block">
        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Hasta</span>
        <input type="date" name="to" value="<?= $e($to) ?>"
               class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
    </label>
    <button type="submit" class="btn-touch btn-touch-primary">Actualizar</button>
</form>

<div class="grid gap-4 md:grid-cols-2">
    <a href="/reportes/ingresos<?= $e($qs()) ?>" class="card block p-4 hover:border-gold dark:hover:border-gold">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Ingresos</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">Totales por día y por método de pago.</p>
        <span class="mt-2 inline-block text-sm font-medium text-navy underline dark:text-gold-light">Ver →</span>
    </a>
    <a href="/reportes/pacientes-nuevos<?= $e($qs()) ?>" class="card block p-4 hover:border-gold dark:hover:border-gold">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Pacientes nuevos</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">Altas de pacientes por día en el rango.</p>
        <span class="mt-2 inline-block text-sm font-medium text-navy underline dark:text-gold-light">Ver →</span>
    </a>
    <a href="/reportes/tratamientos<?= $e($qs()) ?>" class="card block p-4 hover:border-gold dark:hover:border-gold">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Tratamientos</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">Procedimientos completados y sus ingresos.</p>
        <span class="mt-2 inline-block text-sm font-medium text-navy underline dark:text-gold-light">Ver →</span>
    </a>
    <a href="/reportes/asistencia<?= $e($qs()) ?>" class="card block p-4 hover:border-gold dark:hover:border-gold">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Asistencia</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">Citas por estatus: completadas, no asistió, etc.</p>
        <span class="mt-2 inline-block text-sm font-medium text-navy underline dark:text-gold-light">Ver →</span>
    </a>
</div>
