<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
?>
<h1 class="section-title mb-4">Pagos del consultorio</h1>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-2">
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Total cobrado</p>
        <p class="text-xl font-semibold text-navy dark:text-white">$<?= number_format((float) ($totals['sum'] ?? 0), 2) ?> MXN</p>
    </div>
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Pagos registrados</p>
        <p class="text-xl font-semibold text-navy dark:text-white"><?= (int) ($totals['count'] ?? 0) ?></p>
    </div>
</div>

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
            <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        Aún no hay pagos registrados. Se registran desde la ficha de cada paciente.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($payments as $p): ?>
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
                           href="/pagos/<?= (int) $p['id'] ?>/recibo" target="_blank" rel="noopener noreferrer">Recibo</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
