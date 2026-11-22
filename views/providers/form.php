<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$editing = $provider !== null;
$old = $old ?? null;
$val = static fn (string $key, mixed $default = '') => $old[$key] ?? $provider[$key] ?? $default;
?>
<h1 class="section-title mb-4"><?= $editing ? 'Editar dentista' : 'Nuevo dentista' ?></h1>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card p-6">
    <form method="post" action="<?= $editing ? '/dentistas/' . (int) $provider['id'] : '/dentistas' ?>" class="space-y-4">
        <?= \Dental\Core\Csrf::field() ?>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Nombre completo *</span>
                <input type="text" name="name" required value="<?= $e($val('name')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['name'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['name']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Tipo *</span>
                <select name="type"
                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <option value="internal" <?= $val('type', 'internal') === 'internal' ? 'selected' : '' ?>>Interno (usa el sistema)</option>
                    <option value="guest" <?= $val('type') === 'guest' ? 'selected' : '' ?>>Invitado (solo se le agenda)</option>
                </select>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Especialidad</span>
                <input type="text" name="specialty" value="<?= $e($val('specialty')) ?>" placeholder="Ej. Endodoncia"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Teléfono (10 dígitos)</span>
                <input type="tel" name="phone" maxlength="10" value="<?= $e($val('phone')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['phone'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['phone']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Correo</span>
                <input type="email" name="email" value="<?= $e($val('email')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['email'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['email']) ?></span>
                <?php endif; ?>
            </label>

            <?php if (! empty($colorPresets)):
                $selectedColor = (string) ($colorKey ?? ''); ?>
                <div class="sm:col-span-2" x-data="{ chosen: '<?= $e($selectedColor) ?>' }">
                    <span class="block text-sm font-medium text-gray-700 dark:text-night-text">Color identificador en la agenda</span>
                    <input type="hidden" name="color" :value="chosen">
                    <div class="mt-2 flex flex-wrap gap-2">
                        <?php foreach ($colorPresets as $preset): ?>
                            <button type="button"
                                    @click="chosen = '<?= $e($preset['key']) ?>'"
                                    :class="chosen === '<?= $e($preset['key']) ?>'
                                        ? 'ring-2 ring-gold border-navy dark:border-gold scale-[1.02]'
                                        : 'border-gray-300 dark:border-white/15 opacity-80 hover:opacity-100'"
                                    class="inline-flex min-h-[40px] items-center gap-2 rounded-xl border bg-white px-3 py-1.5 text-xs font-semibold text-gray-800 transition dark:bg-night-elevated dark:text-night-text">
                                <span class="h-3.5 w-3.5 rounded-full" style="background-color: <?= $e($preset['dot']) ?>"></span>
                                <?= $e($preset['label']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Se muestra en las columnas de la agenda y en la lista de clientes del día.</span>
                </div>
            <?php endif; ?>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="btn-touch btn-touch-primary">
                <?= $editing ? 'Guardar cambios' : 'Registrar dentista' ?>
            </button>
            <a href="/dentistas" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
        </div>
    </form>
</div>
