<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Presupuestos</h1>
        <p class="text-sm text-gray-500 dark:text-night-muted">
            Paciente: <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name'], ENT_QUOTES) ?>
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <?php if (! empty($canManage)): ?>
            <a href="/pacientes/<?= (int) $patient['id'] ?>/presupuestos/nuevo" class="btn-touch btn-touch-primary">+ Nuevo presupuesto</a>
        <?php endif; ?>
        <a href="/pacientes/<?= (int) $patient['id'] ?>" class="btn-touch">← Volver a la ficha</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if ($plans === []): ?>
    <div class="card p-6 text-center text-gray-500 dark:text-night-muted">
        Sin presupuestos para este paciente.
    </div>
<?php else: ?>
    <?php foreach ($plans as $plan): ?>
        <?php
        $statusLabels = [
            'draft' => ['Borrador', 'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-night-muted'],
            'accepted' => ['Aceptado', 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300'],
            'rejected' => ['Rechazado', 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'],
            'completed' => ['Completado', 'bg-navy/10 text-navy dark:bg-gold/20 dark:text-gold-light'],
            'cancelled' => ['Cancelado', 'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-night-muted line-through'],
        ];
        [$label, $classes] = $statusLabels[$plan['status']] ?? [$plan['status'], ''];
        $paid = (float) ($plan['paid'] ?? 0);
        $balance = (float) ($plan['balance'] ?? 0);
        $deposit = $plan['deposit'] ?? null;
        $depositPending = $deposit !== null && $paid < ($deposit['amount'] - 0.001) && in_array($plan['status'], ['draft', 'accepted'], true);
        ?>
        <div class="card mb-4 p-4">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-semibold text-navy dark:text-white">
                            Presupuesto #<?= (int) $plan['id'] ?>
                        </h3>
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= $classes ?>"><?= $label ?></span>
                    </div>
                    <?php if (! empty($plan['description'])): ?>
                        <p class="mt-1 text-sm text-gray-600 dark:text-night-muted"><?= htmlspecialchars($plan['description'], ENT_QUOTES) ?></p>
                    <?php endif; ?>
                    <p class="mt-1 text-xs text-gray-500 dark:text-night-muted">
                        <?php if (! empty($plan['provider_name'])): ?>Dentista: <?= htmlspecialchars($plan['provider_name'], ENT_QUOTES) ?> · <?php endif; ?>
                        Creado: <?= date('d/m/Y', strtotime((string) $plan['created_at'])) ?>
                        <?php if (! empty($plan['accepted_at'])): ?> · Aceptado: <?= date('d/m/Y H:i', strtotime((string) $plan['accepted_at'])) ?><?php endif; ?>
                    </p>
                </div>
                <div class="text-end">
                    <p class="text-lg font-bold text-navy dark:text-gold-light">$<?= number_format((float) $plan['total'], 2) ?></p>
                    <p class="text-xs text-gray-500 dark:text-night-muted">Pagado: $<?= number_format($paid, 2) ?></p>
                    <?php if ($balance > 0.001): ?>
                        <p class="text-xs font-semibold text-red-600 dark:text-red-400">Saldo: $<?= number_format($balance, 2) ?></p>
                    <?php else: ?>
                        <p class="text-xs font-semibold text-green-700 dark:text-green-400">Saldado</p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($deposit !== null): ?>
                <div class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm dark:border-amber-500/30 dark:bg-amber-500/10">
                    <?php if ($depositPending): ?>
                        <span class="font-semibold text-amber-800 dark:text-amber-300">
                            Anticipo requerido: $<?= number_format($deposit['amount'], 2) ?>
                        </span>
                        <?php if (! empty($canManage) && $plan['status'] === 'accepted'): ?>
                            <form method="post" action="/pacientes/<?= (int) $patient['id'] ?>/pagos" class="mt-2 inline-flex flex-wrap items-end gap-2">
                                <?= \Dental\Core\Csrf::field() ?>
                                <input type="hidden" name="amount" value="<?= htmlspecialchars(number_format($deposit['amount'], 2, '.', ''), ENT_QUOTES) ?>">
                                <input type="hidden" name="method" value="cash">
                                <input type="hidden" name="received_at" value="<?= date('Y-m-d') ?>">
                                <input type="hidden" name="treatment_plan_id" value="<?= (int) $plan['id'] ?>">
                                <input type="hidden" name="notes" value="Anticipo presupuesto #<?= (int) $plan['id'] ?>">
                                <button type="submit" class="btn-touch btn-touch-primary">Cobrar anticipo</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-amber-800 dark:text-amber-300">
                            Anticipo de $<?= number_format($deposit['amount'], 2) ?> cubierto.
                        </span>
                    <?php endif; ?>
                    <?php if (! empty($depositPolicy)): ?>
                        <p class="mt-2 text-xs leading-relaxed text-amber-700 dark:text-amber-300"><?= $e($depositPolicy) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-night-elevated">
                        <tr>
                            <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Pieza</th>
                            <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Descripción</th>
                            <th class="px-3 py-2 text-center font-semibold text-navy dark:text-white">Cant.</th>
                            <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Precio</th>
                            <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        <?php foreach ($plan['items'] as $item): ?>
                            <tr>
                                <td class="px-3 py-2"><?= htmlspecialchars((string) ($item['tooth'] ?? '—'), ENT_QUOTES) ?></td>
                                <td class="px-3 py-2"><?= htmlspecialchars((string) ($item['description'] ?? '—'), ENT_QUOTES) ?></td>
                                <td class="px-3 py-2 text-center"><?= (int) $item['quantity'] ?></td>
                                <td class="px-3 py-2 text-end">$<?= number_format((float) $item['price'], 2) ?></td>
                                <td class="px-3 py-2 text-end font-medium">$<?= number_format((int) $item['quantity'] * (float) $item['price'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (! empty($canManage)): ?>
                <div class="mt-3 flex flex-wrap gap-2">
                    <?php if ($plan['status'] === 'draft'): ?>
                        <a href="/pacientes/<?= (int) $patient['id'] ?>/presupuestos/<?= (int) $plan['id'] ?>/editar" class="btn-touch">Editar</a>
                        <form method="post" action="/pacientes/<?= (int) $patient['id'] ?>/presupuestos/<?= (int) $plan['id'] ?>/estatus" class="inline">
                            <?= \Dental\Core\Csrf::field() ?>
                            <input type="hidden" name="status" value="accepted">
                            <button type="submit" class="btn-touch">Aceptar</button>
                        </form>
                        <form method="post" action="/pacientes/<?= (int) $patient['id'] ?>/presupuestos/<?= (int) $plan['id'] ?>/estatus" class="inline">
                            <?= \Dental\Core\Csrf::field() ?>
                            <input type="hidden" name="status" value="rejected">
                            <button type="submit" class="btn-touch text-red-600 dark:text-red-400">Rechazar</button>
                        </form>
                        <form method="post" action="/pacientes/<?= (int) $patient['id'] ?>/presupuestos/<?= (int) $plan['id'] ?>/eliminar" class="inline"
                              onsubmit="return confirm('¿Eliminar este presupuesto?')">
                            <?= \Dental\Core\Csrf::field() ?>
                            <button type="submit" class="btn-touch text-red-600 dark:text-red-400">Eliminar</button>
                        </form>
                    <?php elseif ($plan['status'] === 'accepted' && $balance > 0.001): ?>
                        <form method="post" action="/pacientes/<?= (int) $patient['id'] ?>/presupuestos/<?= (int) $plan['id'] ?>/estatus" class="inline">
                            <?= \Dental\Core\Csrf::field() ?>
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit" class="btn-touch text-red-600 dark:text-red-400" onclick="return confirm('¿Cancelar este presupuesto?')">Cancelar</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
