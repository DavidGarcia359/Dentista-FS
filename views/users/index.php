<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Usuarios</h1>
    <a href="/usuarios/nuevo" class="btn-touch btn-touch-primary">
        + Nuevo usuario
    </a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Nombre</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Correo</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Rol</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estatus</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php $me = $user['id'] ?? null; ?>
            <?php foreach ($users as $u): ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white">
                        <?= htmlspecialchars($u['name'], ENT_QUOTES) ?>
                        <?php if ((int) $u['id'] === (int) $me): ?>
                            <span class="ms-1 rounded-full bg-gold/20 px-2 py-0.5 text-xs text-navy dark:bg-gold/25 dark:text-gold-light">Tú</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-sm"><?= htmlspecialchars($u['email'], ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-sm">
                        <?php
                        $roles = ['admin' => 'Administrador', 'dentist' => 'Dentista', 'assistant' => 'Asistente'];
                        echo htmlspecialchars($roles[$u['role']] ?? $u['role'], ENT_QUOTES);
                        ?>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <?php if ($u['is_active']): ?>
                            <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Activo</span>
                        <?php else: ?>
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-night-muted">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-end text-sm">
                        <a href="/usuarios/<?= (int) $u['id'] ?>/editar" class="inline-flex min-h-[44px] items-center font-medium text-navy underline hover:text-gold dark:text-gold-light">Editar</a>
                        <?php if ((int) $u['id'] !== (int) $me): ?>
                            <form method="post" action="/usuarios/<?= (int) $u['id'] ?>/toggle" class="inline">
                                <?= \Dental\Core\Csrf::field() ?>
                                <button type="submit" class="ms-3 font-medium underline <?= $u['is_active'] ? 'text-red-600 hover:text-red-800 dark:text-red-400' : 'text-green-700 hover:text-green-900 dark:text-green-400' ?>">
                                    <?= $u['is_active'] ? 'Desactivar' : 'Activar' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<p class="mt-3 text-sm text-gray-500 dark:text-night-muted">
    Los usuarios no se eliminan (se desactivan) para conservar la bitácora.
    Nadie puede desactivarse a sí mismo ni cambiar su propio rol.
</p>
