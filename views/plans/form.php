<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title"><?= $plan !== null ? 'Editar presupuesto' : 'Nuevo presupuesto' ?></h1>
        <p class="text-sm text-gray-500 dark:text-night-muted">
            Paciente: <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name'], ENT_QUOTES) ?>
        </p>
    </div>
    <a href="/pacientes/<?= (int) $patient['id'] ?>/presupuestos" class="btn-touch">← Volver</a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if (! empty($errors)): ?>
    <div class="mb-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
        <?php foreach ($errors as $err): ?>
            <p><?= htmlspecialchars($err, ENT_QUOTES) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
$activeProcedures = array_values(array_filter($procedures, fn ($p) => ! empty($p['is_active'])));
$activeProviders = array_values(array_filter($providers, fn ($p) => ! empty($p['is_active'])));
$oldItems = $items !== [] ? $items : ($old['items'] ?? [[]]);
if ($oldItems === []) {
    $oldItems = [[]];
}
?>

<form method="post"
      action="<?= $plan !== null
          ? '/pacientes/' . (int) $patient['id'] . '/presupuestos/' . (int) $plan['id']
          : '/pacientes/' . (int) $patient['id'] . '/presupuestos' ?>"
      class="space-y-4">
    <?= \Dental\Core\Csrf::field() ?>

    <div class="grid gap-4 md:grid-cols-2">
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Descripción (opcional)</span>
            <input type="text" name="description" maxlength="150"
                   value="<?= htmlspecialchars((string) ($plan['description'] ?? ($old['description'] ?? '')), ENT_QUOTES) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Dentista responsable</span>
            <select name="provider_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                <option value="">— Sin asignar —</option>
                <?php $selectedProvider = (int) ($plan['provider_id'] ?? ($old['provider_id'] ?? 0)); ?>
                <?php foreach ($activeProviders as $prov): ?>
                    <option value="<?= (int) $prov['id'] ?>" <?= (int) $prov['id'] === $selectedProvider ? 'selected' : '' ?>>
                        <?= htmlspecialchars($prov['name'], ENT_QUOTES) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>

    <label class="block">
        <span class="text-sm font-medium text-gray-700 dark:text-night-text">Notas (opcional)</span>
        <textarea name="notes" rows="2" maxlength="2000"
                  class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white"><?= htmlspecialchars((string) ($plan['notes'] ?? ($old['notes'] ?? '')), ENT_QUOTES) ?></textarea>
    </label>

    <div>
        <div class="mb-2 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-navy dark:text-white">Partidas</h3>
            <button type="button" id="add-item" class="btn-touch">+ Agregar partida</button>
        </div>

        <div id="items-container" class="space-y-3">
            <?php foreach ($oldItems as $i => $item): ?>
                <div class="item-row grid gap-3 rounded-lg border border-gray-200 p-3 sm:grid-cols-2 lg:grid-cols-12 dark:border-white/10">
                    <label class="lg:col-span-3 sm:col-span-2">
                        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Procedimiento</span>
                        <select name="items[<?= $i ?>][procedure_id]" class="item-procedure mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                            <option value="">— Libre —</option>
                            <?php $selProc = (int) ($item['procedure_id'] ?? 0); ?>
                            <?php foreach ($activeProcedures as $proc): ?>
                                <option value="<?= (int) $proc['id'] ?>"
                                        data-price="<?= htmlspecialchars((string) $proc['base_price'], ENT_QUOTES) ?>"
                                        data-name="<?= htmlspecialchars($proc['name'], ENT_QUOTES) ?>"
                                        <?= (int) $proc['id'] === $selProc ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($proc['name'], ENT_QUOTES) ?> ($<?= number_format((float) $proc['base_price'], 2) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="lg:col-span-2">
                        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Pieza</span>
                        <input type="text" name="items[<?= $i ?>][tooth]" maxlength="10"
                               value="<?= htmlspecialchars((string) ($item['tooth'] ?? ''), ENT_QUOTES) ?>"
                               placeholder="Ej. 21"
                               class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                    </label>
                    <label class="lg:col-span-3">
                        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Descripción</span>
                        <input type="text" name="items[<?= $i ?>][description]" maxlength="190"
                               value="<?= htmlspecialchars((string) ($item['description'] ?? ''), ENT_QUOTES) ?>"
                               class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                    </label>
                    <label class="lg:col-span-1">
                        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Cant.</span>
                        <input type="number" name="items[<?= $i ?>][quantity]" min="1" max="99"
                               value="<?= (int) ($item['quantity'] ?? 1) ?>"
                               class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                    </label>
                    <label class="lg:col-span-2">
                        <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Precio ($)</span>
                        <input type="number" name="items[<?= $i ?>][price]" min="0" step="0.01"
                               value="<?= htmlspecialchars((string) ($item['price'] ?? ''), ENT_QUOTES) ?>"
                               class="item-price mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                    </label>
                    <div class="lg:col-span-1 sm:col-span-2 flex items-end">
                        <button type="button" class="remove-item inline-flex h-11 w-11 items-center justify-center rounded-lg text-lg text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10" title="Quitar">✕</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="flex items-center gap-4">
        <button type="submit" class="btn-touch btn-touch-primary">
            <?= $plan !== null ? 'Guardar cambios' : 'Crear presupuesto' ?>
        </button>
        <p class="text-sm text-gray-500 dark:text-night-muted">El total se calcula automáticamente.</p>
    </div>
</form>

<template id="item-template">
    <div class="item-row grid gap-3 rounded-lg border border-gray-200 p-3 sm:grid-cols-2 lg:grid-cols-12 dark:border-white/10">
        <label class="lg:col-span-3 sm:col-span-2">
            <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Procedimiento</span>
            <select name="items[__IDX__][procedure_id]" class="item-procedure mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                <option value="">— Libre —</option>
                <?php foreach ($activeProcedures as $proc): ?>
                    <option value="<?= (int) $proc['id'] ?>"
                            data-price="<?= htmlspecialchars((string) $proc['base_price'], ENT_QUOTES) ?>"
                            data-name="<?= htmlspecialchars($proc['name'], ENT_QUOTES) ?>">
                        <?= htmlspecialchars($proc['name'], ENT_QUOTES) ?> ($<?= number_format((float) $proc['base_price'], 2) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="lg:col-span-2">
            <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Pieza</span>
            <input type="text" name="items[__IDX__][tooth]" maxlength="10" placeholder="Ej. 21"
                   class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <label class="lg:col-span-3">
            <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Descripción</span>
            <input type="text" name="items[__IDX__][description]" maxlength="190"
                   class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <label class="lg:col-span-1">
            <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Cant.</span>
            <input type="number" name="items[__IDX__][quantity]" min="1" max="99" value="1"
                   class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <label class="lg:col-span-2">
            <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Precio ($)</span>
            <input type="number" name="items[__IDX__][price]" min="0" step="0.01"
                   class="item-price mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <div class="lg:col-span-1 sm:col-span-2 flex items-end">
            <button type="button" class="remove-item inline-flex h-11 w-11 items-center justify-center rounded-lg text-lg text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-500/10" title="Quitar">✕</button>
        </div>
    </div>
</template>

<script>
(function () {
    const container = document.getElementById('items-container');
    const template = document.getElementById('item-template');
    let idx = <?= count($oldItems) ?>;

    document.getElementById('add-item').addEventListener('click', function () {
        const html = template.innerHTML.replace(/__IDX__/g, idx++);
        container.insertAdjacentHTML('beforeend', html);
    });

    container.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-item')) {
            const rows = container.querySelectorAll('.item-row');
            if (rows.length > 1) {
                e.target.closest('.item-row').remove();
            }
        }
    });

    // Al elegir un procedimiento, rellena precio y descripción si están vacíos.
    container.addEventListener('change', function (e) {
        if (! e.target.classList.contains('item-procedure')) return;
        const row = e.target.closest('.item-row');
        const opt = e.target.selectedOptions[0];
        if (! opt || ! opt.dataset.price) return;
        const price = row.querySelector('.item-price');
        if (price && (! price.value || parseFloat(price.value) === 0)) {
            price.value = opt.dataset.price;
        }
        const desc = row.querySelector('[name$="[description]"]');
        if (desc && ! desc.value && opt.dataset.name) {
            desc.value = opt.dataset.name;
        }
    });
})();
</script>
