<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$appt = $appointment;
$label = $statuses[(string) $appt['status']] ?? (string) $appt['status'];
$colorFor = static function (string $status): string {
    return match ($status) {
        'completed' => 'border-green-400 bg-green-50 text-green-900 dark:bg-green-500/15 dark:text-green-200',
        'in_attention' => 'border-amber-400 bg-amber-50 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200',
        'confirmed' => 'border-blue-300 bg-blue-50 text-blue-900 dark:bg-blue-500/15 dark:text-blue-200',
        'rescheduled' => 'border-purple-300 bg-purple-50 text-purple-900 dark:bg-purple-500/15 dark:text-purple-200',
        default => 'border-gold bg-navy text-white',
    };
};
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
            <a href="/agenda/citas/nueva?paciente=<?= (int) $appt['patient_id'] ?>&amp;dentista=<?= (int) $appt['provider_id'] ?>&amp;sillon=<?= (int) $appt['chair_id'] ?>&amp;duracion=<?= (int) $appt['duration_minutes'] ?>"
               class="btn-touch btn-touch-primary">Agendar siguiente</a>
        <?php endif; ?>
        <a href="<?= $e($desde) ?>" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Volver a la agenda</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="grid gap-4 md:grid-cols-2">
    <!-- Datos de la cita -->
    <div class="card p-4">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Datos de la cita</h3>
            <span class="rounded bg-black/5 px-2 py-1 text-xs font-semibold uppercase dark:bg-white/10 <?= $colorFor((string) $appt['status']) ?>"><?= $e($label) ?></span>
        </div>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Paciente</dt>
                <dd class="text-right font-medium"><?= $e($appt['patient_name']) ?><?= $appt['patient_phone'] ? ' · ' . $e($appt['patient_phone']) : '' ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Dentista</dt>
                <dd class="text-right font-medium"><?= $e($appt['provider_name']) ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Sillón</dt>
                <dd class="text-right font-medium"><?= $e($appt['chair_name']) ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Duración</dt>
                <dd class="text-right font-medium"><?= (int) $appt['duration_minutes'] ?> min</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Procedimientos</dt>
                <dd class="text-right font-medium"><?= $e($appt['procedures'] ?? '—') ?></dd>
            </div>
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
                <dd class="text-right font-medium"><?= $e($appt['notes'] ?? '—') ?></dd>
            </div>
        </dl>
    </div>

    <!-- Cambio de estatus -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Estatus</h3>
        <form method="post" action="/agenda/citas/<?= (int) $appt['id'] ?>/estatus" class="space-y-3">
            <?= \Dental\Core\Csrf::field() ?>
            <input type="hidden" name="desde" value="<?= $e($desde) ?>">
            <select name="new_status"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                <?php foreach ($changable as $value): ?>
                    <option value="<?= $e($value) ?>" <?= $value === (string) $appt['status'] ? 'selected' : '' ?>>
                        <?= $e($statuses[$value] ?? $value) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="notes" maxlength="200" placeholder="Motivo (opcional)"
                   class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
            <button type="submit" class="w-full rounded-lg bg-navy px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">
                Aplicar estatus
            </button>
        </form>
        <p class="mt-3 text-xs text-gray-500 dark:text-night-muted">
            El cambio queda registrado con fecha, usuario y motivo.
        </p>
    </div>
</div>

<!-- Reprogramar -->
<div class="card mt-4 p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Reprogramar</h3>
    <form method="post" action="/agenda/citas/<?= (int) $appt['id'] ?>/reprogramar" class="flex flex-wrap items-end gap-3">
        <?= \Dental\Core\Csrf::field() ?>
        <label class="block text-sm font-medium text-gray-700 dark:text-night-text">
            Fecha
            <input type="date" name="fecha" required min="<?= date('Y-m-d') ?>" value="<?= $e(date('Y-m-d', strtotime($appt['starts_at']))) ?>"
                   class="mt-1 rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <label class="block text-sm font-medium text-gray-700 dark:text-night-text">
            Hora
            <input type="time" name="hora" required step="300" value="<?= $e(date('H:i', strtotime($appt['starts_at']))) ?>"
                   class="mt-1 rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
        </label>
        <button type="submit" class="btn-touch btn-touch-primary">Reprogramar</button>
    </form>
    <p class="mt-2 text-xs text-gray-500 dark:text-night-muted">
        La cita quedará con estatus "Reprogramada" y el historial registra de qué hora a qué hora se movió.
        Dura <?= (int) $appt['duration_minutes'] ?> min (se mantiene).
    </p>
</div>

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
        <form method="post" action="/agenda/citas/<?= (int) $appt['id'] ?>/notas" class="mb-4 space-y-2">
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
