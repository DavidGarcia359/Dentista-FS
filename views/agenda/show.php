<?php
use Dental\Support\ColorPalette;

$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$appt = $appointment;
$st = (string) $appt['status'];
$stStyle = ColorPalette::status($st);
$pvStyle = ColorPalette::provider((int) $appt['provider_id'], $providerColors ?? []);
$chStyle = ColorPalette::chair((int) $appt['chair_id'], $chairColors ?? []);
$label = $statuses[$st] ?? $stStyle['label'];
$canManageAppts = ! empty($canManageAppointments);
$canManagePay = ! empty($canManagePayments);
$canViewPay = ! empty($canViewPayments);
$canUpload = ! empty($canUploadFiles);
$estPrice = (float) ($appt['estimated_price'] ?? 0);
$apptPayments = $appointmentPayments ?? [];
$apptAttachments = $appointmentAttachments ?? [];
$pmLabels = $paymentMethods ?? ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'card' => 'Tarjeta'];
$isClosed = in_array($st, ['completed', 'cancelled', 'no_show'], true);
$isPast = strtotime((string) $appt['starts_at']) <= time();
$canReschedule = $canManageAppts && ! $isClosed && ! $isPast;

$diasSemana = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$startTs = strtotime((string) $appt['starts_at']);
$fechaCompleta = $diasSemana[(int) date('w', $startTs)]
    . ' ' . (int) date('j', $startTs)
    . ' de ' . $meses[(int) date('n', $startTs)]
    . ' de ' . date('Y', $startTs);
$horarioText = date('H:i', $startTs) . ' – ' . date('H:i', strtotime((string) $appt['ends_at'])) . ' hrs';

$totalPaid = 0.0;
foreach ($apptPayments as $payRow) {
    $totalPaid += (float) ($payRow['amount'] ?? 0);
}

$closingEvent = null;
if ($isClosed && ! empty($history)) {
    foreach (array_reverse($history) as $ev) {
        if ((string) ($ev['to_status'] ?? '') === $st) {
            $closingEvent = $ev;
            break;
        }
    }
}
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Cita de <?= $e($appt['patient_name']) ?></h1>
        <p class="text-sm text-gray-500 dark:text-night-muted">
            <?= $e(date('d/m/Y', strtotime($appt['starts_at']))) ?> — 
            <?= $e(date('H:i', strtotime($appt['starts_at']))) ?>–<?= $e(date('H:i', strtotime($appt['ends_at']))) ?>
        </p>
        <?php if (! empty($series)): ?>
            <p class="mt-1 inline-block rounded bg-purple-50 px-2 py-1 text-xs font-semibold text-purple-800 dark:bg-purple-500/15 dark:text-purple-200"><?= $e($series) ?></p>
        <?php endif; ?>
        <?php if (($confirmState ?? 'none') !== 'none'): ?>
            <p class="mt-1 text-xs text-gray-500 dark:text-night-muted">
                Confirmación del paciente: hasta <strong class="text-navy dark:text-white"><?= $e($confirmBy) ?></strong>
                (<?= (int) $confirmHours ?> h antes)
                <?php if ($confirmState === 'ok'): ?>
                    <span class="ms-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Confirmada</span>
                <?php elseif ($confirmState === 'late'): ?>
                    <span class="ms-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-500/15 dark:text-red-300">Sin confirmar (plazo vencido)</span>
                <?php else: ?>
                    <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Esperando confirmación</span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </div>
    <div class="flex flex-wrap gap-3">
        <?php if (! empty($waLink)): ?>
            <a href="<?= $e($waLink) ?>" target="_blank" rel="noopener noreferrer"
               class="btn-touch border border-green-300 bg-green-50 text-green-800 hover:border-green-500 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-300">WhatsApp</a>
        <?php endif; ?>
        <?php if ((string) $appt['status'] === 'completed'): ?>
            <a href="/dashboard/agenda/citas/nueva?paciente=<?= (int) $appt['patient_id'] ?>&amp;dentista=<?= (int) $appt['provider_id'] ?>&amp;sillon=<?= (int) $appt['chair_id'] ?>&amp;duracion=<?= (int) $appt['duration_minutes'] ?>"
               class="btn-touch btn-touch-primary">Agendar siguiente</a>
        <?php endif; ?>
        <a href="<?= $e($desde) ?>" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Volver al inicio</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="grid gap-4 md:grid-cols-2">
    <!-- Datos de la cita -->
    <div class="card p-4">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Datos de la cita</h3>
            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold uppercase <?= $stStyle['badge'] ?>">
                <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($stStyle['dot']) ?>"></span>
                <?= $e($label) ?>
            </span>
        </div>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Folio</dt>
                <dd class="text-right font-mono font-semibold text-navy dark:text-gold-light">#<?= (int) $appt['id'] ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Fecha</dt>
                <dd class="text-right font-medium text-navy dark:text-white"><?= $e($fechaCompleta) ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Horario</dt>
                <dd class="text-right font-medium text-navy dark:text-white"><?= $e($horarioText) ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Paciente</dt>
                <dd class="text-right font-medium">
                    <a href="/pacientes/<?= (int) $appt['patient_id'] ?>" class="text-navy underline hover:text-gold dark:text-gold-light">
                        <?= $e($appt['patient_name']) ?>
                    </a><?= $appt['patient_phone'] ? ' · ' . $e($appt['patient_phone']) : '' ?>
                </dd>
            </div>
            <div class="flex items-center justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Dentista</dt>
                <dd class="text-right">
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $pvStyle['badge'] ?>">
                        <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($pvStyle['dot']) ?>"></span>
                        <?= $e($appt['provider_name']) ?>
                    </span>
                </dd>
            </div>
            <div class="flex items-center justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Sillón</dt>
                <dd class="text-right">
                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $chStyle['badge'] ?>">
                        <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($chStyle['dot']) ?>"></span>
                        <?= $e($appt['chair_name']) ?>
                    </span>
                </dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Duración</dt>
                <dd class="text-right font-medium"><?= (int) $appt['duration_minutes'] ?> min</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Procedimientos</dt>
                <dd class="text-right font-medium"><?= $e($appt['procedures'] ?: '—') ?></dd>
            </div>
            <?php if ($canViewPay && $totalPaid > 0): ?>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Total cobrado</dt>
                    <dd class="text-right font-bold text-emerald-700 dark:text-emerald-300">
                        $<?= number_format($totalPaid, 2) ?> MXN
                    </dd>
                </div>
            <?php elseif ($estPrice > 0): ?>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Costo estimado</dt>
                    <dd class="text-right font-medium">$<?= number_format($estPrice, 2) ?> MXN</dd>
                </div>
            <?php endif; ?>
            <?php if (! empty($appt['treatment_plan_id'])): ?>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Presupuesto</dt>
                    <dd class="text-right font-medium">
                        <a href="/pacientes/<?= (int) $appt['patient_id'] ?>/presupuestos" class="text-navy underline hover:text-gold dark:text-gold-light">
                            #<?= (int) $appt['treatment_plan_id'] ?>
                        </a>
                    </dd>
                </div>
            <?php endif; ?>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Notas</dt>
                <dd class="text-right font-medium"><?= $e($appt['notes'] ?: '—') ?></dd>
            </div>
        </dl>
    </div>

    <?php if ($isClosed): ?>
    <!-- Resumen de cierre (solo lectura: el estatus queda bloqueado una vez cerrada) -->
    <div class="card flex flex-col justify-between p-4">
        <div>
            <div class="mb-3 flex items-center justify-between gap-2">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Resumen de cierre</h3>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold uppercase <?= $stStyle['badge'] ?>">
                    <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($stStyle['dot']) ?>"></span>
                    <?= $e($label) ?>
                </span>
            </div>

            <div class="rounded-xl border border-gray-200 bg-gray-50 p-3.5 text-sm dark:border-white/10 dark:bg-night-elevated">
                <p class="font-medium text-navy dark:text-white">
                    <?php if ($st === 'completed'): ?>
                        Esta cita fue finalizada y cerrada correctamente.
                    <?php elseif ($st === 'no_show'): ?>
                        El paciente no asistió a esta cita.
                    <?php else: ?>
                        Esta cita fue cancelada y cerrada.
                    <?php endif; ?>
                </p>
                <p class="mt-1 text-xs text-gray-500 dark:text-night-muted">
                    Una vez cerrada, el estatus y el horario quedan protegidos para mantener intacto el historial clínico y de auditoría.
                </p>

                <dl class="mt-3 space-y-1.5 border-t border-gray-200 pt-3 text-xs dark:border-white/10">
                    <?php if ($closingEvent !== null): ?>
                        <div class="flex justify-between gap-2">
                            <dt class="text-gray-500 dark:text-night-muted">Fecha de cierre</dt>
                            <dd class="font-semibold text-navy dark:text-white">
                                <?= $e(date('d/m/Y H:i', strtotime((string) $closingEvent['created_at']))) ?>
                            </dd>
                        </div>
                        <?php if (! empty($closingEvent['user_name'])): ?>
                            <div class="flex justify-between gap-2">
                                <dt class="text-gray-500 dark:text-night-muted">Registrado por</dt>
                                <dd class="font-semibold text-navy dark:text-white"><?= $e($closingEvent['user_name']) ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if (! empty($closingEvent['notes'])): ?>
                            <div class="flex justify-between gap-2">
                                <dt class="text-gray-500 dark:text-night-muted">Detalle</dt>
                                <dd class="text-right font-medium text-gray-700 dark:text-night-text"><?= $e($closingEvent['notes']) ?></dd>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($canViewPay && $apptPayments !== []): ?>
                        <div class="flex justify-between gap-2">
                            <dt class="text-gray-500 dark:text-night-muted">Pagos registrados</dt>
                            <dd class="font-bold text-emerald-700 dark:text-emerald-300">
                                <?= count($apptPayments) ?> · $<?= number_format($totalPaid, 2) ?> MXN
                            </dd>
                        </div>
                    <?php endif; ?>
                    <div class="flex justify-between gap-2">
                        <dt class="text-gray-500 dark:text-night-muted">Archivos adjuntos</dt>
                        <dd class="font-semibold text-navy dark:text-white"><?= count($apptAttachments) ?></dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            <?php if ($canManageAppts): ?>
                <a href="/dashboard/agenda/citas/nueva?paciente=<?= (int) $appt['patient_id'] ?>&amp;dentista=<?= (int) $appt['provider_id'] ?>&amp;sillon=<?= (int) $appt['chair_id'] ?>&amp;duracion=<?= (int) $appt['duration_minutes'] ?>"
                   class="btn-touch btn-touch-primary flex-1 text-sm">
                    <?= $st === 'completed' ? '+ Agendar siguiente cita' : '+ Agendar nueva cita' ?>
                </a>
            <?php endif; ?>
            <a href="/pacientes/<?= (int) $appt['patient_id'] ?>"
               class="btn-touch border border-gray-300 bg-white text-sm text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-gold-light">
                Ver expediente
            </a>
        </div>
    </div>
    <?php elseif ($canManageAppts): ?>
    <!-- Cambio de estatus / cierre con pago, nota y adjuntos -->
    <?php
    $defaultNext = match ($st) {
        'scheduled', 'rescheduled' => 'confirmed',
        'confirmed' => 'in_attention',
        'in_attention' => 'completed',
        default => $st,
    };
    if (! in_array($defaultNext, $changable, true)) {
        $defaultNext = 'confirmed';
    }
    ?>
    <div class="card p-4"
         x-data="{
             selStatus: '<?= $e($defaultNext) ?>',
             payMethod: '<?= $canManagePay ? 'cash' : 'none' ?>',
             payAmount: '<?= $estPrice > 0 ? number_format($estPrice, 2, '.', '') : '' ?>'
         }">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Estatus y cierre</h3>
        <form method="post" action="/dashboard/agenda/citas/<?= (int) $appt['id'] ?>/estatus" enctype="multipart/form-data" class="space-y-3">
            <?= \Dental\Core\Csrf::field() ?>
            <input type="hidden" name="desde" value="<?= $e($desde) ?>">
            <select name="new_status"
                    x-model="selStatus"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                <?php foreach ($changable as $value): ?>
                    <option value="<?= $e($value) ?>">
                        <?= $e($statuses[$value] ?? $value) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <template x-if="selStatus === 'completed'">
                <div class="space-y-3 rounded-xl border border-emerald-300/60 bg-emerald-50/40 p-3 dark:border-emerald-400/25 dark:bg-emerald-500/5">
                    <?php if ($canManagePay): ?>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-navy dark:text-white">1. ¿Con qué pagó?</label>
                            <select name="payment_method" x-model="payMethod"
                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                                <option value="cash">Efectivo</option>
                                <option value="transfer">Transferencia</option>
                                <option value="card">Tarjeta</option>
                                <option value="none">Sin cobro ahora</option>
                            </select>
                        </div>
                        <div x-show="payMethod !== 'none'">
                            <label class="mb-1 block text-xs font-semibold text-navy dark:text-white">2. ¿Cuánto pagó? ($ MXN) *</label>
                            <input type="number" name="payment_amount" x-model="payAmount" min="0.01" max="1000000" step="0.01"
                                   :required="payMethod !== 'none'" placeholder="Ej. 500.00"
                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold dark:border-white/15 dark:bg-night-card dark:text-white">
                        </div>
                    <?php endif; ?>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-navy dark:text-white">
                            <?= ! empty($canWriteNotes) ? '3. Nota clínica / observaciones' : 'Nota de cierre (opcional)' ?>
                        </label>
                        <textarea name="notes" rows="2" maxlength="<?= ! empty($canWriteNotes) ? '4000' : '200' ?>"
                                  placeholder="Observaciones de la visita…"
                                  class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white"></textarea>
                    </div>

                    <?php if ($canUpload): ?>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-navy dark:text-white">4. Imagen o documento PDF (opcional)</label>
                            <input type="file" name="files[]" multiple
                                   accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf"
                                   class="w-full rounded-lg border border-dashed border-gray-300 px-2.5 py-2 text-xs file:mr-2 file:rounded file:border-0 file:bg-navy file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white dark:border-white/20 dark:bg-night-card dark:text-white">
                        </div>
                    <?php endif; ?>
                </div>
            </template>

            <template x-if="selStatus !== 'completed'">
                <input type="text" name="notes" maxlength="200" placeholder="Motivo (opcional)"
                       class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
            </template>

            <button type="submit"
                    :class="selStatus === 'completed' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-navy hover:opacity-90'"
                    class="w-full rounded-lg px-4 py-2.5 text-sm font-semibold text-white transition">
                <span x-text="selStatus === 'completed' ? '✓ Finalizar cita' : 'Aplicar estatus'"></span>
            </button>
        </form>
        <p class="mt-3 text-xs text-gray-500 dark:text-night-muted">
            El cambio queda registrado con fecha, usuario y motivo en la bitácora.
        </p>
    </div>
    <?php endif; ?>
</div>

<?php if ($canReschedule): ?>
<!-- Reprogramar (solo citas activas con fecha y hora futura) -->
<?php
$resDate = $rescheduleDate ?? max(date('Y-m-d'), date('Y-m-d', strtotime($appt['starts_at'])));
$resHora = date('H:i', strtotime($appt['starts_at']));
$resTimeline = $rescheduleTimeline ?? ['closed' => false, 'slots' => []];
?>
<div class="card mt-4 p-4"
     x-data="rescheduleBoard({
         appointmentId: <?= (int) $appt['id'] ?>,
         providerId: '<?= (int) $appt['provider_id'] ?>',
         chairId: '<?= (int) $appt['chair_id'] ?>',
         durationMinutes: <?= max(15, (int) $appt['duration_minutes']) ?>,
         minDate: '<?= date('Y-m-d') ?>',
         origDate: '<?= $e(date('Y-m-d', strtotime($appt['starts_at']))) ?>',
         origHora: '<?= $e($resHora) ?>',
         fecha: '<?= $e($resDate) ?>',
         hora: '<?= $e($resHora) ?>',
         initialClosed: <?= ! empty($resTimeline['closed']) ? 'true' : 'false' ?>,
         initialSlots: <?= $e(json_encode($resTimeline['slots'] ?? [], JSON_UNESCAPED_UNICODE)) ?>
     })">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Reprogramar</h3>
        <span class="rounded-full bg-navy/10 px-2.5 py-0.5 text-xs font-medium text-navy dark:bg-gold/15 dark:text-gold-light">
            Dura <?= (int) $appt['duration_minutes'] ?> min · Sillón <?= $e($appt['chair_name'] ?? '') ?>
        </span>
    </div>

    <form method="post" action="/dashboard/agenda/citas/<?= (int) $appt['id'] ?>/reprogramar" @submit="if (!canSubmit()) { $event.preventDefault(); }" class="space-y-4">
        <?= \Dental\Core\Csrf::field() ?>
        <input type="hidden" name="hora" :value="hora">

        <!-- Selector rápido de fecha (calendario + recorrer día por botón) -->
        <div class="space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label for="reprogramar-fecha" class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha</label>
                <span class="text-xs font-semibold text-navy dark:text-gold-light" x-text="formatDateLabel(fecha)"></span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        @click="stepDay(-1)"
                        :disabled="fecha <= minDate || loading"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold disabled:cursor-not-allowed disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    &larr; Día ant.
                </button>

                <input id="reprogramar-fecha"
                       type="date"
                       name="fecha"
                       required
                       min="<?= date('Y-m-d') ?>"
                       x-model="fecha"
                       @change="loadTimeline()"
                       class="min-h-[44px] flex-1 min-w-[150px] rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-white">

                <button type="button"
                        @click="stepDay(1)"
                        :disabled="loading"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold disabled:cursor-not-allowed disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    Sig. día &rarr;
                </button>

                <button type="button"
                        x-show="fecha !== minDate"
                        x-cloak
                        @click="fecha = minDate; loadTimeline()"
                        :disabled="loading"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-navy/40 bg-gold/10 px-3 py-2 text-sm font-semibold text-navy transition hover:bg-gold/20 dark:border-gold/40 dark:text-gold-light">
                    Hoy
                </button>
            </div>
        </div>

        <!-- Cuadro visual de horarios y horas muertas -->
        <div class="space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm font-semibold text-navy dark:text-white">Agenda del día (bloques de 30 min)</span>
                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-night-muted">
                    <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-full border border-gray-300 bg-white"></span> Libre</span>
                    <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-full border border-blue-400 bg-blue-100"></span> Cita</span>
                    <span class="inline-flex items-center gap-1"><span class="h-3 w-3 rounded-full border border-gray-400 bg-gray-200"></span> Ocupado</span>
                </div>
            </div>

            <div x-show="loading" x-cloak class="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-4 text-center text-sm text-gray-500 dark:border-white/15 dark:bg-night-elevated dark:text-night-muted">
                Cargando horarios disponibles…
            </div>

            <template x-if="!loading && closed">
                <p class="rounded-xl bg-amber-50 px-4 py-4 text-center text-sm font-medium text-amber-800 dark:bg-amber-500/15 dark:text-amber-200">
                    El consultorio está cerrado en esta fecha. Recorre al siguiente día para ver horarios disponibles.
                </p>
            </template>

            <template x-if="!loading && !closed && slots.length > 0">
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
                                        :disabled="slot.state !== 'free'"
                                        @click="tapSlot(idx)"
                                        :class="slot.state === 'free' ? 'cursor-pointer' : 'cursor-not-allowed'"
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
                </div>
            </template>
        </div>

        <div class="flex flex-col gap-3 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/5">
            <div class="text-sm">
                <template x-if="!closed && hora">
                    <span class="font-semibold text-navy dark:text-white">
                        <span x-text="isSameSlot() ? 'Horario actual:' : 'Nuevo horario:'"></span>
                        <span x-text="formatDateLabel(fecha)"></span> ·
                        <span x-text="hora + '–' + addMinutes(hora, durationMinutes)"></span>
                        (<span x-text="durationMinutes + ' min'"></span>)
                    </span>
                </template>
                <template x-if="closed || !hora">
                    <span class="text-xs text-gray-500 dark:text-night-muted">
                        Toca un horario libre de inicio (requiere <span x-text="blocksNeeded"></span> <span x-text="blocksNeeded === 1 ? 'bloque libre' : 'bloques libres seguidos'"></span>).
                    </span>
                </template>
            </div>

            <button type="submit"
                    :disabled="!canSubmit()"
                    class="btn-touch btn-touch-primary shrink-0 disabled:cursor-not-allowed disabled:opacity-50">
                Reprogramar
            </button>
        </div>
    </form>

    <p class="mt-2 text-xs text-gray-500 dark:text-night-muted">
        La cita quedará con estatus "Reprogramada" y el historial registra de qué hora a qué hora se movió.
        Dura <?= (int) $appt['duration_minutes'] ?> min (se mantiene).
    </p>
</div>

<script>
    window.rescheduleBoard = function (cfg) {
        return {
            appointmentId: cfg.appointmentId,
            providerId: cfg.providerId,
            chairId: cfg.chairId,
            durationMinutes: cfg.durationMinutes || 30,
            blocksNeeded: Math.max(1, Math.ceil((cfg.durationMinutes || 30) / 30)),
            minDate: cfg.minDate,
            origDate: cfg.origDate,
            origHora: cfg.origHora,
            fecha: cfg.fecha,
            hora: cfg.hora,
            closed: !!cfg.initialClosed,
            slots: cfg.initialSlots || [],
            startIdx: null,
            endIdx: null,
            rangeError: '',
            loading: false,
            init() {
                this.syncFromHora();
            },
            parseLocalDate(iso) {
                const parts = String(iso || '').split('-').map(Number);
                if (parts.length !== 3) return null;
                return new Date(parts[0], parts[1] - 1, parts[2]);
            },
            toIsoDate(d) {
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return y + '-' + m + '-' + day;
            },
            formatDateLabel(iso) {
                const d = this.parseLocalDate(iso);
                if (!d) return iso || '';
                const days = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
                const dd = String(d.getDate()).padStart(2, '0');
                const mm = String(d.getMonth() + 1).padStart(2, '0');
                return days[d.getDay()] + ' ' + dd + '/' + mm + '/' + d.getFullYear();
            },
            addMinutes(hhmm, mins) {
                const p = String(hhmm || '').split(':').map(Number);
                if (p.length !== 2) return '';
                const total = p[0] * 60 + p[1] + mins;
                const h = Math.floor(total / 60) % 24;
                const m = total % 60;
                return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
            },
            stepDay(delta) {
                const d = this.parseLocalDate(this.fecha || this.minDate);
                if (!d) return;
                d.setDate(d.getDate() + delta);
                const next = this.toIsoDate(d);
                this.fecha = next < this.minDate ? this.minDate : next;
                this.loadTimeline();
            },
            async loadTimeline() {
                this.rangeError = '';
                this.startIdx = null;
                this.endIdx = null;
                if (this.fecha && this.fecha < this.minDate) {
                    this.fecha = this.minDate;
                }
                if (!this.fecha) return;
                this.loading = true;
                try {
                    const url = '/dashboard/agenda/timeline?fecha=' + encodeURIComponent(this.fecha)
                        + '&dentista=' + encodeURIComponent(this.providerId)
                        + '&sillon=' + encodeURIComponent(this.chairId)
                        + '&excluir=' + encodeURIComponent(this.appointmentId);
                    const res = await fetch(url);
                    if (!res.ok) return;
                    const data = await res.json();
                    this.closed = !!data.closed;
                    this.slots = data.slots || [];
                    this.syncFromHora();
                } finally {
                    this.loading = false;
                }
            },
            canFitFrom(idx) {
                if (idx < 0 || idx + this.blocksNeeded > this.slots.length) return false;
                for (let i = idx; i < idx + this.blocksNeeded; i++) {
                    if (!this.slots[i] || this.slots[i].state !== 'free') return false;
                }
                return true;
            },
            syncFromHora() {
                this.startIdx = null;
                this.endIdx = null;
                if (this.closed || !this.slots.length) {
                    this.hora = '';
                    return;
                }
                if (this.hora) {
                    const idx = this.slots.findIndex(s => s.start === this.hora);
                    if (idx !== -1 && this.canFitFrom(idx)) {
                        this.startIdx = idx;
                        this.endIdx = idx + this.blocksNeeded - 1;
                        return;
                    }
                }
                // Si se cambió de día y la hora previa está ocupada, elegir el primer espacio libre o pedir selección manual.
                const firstFree = this.slots.findIndex((s, idx) => this.canFitFrom(idx));
                if (firstFree !== -1) {
                    this.startIdx = firstFree;
                    this.endIdx = firstFree + this.blocksNeeded - 1;
                    this.hora = this.slots[firstFree].start;
                } else {
                    this.hora = '';
                    this.rangeError = 'No hay un espacio continuo de ' + this.durationMinutes + ' min en esta fecha. Libera una hora muerta o cambia de día.';
                }
            },
            tapSlot(idx) {
                const slot = this.slots[idx];
                if (!slot || slot.state !== 'free') return;
                this.rangeError = '';
                if (!this.canFitFrom(idx)) {
                    this.rangeError = 'La cita dura ' + this.durationMinutes + ' min (' + this.blocksNeeded + ' bloques seguidos) y no cabe desde las ' + slot.start + '. Libera una hora muerta o elige otro horario.';
                    return;
                }
                this.startIdx = idx;
                this.endIdx = idx + this.blocksNeeded - 1;
                this.hora = slot.start;
            },
            isSelected(idx) {
                return this.startIdx !== null && this.endIdx !== null && idx >= this.startIdx && idx <= this.endIdx;
            },
            isSameSlot() {
                return this.fecha === this.origDate && this.hora === this.origHora;
            },
            canSubmit() {
                return !this.loading && !this.closed && !!this.hora && this.rangeError === '';
            },
            async releaseDeadSlot(slot) {
                const tokenInput = document.querySelector('input[name="_token"]');
                const body = new URLSearchParams({
                    _token: tokenInput ? tokenInput.value : '',
                    date: this.fecha,
                    provider_id: this.providerId,
                    chair_id: this.chairId,
                    exclude_appointment_id: String(this.appointmentId),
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
                this.syncFromHora();
            }
        };
    }
</script>
<?php endif; ?>

<!-- Historial de cambios -->
<div class="card mt-4 p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Historial de cambios</h3>
    <?php if ($history === []): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin cambios registrados.</p>
    <?php else: ?>
        <ol class="space-y-1 text-sm">
            <?php foreach ($history as $event): ?>
                <li class="flex flex-wrap items-baseline gap-x-2">
                    <span class="font-medium text-navy dark:text-white">
                        <?= $e(date('d/m H:i', strtotime((string) $event['created_at']))) ?>
                    </span>
                    <?php if (! empty($event['user_name'])): ?>
                        <span class="text-xs text-gray-500 dark:text-night-muted">· <?= $e($event['user_name']) ?></span>
                    <?php endif; ?>
                    <span class="text-gray-700 dark:text-gray-300">
                        → <?= $e($statuses[(string) $event['to_status']] ?? (string) $event['to_status']) ?>
                    </span>
                    <?php if (! empty($event['notes'])): ?>
                        <span class="text-xs text-gray-400 dark:text-night-muted">(<?= $e($event['notes']) ?>)</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</div>

<?php if ($canWriteNotes || $clinicalNotes !== []): ?>
<!-- Notas de evolución: registro clínico (permiso medical_history) -->
<div class="card mt-4 p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Notas de evolución</h3>

    <?php if ($canWriteNotes): ?>
        <form method="post" action="/dashboard/agenda/citas/<?= (int) $appt['id'] ?>/notas" class="mb-4 space-y-2">
            <?= \Dental\Core\Csrf::field() ?>
            <textarea name="body" rows="3" maxlength="4000" required
                      placeholder="Evolución, hallazgos, indicaciones…"
                      class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"></textarea>
            <button type="submit" class="btn-touch btn-touch-primary">Guardar nota</button>
        </form>
    <?php endif; ?>

    <?php if ($clinicalNotes === []): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin notas de evolución.</p>
    <?php else: ?>
        <ul class="space-y-3">
            <?php foreach ($clinicalNotes as $note): ?>
                <li class="rounded-lg border border-gray-200 p-3 text-sm dark:border-white/10">
                    <p class="mb-1 flex flex-wrap items-baseline gap-x-2 text-xs text-gray-500 dark:text-night-muted">
                        <span class="font-semibold text-navy dark:text-white"><?= $e(date('d/m/Y H:i', strtotime((string) $note['created_at']))) ?></span>
                        <?php if (! empty($note['user_name'])): ?>
                            <span>· <?= $e($note['user_name']) ?></span>
                        <?php endif; ?>
                    </p>
                    <p class="whitespace-pre-wrap text-gray-700 dark:text-gray-300"><?= $e($note['body']) ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($canViewPay && $apptPayments !== []): ?>
<!-- Pagos registrados en esta cita -->
<div class="card mt-4 p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Pagos de esta cita</h3>
    <ul class="space-y-2 text-sm">
        <?php foreach ($apptPayments as $pay): ?>
            <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50/50 px-3 py-2.5 dark:border-emerald-500/25 dark:bg-emerald-500/10">
                <div class="min-w-0">
                    <span class="font-bold text-emerald-800 dark:text-emerald-200">$<?= number_format((float) $pay['amount'], 2) ?> MXN</span>
                    <span class="ml-2 rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-navy dark:bg-night-elevated dark:text-gold-light">
                        <?= $e($pmLabels[(string) $pay['method']] ?? (string) $pay['method']) ?>
                    </span>
                    <span class="ml-2 text-xs text-gray-500 dark:text-night-muted">
                        <?= $e(date('d/m/Y H:i', strtotime((string) $pay['received_at']))) ?>
                        <?php if (! empty($pay['user_name'])): ?> · <?= $e($pay['user_name']) ?><?php endif; ?>
                    </span>
                    <?php if (! empty($pay['notes'])): ?>
                        <p class="mt-0.5 text-xs text-gray-600 dark:text-night-muted"><?= $e($pay['notes']) ?></p>
                    <?php endif; ?>
                </div>
                <a href="/reportes/ingresos/<?= (int) $pay['id'] ?>/recibo" target="_blank" rel="noopener noreferrer"
                   class="shrink-0 rounded-lg border border-navy/30 bg-white px-3 py-1.5 text-xs font-semibold text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-gold-light">
                    Ver recibo
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php if ($canUpload || $apptAttachments !== []): ?>
<!-- Fotos y documentos PDF de esta cita (radiografías, avances de brackets, etc.) -->
<div class="card mt-4 p-4">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Fotos y documentos de esta cita</h3>
            <p class="text-xs text-gray-500 dark:text-night-muted">Radiografías, fotos de avance de brackets o PDFs. También quedan en el expediente del paciente.</p>
        </div>
        <a href="/pacientes/<?= (int) $appt['patient_id'] ?>"
           class="text-xs font-medium text-navy underline hover:text-gold dark:text-gold-light">
            Ver expediente completo &rarr;
        </a>
    </div>

    <?php if ($canUpload): ?>
        <form method="post" action="/pacientes/<?= (int) $appt['patient_id'] ?>/archivos" enctype="multipart/form-data"
              class="mb-4 flex flex-wrap items-end gap-3">
            <?= \Dental\Core\Csrf::field() ?>
            <input type="hidden" name="appointment_id" value="<?= (int) $appt['id'] ?>">
            <input type="hidden" name="desde" value="/dashboard/agenda/citas/<?= (int) $appt['id'] ?>">
            <label class="block flex-1 min-w-[200px]">
                <span class="text-xs font-medium text-gray-700 dark:text-night-text">Agregar foto o PDF a esta cita</span>
                <input type="file" name="files[]" multiple required
                       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm file:mr-3 file:rounded file:border-0 file:bg-navy file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:opacity-90 dark:border-white/15 dark:bg-night-card dark:text-white">
            </label>
            <button type="submit" class="btn-touch btn-touch-primary">Subir archivo</button>
        </form>
    <?php endif; ?>

    <?php if ($apptAttachments === []): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin archivos adjuntos en esta cita.</p>
    <?php else: ?>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($apptAttachments as $file):
                $isImg = str_starts_with((string) $file['mime'], 'image/');
                $viewUrl = '/pacientes/' . (int) $appt['patient_id'] . '/archivos/' . (int) $file['id'] . '?ver=1';
                $dlUrl = '/pacientes/' . (int) $appt['patient_id'] . '/archivos/' . (int) $file['id'];
            ?>
                <div class="flex flex-col justify-between overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-night-elevated">
                    <?php if ($isImg): ?>
                        <a href="<?= $e($viewUrl) ?>" target="_blank" rel="noopener noreferrer" class="block bg-black/5 dark:bg-black/30">
                            <img src="<?= $e($viewUrl) ?>" alt="<?= $e($file['original_name']) ?>"
                                 class="h-36 w-full object-cover transition hover:opacity-90">
                        </a>
                    <?php else: ?>
                        <a href="<?= $e($viewUrl) ?>" target="_blank" rel="noopener noreferrer"
                           class="flex h-36 flex-col items-center justify-center gap-1 bg-red-50/70 text-red-700 transition hover:bg-red-100/70 dark:bg-red-500/10 dark:text-red-300">
                            <span class="rounded-lg bg-red-600 px-2.5 py-1 text-xs font-bold text-white">PDF</span>
                            <span class="text-xs font-medium">Abrir documento</span>
                        </a>
                    <?php endif; ?>
                    <div class="flex items-center justify-between gap-2 p-2.5 text-xs">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-navy dark:text-white"><?= $e($file['original_name']) ?></p>
                            <p class="text-[11px] text-gray-500 dark:text-night-muted">
                                <?= number_format(max(1, (int) $file['size'] / 1024), 0) ?> KB
                                <?php if (! empty($file['created_at'])): ?> · <?= $e(date('d/m/Y H:i', strtotime((string) $file['created_at']))) ?><?php endif; ?>
                            </p>
                        </div>
                        <a href="<?= $e($dlUrl) ?>" hx-boost="false"
                           class="shrink-0 font-semibold text-navy underline hover:text-gold dark:text-gold-light">Descargar</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
