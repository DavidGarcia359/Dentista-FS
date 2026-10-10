<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$editing = $patient !== null;
$old = $old ?? null;
$val = static fn (string $key, mixed $default = '') => $old[$key] ?? $patient[$key] ?? $default;
?>
<h1 class="section-title mb-4"><?= $editing ? 'Editar paciente' : 'Nuevo paciente' ?></h1>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card p-6">
    <form method="post" action="<?= $editing ? '/pacientes/' . (int) $patient['id'] : '/pacientes' ?>" class="space-y-4">
        <?= \Dental\Core\Csrf::field() ?>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Nombre *</span>
                <input type="text" name="first_name" required value="<?= $e($val('first_name')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['first_name'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['first_name']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Apellido *</span>
                <input type="text" name="last_name" required value="<?= $e($val('last_name')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <?php if (isset($errors['last_name'])): ?>
                    <span class="mt-1 block text-xs text-red-600 dark:text-red-400"><?= $e($errors['last_name']) ?></span>
                <?php endif; ?>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Teléfono (10 dígitos) *</span>
                <input type="tel" name="phone" required maxlength="10" value="<?= $e($val('phone')) ?>"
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

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha de nacimiento</span>
                <input type="date" name="birth_date" value="<?= $e($val('birth_date')) ?>"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Referido por</span>
                <input type="text" name="referred_by" value="<?= $e($val('referred_by')) ?>"
                       placeholder="Persona que lo recomendó"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            </label>
        </div>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Notas</span>
            <textarea name="notes" rows="3"
                      class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($val('notes')) ?></textarea>
        </label>

        <div class="flex gap-3">
            <button type="submit" class="btn-touch btn-touch-primary">
                <?= $editing ? 'Guardar cambios' : 'Registrar paciente' ?>
            </button>
            <a href="/pacientes" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
        </div>
    </form>
</div>
