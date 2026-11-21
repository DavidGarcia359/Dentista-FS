<?php
/**
 * Modal exclusivo de "Clientes a atender hoy" (Inicio) para cambiar el estado
 * de una cita y capturar los datos de cierre al finalizar:
 * 1) Con qué pagó (método), 2) Cuánto pagó (importe), 3) Nota clínica,
 * 4) Imagen o documento PDF (radiografías, fotos de avance de brackets, etc.).
 *
 * @var bool $canManagePayments
 * @var bool $canUploadFiles
 * @var bool $canWriteNotes
 */
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$canPay = ! empty($canManagePayments);
$canUpload = ! empty($canUploadFiles);
$canNotes = ! empty($canWriteNotes);
$statusOptions = [
    ['value' => 'confirmed',    'label' => 'Confirmada',   'dot' => '#0EA5E9', 'active' => 'border-sky-500 bg-sky-50 text-sky-900 ring-2 ring-sky-400/40 dark:bg-sky-500/20 dark:text-sky-100'],
    ['value' => 'in_attention', 'label' => 'En atención',  'dot' => '#F59E0B', 'active' => 'border-amber-500 bg-amber-50 text-amber-900 ring-2 ring-amber-400/40 dark:bg-amber-500/20 dark:text-amber-100'],
    ['value' => 'completed',    'label' => 'Finalizar',    'dot' => '#10B981', 'active' => 'border-emerald-500 bg-emerald-50 text-emerald-900 ring-2 ring-emerald-400/40 dark:bg-emerald-500/20 dark:text-emerald-100'],
    ['value' => 'cancelled',    'label' => 'Cancelada',    'dot' => '#EF4444', 'active' => 'border-red-500 bg-red-50 text-red-900 ring-2 ring-red-400/40 dark:bg-red-500/20 dark:text-red-100'],
    ['value' => 'no_show',      'label' => 'No asistió',   'dot' => '#E11D48', 'active' => 'border-rose-500 bg-rose-50 text-rose-900 ring-2 ring-rose-400/40 dark:bg-rose-500/20 dark:text-rose-100'],
];
?>
<div x-data="quickStatusModal({
         canManagePayments: <?= $canPay ? 'true' : 'false' ?>,
         canUploadFiles: <?= $canUpload ? 'true' : 'false' ?>,
         canWriteNotes: <?= $canNotes ? 'true' : 'false' ?>
     })"
     @dentalfs:open-status.window="openFor($event.detail)"
     @keydown.escape.window="if (open) close()"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-50 flex items-end justify-center bg-black/55 p-3 sm:items-center sm:p-4">
    <div @click.outside="close()"
         class="card max-h-[92vh] w-full max-w-xl overflow-y-auto p-5 shadow-2xl">
        <!-- Cabecera con resumen de la cita -->
        <div class="flex items-start justify-between gap-3 border-b border-gray-200 pb-3 dark:border-white/10">
            <div class="min-w-0 space-y-1">
                <h2 class="text-base font-bold text-navy dark:text-white"
                    x-text="newStatus === 'completed' ? 'Finalizar cita' : 'Cambiar estado de la cita'"></h2>
                <template x-if="appt">
                    <div class="space-y-1">
                        <p class="text-sm font-semibold text-gray-800 dark:text-night-text">
                            <span x-text="appt.patientName"></span>
                            <span class="font-normal text-gray-500 dark:text-night-muted" x-text="' · ' + appt.time"></span>
                        </p>
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 font-medium text-gray-700 dark:border-white/15 dark:bg-white/5 dark:text-night-text">
                                <span class="h-2 w-2 rounded-full" :style="'background-color:' + (appt.providerDot || '#3B82F6')"></span>
                                <span x-text="appt.providerName"></span>
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 font-medium text-gray-700 dark:border-white/15 dark:bg-white/5 dark:text-night-text">
                                <span class="h-2 w-2 rounded-full" :style="'background-color:' + (appt.chairDot || '#D97706')"></span>
                                <span x-text="appt.chairName"></span>
                            </span>
                            <template x-if="appt.procedures">
                                <span class="rounded-full bg-navy/10 px-2 py-0.5 font-medium text-navy dark:bg-gold/15 dark:text-gold-light" x-text="appt.procedures"></span>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <template x-if="appt">
                    <a :href="'/dashboard/agenda/citas/' + appt.id + '?desde=' + encodeURIComponent(appt.returnUrl || '/dashboard')"
                       class="rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-navy hover:border-gold dark:border-white/15 dark:text-gold-light">
                        Ver ficha
                    </a>
                </template>
                <button type="button" @click="close()" aria-label="Cerrar"
                        class="rounded-lg p-2 text-lg leading-none text-gray-400 hover:bg-gray-100 dark:hover:bg-white/10">&times;</button>
            </div>
        </div>

        <form method="post"
              :action="actionUrl()"
              enctype="multipart/form-data"
              @submit="if (!canSubmit()) { $event.preventDefault(); }"
              class="mt-4 space-y-4">
            <?= \Dental\Core\Csrf::field() ?>
            <input type="hidden" name="desde" :value="(appt && appt.returnUrl) ? appt.returnUrl : '/dashboard'">
            <input type="hidden" name="stay" value="1">
            <input type="hidden" name="new_status" :value="newStatus">

            <!-- Selector rápido de estado -->
            <div>
                <label class="mb-2 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">
                    Selecciona el nuevo estado
                </label>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <?php foreach ($statusOptions as $opt): ?>
                        <button type="button"
                                @click="newStatus = '<?= $opt['value'] ?>'"
                                :class="newStatus === '<?= $opt['value'] ?>'
                                    ? '<?= $opt['active'] ?>'
                                    : 'border-gray-200 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                                class="flex min-h-[44px] items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: <?= $opt['dot'] ?>"></span>
                            <span><?= $e($opt['label']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Campos extra al FINALIZAR (Completada): 1) Con qué pagó, 2) Cuánto, 3) Nota clínica, 4) Imagen/documento -->
            <template x-if="newStatus === 'completed'">
                <div class="space-y-4 rounded-xl border border-emerald-300/60 bg-emerald-50/40 p-4 dark:border-emerald-400/25 dark:bg-emerald-500/5">
                    <?php if ($canPay): ?>
                        <div class="space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">1. ¿Con qué pagó? (Método de pago)</span>
                                <template x-if="appt && appt.treatmentPlanId">
                                    <span class="rounded-full bg-gold/20 px-2 py-0.5 text-[11px] font-semibold text-navy dark:text-gold-light"
                                          x-text="'Abonará al presupuesto #' + appt.treatmentPlanId"></span>
                                </template>
                            </div>
                            <input type="hidden" name="payment_method" :value="payMethod">
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                <button type="button" @click="payMethod = 'cash'"
                                        :class="payMethod === 'cash'
                                            ? 'border-emerald-500 bg-emerald-600 text-white shadow-sm'
                                            : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                                        class="min-h-[44px] rounded-xl border px-2.5 py-2 text-xs font-semibold transition">
                                    Efectivo
                                </button>
                                <button type="button" @click="payMethod = 'transfer'"
                                        :class="payMethod === 'transfer'
                                            ? 'border-emerald-500 bg-emerald-600 text-white shadow-sm'
                                            : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                                        class="min-h-[44px] rounded-xl border px-2.5 py-2 text-xs font-semibold transition">
                                    Transferencia
                                </button>
                                <button type="button" @click="payMethod = 'card'"
                                        :class="payMethod === 'card'
                                            ? 'border-emerald-500 bg-emerald-600 text-white shadow-sm'
                                            : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                                        class="min-h-[44px] rounded-xl border px-2.5 py-2 text-xs font-semibold transition">
                                    Tarjeta
                                </button>
                                <button type="button" @click="payMethod = 'none'"
                                        :class="payMethod === 'none'
                                            ? 'border-slate-500 bg-slate-600 text-white shadow-sm'
                                            : 'border-gray-300 bg-white text-gray-600 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-muted'"
                                        class="min-h-[44px] rounded-xl border px-2.5 py-2 text-xs font-semibold transition">
                                    Sin cobro ahora
                                </button>
                            </div>

                            <div x-show="payMethod !== 'none'" class="pt-1">
                                <label class="block">
                                    <span class="text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">2. ¿Cuánto pagó? ($ MXN) *</span>
                                    <input type="number"
                                           name="payment_amount"
                                           x-model="payAmount"
                                           min="0.01"
                                           max="1000000"
                                           step="0.01"
                                           :required="payMethod !== 'none'"
                                           placeholder="Ej. 500.00"
                                           class="mt-1 min-h-[44px] w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold focus:border-gold focus:outline-none dark:border-white/15 dark:bg-night-card dark:text-white">
                                </label>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div>
                        <label class="block">
                            <span class="text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">
                                <?= $canNotes ? '3. Nota clínica / observaciones de la visita' : 'Nota de cierre (opcional)' ?>
                            </span>
                            <textarea name="notes"
                                      x-model="notes"
                                      rows="3"
                                      maxlength="<?= $canNotes ? '4000' : '200' ?>"
                                      placeholder="Ej. Ajuste de brackets superiores, colocación de ligas, indicaciones para próxima cita…"
                                      class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:outline-none dark:border-white/15 dark:bg-night-card dark:text-white"></textarea>
                        </label>
                    </div>

                    <?php if ($canUpload): ?>
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">
                                    4. Imagen o documento PDF (opcional)
                                </span>
                                <button type="button"
                                        x-show="selectedFiles.length > 0"
                                        @click="clearFiles()"
                                        class="text-xs font-semibold text-red-600 underline hover:text-red-800 dark:text-red-400">
                                    Quitar archivos
                                </button>
                            </div>
                            <input type="file"
                                   name="files[]"
                                   x-ref="fileInput"
                                   multiple
                                   @change="handleFiles($event)"
                                   accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf"
                                   class="w-full rounded-lg border border-dashed border-gray-300 px-3 py-2.5 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-navy file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:opacity-90 dark:border-white/20 dark:bg-night-card dark:text-white">
                            <p class="text-[11px] text-gray-500 dark:text-night-muted">
                                Radiografías, fotos de avance de brackets o documentos PDF. Máx. 10 MB por archivo (JPG, PNG, GIF, WEBP, PDF). Se guardan en la cita y en el expediente del paciente.
                            </p>

                            <template x-if="selectedFiles.length > 0">
                                <div class="grid grid-cols-2 gap-2 pt-1 sm:grid-cols-3">
                                    <template x-for="(f, idx) in selectedFiles" :key="idx">
                                        <div class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white p-2 text-xs dark:border-white/10 dark:bg-night-elevated">
                                            <template x-if="f.isImage && f.previewUrl">
                                                <img :src="f.previewUrl" :alt="f.name" class="h-10 w-10 shrink-0 rounded object-cover">
                                            </template>
                                            <template x-if="!f.isImage || !f.previewUrl">
                                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-red-100 text-[10px] font-bold text-red-700 dark:bg-red-500/20 dark:text-red-300"
                                                      x-text="f.isPdf ? 'PDF' : 'DOC'"></span>
                                            </template>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate font-medium text-gray-800 dark:text-night-text" x-text="f.name"></p>
                                                <p class="text-[10px] text-gray-500 dark:text-night-muted" x-text="f.sizeLabel"></p>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    <?php endif; ?>
                </div>
            </template>

            <!-- Motivo breve para cambios a otros estados -->
            <template x-if="newStatus !== 'completed'">
                <div>
                    <label class="block">
                        <span class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">Motivo / nota breve (opcional)</span>
                        <input type="text"
                               name="notes"
                               x-model="notes"
                               maxlength="200"
                               placeholder="Ej. Confirmó por WhatsApp / llegó al consultorio / avisó cancelación"
                               class="mt-1 min-h-[44px] w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-white">
                    </label>
                </div>
            </template>

            <div class="flex flex-wrap justify-end gap-2 border-t border-gray-200 pt-3 dark:border-white/10">
                <button type="button" @click="close()"
                        class="btn-touch border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-night-card dark:text-night-text">
                    Cancelar
                </button>
                <button type="submit"
                        :disabled="!canSubmit()"
                        :class="newStatus === 'completed'
                            ? 'bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-50'
                            : 'btn-touch-primary disabled:opacity-50'"
                        class="btn-touch disabled:cursor-not-allowed">
                    <span x-text="newStatus === 'completed' ? '✓ Finalizar cita' : 'Aplicar estado'"></span>
                </button>
            </div>
        </form>
    </div>
</div>
