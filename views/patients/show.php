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
        <?php if (! empty($canFull) && $user !== null): ?>
            <a href="/pacientes/<?= (int) $p['id'] ?>/editar"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Editar datos</a>
        <?php endif; ?>
        <a href="/pacientes" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Volver</a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<!-- Datos de contacto -->
<div class="card p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Datos del paciente</h3>
    <dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-3">
            <dt class="text-gray-500 dark:text-night-muted">Nombre completo</dt>
            <dd class="text-right font-medium"><?= $e($p['first_name'] . ' ' . $p['last_name']) ?></dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-gray-500 dark:text-night-muted">Teléfono</dt>
            <dd class="text-right font-medium"><?= $e($p['phone']) ?></dd>
        </div>
        <?php if (! empty($canFull)): ?>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Correo</dt>
                <dd class="text-right font-medium"><?= $e($p['email'] ?? '—') ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Fecha de nacimiento</dt>
                <dd class="text-right font-medium"><?= $e($p['birth_date'] ?? '—') ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Referido por</dt>
                <dd class="text-right font-medium"><?= $e($p['referred_by'] ?? '—') ?></dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500 dark:text-night-muted">Notas</dt>
                <dd class="text-right font-medium"><?= $e($p['notes'] ?? '—') ?></dd>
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
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Enfermedades</dt>
                    <dd class="text-right font-medium"><?= $e($history['pathological_history'] ?? '—') ?></dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Alergias</dt>
                    <dd class="text-right font-medium"><?= $e($history['allergies'] ?? '—') ?></dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Medicamentos</dt>
                    <dd class="text-right font-medium"><?= $e($history['medications'] ?? '—') ?></dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Embarazada</dt>
                    <dd class="text-right font-medium"><?= $e($boolLabel($history['pregnancy'] ?? null)) ?></dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500 dark:text-night-muted">Fuma</dt>
                    <dd class="text-right font-medium"><?= $e($boolLabel($history['smoking'] ?? null)) ?></dd>
                </div>
                <div class="flex justify-between gap-3">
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
                        <a href="/pacientes/<?= (int) $p['id'] ?>/archivos/<?= (int) $a['id'] ?>"
                           class="font-medium text-navy underline hover:text-gold dark:text-gold-light"><?= $e($a['original_name']) ?></a>
                        <p class="text-xs text-gray-500 dark:text-night-muted">
                            <?= $e($a['mime']) ?> · <?= number_format((int) $a['size'] / 1024, 0) ?> KB
                            <?php if (! empty($a['uploader_name'])): ?> · <?= $e($a['uploader_name']) ?><?php endif; ?>
                            <?php if (! empty($a['created_at'])): ?> · <?= $e(date('d/m/Y H:i', strtotime((string) $a['created_at']))) ?><?php endif; ?>
                        </p>
                    </div>
                    <?php if (! empty($canUploadFiles)): ?>
                        <form method="post" action="/pacientes/<?= (int) $p['id'] ?>/archivos/<?= (int) $a['id'] ?>/eliminar" class="inline"
                              onsubmit="return confirm('¿Eliminar este archivo?')">
                            <?= \Dental\Core\Csrf::field() ?>
                            <button type="submit" class="font-medium text-red-600 underline hover:text-red-800 dark:text-red-400">Eliminar</button>
                        </form>
                    <?php endif; ?>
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
