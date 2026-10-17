<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$p = $presets;
$val = static fn (string $key, mixed $default = '') => $p[$key] ?? $default;
$oldProcedures = $selectedProcedures;
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Nueva cita</h1>
    <a href="/agenda" class="text-sm font-medium text-navy underline hover:text-gold dark:text-gold-light">&larr; Volver a la agenda</a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if (! empty($errors)): ?>
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
        <?php foreach ($errors as $err): ?>
            <p><?= $e($err) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" action="/agenda/citas" class="card max-w-4xl space-y-4 p-6"
      x-data="{ nuevo: <?= $val('new_patient_name') !== '' ? 'true' : 'false' ?> }">
    <?= \Dental\Core\Csrf::field() ?>

    <div class="grid gap-4 sm:grid-cols-2">
        <label class="flex items-center gap-2 sm:col-span-2">
            <input type="checkbox" x-model="nuevo"
                   class="h-4 w-4 rounded border-gray-300 text-navy focus:ring-gold dark:border-white/15 dark:bg-night-elevated">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">¿Es un paciente nuevo?</span>
        </label>

        <template x-if="!nuevo">
            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Paciente *</span>
                <select name="patient_id" required
                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <option value="">— Selecciona —</option>
                    <?php foreach ($patients as $pt): ?>
                        <option value="<?= (int) $pt['id'] ?>" <?= (int) $val('patient_id') === (int) $pt['id'] ? 'selected' : '' ?>>
                            <?= $e(trim($pt['first_name'] . ' ' . $pt['last_name'])) ?> — <?= $e($pt['phone']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </template>

        <template x-if="nuevo">
            <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">Nombre completo *</span>
                    <input type="text" name="new_patient_name" required minlength="2" maxlength="120"
                           placeholder="Ej. María López García"
                           value="<?= $e($val('new_patient_name')) ?>"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">Teléfono (10 dígitos) *</span>
                    <input type="tel" name="new_patient_phone" required pattern="[0-9]{10}" maxlength="10"
                           placeholder="6441234567"
                           value="<?= $e($val('new_patient_phone')) ?>"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Se usa para el recordatorio por WhatsApp.</span>
                </label>
            </div>
        </template>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Dentista *</span>
            <select name="provider_id" required
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Selecciona —</option>
                <?php foreach ($providers as $pv): ?>
                    <option value="<?= (int) $pv['id'] ?>" <?= (int) $val('provider_id') === (int) $pv['id'] ? 'selected' : '' ?>>
                        <?= $e($pv['name']) ?><?= $pv['type'] === 'guest' ? ' (invitado)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Sillón *</span>
            <select name="chair_id" required
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Selecciona —</option>
                <?php foreach ($chairs as $ch): ?>
                    <option value="<?= (int) $ch['id'] ?>" <?= (int) $val('chair_id') === (int) $ch['id'] ? 'selected' : '' ?>>
                        <?= $e($ch['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Duración (minutos) *</span>
            <input type="number" name="duration" min="15" step="5" value="<?= $e($val('duration')) ?>"
                   placeholder="Vacío = suma de procedimientos"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Si lo dejas vacío se calcula con la suma de los procedimientos seleccionados.</span>
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha *</span>
            <input type="date" name="fecha" required value="<?= $e($val('fecha')) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Hora de inicio *</span>
            <input type="time" name="hora" required value="<?= $e($val('hora')) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>
    </div>

    <fieldset>
        <legend class="text-sm font-medium text-gray-700 dark:text-night-text">Procedimientos *</legend>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            <?php foreach ($procedures as $pr): ?>
                <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 hover:bg-gold/5 dark:border-white/10">
                    <input type="checkbox" name="procedures[]" value="<?= (int) $pr['id'] ?>" data-minutes="<?= (int) $pr['default_duration_minutes'] ?>"
                           class="h-4 w-4 rounded border-gray-300 text-navy"
                           <?= in_array((int) $pr['id'], $oldProcedures, true) ? 'checked' : '' ?>>
                    <span class="text-sm text-gray-700 dark:text-night-text">
                        <?= $e($pr['name']) ?>
                        <span class="text-xs text-gray-500 dark:text-night-muted">(<?= (int) $pr['default_duration_minutes'] ?> min<?= $pr['base_price'] !== null ? ', $' . $e($pr['base_price']) : '' ?>)</span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <?php if (! empty($plans)): ?>
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Presupuesto (opcional)</span>
            <select name="treatment_plan_id"
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Sin presupuesto —</option>
                <?php foreach ($plans as $pl): ?>
                    <option value="<?= (int) $pl['id'] ?>" data-patient="<?= (int) $pl['patient_id'] ?>"
                            <?= (int) $val('treatment_plan_id') === (int) $pl['id'] ? 'selected' : '' ?>>
                        #<?= (int) $pl['id'] ?> — <?= $e($pl['patient_name'] ?? 'Sin paciente') ?>
                        (<?= $e($pl['description'] ?? 'Sin descripción') ?>, $<?= number_format((float) $pl['total'], 2) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Vincula esta cita a un presupuesto (tratamiento multi-visita).</span>
        </label>
    <?php endif; ?>

    <label class="block">
        <span class="text-sm font-medium text-gray-700 dark:text-night-text">Notas</span>
        <textarea name="notes" rows="2" maxlength="1000"
                  class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($val('notes')) ?></textarea>
    </label>

    <div class="flex gap-3">
        <button type="submit" class="btn-touch btn-touch-primary">Registrar cita</button>
        <a href="/agenda" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
    </div>
</form>

<script>
    // Duración automática: suma de los procedimientos marcados (si el usuario no la editó a mano).
    (function () {
        const durationInput = document.querySelector('input[name="duration"]');
        const boxes = document.querySelectorAll('input[name="procedures[]"]');
        let manual = durationInput.value !== '';

        durationInput.addEventListener('input', () => { manual = durationInput.value !== ''; });

        boxes.forEach((box) => box.addEventListener('change', () => {
            if (manual) return;
            let total = 0;
            boxes.forEach((b) => { if (b.checked) total += parseInt(b.dataset.minutes, 10) || 0; });
            durationInput.value = total > 0 ? total : '';
        }));
    })();
</script>
