<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Recordatorios pendientes</h1>
        <p class="text-sm text-gray-500 dark:text-night-muted">
            <?= (int) $dueCount ?> recordatorio(s) por enviar ahora.
        </p>
    </div>
    <a href="/agenda" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Ir a la agenda</a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if ($due === []): ?>
    <div class="card p-10 text-center">
        <p class="text-lg font-semibold text-navy dark:text-white">No hay recordatorios por enviar</p>
        <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">
            Se generan solos al agendar: citas antes del corte avisan la tarde anterior;
            las de tarde, esa misma mañana.
        </p>
    </div>
<?php endif; ?>

<?php foreach ($due as $r): ?>
    <div class="card mb-3 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-base font-semibold text-navy dark:text-white">
                    <?= $e($r['patient_name']) ?>
                    <span class="ms-1 rounded-full bg-navy/10 px-2 py-0.5 text-xs font-medium text-navy dark:bg-white/10 dark:text-white">
                        Cita <?= $e(date('d/m/Y', strtotime((string) $r['starts_at']))) ?>
                        &middot; <?= $e(date('H:i', strtotime((string) $r['starts_at']))) ?>
                    </span>
                </p>
                <p class="text-sm text-gray-500 dark:text-night-muted">
                    <?= $e($r['provider_name']) ?>
                    &middot; <?= $e($r['procedures'] !== '' ? $r['procedures'] : 'Consulta') ?>
                </p>
                <p class="mt-1 text-xs text-gray-400 dark:text-night-muted">
                    Enviar desde <?= $e(date('d/m/Y H:i', strtotime((string) $r['scheduled_at']))) ?>
                    &middot; WhatsApp +<?= $e($r['recipient_phone']) ?>
                </p>
                <?php
                $confirmBy = \Dental\Services\ReminderRules::confirmBy((string) $r['starts_at'], (int) $confirmHours);
                $confirmVencido = empty($r['response']) && new \DateTimeImmutable('now') > $confirmBy;
                ?>
                <p class="mt-1 text-xs text-gray-500 dark:text-night-muted">
                    Confirmar antes de <strong class="text-navy dark:text-white"><?= $e($confirmBy->format('d/m/Y H:i')) ?></strong>
                    <?php if (! empty($r['response'])): ?>
                        <span class="ms-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Respondió</span>
                    <?php elseif ($confirmVencido): ?>
                        <span class="ms-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-500/15 dark:text-red-300">Sin confirmar (plazo vencido)</span>
                    <?php else: ?>
                        <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Esperando confirmación</span>
                    <?php endif; ?>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <form method="post" action="/recordatorios/<?= (int) $r['id'] ?>/abrir">
                    <?= \Dental\Core\Csrf::field() ?>
                    <input type="hidden" name="mode" value="waha">
                    <button type="submit" class="btn-touch border border-green-300 bg-green-50 text-green-800 hover:border-green-500 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-300">
                        Enviar por WhatsApp (Bot)
                    </button>
                </form>

                <?php if (! empty($r['wa_link'])): ?>
                    <a href="<?= $e($r['wa_link']) ?>" target="_blank" rel="noopener noreferrer"
                       class="btn-touch border border-gray-300 bg-white text-xs text-gray-600 hover:border-green-500 dark:border-white/15 dark:bg-night-card dark:text-night-muted"
                       title="Abrir enlace wa.me en pestaña nueva">
                        wa.me &nearr;
                    </a>
                <?php endif; ?>

                <form method="post" action="/recordatorios/<?= (int) $r['id'] ?>/responder">
                    <?= \Dental\Core\Csrf::field() ?>
                    <input type="hidden" name="response" value="confirmed">
                    <button type="submit" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Confirmó</button>
                </form>

                <form method="post" action="/recordatorios/<?= (int) $r['id'] ?>/responder">
                    <?= \Dental\Core\Csrf::field() ?>
                    <input type="hidden" name="response" value="rescheduled">
                    <button type="submit" class="btn-touch border border-blue-300 bg-blue-50 text-blue-800 hover:border-blue-500 dark:border-blue-500/30 dark:bg-blue-500/10 dark:text-blue-300">Reprogramó</button>
                </form>

                <form method="post" action="/recordatorios/<?= (int) $r['id'] ?>/responder">
                    <?= \Dental\Core\Csrf::field() ?>
                    <input type="hidden" name="response" value="cannot_attend">
                    <button type="submit" class="btn-touch border border-red-300 bg-red-50 text-red-700 hover:border-red-500 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">No asistirá (cancela cita)</button>
                </form>
            </div>
        </div>

        <?php if (! empty($r['response'])): ?>
            <div class="mt-3 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-white/10 dark:bg-night-elevated">
                <span class="font-medium text-navy dark:text-white">
                    <?= $e(\Dental\Services\ReminderService::RESPONSES[(string) $r['response']] ?? $r['response']) ?>
                </span>
                <?php if (! empty($r['notes'])): ?>
                    <span class="text-gray-500 dark:text-night-muted">&middot; <?= $e($r['notes']) ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php if ($due !== []): ?>
    <p class="mt-4 text-xs text-gray-500 dark:text-night-muted">
        Regla y horas en Configuración &rarr; Recordatorios. El mensaje sale con WhatsApp
        normal (wa.me), sin costo y sin API.
    </p>
<?php endif; ?>
