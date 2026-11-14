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
      x-data="appointmentSlotPicker({
          nuevo: <?= $val('new_patient_name') !== '' ? 'true' : 'false' ?>,
          providerId: '<?= $e($val('provider_id')) ?>',
          fecha: '<?= $e($val('fecha')) ?>',
          hora: '<?= $e($val('hora')) ?>',
          duration: '<?= $e($val('duration')) ?>'
      })"
      x-init="init()">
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
            <select name="provider_id" required x-model="providerId" @change="loadTimeline()"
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
            <input type="number" name="duration" min="15" step="5" x-model="duration"
                   placeholder="Vacío = suma de procedimientos"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            <span class="mt-1 block text-xs text-gray-500 dark:text-night-muted">Si lo dejas vacío se calcula con la suma de los procedimientos seleccionados.</span>
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha *</span>
            <input type="date" name="fecha" required x-model="fecha" @change="loadTimeline()"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Hora de inicio *</span>
            <input type="time" name="hora" required x-model="hora" @input="syncFromInputs()"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>
    </div>

    <!-- Selector visual de horario (mismo bloque intuitivo que Hora Muerta, solo corrido) -->
    <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-white/10 dark:bg-white/5">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="text-sm font-semibold text-navy dark:text-white">Horario en agenda (selección corrida)</span>
                <p class="text-xs text-gray-500 dark:text-night-muted">Toca el inicio y, si ocupa más tiempo, toca el bloque final seguido. Las horas muertas pueden suplantarse.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[10px] text-gray-500 dark:text-night-muted">
                <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded border border-gray-300 bg-white"></span>Libre</span>
                <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded border border-dashed border-amber-400 bg-amber-50"></span>Hora muerta</span>
                <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded border border-blue-300 bg-blue-100"></span>Cita</span>
            </div>
        </div>

        <template x-if="!providerId">
            <p class="rounded-lg border border-dashed border-gray-300 bg-white px-3 py-3 text-center text-xs text-gray-500 dark:border-white/15 dark:bg-night-card dark:text-night-muted">
                Selecciona un dentista arriba para ver sus horarios disponibles del día.
            </p>
        </template>

        <template x-if="providerId && closed">
            <p class="rounded-lg bg-amber-50 px-3 py-3 text-center text-xs font-medium text-amber-800 dark:bg-amber-500/15 dark:text-amber-200">
                El consultorio está cerrado en la fecha seleccionada.
            </p>
        </template>

        <template x-if="providerId && !closed && slots.length > 0">
            <div>
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                    <template x-for="(slot, idx) in slots" :key="slot.start">
                        <button type="button"
                                :disabled="!isSelectable(slot)"
                                @click="tapSlot(idx)"
                                :class="{
                                    'border-gold bg-navy text-white shadow-sm ring-2 ring-gold/40': isSelected(idx),
                                    'border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white': slot.state === 'free' && !isSelected(idx),
                                    'border-dashed border-amber-400 bg-amber-50 text-amber-900 hover:border-navy dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200': slot.state === 'dead_time' && !isSelected(idx),
                                    'cursor-not-allowed border-blue-200 bg-blue-50 text-blue-800/70 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-300/70': slot.state === 'appointment',
                                    'cursor-not-allowed border-gray-300 bg-gray-200 text-gray-500 dark:border-white/10 dark:bg-white/10 dark:text-gray-400': slot.state === 'hard_block'
                                }"
                                class="flex min-h-[48px] flex-col items-center justify-center rounded-lg border px-2 py-1.5 text-center transition">
                            <span class="text-xs font-bold" x-text="slot.start"></span>
                            <span class="text-[10px] opacity-80" x-text="isSelected(idx) ? 'Cita' : slot.label"></span>
                        </button>
                    </template>
                </div>
                <p x-show="rangeError" x-text="rangeError" class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-red-700 dark:bg-red-500/15 dark:text-red-300"></p>
            </div>
        </template>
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
    function appointmentSlotPicker(initial) {
        return {
            nuevo: initial.nuevo,
            providerId: initial.providerId || '',
            fecha: initial.fecha || '',
            hora: initial.hora || '09:00',
            duration: initial.duration || '',
            closed: false,
            slots: [],
            startIdx: null,
            endIdx: null,
            rangeError: '',
            init() {
                if (this.providerId && this.fecha) {
                    this.loadTimeline();
                }
            },
            async loadTimeline() {
                this.rangeError = '';
                this.startIdx = null;
                this.endIdx = null;
                if (!this.providerId || !this.fecha) {
                    this.slots = [];
                    return;
                }
                const res = await fetch('/agenda/timeline?fecha=' + encodeURIComponent(this.fecha) + '&dentista=' + encodeURIComponent(this.providerId));
                if (!res.ok) return;
                const data = await res.json();
                this.closed = !!data.closed;
                this.slots = data.slots || [];
                this.syncFromInputs();
            },
            isSelectable(slot) {
                return slot.state === 'free' || slot.state === 'dead_time';
            },
            tapSlot(idx) {
                const slot = this.slots[idx];
                if (!slot || !this.isSelectable(slot)) return;
                this.rangeError = '';

                if (this.startIdx === null || idx < this.startIdx) {
                    this.startIdx = idx;
                    this.endIdx = idx;
                    this.hora = slot.start;
                    if (!this.duration) this.duration = '30';
                    else this.duration = '30';
                    return;
                }

                for (let i = this.startIdx; i <= idx; i++) {
                    if (!this.isSelectable(this.slots[i])) {
                        this.rangeError = 'Una cita debe ser continua: no puede cruzar sobre otra cita o bloqueo.';
                        this.startIdx = idx;
                        this.endIdx = idx;
                        this.hora = slot.start;
                        this.duration = '30';
                        return;
                    }
                }

                this.endIdx = idx;
                this.hora = this.slots[this.startIdx].start;
                this.duration = String((this.endIdx - this.startIdx + 1) * 30);
            },
            isSelected(idx) {
                return this.startIdx !== null && this.endIdx !== null && idx >= this.startIdx && idx <= this.endIdx;
            },
            syncFromInputs() {
                if (!this.slots.length || !this.hora) return;
                const idx = this.slots.findIndex(s => s.start === this.hora && this.isSelectable(s));
                if (idx === -1) {
                    this.startIdx = null;
                    this.endIdx = null;
                    return;
                }
                const blocks = Math.max(1, Math.ceil((parseInt(this.duration, 10) || 30) / 30));
                const end = Math.min(this.slots.length - 1, idx + blocks - 1);
                for (let i = idx; i <= end; i++) {
                    if (!this.isSelectable(this.slots[i])) {
                        this.rangeError = 'La duración elegida choca con otra cita.';
                        this.startIdx = idx;
                        this.endIdx = idx;
                        return;
                    }
                }
                this.rangeError = '';
                this.startIdx = idx;
                this.endIdx = end;
            }
        };
    }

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
            durationInput.dispatchEvent(new Event('input'));
        }));
    })();
</script>
