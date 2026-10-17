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
            </div>

            <form method="post" action="/recordatorios/<?= (int) $r['id'] ?>/abrir">
                <?= \Dental\Core\Csrf::field() ?>
                <button type="submit" class="btn-touch border border-green-300 bg-green-50 text-green-800 hover:border-green-500 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-300">
                    Abrir WhatsApp y marcar enviado
                </button>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php if ($due !== []): ?>
    <p class="mt-4 text-xs text-gray-500 dark:text-night-muted">
        Regla y horas en Configuración &rarr; Recordatorios. El mensaje sale con WhatsApp
        normal (wa.me), sin costo y sin API.
    </p>
<?php endif; ?>
