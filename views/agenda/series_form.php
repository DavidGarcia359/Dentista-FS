<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$p = $presets;
$val = static fn (string $key, mixed $default = '') => $p[$key] ?? $default;
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Nueva serie de citas</h1>
    <a href="/agenda" class="text-sm font-medium text-navy underline hover:text-gold dark:text-gold-light">&larr; Volver a la agenda</a>
</div>

<p class="mb-4 text-sm text-gray-500 dark:text-night-muted">
    Crea N visitas mensuales (p. ej. ortodoncia) con el mismo dentista, sillón y
    procedimiento. Cada visita se agenda a la misma hora del mes siguiente; si el
    día no existe (31 → febrero), se ajusta al último día del mes. Cada visita
    queda como una cita normal: se reprograma o cancela por su ficha sin tocar
    el resto de la serie.
</p>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if (! empty($errors)): ?>
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
        <?php foreach ($errors as $err): ?>
            <p><?= $e($err) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" action="/agenda/series" class="card max-w-4xl space-y-4 p-6">
    <?= \Dental\Core\Csrf::field() ?>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="space-y-1.5" x-data="{
            filtro: '',
            matches(text) {
                if (!this.filtro.trim()) return true;
                return text.toLowerCase().includes(this.filtro.toLowerCase());
            }
        }">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label for="series-select-patient" class="text-sm font-medium text-gray-700 dark:text-night-text">Paciente *</label>
                <div class="relative">
                    <input type="text" x-model="filtro" placeholder="🔍 Buscar nombre o cel..."
                           class="text-xs rounded-md border border-gray-300 px-2 py-0.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text w-48">
                    <button type="button" x-show="filtro" @click="filtro = ''" class="absolute right-1.5 top-0.5 text-xs text-gray-400 hover:text-gray-600">&times;</button>
                </div>
            </div>
            <select id="series-select-patient" name="patient_id" required
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Selecciona un paciente —</option>
                <?php foreach ($patients as $pt): ?>
                    <?php $fullText = trim($pt['first_name'] . ' ' . $pt['last_name']) . ' — ' . $pt['phone']; ?>
                    <option value="<?= (int) $pt['id'] ?>"
                            x-show="matches('<?= $e(addslashes($fullText)) ?>')"
                            <?= (int) $val('patient_id') === (int) $pt['id'] ? 'selected' : '' ?>>
                        <?= $e($fullText) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Procedimiento *</span>
            <select name="procedure_id" id="series-procedure" required
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Selecciona —</option>
                <?php foreach ($procedures as $pr): ?>
                    <option value="<?= (int) $pr['id'] ?>" data-minutes="<?= (int) $pr['default_duration_minutes'] ?>"
                            <?= (int) $val('procedure_id') === (int) $pr['id'] ? 'selected' : '' ?>>
                        <?= $e($pr['name']) ?> (<?= (int) $pr['default_duration_minutes'] ?> min)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Dentista *</span>
            <select name="provider_id" required
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Selecciona —</option>
                <?php foreach ($providers as $pr): ?>
                    <option value="<?= (int) $pr['id'] ?>" <?= (int) $val('provider_id') === (int) $pr['id'] ? 'selected' : '' ?>>
                        <?= $e($pr['name']) ?>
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
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha de la primera visita *</span>
            <input type="date" name="fecha" required min="<?= date('Y-m-d') ?>" value="<?= $e($val('fecha')) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Hora de inicio *</span>
            <input type="time" name="hora" required value="<?= $e($val('hora', '09:00')) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Número de visitas *</span>
            <input type="number" name="visits" min="1" max="36" required
                   value="<?= $e($val('visits', '12')) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Mensualidades seguidas (máx. 36).</span>
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Duración de cada visita (min) *</span>
            <input type="number" name="duration" id="series-duration" min="15" max="600" step="5"
                   value="<?= $e($val('duration')) ?>"
                   placeholder="Vacío = duración del procedimiento"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block sm:col-span-2">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Notas (en cada visita)</span>
            <textarea name="notes" rows="2" maxlength="1000"
                      class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($val('notes')) ?></textarea>
        </label>
    </div>

    <div class="flex flex-wrap gap-3 pt-2">
        <button type="submit" class="btn-touch btn-touch-primary">Crear serie</button>
        <a href="/agenda" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
    </div>
</form>

<script>
    // Duración automática desde el procedimiento, salvo edición manual.
    (function () {
        const durationInput = document.getElementById('series-duration');
        const procedure = document.getElementById('series-procedure');
        let manual = durationInput.value !== '';

        durationInput.addEventListener('input', () => { manual = durationInput.value !== ''; });
        procedure.addEventListener('change', () => {
            if (manual) return;
            const option = procedure.options[procedure.selectedIndex];
            durationInput.value = option ? option.dataset.minutes || '' : '';
        });
    })();
</script>
