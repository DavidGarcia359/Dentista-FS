<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$qs = static fn (array $extra = []): string => '?' . http_build_query(array_merge(['from' => $from, 'to' => $to], $extra));
$methods = $methods ?? \Dental\Repositories\PaymentRepository::METHODS;
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Ingresos</h1>
        <p class="text-sm text-gray-500 dark:text-night-muted"><?= $e(date('d/m/Y', strtotime($from))) ?> — <?= $e(date('d/m/Y', strtotime($to))) ?></p>
    </div>
    <div class="flex gap-2">
        <a href="/reportes/ingresos<?= $e($qs(['format' => 'pdf'])) ?>" hx-boost="false" class="btn-touch border border-red-300 bg-red-50 text-red-800 hover:bg-red-100 dark:border-red-500/40 dark:bg-red-500/15 dark:text-red-200 dark:hover:bg-red-500/25">Guardar PDF</a>
        <a href="/reportes/ingresos<?= $e($qs(['format' => 'csv'])) ?>" hx-boost="false" class="btn-touch border border-emerald-400 bg-emerald-50 text-emerald-900 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25">Descargar CSV</a>
        <a href="/reportes<?= $e($qs()) ?>" class="btn-touch">← Volver</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<!-- Totales -->
<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card p-4 text-center">
        <p class="text-xs font-medium uppercase text-gray-500 dark:text-night-muted">Total</p>
        <p class="mt-1 text-2xl font-bold text-navy dark:text-gold-light">$<?= number_format((float) $totals['total'], 2) ?></p>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-night-muted"><?= (int) ($totals['payments_count'] ?? 0) ?> pago(s)</p>
    </div>
    <div class="card p-4 text-center">
        <p class="text-xs font-medium uppercase text-gray-500 dark:text-night-muted">Efectivo</p>
        <p class="mt-1 text-2xl font-bold text-navy dark:text-gold-light">$<?= number_format((float) $totals['cash'], 2) ?></p>
    </div>
    <div class="card p-4 text-center">
        <p class="text-xs font-medium uppercase text-gray-500 dark:text-night-muted">Transferencia</p>
        <p class="mt-1 text-2xl font-bold text-navy dark:text-gold-light">$<?= number_format((float) $totals['transfer'], 2) ?></p>
    </div>
    <div class="card p-4 text-center">
        <p class="text-xs font-medium uppercase text-gray-500 dark:text-night-muted">Tarjeta</p>
        <p class="mt-1 text-2xl font-bold text-navy dark:text-gold-light">$<?= number_format((float) $totals['card'], 2) ?></p>
    </div>
</div>

<?php if (! empty($byProvider)): ?>
    <div class="card mb-6 overflow-x-auto p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Por dentista</h3>
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-night-elevated">
                <tr>
                    <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Dentista</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Pagos</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <?php foreach ($byProvider as $p): ?>
                    <tr>
                        <td class="px-3 py-2"><?= $e($p['provider']) ?></td>
                        <td class="px-3 py-2 text-end"><?= (int) $p['payments'] ?></td>
                        <td class="px-3 py-2 text-end font-semibold">$<?= number_format((float) $p['total'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Desglose por día -->
<?php if ($rows === []): ?>
    <div class="card mb-6 p-6 text-center text-gray-500 dark:text-night-muted">Sin ingresos en el rango seleccionado.</div>
<?php else: ?>
    <div class="card mb-6 overflow-x-auto p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Por día</h3>
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-night-elevated">
                <tr>
                    <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Fecha</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Efectivo</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Transferencia</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Tarjeta</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="px-3 py-2"><?= $e(date('d/m/Y', strtotime((string) $r['day']))) ?></td>
                        <td class="px-3 py-2 text-end">$<?= number_format((float) $r['cash'], 2) ?></td>
                        <td class="px-3 py-2 text-end">$<?= number_format((float) $r['transfer'], 2) ?></td>
                        <td class="px-3 py-2 text-end">$<?= number_format((float) $r['card'], 2) ?></td>
                        <td class="px-3 py-2 text-end font-semibold">$<?= number_format((float) $r['total'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-gray-50 font-semibold dark:bg-night-elevated">
                <tr>
                    <td class="px-3 py-2">Total</td>
                    <td class="px-3 py-2 text-end">$<?= number_format((float) $totals['cash'], 2) ?></td>
                    <td class="px-3 py-2 text-end">$<?= number_format((float) $totals['transfer'], 2) ?></td>
                    <td class="px-3 py-2 text-end">$<?= number_format((float) $totals['card'], 2) ?></td>
                    <td class="px-3 py-2 text-end text-navy dark:text-gold-light">$<?= number_format((float) $totals['total'], 2) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
<?php endif; ?>

<!-- Detalle de pagos del rango -->
<h2 class="mb-3 mt-8 text-lg font-semibold text-navy dark:text-white">Detalle de pagos</h2>
<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Fecha</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Paciente</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Método</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Monto</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Registró</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acción</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($payments ?? [])): ?>
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        Aún no hay pagos registrados. Se registran desde la ficha de cada paciente.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($payments ?? [] as $p): ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text">
                        <?= $e(date('d/m/Y H:i', strtotime((string) $p['received_at']))) ?>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <a class="font-medium text-navy underline hover:text-gold dark:text-white"
                           href="/pacientes/<?= (int) $p['patient_id'] ?>"><?= $e($p['patient_name']) ?></a>
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text">
                        <?= $e($methods[$p['method']] ?? $p['method']) ?>
                    </td>
                    <td class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">
                        $<?= number_format((float) $p['amount'], 2) ?>
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($p['recorded_by_name'] ?? '—') ?></td>
                    <td class="px-4 py-3 text-end text-sm">
                        <a class="font-medium text-navy underline hover:text-gold dark:text-white"
                           href="/reportes/ingresos/<?= (int) $p['id'] ?>/recibo">Recibo</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
