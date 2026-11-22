<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$p = $presets;
$val = static fn (string $key, mixed $default = '') => $p[$key] ?? $default;
$oldProcedures = $selectedProcedures;
$timelineData = $initialTimeline ?? ['closed' => false, 'slots' => []];
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Nueva cita</h1>
    <a href="/dashboard" class="text-sm font-medium text-navy underline hover:text-gold dark:text-gold-light">&larr; Volver al inicio</a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if (! empty($errors)): ?>
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
        <?php foreach ($errors as $err): ?>
            <p><?= $e($err) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" action="/dashboard/agenda/citas" class="card max-w-4xl space-y-5 p-6"
      x-data="appointmentSlotPicker({
          nuevo: <?= $val('new_patient_name') !== '' ? 'true' : 'false' ?>,
          providerId: '<?= $e($val('provider_id')) ?>',
          chairId: '<?= $e($val('chair_id')) ?>',
          fecha: '<?= $e($val('fecha')) ?>',
          hora: '<?= $e($val('hora')) ?>',
          duration: '<?= $e($val('duration', '30')) ?>',
          initialClosed: <?= ! empty($timelineData['closed']) ? 'true' : 'false' ?>,
          initialSlots: <?= $e(json_encode($timelineData['slots'] ?? [], JSON_UNESCAPED_UNICODE)) ?>
      })"
      x-init="init()">
    <?= \Dental\Core\Csrf::field() ?>
    <input type="hidden" name="hora" :value="hora">
    <input type="hidden" name="duration" :value="duration">

    <div class="grid gap-4 sm:grid-cols-2">
        <label class="flex items-center gap-2 sm:col-span-2">
            <input type="checkbox" x-model="nuevo"
                   class="h-4 w-4 rounded border-gray-300 text-navy focus:ring-gold dark:border-white/15 dark:bg-night-elevated">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">¿Es un paciente nuevo?</span>
        </label>

        <?php
        $patientOptions = array_map(static fn (array $pt): array => [
            'id' => (int) $pt['id'],
            'name' => trim($pt['first_name'] . ' ' . $pt['last_name']),
            'phone' => (string) $pt['phone'],
            'label' => trim($pt['first_name'] . ' ' . $pt['last_name']) . ' — ' . $pt['phone'],
        ], $patients);
        ?>
        <template x-if="!nuevo">
            <div class="sm:col-span-2 relative"
                 x-data="patientCombobox(<?= $e(json_encode($patientOptions, JSON_UNESCAPED_UNICODE)) ?>, '<?= (int) $val('patient_id') ?>')"
                 @click.outside="open = false">
                <label for="select-patient-id" class="block text-sm font-medium text-gray-700 dark:text-night-text">Paciente *</label>
                <input type="hidden" name="patient_id" :value="selectedId">
                <div class="relative mt-1">
                    <input id="select-patient-id"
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
                    Selecciona un paciente de la lista desplegable o marca "¿Es un paciente nuevo?".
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
            <select name="chair_id" required x-model="chairId" @change="loadTimeline()"
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="">— Selecciona —</option>
                <?php foreach ($chairs as $ch): ?>
                    <option value="<?= (int) $ch['id'] ?>" <?= (int) $val('chair_id') === (int) $ch['id'] ? 'selected' : '' ?>>
                        <?= $e($ch['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="block sm:col-span-2">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha *</span>
            <input type="date" name="fecha" required min="<?= date('Y-m-d') ?>" x-model="fecha" @change="loadTimeline()"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>
    </div>

    <!-- Cuadro visual de Hora de llegada y Duración (idéntico al de Hora muerta, selección corrida) -->
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="text-sm font-semibold text-navy dark:text-white">Agenda del día (bloques de 30 min) *</label>
            <div class="flex items-center gap-3 text-xs text-gray-500 dark:text-night-muted">
                <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-full border border-gray-300 bg-white"></span> Libre</span>
                <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-full border border-blue-400 bg-blue-100"></span> Cita</span>
                <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-full border border-gray-400 bg-gray-200"></span> Ocupado</span>
            </div>
        </div>

        <template x-if="!providerId">
            <p class="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-4 text-center text-sm text-gray-500 dark:border-white/15 dark:bg-night-card dark:text-night-muted">
                Selecciona un dentista arriba para mostrar los horarios del día.
            </p>
        </template>

        <template x-if="providerId && closed">
            <p class="rounded-xl bg-amber-50 px-4 py-4 text-center text-sm font-medium text-amber-800 dark:bg-amber-500/15 dark:text-amber-200">
                El consultorio está cerrado en esta fecha.
            </p>
        </template>

        <template x-if="providerId && !closed && slots.length > 0">
            <div class="space-y-2.5">
                <div class="grid grid-cols-3 gap-2.5 sm:grid-cols-4">
                    <template x-for="(slot, idx) in slots" :key="slot.start">
                        <div :class="{
                                 'border-gold bg-navy text-white shadow-sm ring-2 ring-gold/40': isSelected(idx),
                                 'border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white': slot.state === 'free' && !isSelected(idx),
                                 'border-dashed border-gray-400 bg-gray-100 text-gray-700 dark:border-white/20 dark:bg-white/10 dark:text-gray-200': slot.state === 'dead_time',
                                 'border-blue-200 bg-blue-50 text-blue-800/70 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-300/70': slot.state === 'appointment',
                                 'border-gray-300 bg-gray-200 text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400': slot.state === 'hard_block',
                                 'border-gray-200 bg-gray-100/70 text-gray-400 opacity-60 dark:border-white/5 dark:bg-white/[0.03] dark:text-gray-500': slot.state === 'past'
                             }"
                             class="relative flex min-h-[58px] flex-col items-center justify-center rounded-xl border px-2 py-2 text-center transition">
                            <button type="button"
                                    x-show="slot.state !== 'dead_time'"
                                    :disabled="!isSelectable(slot)"
                                    @click="tapSlot(idx)"
                                    :class="isSelectable(slot) ? 'cursor-pointer' : 'cursor-not-allowed'"
                                    class="flex h-full w-full flex-col items-center justify-center">
                                <span class="text-sm font-bold" x-text="slot.start"></span>
                                <span class="text-xs opacity-80" x-text="isSelected(idx) ? 'Seleccionado' : slot.label"></span>
                            </button>

                            <div x-show="slot.state === 'dead_time'" class="flex w-full flex-col items-center justify-center gap-1">
                                <span class="text-xs font-bold leading-none" x-text="slot.start"></span>
                                <button type="button"
                                        @click="releaseDeadSlot(slot)"
                                        class="rounded-md bg-white px-2.5 py-0.5 text-[11px] font-bold text-navy shadow-sm ring-1 ring-gray-300 hover:bg-red-50 hover:text-red-700 dark:bg-night-elevated dark:text-gold-light dark:ring-white/20">
                                    Liberar
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="rangeError" x-text="rangeError" class="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-red-700 dark:bg-red-500/15 dark:text-red-300"></p>

                <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm dark:border-white/10 dark:bg-white/5">
                    <template x-if="startIdx !== null && endIdx !== null && slots[startIdx] && slots[endIdx]">
                        <span class="font-semibold text-navy dark:text-white">
                            Hora de llegada: <span x-text="slots[startIdx].start"></span>
                            · Salida: <span x-text="slots[endIdx].end"></span>
                            (<span x-text="duration + ' min'"></span>)
                        </span>
                    </template>
                    <template x-if="startIdx === null">
                        <span class="text-xs text-gray-500 dark:text-night-muted">Toca la hora de llegada en la grilla y, si requiere más bloques, toca el bloque final corrido.</span>
                    </template>
                </div>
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
        <a href="/dashboard" class="btn-touch border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:text-night-text">Cancelar</a>
    </div>
</form>

<script>
    window.appointmentSlotPicker = function (initial) {
        return {
            nuevo: initial.nuevo,
            providerId: initial.providerId || '',
            chairId: initial.chairId || '',
            fecha: initial.fecha || '',
            hora: initial.hora || '09:00',
            duration: initial.duration || '30',
            closed: !!initial.initialClosed,
            slots: initial.initialSlots || [],
            startIdx: null,
            endIdx: null,
            rangeError: '',
            init() {
                if (this.slots.length > 0) {
                    this.syncFromInputs();
                } else if (this.providerId && this.fecha) {
                    this.loadTimeline();
                }
            },
            async loadTimeline() {
                this.rangeError = '';
                this.startIdx = null;
                this.endIdx = null;
                const todayStr = new Date().toLocaleDateString('en-CA');
                if (this.fecha && this.fecha < todayStr) {
                    this.fecha = todayStr;
                }
                if (!this.providerId || !this.fecha) {
                    this.slots = [];
                    return;
                }
                const url = '/dashboard/agenda/timeline?fecha=' + encodeURIComponent(this.fecha)
                    + '&dentista=' + encodeURIComponent(this.providerId)
                    + '&sillon=' + encodeURIComponent(this.chairId || '0');
                const res = await fetch(url);
                if (!res.ok) return;
                const data = await res.json();
                this.closed = !!data.closed;
                this.slots = data.slots || [];
                this.syncFromInputs();
            },
            isSelectable(slot) {
                return slot && slot.state === 'free';
            },
            async releaseDeadSlot(slot) {
                const tokenInput = document.querySelector('input[name="_token"]');
                const body = new URLSearchParams({
                    _token: tokenInput ? tokenInput.value : '',
                    date: this.fecha,
                    provider_id: this.providerId,
                    chair_id: this.chairId || '0',
                    start_time: slot.start,
                    end_time: slot.end,
                    json: '1'
                });
                const res = await fetch('/dashboard/agenda/bloqueos/liberar-tramo', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                });
                if (!res.ok) return;
                const data = await res.json();
                this.slots = data.slots || [];
                this.rangeError = '';
                if (this.startIdx === null) {
                    this.syncFromInputs();
                }
            },
            tapSlot(idx) {
                const slot = this.slots[idx];
                if (!this.isSelectable(slot)) return;
                this.rangeError = '';

                if (this.startIdx === null || idx < this.startIdx || (idx === this.startIdx && this.endIdx > this.startIdx)) {
                    this.startIdx = idx;
                    this.endIdx = idx;
                    this.hora = slot.start;
                    this.duration = '30';
                    return;
                }

                for (let i = this.startIdx; i <= idx; i++) {
                    if (!this.isSelectable(this.slots[i])) {
                        this.rangeError = 'Una cita debe ser corrida: no puede cruzar sobre otra cita.';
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
                if (!this.slots.length) {
                    this.startIdx = null;
                    this.endIdx = null;
                    this.hora = '';
                    return;
                }
                let idx = this.slots.findIndex(s => s.start === this.hora && this.isSelectable(s));
                if (idx === -1) {
                    idx = this.slots.findIndex(s => this.isSelectable(s));
                }
                if (idx === -1) {
                    this.startIdx = null;
                    this.endIdx = null;
                    this.hora = '';
                    this.rangeError = 'No hay espacios libres para este dentista y sillón en esta fecha. Cambia de sillón, dentista o fecha, o libera una hora muerta.';
                    return;
                }
                this.rangeError = '';
                this.hora = this.slots[idx].start;
                const blocks = Math.max(1, Math.ceil((parseInt(this.duration, 10) || 30) / 30));
                let end = idx;
                for (let i = idx + 1; i < Math.min(this.slots.length, idx + blocks); i++) {
                    if (!this.isSelectable(this.slots[i])) break;
                    end = i;
                }
                this.startIdx = idx;
                this.endIdx = end;
                this.duration = String((this.endIdx - this.startIdx + 1) * 30);
            }
        };
    }
</script>
