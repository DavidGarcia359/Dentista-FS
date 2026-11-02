<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Procedimientos</h1>
    <a href="/procedimientos/nuevo" class="btn-touch btn-touch-primary">
        + Nuevo procedimiento
    </a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Nombre</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Categoría</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Duración</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Precio base</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Anticipo</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estatus</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($procedures)): ?>
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay procedimientos registrados.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($procedures as $p): ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-sm">
                        <span class="rounded-full bg-navy/10 px-2 py-0.5 text-xs font-medium text-navy dark:bg-gold/15 dark:text-gold-light">
                            <?= htmlspecialchars($p['category'], ENT_QUOTES) ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-sm"><?= (int) $p['default_duration_minutes'] ?> min</td>
                    <td class="px-4 py-3 text-sm">
                        <?php
                        $min = (float) ($p['base_price'] ?? 0);
                        $max = (float) ($p['base_price_max'] ?? 0);
                        if ($max > 0 && $max !== $min) {
                            echo '$' . number_format($min, 2) . ' – $' . number_format($max, 2);
                        } elseif ($min > 0) {
                            echo '$' . number_format($min, 2);
                        } else {
                            echo '—';
                        }
                        ?>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <?= $p['requires_deposit'] ? '$' . number_format((float) $p['deposit_amount'], 2) : '-' ?>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <?php if ($p['is_active']): ?>
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Activo</span>
                        <?php else: ?>
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-night-muted">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-end text-sm">
                        <a href="/procedimientos/<?= (int) $p['id'] ?>/editar" class="inline-flex min-h-[44px] items-center font-medium text-navy underline hover:text-gold dark:text-gold-light">Editar</a>
                        <form method="post" action="/procedimientos/<?= (int) $p['id'] ?>/toggle" class="inline">
                            <?= \Dental\Core\Csrf::field() ?>
                            <button type="submit" class="ms-3 font-medium underline <?= $p['is_active'] ? 'text-red-600 hover:text-red-800 dark:text-red-400' : 'text-green-700 hover:text-green-900 dark:text-green-400' ?>">
                                <?= $p['is_active'] ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<p class="mt-3 text-sm text-gray-500 dark:text-night-muted">
    Los procedimientos no se eliminan (pueden estar en presupuestos): se activan o desactivan.
</p>
