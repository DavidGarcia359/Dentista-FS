<?php
use Dental\Support\ColorPalette;

$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$isToday = $date === date('Y-m-d');
$isPast = $date < date('Y-m-d');
$returnUrl = $returnUrl ?? ($isToday ? '/dashboard' : '/dashboard?fecha=' . rawurlencode($date));
$providerColorMap = $providerColors ?? [];
$chairColorMap = $chairColors ?? [];
$canManage = ! empty($canManageAppointments);

// Fecha larga en español: "Jueves 19 de noviembre de 2026".
$diasSemana = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fechaLarga = $diasSemana[(int) date('w', strtotime($date))]
    . ' ' . (int) date('j', strtotime($date))
    . ' de ' . $meses[(int) date('n', strtotime($date))]
    . ' de ' . date('Y', strtotime($date));

// Franja de atención del día.
$openStart = $closed ? '09:00' : $open['v'];
$openEnd = $closed ? '18:00' : $open['c'];
$startMin = ((int) substr($openStart, 0, 2)) * 60 + (int) substr($openStart, 3, 2);
$endMin = ((int) substr($openEnd, 0, 2)) * 60 + (int) substr($openEnd, 3, 2);
$totalMin = max(60, $endMin - $startMin);
$pxPerMin = 1.5;
$totalHeight = (int) ($totalMin * $pxPerMin);

// Línea de "ahora" (solo si es hoy y estamos dentro del horario).
$nowMin = ((int) date('G')) * 60 + (int) date('i');
$showNow = $isToday && ! $closed && $nowMin >= $startMin && $nowMin <= $endMin;

// Línea de tiempo por bloques de 30 min para Hora Muerta y Plantilla de horarios disponibles.
$agendaTimeline = [];
$availProvidersMeta = [];
foreach ($providers ?? [] as $pv) {
    $pid = (int) $pv['id'];
    $pvColor = ColorPalette::provider($pid, $providerColorMap);
    $availProvidersMeta[] = [
        'id' => $pid,
        'name' => (string) $pv['name'],
        'specialty' => (string) ($pv['specialty'] ?? ''),
        'type' => (string) ($pv['type'] ?? 'internal'),
        'dot' => $pvColor['dot'],
    ];
}
if (! $closed && ! empty($providers)) {
    $buildSlots = static function (array $appts, array $blks) use ($date, $startMin, $endMin): array {
        $slots = [];
        for ($m = $startMin - ($startMin % 30); $m + 30 <= $endMin; $m += 30) {
            if ($m < $startMin) {
                continue;
            }
            $sTime = str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
            $eMin = $m + 30;
            $eTime = str_pad((string) intdiv($eMin, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($eMin % 60), 2, '0', STR_PAD_LEFT);
            $sDt = $date . ' ' . $sTime . ':00';
            $eDt = $date . ' ' . $eTime . ':00';

            $state = 'free';
            $label = 'Libre';

            foreach ($appts as $a) {
                if ((string) ($a['status'] ?? '') === 'no_show') {
                    continue;
                }
                if ((string) $a['starts_at'] < $eDt && (string) $a['ends_at'] > $sDt) {
                    $state = 'appointment';
                    $label = 'Cita';
                    break;
                }
            }

            if ($state === 'free') {
                foreach ($blks as $b) {
                    if ((string) $b['starts_at'] < $eDt && (string) $b['ends_at'] > $sDt) {
                        $state = 'block';
                        $label = 'Ocupado';
                        break;
                    }
                }
            }

            if ($state === 'free' && $sDt <= date('Y-m-d H:i:s')) {
                $state = 'past';
                $label = 'Pasado';
            }

            $slots[] = ['start' => $sTime, 'end' => $eTime, 'state' => $state, 'label' => $label];
        }
        return $slots;
    };

    $allAppts = [];
    $allBlks = $globalBlocks ?? [];
    foreach ($providers as $pv) {
        $pid = (int) $pv['id'];
        $pAppts = $byProvider[$pid] ?? [];
        $pBlks = array_merge($globalBlocks ?? [], $blocksByProvider[$pid] ?? []);
        $agendaTimeline[(string) $pid] = $buildSlots($pAppts, $pBlks);
        $allAppts = array_merge($allAppts, $pAppts);
        $allBlks = array_merge($allBlks, $blocksByProvider[$pid] ?? []);
    }
    $agendaTimeline['0'] = $buildSlots($allAppts, $allBlks);
}

$boardMeta = [
    'date' => $date,
    'todayDate' => date('Y-m-d'),
    'tomorrowDate' => date('Y-m-d', strtotime('+1 day')),
    'fechaLarga' => $fechaLarga,
    'clinicName' => (string) ($clinicName ?? 'Dental FS'),
    'isToday' => $isToday,
    'isPast' => $isPast,
    'closed' => (bool) $closed,
    'nowTime' => date('H:i'),
    'providers' => $availProvidersMeta,
];
?>
<div id="agenda-day" class="mb-4">
<div x-data="agendaDayBoard(
         <?= $e(json_encode($agendaTimeline, JSON_UNESCAPED_UNICODE)) ?>,
         '<?= ! empty($providers) ? (int) $providers[0]['id'] : 0 ?>',
         <?= $e(json_encode($boardMeta, JSON_UNESCAPED_UNICODE)) ?>
     )">

    <!-- Línea 1: título + fecha -->
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="section-title">Agenda del día</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">
                <?= $e($fechaLarga) ?><?= $isToday ? ' (hoy)' : '' ?>
                <?php if (! $closed): ?>
                    — <?= $e($openStart) ?>–<?= $e($openEnd) ?>
                <?php endif; ?>
            </p>
        </div>
        <?php if ($isPast): ?>
            <span class="rounded-lg bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900 dark:bg-amber-500/20 dark:text-amber-200">
                Fecha pasada (solo lectura)
            </span>
        <?php elseif (! $closed && ! empty($providers)): ?>
            <p class="text-xs font-medium text-gray-400 dark:text-night-muted">
                Toca un espacio libre para agendar o marcar hora muerta
            </p>
        <?php endif; ?>
    </div>

    <!-- Línea 2: controles (un nivel debajo del título) -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="/dashboard?fecha=<?= $e($prev) ?>"
               hx-get="/dashboard/agenda?fecha=<?= $e($prev) ?>"
               hx-target="#agenda-day"
               hx-swap="outerHTML"
               hx-push-url="/dashboard?fecha=<?= $e($prev) ?>"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Ayer</a>
            <form action="/dashboard"
                  hx-get="/dashboard/agenda"
                  hx-target="#agenda-day"
                  hx-swap="outerHTML"
                  class="flex items-center gap-2">
                <input type="date" name="fecha" value="<?= $e($date) ?>"
                       class="min-h-[44px] rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                <button type="submit" class="min-h-[44px] rounded-lg bg-navy px-3 py-2 text-sm font-medium text-white transition hover:opacity-90">Ir</button>
            </form>
            <a href="/dashboard?fecha=<?= $e($next) ?>"
               hx-get="/dashboard/agenda?fecha=<?= $e($next) ?>"
               hx-target="#agenda-day"
               hx-swap="outerHTML"
               hx-push-url="/dashboard?fecha=<?= $e($next) ?>"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Mañana &rarr;</a>
            <?php if (! $isToday): ?>
                <a href="/dashboard"
                   hx-get="/dashboard/agenda"
                   hx-target="#agenda-day"
                   hx-swap="outerHTML"
                   hx-push-url="/dashboard"
                   class="btn-touch border border-navy bg-white text-navy hover:bg-navy hover:text-white dark:border-white/25 dark:bg-night-card dark:text-white dark:hover:bg-white/10">Hoy</a>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="/dashboard/agenda/semana?fecha=<?= $e($date) ?>" class="btn-touch bg-navy text-white hover:opacity-90">Semana</a>
            <?php if (! empty($providers)): ?>
                <button type="button"
                        @click="openAvailability()"
                        class="btn-touch border border-emerald-400 bg-emerald-50 text-emerald-900 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25">
                    📋 Copiar horarios
                </button>
            <?php endif; ?>
            <?php if (! $isPast): ?>
                <a href="/dashboard/agenda/series/nueva?fecha=<?= $e($date) ?>"
                   class="px-1 text-sm font-medium text-navy underline underline-offset-2 hover:text-gold dark:text-gold-light">Nueva serie</a>
                <button type="button"
                        @click="openBlock()"
                        class="btn-touch border border-amber-400 bg-amber-50 text-amber-900 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25">
                    + Hora muerta
                </button>
                <a href="/dashboard/agenda/citas/nueva?fecha=<?= $e($date) ?>" class="btn-touch btn-touch-primary">+ Nueva cita</a>
            <?php else: ?>
                <a href="/dashboard/agenda/citas/nueva" class="btn-touch btn-touch-primary">+ Nueva cita hoy</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (! $closed && ! empty($providers)): ?>
        <!-- Leyenda compacta de colores (Estados + Sillones) -->
        <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-xl border border-gray-200/80 bg-white/70 px-3 py-2 text-[11px] dark:border-white/10 dark:bg-night-card/80">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold uppercase tracking-wide text-gray-400 dark:text-night-muted">Estados:</span>
                <?php foreach (['scheduled', 'confirmed', 'in_attention', 'completed', 'no_show', 'rescheduled'] as $stKey):
                    $stStyle = ColorPalette::status($stKey); ?>
                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold <?= $stStyle['badge'] ?>">
                        <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= $stStyle['dot'] ?>"></span>
                        <?= $e($stStyle['label']) ?>
                    </span>
                <?php endforeach; ?>
            </div>
            <?php if (! empty($chairs)): ?>
                <div class="flex flex-wrap items-center gap-2 border-gray-200 sm:border-l sm:pl-4 dark:border-white/10">
                    <span class="font-semibold uppercase tracking-wide text-gray-400 dark:text-night-muted">Sillones:</span>
                    <?php foreach ($chairs as $ch):
                        $chStyle = ColorPalette::chair((int) $ch['id'], $chairColorMap); ?>
                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold <?= $chStyle['badge'] ?>">
                            <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= $chStyle['dot'] ?>"></span>
                            <?= $e($ch['name']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if ($closed): ?>
    <div class="card border border-amber-200 bg-amber-50 p-6 text-center dark:border-amber-500/30 dark:bg-amber-500/10">
        <p class="font-semibold text-amber-800 dark:text-amber-300">El consultorio está cerrado este día.</p>
        <p class="mt-1 text-sm text-amber-700 dark:text-amber-400">Ajusta el horario en Configuración &rarr; Horario de atención.</p>
    </div>
<?php else: ?>
    <?php if (empty($providers)): ?>
        <div class="card p-8 text-center text-sm text-gray-500 dark:text-night-muted">
            No hay dentistas activos en este consultorio.
        </div>
    <?php else: ?>
        <!-- Rejilla de tamaño fijo: ocupa el sobrante de pantalla y hace
             scroll interior cuando el horario crece (estilo Google Calendar). -->
        <div class="card h-[calc(100vh-17rem)] min-h-[420px] overflow-auto p-0">
            <?php $minWidth = 56 + max(1, count($providers)) * 240; ?>
            <div style="min-width: <?= $minWidth ?>px">
                <!-- Cabecera de dentistas (pegajosa al hacer scroll vertical, cada dentista con su color) -->
                <div class="sticky top-0 z-30 flex border-b border-gray-200 dark:border-white/10">
                    <div class="sticky left-0 z-40 w-14 shrink-0 border-r border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-night-elevated"></div>
                    <?php foreach ($providers as $pv):
                        $pvStyle = ColorPalette::provider((int) $pv['id'], $providerColorMap); ?>
                        <div class="flex-1 border-r border-gray-200 bg-navy px-2.5 py-2 last:border-r-0 dark:border-white/10"
                             style="border-top: 4px solid <?= $e($pvStyle['headerBorder']) ?>">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full ring-2 ring-white/30"
                                      style="background-color: <?= $e($pvStyle['dot']) ?>"></span>
                                <p class="truncate text-sm font-semibold text-white"><?= $e($pv['name']) ?></p>
                            </div>
                            <p class="mt-0.5 truncate pl-4 text-[11px] text-gold-light">
                                <?= $pv['type'] === 'guest' ? 'Invitado' : 'Interno' ?><?= $pv['specialty'] ? ' · ' . $e($pv['specialty']) : '' ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Cuerpo: regla de horas + columnas -->
                <div class="relative flex">
                    <div class="sticky left-0 z-20 w-14 shrink-0 border-r border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-night-elevated" style="height: <?= $totalHeight ?>px">
                        <?php for ($m = $startMin - ($startMin % 60); $m <= $endMin; $m += 60): ?>
                            <?php if ($m < $startMin) continue; ?>
                            <div class="absolute right-2 text-[11px] font-medium text-gray-500 dark:text-gray-400" style="top: <?= ($m - $startMin) * $pxPerMin - 6 ?>px">
                                <?= str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT) ?>:00
                            </div>
                        <?php endfor; ?>
                    </div>

                    <?php foreach ($providers as $pv):
                        $pvStyle = ColorPalette::provider((int) $pv['id'], $providerColorMap); ?>
                        <div class="relative flex-1 border-r border-gray-200 last:border-r-0 dark:border-white/10" style="height: <?= $totalHeight ?>px">
                            <?php for ($m = $startMin - ($startMin % 60); $m < $endMin; $m += 60): ?>
                                <?php if ($m < $startMin) continue; ?>
                                <div class="absolute inset-x-0 border-t border-gray-100 dark:border-white/10" style="top: <?= ($m - $startMin) * $pxPerMin ?>px"></div>
                            <?php endfor; ?>

                            <!-- Horarios libres: toque en tablet o clic = elegir entre agendar cita o marcar hora muerta (bloquea horarios que ya pasaron) -->
                            <?php if (! $isPast): ?>
                                <?php for ($m = $startMin - ($startMin % 30); $m + 30 <= $endMin; $m += 30): ?>
                                    <?php if ($m < $startMin) continue;
                                    $slotHora = str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
                                    $slotPassed = $isToday && ($date . ' ' . $slotHora . ':00') <= date('Y-m-d H:i:s');
                                    ?>
                                    <?php if ($slotPassed): ?>
                                        <div title="Horario pasado (<?= $e($slotHora) ?>)"
                                             class="pointer-events-none absolute inset-x-0 border-b border-dashed border-gray-100/70 bg-gray-100/50 dark:border-white/5 dark:bg-black/20"
                                             style="top: <?= ($m - $startMin) * $pxPerMin ?>px; height: <?= (int) (30 * $pxPerMin) ?>px"></div>
                                    <?php else: ?>
                                        <button type="button"
                                                @click="openSlotAction(<?= (int) $pv['id'] ?>, '<?= $e($pv['name']) ?>', '<?= $e($slotHora) ?>')"
                                                title="Opciones para <?= $e($slotHora) ?> con <?= $e($pv['name']) ?>"
                                                class="absolute inset-x-0 flex items-center justify-center border-b border-dashed border-gray-100/80 text-gray-300 transition active:bg-gold/25 hover:bg-gold/10 dark:border-white/5 dark:text-white/15"
                                                style="top: <?= ($m - $startMin) * $pxPerMin ?>px; height: <?= (int) (30 * $pxPerMin) ?>px">
                                            <span class="text-xs font-medium">+</span>
                                        </button>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            <?php endif; ?>

                            <?php
                            $providerBlocks = array_merge($globalBlocks ?? [], $blocksByProvider[(int) $pv['id']] ?? []);
                            foreach ($providerBlocks as $blk):
                                $blkStartDt = max($date . ' ' . $openStart . ':00', (string) $blk['starts_at']);
                                $blkEndDt = min($date . ' ' . $openEnd . ':00', (string) $blk['ends_at']);
                                if ($blkStartDt >= $blkEndDt) continue;
                                $bStartMin = (int) date('H', strtotime($blkStartDt)) * 60 + (int) date('i', strtotime($blkStartDt));
                                $bEndMin = (int) date('H', strtotime($blkEndDt)) * 60 + (int) date('i', strtotime($blkEndDt));
                                $blkType = (string) ($blk['type'] ?? 'dead_time');

                                // Vacaciones, festivos y ausencias: bloque completo con botones Modificar y Cancelar
                                if ($blkType !== 'dead_time'):
                                    $bTop = max(1, ($bStartMin - $startMin) * $pxPerMin);
                                    $bHeight = max(56, ($bEndMin - $bStartMin) * $pxPerMin - 2);
                                    $blkTitle = match ($blkType) {
                                        'vacation' => 'Vacaciones',
                                        'holiday' => 'Festivo',
                                        default => 'Ausencia',
                                    };
                                    $blkStyle = match ($blkType) {
                                        'vacation' => 'border-blue-400 bg-blue-100/90 text-blue-950 dark:border-blue-400/50 dark:bg-blue-950/75 dark:text-blue-100',
                                        'holiday' => 'border-purple-400 bg-purple-100/90 text-purple-950 dark:border-purple-400/50 dark:bg-purple-950/75 dark:text-purple-100',
                                        default => 'border-amber-400 bg-amber-100/90 text-amber-950 dark:border-amber-400/50 dark:bg-amber-950/75 dark:text-amber-100',
                                    };
                                    $bRange = date('d/m', strtotime((string) $blk['starts_at'])) . ' ' . date('H:i', strtotime((string) $blk['starts_at']))
                                        . ' – ' . date('d/m', strtotime((string) $blk['ends_at'])) . ' ' . date('H:i', strtotime((string) $blk['ends_at']));
                            ?>
                                <div class="absolute left-1 right-1 z-10 flex flex-col justify-between gap-2 rounded-lg border-2 border-dashed p-2.5 shadow-sm <?= $blkStyle ?>"
                                     style="top: <?= (int) $bTop ?>px; height: <?= (int) $bHeight ?>px">
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-bold uppercase tracking-wide"><?= $e($blkTitle) ?></p>
                                        <p class="truncate text-[11px] opacity-85"><?= $e($bRange) ?></p>
                                        <?php if (! empty($blk['reason'])): ?>
                                            <p class="mt-0.5 truncate text-[11px] opacity-80"><?= $e($blk['reason']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <a href="/configuracion#bloqueos-registrados"
                                           class="rounded bg-white/90 px-2 py-1 text-[10px] font-semibold text-navy shadow-sm hover:bg-white dark:bg-black/35 dark:text-gold-light dark:hover:bg-black/50">
                                            Modificar
                                        </a>
                                        <form method="post" action="/dashboard/agenda/bloqueos/<?= (int) $blk['id'] ?>/eliminar" class="inline"
                                              onsubmit="return confirm('¿Cancelar <?= $e(strtolower($blkTitle)) ?>?')">
                                            <?= \Dental\Core\Csrf::field() ?>
                                            <input type="hidden" name="date" value="<?= $e($date) ?>">
                                            <button type="submit"
                                                    class="rounded bg-red-600 px-2 py-1 text-[10px] font-semibold text-white shadow-sm hover:bg-red-700">
                                                Cancelar
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php
                                    continue;
                                endif;

                                // Horas muertas: bloques individuales de 30 min para poder liberar solo 30 min a la vez
                                for ($chunkStart = $bStartMin; $chunkStart < $bEndMin; $chunkStart = min($bEndMin, $chunkStart + 30)):
                                    $chunkEnd = min($bEndMin, $chunkStart + 30);
                                    $chunkStartStr = str_pad((string) intdiv($chunkStart, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($chunkStart % 60), 2, '0', STR_PAD_LEFT);
                                    $chunkEndStr = str_pad((string) intdiv($chunkEnd, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($chunkEnd % 60), 2, '0', STR_PAD_LEFT);
                                    $bTop = max(1, ($chunkStart - $startMin) * $pxPerMin);
                                    $bHeight = max(26, ($chunkEnd - $chunkStart) * $pxPerMin - 2);
                            ?>
                                <div class="absolute left-1 right-1 z-10 flex items-center justify-between gap-1 rounded-md border border-dashed border-gray-400 bg-gray-200/85 px-2 py-0.5 text-gray-800 shadow-sm dark:border-white/25 dark:bg-white/10 dark:text-gray-200"
                                     style="top: <?= (int) $bTop ?>px; height: <?= (int) $bHeight ?>px"
                                     title="<?= $e($blk['reason'] ?: 'Hora muerta') ?>">
                                    <div class="min-w-0 truncate text-[11px]">
                                        <span class="font-semibold">Ocupado</span>
                                        <span class="opacity-80">· <?= $e($chunkStartStr) ?>–<?= $e($chunkEndStr) ?></span>
                                        <?php if (! empty($blk['reason'])): ?>
                                            <span class="opacity-75">· <?= $e($blk['reason']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <form method="post" action="/dashboard/agenda/bloqueos/liberar-tramo" class="shrink-0">
                                        <?= \Dental\Core\Csrf::field() ?>
                                        <input type="hidden" name="date" value="<?= $e($date) ?>">
                                        <input type="hidden" name="provider_id" value="<?= (int) $pv['id'] ?>">
                                        <input type="hidden" name="start_time" value="<?= $e($chunkStartStr) ?>">
                                        <input type="hidden" name="end_time" value="<?= $e($chunkEndStr) ?>">
                                        <button type="submit"
                                                title="Liberar solo <?= $e($chunkStartStr) ?>–<?= $e($chunkEndStr) ?>"
                                                class="rounded bg-white/90 px-1.5 py-0.5 text-[10px] font-semibold text-gray-700 hover:bg-red-100 hover:text-red-700 dark:bg-black/30 dark:text-gray-200 dark:hover:bg-red-500/30">
                                            Liberar
                                        </button>
                                    </form>
                                </div>
                            <?php
                                endfor;
                            endforeach;
                            ?>

                            <?php foreach ($byProvider[(int) $pv['id']] ?? [] as $a):
                                $apptStart = (int) date('H', strtotime($a['starts_at'])) * 60 + (int) date('i', strtotime($a['starts_at']));
                                $duration = max(15, (int) $a['duration_minutes']);
                                $top = max(2, ($apptStart - $startMin) * $pxPerMin);
                                $height = max(48, $duration * $pxPerMin);
                                $st = (string) $a['status'];
                                $stStyle = ColorPalette::status($st);
                                $chStyle = ColorPalette::chair((int) $a['chair_id'], $chairColorMap);
                                $label = $statuses[$st] ?? $stStyle['label'];
                            ?>
                                <a class="absolute left-1 right-1 z-10 flex flex-col justify-between overflow-hidden rounded-md border-l-4 shadow-sm transition hover:brightness-95 <?= $st === 'no_show' ? 'border border-dashed opacity-90 ' : 'border ' ?><?= $stStyle['card'] ?>"
                                   href="/dashboard/agenda/citas/<?= (int) $a['id'] ?>?desde=<?= rawurlencode($returnUrl) ?>"
                                   style="top: <?= (int) $top ?>px; height: <?= (int) $height ?>px; border-left-color: <?= $e($stStyle['dot']) ?>"
                                   title="<?= $e($a['patient_name'] . ' · ' . $a['chair_name'] . ($a['patient_phone'] ? ' · ' . $a['patient_phone'] : '')) ?>">
                                    <div class="flex items-center justify-between gap-1 px-2 pt-1">
                                        <span class="truncate text-xs font-semibold"><?= $e($a['patient_name']) ?></span>
                                        <span class="shrink-0 text-[10px] font-medium opacity-85"><?= $e(date('H:i', strtotime($a['starts_at']))) ?></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-1 px-2 pb-1">
                                        <div class="flex min-w-0 items-center gap-1">
                                            <span class="inline-flex shrink-0 items-center gap-1 rounded px-1.5 py-0.5 text-[9px] font-bold leading-none <?= $chStyle['cardPill'] ?>">
                                                <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= $e($chStyle['dot']) ?>"></span>
                                                <?= $e($a['chair_name']) ?>
                                            </span>
                                            <span class="truncate text-[10px] opacity-80"><?= $e($a['procedures'] ?: 'Consulta') ?></span>
                                        </div>
                                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-[9px] font-bold uppercase <?= $stStyle['badge'] ?>">
                                            <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= $e($stStyle['dot']) ?>"></span>
                                            <?= $e($label) ?>
                                        </span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <!-- Línea de "ahora" (solo hoy, dentro del horario) -->
                    <?php if ($showNow): ?>
                        <div class="pointer-events-none absolute left-14 right-0 z-30 border-t-2 border-red-400" style="top: <?= ($nowMin - $startMin) * $pxPerMin ?>px">
                            <span class="-mt-[6px] -ml-[5px] block h-3 w-3 rounded-full bg-red-500"></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <p class="mt-2 text-xs text-gray-500 dark:text-night-muted">
            Cada columna tiene el color del dentista; cada tarjeta se diferencia por estado y muestra el color de su sillón. Toca una cita para ver su ficha o un espacio libre para agendar.
        </p>
    <?php endif; ?>
<?php endif; ?>

    <!-- Hoja de acción rápida táctil al tocar un hueco libre -->
    <div x-show="slotMenu"
         x-cloak
         @keydown.escape.window="slotMenu = false"
         class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center">
        <div @click.outside="slotMenu = false"
             class="card w-full max-w-sm space-y-3 p-5 shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 pb-2 dark:border-white/10">
                <div>
                    <p class="text-sm font-bold text-navy dark:text-white" x-text="slotProviderName"></p>
                    <p class="text-xs text-gray-500 dark:text-night-muted">Horario: <span class="font-semibold" x-text="slotHora"></span></p>
                </div>
                <button type="button" @click="slotMenu = false" class="rounded-lg p-2 text-lg leading-none text-gray-400 hover:bg-gray-100 dark:hover:bg-white/10">&times;</button>
            </div>
            <div class="grid gap-2.5">
                <a :href="'/dashboard/agenda/citas/nueva?fecha=<?= rawurlencode($date) ?>&hora=' + encodeURIComponent(slotHora) + '&dentista=' + slotProviderId"
                   class="btn-touch btn-touch-primary w-full justify-center py-3 text-base">
                    + Agendar cita aquí
                </a>
                <button type="button"
                        @click="slotMenu = false; openBlock(slotProviderId, slotHora)"
                        class="btn-touch w-full justify-center border border-amber-400 bg-amber-50 py-3 text-base text-amber-900 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200">
                    Marcar hora muerta
                </button>
            </div>
        </div>
    </div>

    <!-- Modal: Atajo para asistente — elegir día, todos o un solo doctor y copiar horarios al portapapeles -->
    <div x-show="availModal"
         x-cloak
         @keydown.escape.window="availModal = false"
         class="fixed inset-0 z-50 flex items-end justify-center bg-black/55 p-3 sm:items-center sm:p-4">
        <div @click.outside="availModal = false"
             class="card max-h-[92vh] w-full max-w-2xl space-y-4 overflow-y-auto p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-gray-200 pb-3 dark:border-white/10">
                <div>
                    <h2 class="text-base font-bold text-navy dark:text-white">📋 Copiar horarios disponibles</h2>
                    <p class="text-xs text-gray-500 dark:text-night-muted">
                        <span class="font-semibold text-navy dark:text-gold-light" x-text="availFechaLarga"></span>
                        <span x-show="availIsToday" x-cloak> (hoy)</span>
                        — elige el día y si deseas copiar todos los doctores o uno solo
                    </p>
                </div>
                <button type="button" @click="availModal = false" aria-label="Cerrar"
                        class="rounded-lg p-2 text-lg leading-none text-gray-400 hover:bg-gray-100 dark:hover:bg-white/10">&times;</button>
            </div>

            <!-- 1. Selector de día + 2. Selector de doctor (todos o uno solo) + 3. Formato -->
            <div class="space-y-3">
                <!-- 1. Elegir el día -->
                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3 dark:border-white/10 dark:bg-white/5">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <label for="avail-date-picker" class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">
                            1. Elegir el día
                        </label>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button"
                                    @click="setAvailQuickDate(availMeta.todayDate)"
                                    :disabled="availLoading"
                                    :class="availDate === availMeta.todayDate
                                        ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                                        : 'border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-white'"
                                    class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition">
                                Hoy
                            </button>
                            <button type="button"
                                    @click="setAvailQuickDate(availMeta.tomorrowDate)"
                                    :disabled="availLoading"
                                    :class="availDate === availMeta.tomorrowDate
                                        ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                                        : 'border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-white'"
                                    class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition">
                                Mañana
                            </button>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button"
                                @click="stepAvailDay(-1)"
                                :disabled="availLoading || (availMeta.todayDate && availDate <= availMeta.todayDate)"
                                class="inline-flex min-h-[40px] items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy transition hover:border-gold disabled:cursor-not-allowed disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-white">
                            &larr; Día ant.
                        </button>
                        <input id="avail-date-picker"
                               type="date"
                               x-model="availDate"
                               :min="availMeta.todayDate"
                               :disabled="availLoading"
                               @change="loadAvailabilityForDate(availDate)"
                               class="min-h-[40px] flex-1 min-w-[150px] rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-navy focus:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-white">
                        <button type="button"
                                @click="stepAvailDay(1)"
                                :disabled="availLoading"
                                class="inline-flex min-h-[40px] items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy transition hover:border-gold disabled:cursor-not-allowed disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-white">
                            Sig. día &rarr;
                        </button>
                    </div>
                </div>

                <!-- 2. Elegir doctor: Todos o un solo doctor -->
                <div>
                    <span class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">
                        2. Elegir doctor (todos o uno solo)
                    </span>
                    <div class="flex flex-wrap gap-2">
                        <button type="button"
                                @click="availProvider = 'all'; rebuildAvailabilityText()"
                                :class="availProvider === 'all'
                                    ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                                    : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-white'"
                                class="min-h-[40px] rounded-lg border px-3 py-1.5 text-xs font-semibold transition">
                            Todos los doctores
                        </button>
                        <template x-for="pv in availMeta.providers" :key="pv.id">
                            <button type="button"
                                    @click="availProvider = String(pv.id); rebuildAvailabilityText()"
                                    :class="availProvider === String(pv.id)
                                        ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                                        : 'border-gray-300 bg-white text-gray-700 hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-white'"
                                    class="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition">
                                <span class="h-2 w-2 rounded-full" :style="'background-color:' + pv.dot"></span>
                                <span x-text="pv.name"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="inline-flex rounded-lg border border-gray-300 bg-gray-100 p-0.5 text-xs dark:border-white/15 dark:bg-night-elevated">
                        <button type="button"
                                @click="availFormat = 'slots'; rebuildAvailabilityText()"
                                :class="availFormat === 'slots' ? 'bg-navy text-white shadow-sm dark:bg-gold dark:text-navy' : 'text-gray-600 dark:text-night-muted'"
                                class="rounded-md px-3 py-1.5 font-semibold transition">
                            Horas (10:00, 10:30…)
                        </button>
                        <button type="button"
                                @click="availFormat = 'ranges'; rebuildAvailabilityText()"
                                :class="availFormat === 'ranges' ? 'bg-navy text-white shadow-sm dark:bg-gold dark:text-navy' : 'text-gray-600 dark:text-night-muted'"
                                class="rounded-md px-3 py-1.5 font-semibold transition">
                            Rangos (10:00–12:00)
                        </button>
                    </div>

                    <template x-if="availIsToday">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-300/60 bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-900 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-200">
                            Solo horarios futuros (ahora: <span x-text="availNowTime"></span>)
                        </span>
                    </template>
                </div>
            </div>

            <div x-show="availLoading" x-cloak
                 class="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-4 text-center text-xs font-medium text-gray-500 dark:border-white/15 dark:bg-night-elevated dark:text-night-muted">
                Consultando horarios disponibles del día seleccionado…
            </div>

            <template x-if="!availLoading && availClosed">
                <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-200">
                    El consultorio está cerrado en esta fecha. Elige otro día arriba.
                </div>
            </template>

            <!-- Resumen visual por dentista (clic en un bloque abre Nueva cita en esa hora + botón rápido para copiar solo ese doctor) -->
            <div x-show="!availLoading && !availClosed" class="space-y-2.5">
                <template x-for="pv in filteredAvailProviders()" :key="pv.id">
                    <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3 dark:border-white/10 dark:bg-white/5">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 rounded-full" :style="'background-color:' + pv.dot"></span>
                                <span class="text-sm font-semibold text-navy dark:text-white" x-text="pv.name"></span>
                                <template x-if="pv.specialty">
                                    <span class="text-xs text-gray-500 dark:text-night-muted" x-text="'· ' + pv.specialty"></span>
                                </template>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-medium text-gray-500 dark:text-night-muted"
                                      x-text="freeSlotsFor(pv.id).length + ' libre(s)'"></span>
                                <button type="button"
                                        @click="copySingleProvider(pv)"
                                        :class="availCopiedDoctorId === String(pv.id)
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-navy/30 bg-white text-navy hover:border-gold dark:border-white/20 dark:bg-night-elevated dark:text-gold-light'"
                                        class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition">
                                    <span x-text="availCopiedDoctorId === String(pv.id) ? '✓ Copiado' : '📋 Copiar solo este doctor'"></span>
                                </button>
                            </div>
                        </div>
                        <template x-if="freeSlotsFor(pv.id).length === 0">
                            <p class="text-xs italic text-gray-500 dark:text-night-muted">Sin horarios disponibles en este día.</p>
                        </template>
                        <template x-if="freeSlotsFor(pv.id).length > 0">
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="slot in freeSlotsFor(pv.id)" :key="slot.start">
                                    <a :href="'/dashboard/agenda/citas/nueva?fecha=' + encodeURIComponent(availDate) + '&hora=' + encodeURIComponent(slot.start) + '&dentista=' + pv.id"
                                       title="Agendar cita a esta hora"
                                       class="rounded-lg border border-emerald-300 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-900 transition hover:bg-emerald-100 dark:border-emerald-500/35 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/25"
                                       x-text="slot.start"></a>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <!-- Texto editable listo para copiar o abrir en WhatsApp -->
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <label for="avail-template-text" class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">
                        3. Mensaje listo para el portapapeles (editable)
                    </label>
                    <button type="button"
                            @click="rebuildAvailabilityText()"
                            class="text-xs font-medium text-navy underline hover:text-gold dark:text-gold-light">
                        Restablecer texto
                    </button>
                </div>
                <textarea id="avail-template-text"
                          x-model="availText"
                          rows="7"
                          class="w-full rounded-xl border border-gray-300 px-3 py-2.5 font-sans text-sm leading-relaxed focus:border-gold focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-white"></textarea>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-200 pt-3 dark:border-white/10">
                <button type="button" @click="availModal = false"
                        class="btn-touch border border-gray-300 bg-white text-gray-700 dark:border-white/15 dark:bg-night-card dark:text-white">
                    Cerrar
                </button>
                <a :href="whatsappShareHref()"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn-touch border border-green-400 bg-green-50 text-green-800 hover:bg-green-100 dark:border-green-500/40 dark:bg-green-500/15 dark:text-green-200">
                    Abrir en WhatsApp
                </a>
                <button type="button"
                        @click="copyAvailabilityText()"
                        :class="availCopied ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'btn-touch-primary'"
                        class="btn-touch min-w-[190px]">
                    <span x-text="availCopied ? '✓ ¡Copiado al portapapeles!' : '📋 Copiar al portapapeles'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal visual para marcar hora muerta / espacio ocupado (diseño táctil para tablet) -->
    <div x-show="blockModal"
         x-cloak
         @keydown.escape.window="blockModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3 sm:p-4">
        <div @click.outside="blockModal = false"
             class="card max-h-[92vh] w-full max-w-xl space-y-4 overflow-y-auto p-5 shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 pb-3 dark:border-white/10">
                <div>
                    <h2 class="text-base font-bold text-navy dark:text-white">Marcar hora muerta / ocupado</h2>
                    <p class="text-xs text-gray-500 dark:text-night-muted">Toca los bloques libres que deseas ocupar (pueden ser seguidos o separados).</p>
                </div>
                <button type="button" @click="blockModal = false" class="rounded-lg p-2 text-lg leading-none text-gray-400 hover:bg-gray-100 dark:hover:bg-white/10">&times;</button>
            </div>

            <form method="post" action="/dashboard/agenda/bloqueos" class="space-y-4">
                <?= \Dental\Core\Csrf::field() ?>
                <input type="hidden" name="date" value="<?= $e($date) ?>">
                <input type="hidden" name="provider_id" :value="blockProvider">
                <input type="hidden" name="slots_json" :value="slotsPayload()">

                <!-- Selector táctil de dentista -->
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-gray-700 dark:text-night-text">Dentista</label>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($providers as $pv):
                            $pvStyle = ColorPalette::provider((int) $pv['id'], $providerColorMap); ?>
                            <button type="button"
                                    @click="selectProvider('<?= (int) $pv['id'] ?>')"
                                    :class="blockProvider === '<?= (int) $pv['id'] ?>'
                                        ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                                        : 'border-gray-300 bg-white text-gray-700 dark:border-white/15 dark:bg-night-card dark:text-white'"
                                    class="inline-flex min-h-[42px] items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold transition">
                                <span class="h-2 w-2 rounded-full" style="background-color: <?= $e($pvStyle['dot']) ?>"></span>
                                <?= $e($pv['name']) ?>
                            </button>
                        <?php endforeach; ?>
                        <button type="button"
                                @click="selectProvider('0')"
                                :class="blockProvider === '0'
                                    ? 'border-navy bg-navy text-white dark:border-gold dark:bg-gold dark:text-navy'
                                    : 'border-gray-300 bg-white text-gray-700 dark:border-white/15 dark:bg-night-card dark:text-white'"
                                class="min-h-[42px] rounded-lg border px-3 py-2 text-xs font-semibold transition">
                            Todos
                        </button>
                    </div>
                </div>

                <!-- Grilla visual de horarios del día -->
                <div>
                    <div class="mb-1.5 flex items-center justify-between">
                        <label class="text-xs font-semibold text-gray-700 dark:text-night-text">Agenda del día (bloques de 30 min)</label>
                        <div class="flex items-center gap-2 text-[10px] text-gray-500 dark:text-night-muted">
                            <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded border border-gray-300 bg-white"></span>Libre</span>
                            <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded border border-blue-300 bg-blue-100"></span>Cita</span>
                            <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded border border-gray-400 bg-gray-200"></span>Ocupado</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        <template x-for="(slot, idx) in currentSlots()" :key="slot.start">
                            <button type="button"
                                    :disabled="slot.state !== 'free'"
                                    @click="tapSlot(idx)"
                                    :class="{
                                        'border-gold bg-navy text-white shadow-sm ring-2 ring-gold/40': isSelected(idx),
                                        'border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white': slot.state === 'free' && !isSelected(idx),
                                        'cursor-not-allowed border-blue-200 bg-blue-50 text-blue-800/70 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-300/70': slot.state === 'appointment',
                                        'cursor-not-allowed border-dashed border-gray-300 bg-gray-100 text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400': slot.state === 'block',
                                        'cursor-not-allowed border-gray-200 bg-gray-100/70 text-gray-400 opacity-60 dark:border-white/5 dark:bg-white/[0.03] dark:text-gray-500': slot.state === 'past'
                                    }"
                                    class="flex min-h-[48px] flex-col items-center justify-center rounded-lg border px-2 py-1.5 text-center transition">
                                <span class="text-xs font-bold" x-text="slot.start"></span>
                                <span class="text-[10px] opacity-80" x-text="isSelected(idx) ? 'Seleccionado' : slot.label"></span>
                            </button>
                        </template>
                    </div>

                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs text-gray-500 dark:text-night-muted" x-show="selectedIndices.length > 0">
                            <span class="font-semibold text-navy dark:text-white" x-text="selectedIndices.length"></span> bloque(s) seleccionado(s)
                        </span>
                        <button type="button" x-show="selectedIndices.length > 0" @click="selectedIndices = []"
                                class="text-xs font-semibold text-navy underline hover:text-gold dark:text-gold-light">
                            Limpiar selección
                        </button>
                    </div>
                </div>

                <!-- Resumen del rango elegido -->
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm dark:border-white/10 dark:bg-white/5">
                    <template x-if="selectedIndices.length > 0">
                        <span class="font-semibold text-navy dark:text-white">
                            Horario a ocupar: <span x-text="summaryText()"></span>
                        </span>
                    </template>
                    <template x-if="selectedIndices.length === 0">
                        <span class="text-xs text-gray-500 dark:text-night-muted">Toca uno o más bloques libres en la grilla.</span>
                    </template>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-night-text">Motivo (opcional)</label>
                    <input type="text" name="reason" x-model="blockReason" maxlength="255"
                           placeholder="Motivo del bloqueo"
                           class="min-h-[44px] w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="blockModal = false"
                            class="btn-touch border border-gray-300 bg-white text-gray-700 dark:border-white/15 dark:bg-night-card dark:text-white">
                        Cancelar
                    </button>
                    <button type="submit"
                            :disabled="selectedIndices.length === 0"
                            :class="selectedIndices.length === 0 ? 'opacity-50 cursor-not-allowed' : ''"
                            class="btn-touch btn-touch-primary">
                        Marcar ocupado
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
