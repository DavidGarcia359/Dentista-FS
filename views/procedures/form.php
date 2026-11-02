<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$editing = $procedure !== null;
$old = $old ?? null;
$val = static fn (string $key, mixed $default = '') => $old[$key] ?? $procedure[$key] ?? $default;
?>
<h1 class="section-title mb-4"><?= $editing ? 'Editar procedimiento' : 'Nuevo procedimiento' ?></h1>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card p-6">
    <form method="post" action="<?= $editing ? '/procedimientos/' . (int) $procedure['id'] : '/procedimientos' ?>" class="space-y-4">
        <?= \Dental\Core\Csrf::field() ?>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Nombre *</span>
                <input type="text" name="name" required value="<?= $e($val('name')) ?>" placeholder="Ej. Limpieza"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['name'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['name']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Categoría *</span>
                <select name="category" required
                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <option value="">— Selecciona —</option>
                    <?php foreach (($categories ?? []) as $cat): ?>
                        <option value="<?= $e($cat) ?>" <?= $val('category') === $cat ? 'selected' : '' ?>><?= $e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($categories ?? [])): ?>
                    <span class="mt-1 block text-xs text-amber-600 dark:text-amber-400">
                        No hay categorías: crea la primera en <a class="underline" href="/configuracion">Configuración</a>.
                    </span>
                <?php endif; ?>
                <?php if (isset($errors['category'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['category']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Duración por defecto (min) *</span>
                <input type="number" name="default_duration_minutes" min="5" step="5" required
                       value="<?= $e($val('default_duration_minutes', 30)) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['default_duration_minutes'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['default_duration_minutes']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Precio mínimo (MXN)</span>
                <input type="number" name="base_price" min="0.01" step="0.01" value="<?= $e($val('base_price', '')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['base_price'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['base_price']) ?></span>
                <?php endif; ?>
                <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Vacío = sin precio. Si es precio fijo, deja el máximo vacío o igual al mínimo.</span>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Precio máximo (MXN)</span>
                <input type="number" name="base_price_max" min="0.01" step="0.01" value="<?= $e($val('base_price_max', '')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['base_price_max'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['base_price_max']) ?></span>
                <?php endif; ?>
                <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Opcional. Si lo dejas vacío, el precio es fijo (solo el mínimo).</span>
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="requires_deposit" value="1" <?= $val('requires_deposit') ? 'checked' : '' ?>
                       class="h-5 w-5 rounded border-gray-300 text-navy focus:border-navy">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Requiere anticipo (trabajos grandes)</span>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Cantidad de anticipo (MXN)</span>
                <input type="number" name="deposit_amount" min="0.01" step="0.01" value="<?= $e($val('deposit_amount', '')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['deposit_amount'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['deposit_amount']) ?></span>
                <?php endif; ?>
                <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Cantidad fija que se cobra de anticipo (solo si el procedimiento requiere anticipo).</span>
            </label>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="btn-touch btn-touch-primary">
                <?= $editing ? 'Guardar cambios' : 'Registrar procedimiento' ?>
            </button>
            <a href="/procedimientos" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
        </div>
    </form>
</div>
