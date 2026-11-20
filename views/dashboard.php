<?php
use Dental\Support\ColorPalette;

$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$canFn = $can ?? static fn (string $ability): bool => false;
$statusLabels = \Dental\Controllers\AppointmentController::STATUS_LABELS;
$providerColorMap = $providerColors ?? [];
$chairColorMap = $chairColors ?? [];
$canManage = ! empty($canManageAppointments);
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP;
?>
<h1 class="section-title mb-4">Inicio</h1>

<p class="mb-4 text-gray-600 dark:text-night-muted">
    Hola <strong class="text-navy dark:text-white"><?= $e($user['name'] ?? '') ?></strong>,
    has iniciado sesión con el rol <strong class="text-navy dark:text-white"><?= $e(\Dental\Core\Role::label($user['role'] ?? '')) ?></strong>.
</p>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<!-- Calendario del día: lo primero que se ve al entrar (pantalla inicial). -->
<div id="home-agenda" class="mt-4"
     hx-get="/dashboard/agenda?origen=dashboard"
     hx-trigger="load"
     hx-target="this"
     hx-swap="innerHTML">
    <div class="card p-8 text-center text-sm text-gray-500 dark:text-night-muted">Cargando agenda de hoy…</div>
</div>

<!-- Clientes a atender hoy -->
<div class="mb-3 mt-8 flex flex-wrap items-center justify-between gap-2">
    <h2 class="text-lg font-semibold text-navy dark:text-white">Clientes a atender hoy</h2>
    <?php if ($canManage): ?>
        <p class="text-xs text-gray-500 dark:text-night-muted">
            Cambia el estado directamente desde la tabla o toca <strong>Finalizar</strong> para registrar pago, nota y fotos/PDF.
        </p>
    <?php endif; ?>
</div>
<div class="card overflow-x-auto" x-data>
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Hora</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Paciente</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Teléfono</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Dentista</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Sillón</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estado</th>
                <?php if ($canManage): ?>
                    <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acción rápida</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($todayAppts ?? [])): ?>
                <tr>
                    <td colspan="<?= $canManage ? 7 : 6 ?>" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay citas programadas para hoy.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach (($todayAppts ?? []) as $a):
                $st = (string) $a['status'];
                $stStyle = ColorPalette::status($st);
                $pvStyle = ColorPalette::provider((int) $a['provider_id'], $providerColorMap);
                $chStyle = ColorPalette::chair((int) $a['chair_id'], $chairColorMap);
                $stLabel = $statusLabels[$st] ?? $stStyle['label'];
                $basePayload = [
                    'id' => (int) $a['id'],
                    'patientName' => (string) $a['patient_name'],
                    'phone' => (string) ($a['patient_phone'] ?? ''),
                    'time' => date('H:i', strtotime((string) $a['starts_at'])) . '–' . date('H:i', strtotime((string) $a['ends_at'])),
                    'providerName' => (string) $a['provider_name'],
                    'providerDot' => $pvStyle['dot'],
                    'chairName' => (string) $a['chair_name'],
                    'chairDot' => $chStyle['dot'],
                    'procedures' => (string) ($a['procedures'] ?? ''),
                    'estimatedPrice' => (float) ($a['estimated_price'] ?? 0),
                    'status' => $st,
                    'treatmentPlanId' => ! empty($a['treatment_plan_id']) ? (int) $a['treatment_plan_id'] : null,
                    'returnUrl' => '/dashboard',
                ];
                $finalizePayload = $basePayload + ['targetStatus' => 'completed'];
            ?>
                <tr class="transition hover:bg-gold/10">
                    <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-navy dark:text-white">
                        <?= $e(date('H:i', strtotime((string) $a['starts_at']))) ?>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <a class="font-medium text-navy underline hover:text-gold dark:text-white"
                           href="/dashboard/agenda/citas/<?= (int) $a['id'] ?>?desde=<?= rawurlencode('/dashboard') ?>"><?= $e($a['patient_name']) ?></a>
                        <?php if (! empty($a['procedures'])): ?>
                            <p class="text-xs text-gray-500 dark:text-night-muted"><?= $e($a['procedures']) ?></p>
                        <?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-700 dark:text-night-text">
                        <?= $e($a['patient_phone']) ?>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold <?= $pvStyle['badge'] ?>">
                            <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($pvStyle['dot']) ?>"></span>
                            <?= $e($a['provider_name']) ?>
                        </span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold <?= $chStyle['badge'] ?>">
                            <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($chStyle['dot']) ?>"></span>
                            <?= $e($a['chair_name']) ?>
                        </span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm">
                        <?php if ($canManage): ?>
                            <button type="button"
                                    @click="$dispatch('dentalfs:open-status', <?= $e(json_encode($basePayload, $jsonFlags)) ?>)"
                                    title="Clic para cambiar estado"
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold transition hover:brightness-95 <?= $stStyle['badge'] ?>">
                                <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($stStyle['dot']) ?>"></span>
                                <span><?= $e($stLabel) ?></span>
                                <span class="opacity-70" aria-hidden="true">▾</span>
                            </button>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold <?= $stStyle['badge'] ?>">
                                <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($stStyle['dot']) ?>"></span>
                                <?= $e($stLabel) ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <?php if ($canManage): ?>
                        <td class="whitespace-nowrap px-4 py-2.5 text-end text-xs">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <?php if ($st === 'scheduled' || $st === 'rescheduled'): ?>
                                    <form method="post" action="/dashboard/agenda/citas/<?= (int) $a['id'] ?>/estatus" class="inline">
                                        <?= \Dental\Core\Csrf::field() ?>
                                        <input type="hidden" name="desde" value="/dashboard">
                                        <input type="hidden" name="stay" value="1">
                                        <input type="hidden" name="new_status" value="confirmed">
                                        <button type="submit"
                                                class="min-h-[36px] rounded-lg border border-sky-400 bg-sky-50 px-2.5 py-1.5 font-semibold text-sky-800 transition hover:bg-sky-100 dark:border-sky-400/40 dark:bg-sky-500/15 dark:text-sky-200 dark:hover:bg-sky-500/25">
                                            Confirmar
                                        </button>
                                    </form>
                                    <button type="button"
                                            @click="$dispatch('dentalfs:open-status', <?= $e(json_encode($finalizePayload, $jsonFlags)) ?>)"
                                            class="min-h-[36px] rounded-lg bg-emerald-600 px-2.5 py-1.5 font-semibold text-white transition hover:bg-emerald-700">
                                        ✓ Finalizar
                                    </button>
                                <?php elseif ($st === 'confirmed'): ?>
                                    <form method="post" action="/dashboard/agenda/citas/<?= (int) $a['id'] ?>/estatus" class="inline">
                                        <?= \Dental\Core\Csrf::field() ?>
                                        <input type="hidden" name="desde" value="/dashboard">
                                        <input type="hidden" name="stay" value="1">
                                        <input type="hidden" name="new_status" value="in_attention">
                                        <button type="submit"
                                                class="min-h-[36px] rounded-lg border border-amber-400 bg-amber-50 px-2.5 py-1.5 font-semibold text-amber-900 transition hover:bg-amber-100 dark:border-amber-400/40 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25">
                                            En atención
                                        </button>
                                    </form>
                                    <button type="button"
                                            @click="$dispatch('dentalfs:open-status', <?= $e(json_encode($finalizePayload, $jsonFlags)) ?>)"
                                            class="min-h-[36px] rounded-lg bg-emerald-600 px-2.5 py-1.5 font-semibold text-white transition hover:bg-emerald-700">
                                        ✓ Finalizar
                                    </button>
                                <?php elseif ($st === 'in_attention'): ?>
                                    <button type="button"
                                            @click="$dispatch('dentalfs:open-status', <?= $e(json_encode($finalizePayload, $jsonFlags)) ?>)"
                                            class="min-h-[36px] rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                                        ✓ Finalizar cita
                                    </button>
                                <?php elseif ($st === 'completed'): ?>
                                    <a href="/dashboard/agenda/citas/nueva?paciente=<?= (int) ($a['patient_id'] ?? 0) ?>&amp;dentista=<?= (int) $a['provider_id'] ?>&amp;sillon=<?= (int) $a['chair_id'] ?>&amp;duracion=<?= (int) $a['duration_minutes'] ?>"
                                       class="inline-flex min-h-[36px] items-center rounded-lg border border-navy/30 bg-navy/5 px-2.5 py-1.5 font-semibold text-navy transition hover:bg-navy hover:text-white dark:border-gold/40 dark:bg-gold/10 dark:text-gold-light dark:hover:bg-gold dark:hover:text-navy">
                                        + Siguiente
                                    </a>
                                <?php endif; ?>

                                <button type="button"
                                        @click="$dispatch('dentalfs:open-status', <?= $e(json_encode($basePayload, $jsonFlags)) ?>)"
                                        title="Más opciones de estado"
                                        class="min-h-[36px] rounded-lg border border-gray-300 bg-white px-2 py-1.5 font-semibold text-gray-700 transition hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                                    Estado
                                </button>
                            </div>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<h2 class="mb-3 mt-8 text-lg font-semibold text-navy dark:text-white">Accesos rápidos</h2>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?php if ($canFn('view.appointments')): ?>
        <a href="/agenda" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Citas</p>
            <p class="font-semibold text-navy dark:text-white">Agenda (día y semana)</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.patients') || $canFn('view.patients.contact')): ?>
        <a href="/pacientes" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Expediente</p>
            <p class="font-semibold text-navy dark:text-white">Pacientes</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.reminders')): ?>
        <a href="/recordatorios" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Seguimiento</p>
            <p class="font-semibold text-navy dark:text-white">Recordatorios</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.presupuestos') || $canFn('manage.presupuestos')): ?>
        <a href="/pagos" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Finanzas</p>
            <p class="font-semibold text-navy dark:text-white">Presupuestos y pagos</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('view.reports')): ?>
        <a href="/reportes" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Análisis</p>
            <p class="font-semibold text-navy dark:text-white">Reportes</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.providers')): ?>
        <a href="/dentistas" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Equipo</p>
            <p class="font-semibold text-navy dark:text-white">Dentistas</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.chairs')): ?>
        <a href="/sillones" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Consultorio</p>
            <p class="font-semibold text-navy dark:text-white">Sillones</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.procedures')): ?>
        <a href="/procedimientos" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Catálogo</p>
            <p class="font-semibold text-navy dark:text-white">Procedimientos</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.users')): ?>
        <a href="/usuarios" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Administración</p>
            <p class="font-semibold text-navy dark:text-white">Usuarios</p>
        </a>
    <?php endif; ?>

    <?php if ($canFn('manage.settings')): ?>
        <a href="/configuracion" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Ajustes</p>
            <p class="font-semibold text-navy dark:text-white">Configuración</p>
        </a>
    <?php endif; ?>

    <a href="/configuracion/accesibilidad" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Apariencia</p>
        <p class="font-semibold text-navy dark:text-white">Accesibilidad</p>
    </a>

    <?php if ($canFn('view.audit_log')): ?>
        <a href="/bitacora" class="card p-4 transition hover:bg-gold/10">
            <p class="text-sm text-gray-500 dark:text-night-muted">Seguridad</p>
            <p class="font-semibold text-navy dark:text-white">Bitácora</p>
        </a>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
    <?= \Dental\Core\View::partial('partials/quick_status_modal', [
        'canManagePayments' => ! empty($canManagePayments),
        'canUploadFiles' => ! empty($canUploadFiles),
        'canWriteNotes' => ! empty($canWriteNotes),
    ]) ?>
<?php endif; ?>
