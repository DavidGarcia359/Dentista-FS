<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$p = $patient;
$h = $history;
$boolLabel = static function (mixed $v): string {
    return match (true) {
        $v === null || $v === '' => 'Desconocido',
        filter_var($v, FILTER_VALIDATE_BOOLEAN) => 'Sí',
        default => 'No',
    };
};
$sel = static function (mixed $v, string $want): string {
    if ($want === '') {
        return ($v === null || $v === '') ? 'selected' : '';
    }
    if ($v === null || $v === '') {
        return '';
    }

    return filter_var($v, FILTER_VALIDATE_BOOLEAN) === ($want === '1') ? 'selected' : '';
};
$val = static fn (string $key, mixed $default = '') => $h[$key] ?? $default;
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Ficha de <?= $e($p['first_name'] . ' ' . $p['last_name']) ?></h1>
        <p class="text-sm text-gray-500 dark:text-night-muted">Teléfono: <?= $e($p['phone']) ?></p>
    </div>
    <div class="flex flex-wrap gap-3">
        <?php if (! empty($canManagePatients) && $user !== null): ?>
            <a href="/pacientes/<?= (int) $p['id'] ?>/editar"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Editar datos</a>
        <?php endif; ?>
        <?php if (! empty($canPlans)): ?>
            <a href="/pacientes/<?= (int) $p['id'] ?>/presupuestos"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Presupuestos</a>
        <?php endif; ?>
        <a href="/pacientes" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Volver</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<!-- Datos de contacto -->
<div class="card p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Datos del paciente</h3>
    <dl class="space-y-2 text-sm">
        <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
            <dt class="shrink-0 text-gray-500 dark:text-night-muted">Nombre completo</dt>
            <dd class="min-w-0 break-words text-left font-medium sm:text-right"><?= $e($p['first_name'] . ' ' . $p['last_name']) ?></dd>
        </div>
        <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
            <dt class="shrink-0 text-gray-500 dark:text-night-muted">Teléfono</dt>
            <dd class="min-w-0 break-words text-left font-medium sm:text-right"><?= $e($p['phone']) ?></dd>
        </div>
        <?php if (! empty($canFull)): ?>
            <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                <dt class="shrink-0 text-gray-500 dark:text-night-muted">Correo</dt>
                <dd class="min-w-0 break-words text-left font-medium sm:text-right"><?= $e($p['email'] ?? '—') ?></dd>
            </div>
            <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                <dt class="shrink-0 text-gray-500 dark:text-night-muted">Fecha de nacimiento</dt>
                <dd class="min-w-0 break-words text-left font-medium sm:text-right"><?= $e($p['birth_date'] ?? '—') ?></dd>
            </div>
            <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                <dt class="shrink-0 text-gray-500 dark:text-night-muted">Referido por</dt>
                <dd class="min-w-0 break-words text-left font-medium sm:text-right"><?= $e($p['referred_by'] ?? '—') ?></dd>
            </div>
            <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                <dt class="shrink-0 text-gray-500 dark:text-night-muted">Notas</dt>
                <dd class="min-w-0 break-words text-left font-medium sm:text-right"><?= $e($p['notes'] ?? '—') ?></dd>
            </div>
        <?php endif; ?>
    </dl>
</div>

<?php if (! empty($canHistory)): ?>
<div class="card mt-4 p-4">
    <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Historia clínica</h3>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Enfermedades, alergias, medicamentos y hábitos. Un solo registro por paciente.
    </p>

    <?php if ($history === null && empty($canEditHistory)): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin historia clínica registrada.</p>
    <?php endif; ?>

    <?php if (! empty($canEditHistory)): ?>
        <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/historia" class="space-y-4">
            <?= \Dental\Core\Csrf::field() ?>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Enfermedades / antecedentes patológicos</span>
                <textarea name="pathological_history" rows="2" maxlength="2000"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"><?= $e($val('pathological_history')) ?></textarea>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Alergias</span>
                <textarea name="allergies" rows="2" maxlength="2000"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"><?= $e($val('allergies')) ?></textarea>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Medicamentos que toma</span>
                <textarea name="medications" rows="2" maxlength="2000"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"><?= $e($val('medications')) ?></textarea>
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">¿Embarazada?</span>
                    <select name="pregnancy"
                            class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        <option value="" <?= $sel($h['pregnancy'] ?? null, '') ?>>Desconocido</option>
                        <option value="1" <?= $sel($h['pregnancy'] ?? null, '1') ?>>Sí</option>
                        <option value="0" <?= $sel($h['pregnancy'] ?? null, '0') ?>>No</option>
                    </select>
                </label>

                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">¿Fuma?</span>
                    <select name="smoking"
                            class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        <option value="" <?= $sel($h['smoking'] ?? null, '') ?>>Desconocido</option>
                        <option value="1" <?= $sel($h['smoking'] ?? null, '1') ?>>Sí</option>
                        <option value="0" <?= $sel($h['smoking'] ?? null, '0') ?>>No</option>
                    </select>
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Observaciones dentales</span>
                <textarea name="dental_observations" rows="2" maxlength="2000"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"><?= $e($val('dental_observations')) ?></textarea>
            </label>

            <button type="submit" class="btn-touch btn-touch-primary">Guardar historia clínica</button>
        </form>
    <?php else: ?>
        <?php if ($history === null): ?>
            <p class="text-sm text-gray-500 dark:text-night-muted">Sin historia clínica registrada.</p>
        <?php else: ?>
            <dl class="space-y-2 text-sm">
                <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Enfermedades</dt>
                    <dd class="text-right font-medium"><?= $e($history['pathological_history'] ?? '—') ?></dd>
                </div>
                <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Alergias</dt>
                    <dd class="text-right font-medium"><?= $e($history['allergies'] ?? '—') ?></dd>
                </div>
                <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Medicamentos</dt>
                    <dd class="text-right font-medium"><?= $e($history['medications'] ?? '—') ?></dd>
                </div>
                <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Embarazada</dt>
                    <dd class="text-right font-medium"><?= $e($boolLabel($history['pregnancy'] ?? null)) ?></dd>
                </div>
                <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Fuma</dt>
                    <dd class="text-right font-medium"><?= $e($boolLabel($history['smoking'] ?? null)) ?></dd>
                </div>
                <div class="flex flex-col gap-0.5 sm:flex-row sm:justify-between sm:gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Observaciones dentales</dt>
                    <dd class="text-right font-medium"><?= $e($history['dental_observations'] ?? '—') ?></dd>
                </div>
            </dl>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Adjuntos: fotos, radiografías y PDFs (fuera de /public) -->
<div class="card mt-4 p-4">
    <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Archivos adjuntos</h3>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Fotos, radiografías o PDFs. Máx. 10 MB por archivo (JPG, PNG, GIF, WEBP, PDF).
    </p>

    <?php if (! empty($canUploadFiles)): ?>
        <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/archivos" enctype="multipart/form-data" class="mb-4 flex flex-wrap items-end gap-3">
            <?= \Dental\Core\Csrf::field() ?>
            <label class="block flex-1 min-w-[200px]">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Seleccionar archivos</span>
                <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm file:mr-3 file:rounded file:border-0 file:bg-navy file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-white hover:file:opacity-90 dark:border-white/15 dark:bg-night-card dark:text-white">
            </label>
            <button type="submit" class="btn-touch btn-touch-primary">Subir</button>
        </form>
    <?php endif; ?>

    <?php if ($attachments === []): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin archivos adjuntos.</p>
    <?php else: ?>
        <ul class="space-y-2">
            <?php foreach ($attachments as $a): ?>
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-white/10">
                    <div class="min-w-0">
                        <a href="/pacientes/<?= (int) $p['id'] ?>/archivos/<?= (int) $a['id'] ?>?ver=1"
                           target="_blank" rel="noopener noreferrer"
                           class="font-medium text-navy underline hover:text-gold dark:text-gold-light"><?= $e($a['original_name']) ?></a>
                        <p class="text-xs text-gray-500 dark:text-night-muted">
                            <?= $e($a['mime']) ?> · <?= number_format(max(1, (int) $a['size'] / 1024), 0) ?> KB
                            <?php if (! empty($a['uploader_name'])): ?> · <?= $e($a['uploader_name']) ?><?php endif; ?>
                            <?php if (! empty($a['created_at'])): ?> · <?= $e(date('d/m/Y H:i', strtotime((string) $a['created_at']))) ?><?php endif; ?>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="/pacientes/<?= (int) $p['id'] ?>/archivos/<?= (int) $a['id'] ?>" hx-boost="false"
                           class="text-xs font-medium text-navy underline hover:text-gold dark:text-gold-light">Descargar</a>
                        <?php if (! empty($canUploadFiles)): ?>
                            <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/archivos/<?= (int) $a['id'] ?>/eliminar" class="inline"
                                  onsubmit="return confirm('¿Eliminar este archivo?')">
                                <?= \Dental\Core\Csrf::field() ?>
                                <button type="submit" class="font-medium text-red-600 underline hover:text-red-800 dark:text-red-400">Eliminar</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<!-- Aviso de privacidad y consentimiento (Fase 3) -->
<?php if (! empty($privacyNotice) || ! empty($canConsent)): ?>
<div class="card mt-4 p-4">
    <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Privacidad y consentimiento</h3>

    <?php if (! empty($privacyNotice)): ?>
        <div class="mb-3 rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700 dark:border-white/10 dark:bg-night-elevated dark:text-night-text">
            <?= nl2br(htmlspecialchars((string) $privacyNotice, ENT_QUOTES)) ?>
        </div>
    <?php endif; ?>

    <?php if (! empty($privacyAgreedAt)): ?>
        <p class="mb-1 text-xs text-green-700 dark:text-green-400">
            Aviso de privacidad aceptado: <?= $e(date('d/m/Y H:i', strtotime((string) $privacyAgreedAt))) ?>
        </p>
    <?php endif; ?>
    <?php if (! empty($consentAgreedAt)): ?>
        <p class="mb-1 text-xs text-green-700 dark:text-green-400">
            Consentimiento clínico firmado: <?= $e(date('d/m/Y H:i', strtotime((string) $consentAgreedAt))) ?>
        </p>
    <?php endif; ?>

    <?php if (! empty($canConsent)): ?>
        <?php if (empty($privacyAgreedAt) || empty($consentAgreedAt)): ?>
            <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/consentimiento" class="mt-3 space-y-2">
                <?= \Dental\Core\Csrf::field() ?>
                <?php if (empty($privacyAgreedAt)): ?>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="privacy_agreed" value="1" class="mt-1 h-4 w-4 rounded border-gray-300 text-navy focus:ring-gold">
                        <span>He leído y acepto el aviso de privacidad.</span>
                    </label>
                <?php endif; ?>
                <?php if (empty($consentAgreedAt)): ?>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="consent_agreed" value="1" class="mt-1 h-4 w-4 rounded border-gray-300 text-navy focus:ring-gold">
                        <span>Autorizo el tratamiento dental y el registro de mi historia clínica.</span>
                    </label>
                <?php endif; ?>
                <button type="submit" class="btn-touch btn-touch-primary">Registrar aceptación</button>
            </form>
        <?php else: ?>
            <p class="mt-2 text-xs text-gray-500 dark:text-night-muted">Ambas aceptaciones ya están registradas.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Presupuestos resumen -->
<?php if (! empty($canPlans)): ?>
<div class="card mt-4 p-4">
    <div class="mb-3 flex items-center justify-between">
        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Presupuestos</h3>
        <a href="/pacientes/<?= (int) $p['id'] ?>/presupuestos" class="text-sm font-medium text-navy underline hover:text-gold dark:text-gold-light">Ver todos →</a>
    </div>
    <?php if (empty($plans)): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin presupuestos.</p>
    <?php else: ?>
        <ul class="space-y-2">
            <?php foreach (array_slice($plans, 0, 3) as $plan): ?>
                <?php
                $stLabels = ['draft' => 'Borrador', 'accepted' => 'Aceptado', 'rejected' => 'Rechazado', 'completed' => 'Completado', 'cancelled' => 'Cancelado'];
                $bal = (float) ($plan['balance'] ?? 0);
                ?>
                <li class="flex flex-col gap-1 rounded-lg border border-gray-200 px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between dark:border-white/10">
                    <div class="min-w-0">
                        <span class="font-medium text-navy dark:text-white">#<?= (int) $plan['id'] ?></span>
                        <span class="ml-2 text-xs text-gray-500 dark:text-night-muted"><?= $stLabels[$plan['status']] ?? $plan['status'] ?></span>
                        <?php if (! empty($plan['description'])): ?>
                            <span class="ml-2 text-xs text-gray-500 dark:text-night-muted break-words"><?= $e($plan['description']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="shrink-0 text-left sm:text-end">
                        <span class="font-semibold text-navy dark:text-gold-light">$<?= number_format((float) $plan['total'], 2) ?></span>
                        <?php if ($bal > 0.001): ?>
                            <span class="ml-2 text-xs text-red-600 dark:text-red-400">Saldo $<?= number_format($bal, 2) ?></span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Pagos -->
<?php if (! empty($canPayments)): ?>
<div class="card mt-4 p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Historial de pagos</h3>

    <?php if (! empty($canManagePayments)): ?>
        <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/pagos" enctype="multipart/form-data" class="mb-4 flex flex-wrap items-end gap-3">
            <?= \Dental\Core\Csrf::field() ?>
            <label class="block">
                <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Importe ($)</span>
                <input type="number" name="amount" min="0.01" step="0.01" required
                       class="mt-1 w-28 rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            </label>
            <label class="block">
                <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Método</span>
                <select name="method" class="mt-1 max-w-[180px] rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                    <option value="cash">Efectivo</option>
                    <option value="transfer">Transferencia</option>
                    <option value="card">Tarjeta</option>
                </select>
            </label>
            <label class="block">
                <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Fecha</span>
                <input type="date" name="received_at" value="<?= date('Y-m-d') ?>" required
                       class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            </label>
            <?php if (! empty($plans)): ?>
                <label class="block">
                    <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Presupuesto (opcional)</span>
                    <select name="treatment_plan_id" class="mt-1 max-w-xs w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                        <option value="">— Ninguno —</option>
                        <?php foreach ($plans as $plan): ?>
                            <?php if (in_array($plan['status'], ['accepted', 'draft'], true)): ?>
                                <option value="<?= (int) $plan['id'] ?>">#<?= (int) $plan['id'] ?> — <?= $e($plan['description'] ?? 'Sin descripción') ?> ($<?= number_format((float) $plan['total'], 2) ?>)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label class="block flex-1 min-w-[150px]">
                <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Notas</span>
                <input type="text" name="notes" maxlength="1000"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            </label>
            <label class="block w-full sm:flex-1 sm:min-w-[240px]">
                <span class="text-xs font-medium text-gray-500 dark:text-night-muted">Archivo adjunto / comprobante (opcional · JPG, PNG, WEBP, PDF · máx. 10 MB)</span>
                <input type="file" name="files[]" multiple
                       accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:bg-navy file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:opacity-90 dark:border-white/15 dark:bg-night-card dark:text-white">
            </label>
            <button type="submit" class="btn-touch btn-touch-primary">Registrar pago</button>
        </form>
    <?php endif; ?>

    <?php if (empty($payments)): ?>
        <p class="text-sm text-gray-500 dark:text-night-muted">Sin pagos registrados.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                <thead class="bg-gray-50 dark:bg-night-elevated">
                    <tr>
                        <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Fecha</th>
                        <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Importe</th>
                        <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Método</th>
                        <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Notas</th>
                        <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Registró</th>
                        <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    <?php foreach ($payments as $pay): ?>
                        <?php $pmLabels = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'card' => 'Tarjeta']; ?>
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2"><?= date('d/m/Y H:i', strtotime((string) $pay['received_at'])) ?></td>
                            <td class="px-3 py-2 text-end font-semibold text-navy dark:text-gold-light">$<?= number_format((float) $pay['amount'], 2) ?></td>
                            <td class="px-3 py-2"><?= $pmLabels[$pay['method']] ?? $pay['method'] ?></td>
                            <td class="px-3 py-2 text-xs text-gray-500 dark:text-night-muted"><?= $e($pay['notes'] ?? '') ?></td>
                            <td class="px-3 py-2 text-xs text-gray-500 dark:text-night-muted"><?= $e($pay['user_name'] ?? '—') ?></td>
                            <td class="px-3 py-2 text-end">
                                <a href="/reportes/ingresos/<?= (int) $pay['id'] ?>/recibo" target="_blank"
                                   class="text-navy underline hover:text-gold dark:text-gold-light">Recibo</a>
                                <?php if (! empty($canManagePayments)): ?>
                                    <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/pagos/<?= (int) $pay['id'] ?>/eliminar" class="inline ml-2"
                                          onsubmit="return confirm('¿Eliminar este pago?')">
                                        <?= \Dental\Core\Csrf::field() ?>
                                        <button type="submit" class="text-red-600 underline hover:text-red-800 dark:text-red-400">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
