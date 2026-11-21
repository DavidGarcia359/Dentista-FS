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
    <a href="/dashboard" class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Ir al inicio</a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php $waReqs = $whatsappRequests ?? []; ?>
<?php if ($waReqs !== []): ?>
    <div id="whatsapp-requests" class="mb-6 space-y-3">
        <div>
            <h2 class="text-base font-bold text-navy dark:text-white">📱 Solicitudes de Cita por WhatsApp (<?= count($waReqs) ?>)</h2>
            <p class="text-xs text-gray-500 dark:text-night-muted">
                Clientes que solicitaron cita o hablar con el dentista por WhatsApp. Verifica la transferencia del anticipo y presiona <strong>Agendar</strong> para pre-llenar sus datos a un clic.
            </p>
        </div>

        <?php foreach ($waReqs as $wr):
            $isRegistered = ! empty($wr['patient_id']) && ! empty($wr['registered_patient_name']);
            $clientName = $isRegistered
                ? (string) $wr['registered_patient_name']
                : ((string) ($wr['captured_name'] ?: 'Cliente WhatsApp (' . $wr['phone'] . ')'));
            $birthDate = $isRegistered
                ? (string) ($wr['registered_birth_date'] ?? '')
                : (string) ($wr['captured_birth_date'] ?? '');
            $isTalkToDentist = ((string) ($wr['request_type'] ?? '')) === 'talk_to_dentist';
            $agendarUrl = '/agenda/citas/nueva?' . http_build_query(array_filter([
                'wa_request_id' => (int) $wr['id'],
                'fecha' => $wr['target_date'] ?: date('Y-m-d'),
                'hora' => $wr['target_time'] ?: '09:00',
                'dentista' => (int) ($wr['provider_id'] ?? 0),
                'procedimiento' => (int) ($wr['procedure_id'] ?? 0),
                'duracion' => (int) ($wr['procedure_duration'] ?? 30),
                'paciente' => $isRegistered ? (int) $wr['patient_id'] : null,
                'nuevo_nombre' => ! $isRegistered ? ($wr['captured_name'] ?? '') : null,
                'nuevo_telefono' => ! $isRegistered ? ($wr['phone'] ?? '') : null,
                'nuevo_nacimiento' => ! $isRegistered ? ($wr['captured_birth_date'] ?? '') : null,
            ], static fn ($v) => $v !== null && $v !== '' && $v !== 0));
        ?>
            <div class="card border-l-4 border-l-emerald-500 p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-base font-bold text-navy dark:text-white"><?= $e($clientName) ?></span>
                            <?php if ($isRegistered): ?>
                                <span class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800 dark:bg-blue-500/20 dark:text-blue-200">Registrado</span>
                            <?php else: ?>
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-200">Cliente nuevo</span>
                            <?php endif; ?>
                            <?php if ($isTalkToDentist): ?>
                                <span class="rounded-full bg-purple-100 px-2 py-0.5 text-xs font-semibold text-purple-800 dark:bg-purple-500/20 dark:text-purple-200">Hablar con dentista</span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-night-muted">
                            📞 WhatsApp: <strong><?= $e($wr['phone']) ?></strong>
                            <?php if ($birthDate !== ''): ?>
                                &middot; 🎂 Fecha Nac: <strong><?= $e(date('d/m/Y', strtotime($birthDate))) ?></strong>
                            <?php endif; ?>
                        </p>
                        <?php if (! $isTalkToDentist && ! empty($wr['target_date'])): ?>
                            <p class="text-sm font-medium text-navy dark:text-gold-light">
                                📅 Cita solicitada: <strong><?= $e(date('d/m/Y', strtotime((string) $wr['target_date']))) ?></strong>
                                a las <strong><?= $e($wr['target_time'] ?? '09:00') ?></strong>
                                con <strong><?= $e($wr['provider_name'] ?? 'Dentista disponible') ?></strong>
                            </p>
                            <p class="text-xs text-gray-600 dark:text-night-muted">
                                🦷 Servicio: <strong><?= $e($wr['procedure_name'] ?? 'Consulta') ?></strong>
                                <?php if (! empty($wr['deposit_amount'])): ?>
                                    &middot; 💳 Anticipo solicitado: <strong class="text-emerald-700 dark:text-emerald-300">$<?= number_format((float) $wr['deposit_amount'], 2) ?> MXN</strong>
                                <?php endif; ?>
                            </p>
                        <?php elseif (! empty($wr['last_message'])): ?>
                            <p class="text-xs italic text-gray-600 dark:text-night-muted">
                                Mensaje: "<?= $e($wr['last_message']) ?>"
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a href="<?= $e($agendarUrl) ?>" class="btn-touch btn-touch-primary">
                            + Agendar cita
                        </a>
                        <form method="post" action="/recordatorios/whatsapp/<?= (int) $wr['id'] ?>/borrar">
                            <?= \Dental\Core\Csrf::field() ?>
                            <input type="hidden" name="redirect_to" value="/recordatorios">
                            <button type="submit" class="btn-touch border border-red-300 bg-red-50 text-red-700 hover:border-red-500 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
                                Borrar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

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
