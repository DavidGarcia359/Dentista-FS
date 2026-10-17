<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Pacientes</h1>
    <?php if (! empty($canManage)): ?>
        <a href="/pacientes/nuevo" class="btn-touch btn-touch-primary">
            + Nuevo paciente
        </a>
    <?php endif; ?>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<form method="get" action="/pacientes" class="mb-4 flex flex-wrap items-center gap-2">
    <input type="search" name="q" value="<?= htmlspecialchars($search ?? '', ENT_QUOTES) ?>"
           placeholder="Buscar por nombre, apellido o teléfono…"
           class="w-full min-w-0 max-w-sm flex-1 sm:flex-none rounded-lg border border-gray-300 px-3 py-2 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
    <button type="submit" class="btn-touch btn-touch-gold">Buscar</button>
</form>

<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Nombre</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Teléfono</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Correo</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Referido por</th>
                <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($patients)): ?>
                <tr>
                    <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay pacientes registrados.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($patients as $p): ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white">
                        <?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name'], ENT_QUOTES) ?>
                    </td>
                    <td class="px-4 py-3 text-sm"><?= htmlspecialchars($p['phone'], ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-sm"><?= htmlspecialchars($p['email'] ?? '—', ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-sm"><?= htmlspecialchars($p['referred_by'] ?? '—', ENT_QUOTES) ?></td>
                    <td class="px-4 py-3 text-end text-sm">
                        <a href="/pacientes/<?= (int) $p['id'] ?>" class="inline-flex min-h-[44px] items-center font-medium text-navy underline hover:text-gold dark:text-gold-light">Ficha</a>
                        <?php if (! empty($canManage)): ?>
                            <a href="/pacientes/<?= (int) $p['id'] ?>/editar" class="ms-3 inline-flex min-h-[44px] items-center font-medium text-navy underline hover:text-gold dark:text-gold-light">Editar</a>
                            <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/eliminar" class="inline"
                                  onsubmit="return confirm('¿Eliminar este paciente?')">
                                <?= \Dental\Core\Csrf::field() ?>
                                <button type="submit" class="ms-3 inline-flex min-h-[44px] items-center font-medium text-red-600 underline hover:text-red-800 dark:text-red-400">Eliminar</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
