<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$p = $presets;
$val = static fn (string $key, mixed $default = '') => $p[$key] ?? $default;
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Nueva serie de citas</h1>
    <a href="/dashboard/agenda" class="text-sm font-medium text-navy underline hover:text-gold dark:text-gold-light">&larr; Volver a la agenda</a>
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

<form method="post" action="/dashboard/agenda/series" class="card max-w-4xl space-y-4 p-6">
    <?= \Dental\Core\Csrf::field() ?>

    <div class="grid gap-4 sm:grid-cols-2">
        <?php
        $patientOptions = array_map(static fn (array $pt): array => [
            'id' => (int) $pt['id'],
            'name' => trim($pt['first_name'] . ' ' . $pt['last_name']),
            'phone' => (string) $pt['phone'],
            'label' => trim($pt['first_name'] . ' ' . $pt['last_name']) . ' — ' . $pt['phone'],
        ], $patients);
        ?>
        <div class="relative"
             x-data="patientCombobox(<?= $e(json_encode($patientOptions, JSON_UNESCAPED_UNICODE)) ?>, '<?= (int) $val('patient_id') ?>')"
             @click.outside="open = false">
            <label for="series-select-patient" class="block text-sm font-medium text-gray-700 dark:text-night-text">Paciente *</label>
            <input type="hidden" name="patient_id" :value="selectedId">
            <div class="relative mt-1">
                <input id="series-select-patient"
                       type="text"
                       x-ref="patientInput"
                       x-model="query"
                       @focus="onFocus($event)"
                       @click="open = true"
                       @input="onInput()"
                       @blur="onBlur()"
                       @keydown.arrow-down.prevent="moveDown()"
                       @keydown.arrow-up.prevent="moveUp()"
                       @keydown.enter.prevent="confirmHighlight()"
                       @keydown.escape="open = false"
                       autocomplete="off"
                       required
                       placeholder="Escribe el nombre o teléfono del paciente..."
                       class="w-full rounded-lg border border-gray-300 py-2.5 pl-3 pr-16 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <div class="absolute inset-y-0 right-0 flex items-center gap-1 pr-2.5">
                    <button type="button"
                            x-show="query.length > 0"
                            @mousedown.prevent="clear($refs.patientInput)"
                            title="Limpiar"
                            class="rounded p-1 text-base leading-none text-gray-400 hover:text-gray-600 dark:hover:text-white">
                        &times;
                    </button>
                    <button type="button"
                            @mousedown.prevent="open = !open; if (open) $refs.patientInput.focus()"
                            tabindex="-1"
                            class="p-1 text-gray-400 hover:text-gray-600 dark:hover:text-white">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </div>
            </div>

            <p x-show="query.trim().length > 0 && !selectedId && !open" x-cloak
               class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                Selecciona un paciente de la lista desplegable.
            </p>

            <div x-show="open"
                 x-cloak
                 class="absolute z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-white/15 dark:bg-night-elevated">
                <template x-for="(pt, idx) in filtered()" :key="pt.id">
                    <button type="button"
                            @mousedown.prevent="select(pt)"
                            @mouseenter="highlightIdx = idx"
                            :class="idx === highlightIdx || String(pt.id) === String(selectedId)
                                ? 'bg-navy text-white dark:bg-gold dark:text-navy'
                                : 'text-gray-800 hover:bg-gold/10 dark:text-night-text dark:hover:bg-white/10'"
                            class="flex w-full items-center justify-between px-3 py-2 text-left text-sm transition">
                        <span class="font-medium" x-text="pt.name"></span>
                        <span class="text-xs opacity-80" x-text="pt.phone"></span>
                    </button>
                </template>
                <div x-show="filtered().length === 0"
                     class="px-3 py-2.5 text-sm text-gray-500 dark:text-night-muted">
                    No se encontraron pacientes con "<span x-text="query"></span>".
                </div>
            </div>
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
        <a href="/dashboard/agenda" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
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
