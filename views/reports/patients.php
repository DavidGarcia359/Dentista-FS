<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$qs = static fn (array $extra = []): string => '?' . http_build_query(array_merge(['from' => $from, 'to' => $to], $extra));
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Pacientes nuevos</h1>
        <p class="text-sm text-gray-500 dark:text-night-muted"><?= $e(date('d/m/Y', strtotime($from))) ?> — <?= $e(date('d/m/Y', strtotime($to))) ?></p>
    </div>
    <div class="flex gap-2">
        <a href="/reportes/pacientes-nuevos<?= $e($qs(['format' => 'pdf'])) ?>" hx-boost="false" class="btn-touch border border-red-300 bg-red-50 text-red-800 hover:bg-red-100 dark:border-red-500/40 dark:bg-red-500/15 dark:text-red-200 dark:hover:bg-red-500/25">Guardar PDF</a>
        <a href="/reportes/pacientes-nuevos<?= $e($qs(['format' => 'csv'])) ?>" hx-boost="false" class="btn-touch border border-emerald-400 bg-emerald-50 text-emerald-900 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25">Descargar CSV</a>
        <a href="/reportes<?= $e($qs()) ?>" class="btn-touch">← Volver</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card mb-6 p-4 text-center">
    <p class="text-xs font-medium uppercase text-gray-500 dark:text-night-muted">Total en el rango</p>
    <p class="mt-1 text-3xl font-bold text-navy dark:text-gold-light"><?= (int) $total ?></p>
</div>

<?php if (! empty($bySource)): ?>
    <div class="card mb-6 overflow-x-auto p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Por fuente</h3>
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-night-elevated">
                <tr>
                    <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Fuente</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Pacientes</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">%</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <?php foreach ($bySource as $s): ?>
                    <?php $pctSrc = $total > 0 ? round((int) $s['qty'] / $total * 100, 1) : 0; ?>
                    <tr>
                        <td class="px-3 py-2"><?= $e($s['source']) ?></td>
                        <td class="px-3 py-2 text-end font-semibold"><?= (int) $s['qty'] ?></td>
                        <td class="px-3 py-2 text-end"><?= $pctSrc ?>%</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($rows === []): ?>
    <div class="card p-6 text-center text-gray-500 dark:text-night-muted">Sin pacientes nuevos en el rango.</div>
<?php else: ?>
    <div class="card overflow-x-auto p-4">
        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-night-elevated">
                <tr>
                    <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Fecha</th>
                    <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Pacientes nuevos</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="px-3 py-2"><?= $e(date('d/m/Y', strtotime((string) $r['day']))) ?></td>
                        <td class="px-3 py-2 text-end font-semibold"><?= (int) $r['qty'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
