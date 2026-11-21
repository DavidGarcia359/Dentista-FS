<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Sillones</h1>
    <a href="/sillones/nuevo" class="btn-touch btn-touch-primary">
        + Nuevo sillón
    </a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Orden</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Nombre</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estatus</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($chairs)): ?>
                <tr>
                    <td colspan="4" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay sillones registrados.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($chairs as $c):
                $chStyle = \Dental\Support\ColorPalette::chair((int) $c['id'], $chairColors ?? []);
            ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm"><?= (int) $c['sort'] ?></td>
                    <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white">
                        <span class="inline-flex items-center gap-2">
                            <span class="h-3 w-3 shrink-0 rounded-full ring-2 ring-black/10 dark:ring-white/20" style="background-color: <?= htmlspecialchars($chStyle['dot'], ENT_QUOTES) ?>"></span>
                            <span><?= htmlspecialchars($c['name'], ENT_QUOTES) ?></span>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <?php if ($c['is_active']): ?>
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Activo</span>
                        <?php else: ?>
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-night-muted">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-end text-sm">
                        <a href="/sillones/<?= (int) $c['id'] ?>/editar" class="inline-flex min-h-[44px] items-center font-medium text-navy underline hover:text-gold dark:text-gold-light">Editar</a>
                        <form method="post" action="/sillones/<?= (int) $c['id'] ?>/eliminar" class="inline"
                              onsubmit="return confirm('¿Eliminar este sillón?')">
                            <?= \Dental\Core\Csrf::field() ?>
                            <button type="submit" class="ms-3 inline-flex min-h-[44px] items-center font-medium text-red-600 underline hover:text-red-800 dark:text-red-400">Eliminar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
