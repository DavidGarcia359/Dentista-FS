<?php
use Dental\Support\ColorPalette;

$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$canFn = $can ?? static fn (string $ability): bool => false;
$statusLabels = \Dental\Controllers\AppointmentController::STATUS_LABELS;
$providerColorMap = $providerColors ?? [];
$chairColorMap = $chairColors ?? [];
$canManage = ! empty($canManageAppointments);
$agendaDateVal = (string) ($agendaDate ?? date('Y-m-d'));
$agendaUrl = '/dashboard/agenda?origen=dashboard'
    . ($agendaDateVal !== date('Y-m-d') ? ('&fecha=' . rawurlencode($agendaDateVal)) : '');
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP;
?>
<h1 class="section-title mb-4">Inicio</h1>

<p class="mb-4 text-gray-600 dark:text-night-muted">
    Hola <strong class="text-navy dark:text-white"><?= $e($user['name'] ?? '') ?></strong>,
    has iniciado sesión con el rol <strong class="text-navy dark:text-white"><?= $e(\Dental\Core\Role::label($user['role'] ?? '')) ?></strong>.
</p>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if (is_array($dbStorage ?? null)):
    $dbLevel = (string) ($dbStorage['level'] ?? 'ok');
    $barColor = match ($dbLevel) {
        'critical' => 'bg-red-500',
        'warning' => 'bg-amber-500',
        default => 'bg-emerald-500',
    };
    $badgeClass = match ($dbLevel) {
        'critical' => 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-300',
        'warning' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300',
        default => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300',
    };
?>
<div id="memoria-bd" class="card mt-4 p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-navy/10 text-navy dark:bg-white/10 dark:text-gold-light">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                    <ellipse cx="12" cy="5" rx="8" ry="3"></ellipse>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 5v6c0 1.66 3.58 3 8 3s8-1.34 8-3V5M4 11v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6"></path>
                </svg>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-sm font-semibold text-navy dark:text-white">Memoria de la base de datos</h2>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $badgeClass ?>">
                        <?= $e($dbStorage['status_label'] ?? '') ?>
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-gray-600 dark:text-night-muted">
                    Quedan <strong class="text-navy dark:text-white"><?= $e($dbStorage['remaining_formatted'] ?? '') ?> disponibles</strong>
                    de <?= $e($dbStorage['limit_formatted'] ?? '') ?>
                    (<?= $e($dbStorage['used_formatted'] ?? '') ?> ocupados · <?= $e($dbStorage['engine_label'] ?? '') ?>)
                    <?php if (! empty($dbStorage['size_is_estimate'])): ?>
                        <span title="MySQL estima el tamaño de las tablas InnoDB">(≈)</span>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4">
            <div class="text-right">
                <p class="text-lg font-bold text-navy dark:text-white"><?= $e($dbStorage['remaining_percent'] ?? '100') ?>% libre</p>
                <p class="text-xs text-gray-500 dark:text-night-muted"><?= $e($dbStorage['raw_used_percent'] ?? '0') ?>% en uso</p>
            </div>
            <?php if ($canFn('manage.settings')): ?>
                <a href="/configuracion#memoria-bd"
                   class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-navy transition hover:bg-gold/10 dark:border-white/15 dark:text-night-text dark:hover:bg-white/5">
                    Detalles
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="mt-3">
        <div class="h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">
            <div class="h-full rounded-full transition-all duration-300 <?= $barColor ?>"
                 style="width: <?= max(2, (float) ($dbStorage['used_percent'] ?? 0)) ?>%"></div>
        </div>
        <?php if (! empty($dbStorage['is_alert'])): ?>
            <p class="mt-2 text-xs font-medium <?= $dbLevel === 'critical' ? 'text-red-600 dark:text-red-400' : 'text-amber-700 dark:text-amber-300' ?>">
                <?= $e($dbStorage['alert_message'] ?? '') ?>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Calendario del día: lo primero que se ve al entrar (pantalla inicial). -->
<div id="home-agenda" class="mt-6"
     hx-get="<?= $e($agendaUrl) ?>"
     hx-trigger="load"
     hx-target="this"
     hx-swap="innerHTML">
    <div class="card p-8 text-center text-sm text-gray-500 dark:text-night-muted">Cargando agenda del día…</div>
</div>

<!-- Clientes a atender hoy (control exclusivo de cambio rápido de estado y cierre) -->
<?php
$todayList = $todayAppts ?? [];
$filterProviders = [];
$statusCounts = [];
foreach ($todayList as $row) {
    $pid = (int) $row['provider_id'];
    if (! isset($filterProviders[$pid])) {
        $filterProviders[$pid] = [
            'id' => $pid,
            'name' => (string) $row['provider_name'],
            'style' => ColorPalette::provider($pid, $providerColorMap),
            'count' => 0,
        ];
    }
    $filterProviders[$pid]['count']++;
    $rst = (string) $row['status'];
    $statusCounts[$rst] = ($statusCounts[$rst] ?? 0) + 1;
}
$visibleStatuses = ['scheduled', 'confirmed', 'in_attention', 'completed', 'no_show', 'rescheduled'];
$rowMeta = array_map(static fn (array $r): array => [
    'p' => (string) ((int) $r['provider_id']),
    's' => (string) $r['status'],
], $todayList);
?>
<div x-data="{
         filterProvider: 'all',
         filterStatus: 'all',
         rows: <?= $e(json_encode($rowMeta, $jsonFlags)) ?>,
         matches(p, s) {
             if (this.filterProvider !== 'all' && this.filterProvider !== String(p)) return false;
             if (this.filterStatus !== 'all' && this.filterStatus !== String(s)) return false;
             return true;
         },
         visibleCount() {
             return this.rows.filter(r => this.matches(r.p, r.s)).length;
         },
         resetFilters() {
             this.filterProvider = 'all';
             this.filterStatus = 'all';
         }
     }">
    <div class="mb-3 mt-8 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-lg font-semibold text-navy dark:text-white">Clientes a atender hoy</h2>
            <span class="rounded-full bg-navy/10 px-2.5 py-0.5 text-xs font-semibold text-navy dark:bg-gold/15 dark:text-gold-light"
                  x-text="visibleCount() + ' de ' + rows.length"></span>
        </div>
        <?php if ($canManage): ?>
            <p class="text-xs text-gray-500 dark:text-night-muted">
                Cambia el estado directamente desde la tabla o toca <strong>Finalizar</strong> para registrar pago, nota clínica y fotos/PDF.
            </p>
        <?php endif; ?>
    </div>

    <?php if ($todayList !== []): ?>
        <!-- Botones de filtro por dentista y por estado -->
        <div class="card mb-3 space-y-2.5 p-3.5">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="me-1 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">Dentista:</span>
                <button type="button"
                        @click="filterProvider = 'all'"
                        :class="filterProvider === 'all'
                            ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                            : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                        class="inline-flex min-h-[34px] items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition">
                    <span>Todos</span>
                    <span class="opacity-75">(<?= count($todayList) ?>)</span>
                </button>
                <?php foreach ($filterProviders as $fp): ?>
                    <button type="button"
                            @click="filterProvider = (filterProvider === '<?= (int) $fp['id'] ?>' ? 'all' : '<?= (int) $fp['id'] ?>')"
                            :class="filterProvider === '<?= (int) $fp['id'] ?>'
                                ? 'border-gold ring-2 ring-gold/40 <?= $fp['style']['badge'] ?>'
                                : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                            class="inline-flex min-h-[34px] items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: <?= $e($fp['style']['dot']) ?>"></span>
                        <span><?= $e($fp['name']) ?></span>
                        <span class="opacity-75">(<?= (int) $fp['count'] ?>)</span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <span class="me-1 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">Estado:</span>
                <button type="button"
                        @click="filterStatus = 'all'"
                        :class="filterStatus === 'all'
                            ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                            : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text'"
                        class="inline-flex min-h-[34px] items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition">
                    <span>Todos</span>
                    <span class="opacity-75">(<?= count($todayList) ?>)</span>
                </button>
                <?php foreach ($visibleStatuses as $stKey):
                    $stCount = $statusCounts[$stKey] ?? 0;
                    $stOptStyle = ColorPalette::status($stKey);
                    $stOptLabel = $statusLabels[$stKey] ?? $stOptStyle['label'];
                ?>
                    <button type="button"
                            @click="filterStatus = (filterStatus === '<?= $e($stKey) ?>' ? 'all' : '<?= $e($stKey) ?>')"
                            :class="filterStatus === '<?= $e($stKey) ?>'
                                ? 'border-gold ring-2 ring-gold/40 <?= $stOptStyle['badge'] ?>'
                                : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text <?= $stCount === 0 ? 'opacity-55' : '' ?>'"
                            class="inline-flex min-h-[34px] items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: <?= $e($stOptStyle['dot']) ?>"></span>
                        <span><?= $e($stOptLabel) ?></span>
                        <span class="opacity-75">(<?= (int) $stCount ?>)</span>
                    </button>
                <?php endforeach; ?>

                <button type="button"
                        x-show="filterProvider !== 'all' || filterStatus !== 'all'"
                        x-cloak
                        @click="resetFilters()"
                        class="ms-auto text-xs font-semibold text-navy underline hover:text-gold dark:text-gold-light">
                    Limpiar filtros
                </button>
            </div>
        </div>
    <?php endif; ?>

    <div class="card overflow-x-auto">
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
                <?php if ($todayList === []): ?>
                    <tr>
                        <td colspan="<?= $canManage ? 7 : 6 ?>" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                            No hay citas programadas para hoy.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($todayList as $a):
                    $st = (string) $a['status'];
                    $rowClosed = in_array($st, ['completed', 'cancelled', 'no_show'], true);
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
                    <tr x-show="matches('<?= (int) $a['provider_id'] ?>', '<?= $e($st) ?>')"
                        class="transition hover:bg-gold/10 <?= $st === 'no_show' ? 'bg-rose-50/50 dark:bg-rose-950/20' : '' ?>">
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
                            <?php if ($canManage && ! $rowClosed): ?>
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
                                    <?php elseif ($st === 'no_show'): ?>
                                        <a href="/dashboard/agenda/citas/nueva?paciente=<?= (int) ($a['patient_id'] ?? 0) ?>&amp;dentista=<?= (int) $a['provider_id'] ?>&amp;sillon=<?= (int) $a['chair_id'] ?>&amp;duracion=<?= (int) $a['duration_minutes'] ?>"
                                           class="inline-flex min-h-[36px] items-center rounded-lg border border-rose-400/60 bg-rose-50 px-2.5 py-1.5 font-semibold text-rose-800 transition hover:bg-rose-100 dark:border-rose-400/40 dark:bg-rose-500/15 dark:text-rose-200 dark:hover:bg-rose-500/25">
                                            + Nueva cita
                                        </a>
                                    <?php endif; ?>

                                    <?php if (! $rowClosed): ?>
                                        <button type="button"
                                                @click="$dispatch('dentalfs:open-status', <?= $e(json_encode($basePayload, $jsonFlags)) ?>)"
                                                title="Más opciones de estado"
                                                class="min-h-[36px] rounded-lg border border-gray-300 bg-white px-2 py-1.5 font-semibold text-gray-700 transition hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                                            Estado
                                        </button>
                                    <?php else: ?>
                                        <a href="/dashboard/agenda/citas/<?= (int) $a['id'] ?>?desde=<?= rawurlencode('/dashboard') ?>"
                                           class="inline-flex min-h-[36px] items-center rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 font-semibold text-gray-700 transition hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                                            Ver ficha
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if ($todayList !== []): ?>
                    <tr x-show="visibleCount() === 0" x-cloak>
                        <td colspan="<?= $canManage ? 7 : 6 ?>" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                            No hay citas que coincidan con el filtro seleccionado.
                            <button type="button" @click="resetFilters()" class="ms-1 font-semibold text-navy underline hover:text-gold dark:text-gold-light">Ver todas</button>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
    <?= \Dental\Core\View::partial('partials/quick_status_modal', [
        'canManagePayments' => ! empty($canManagePayments),
        'canUploadFiles' => ! empty($canUploadFiles),
        'canWriteNotes' => ! empty($canWriteNotes),
    ]) ?>
<?php endif; ?>
