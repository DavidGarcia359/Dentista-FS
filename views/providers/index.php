<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Dentistas</h1>
    <a href="/dentistas/nuevo" class="btn-touch btn-touch-primary">
        + Nuevo dentista
    </a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Nombre</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Tipo</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Especialidad</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Teléfono</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estatus</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($providers)): ?>
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay dentistas registrados.
                    </td>
                </tr>
            <?php endif; ?>
            <?php $providerColorMap = $providerColors ?? []; ?>
            <?php foreach ($providers as $d):
                $pvStyle = \Dental\Support\ColorPalette::provider((int) $d['id'], $providerColorMap); ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white">
                        <span class="inline-flex items-center gap-2 rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $pvStyle['badge'] ?>">
                            <span class="h-2.5 w-2.5 rounded-full" style="background-color: <?= htmlspecialchars($pvStyle['dot'], ENT_QUOTES) ?>"></span>
                            <?= htmlspecialchars($d['name'], ENT_QUOTES) ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <span class="rounded-full bg-navy/10 px-2 py-0.5 text-xs font-medium text-navy dark:bg-gold/15 dark:text-gold-light">
                            <?= $d['type'] === 'guest' ? 'Invitado' : 'Interno' ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-sm"><?= htmlspecialchars($d['specialty'] ?? '—', ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-sm"><?= htmlspecialchars($d['phone'] ?? '—', ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-sm">
                        <?php if ($d['is_active']): ?>
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Activo</span>
                        <?php else: ?>
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-night-muted">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-end text-sm">
                        <a href="/dentistas/<?= (int) $d['id'] ?>/editar" class="inline-flex min-h-[44px] items-center font-medium text-navy underline hover:text-gold dark:text-gold-light">Editar</a>
                        <form method="post" action="/dentistas/<?= (int) $d['id'] ?>/toggle" class="inline">
                            <?= \Dental\Core\Csrf::field() ?>
                            <button type="submit" class="ms-3 font-medium underline <?= $d['is_active'] ? 'text-red-600 hover:text-red-800 dark:text-red-400' : 'text-green-700 hover:text-green-900 dark:text-green-400' ?>">
                                <?= $d['is_active'] ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
