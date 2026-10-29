<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$isToday = $date === date('Y-m-d');

// Fecha larga en español: "lunes 26 de octubre de 2026".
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
$pxPerMin = 1.0;
$totalHeight = (int) ($totalMin * $pxPerMin);

// Línea de "ahora" (solo si es hoy y estamos dentro del horario).
$nowMin = ((int) date('G')) * 60 + (int) date('i');
$showNow = $isToday && ! $closed && $nowMin >= $startMin && $nowMin <= $endMin;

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
<div id="agenda-day" class="mb-4">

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
        <?php if (! $closed && ! empty($providers)): ?>
            <p class="text-xs font-medium text-gray-400 dark:text-night-muted">
                Haz clic en un horario libre para agendar una cita
            </p>
        <?php endif; ?>
    </div>

    <!-- Línea 2: controles (un nivel debajo del título) -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="/agenda?fecha=<?= $e($prev) ?>"
               hx-get="/agenda?fecha=<?= $e($prev) ?>"
               hx-target="#agenda-day"
               hx-swap="innerHTML"
               hx-push-url="true"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Ayer</a>
            <form hx-get="/agenda"
                  hx-target="#agenda-day"
                  hx-swap="innerHTML"
                  hx-push-url="true"
                  class="flex items-center gap-2">
                <input type="date" name="fecha" value="<?= $e($date) ?>"
                       class="min-h-[44px] rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                <button type="submit" class="min-h-[44px] rounded-lg bg-navy px-3 py-2 text-sm font-medium text-white transition hover:opacity-90">Ir</button>
            </form>
            <a href="/agenda?fecha=<?= $e($next) ?>"
               hx-get="/agenda?fecha=<?= $e($next) ?>"
               hx-target="#agenda-day"
               hx-swap="innerHTML"
               hx-push-url="true"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Mañana &rarr;</a>
            <?php if (! $isToday): ?>
                <a href="/agenda"
                   hx-get="/agenda"
                   hx-target="#agenda-day"
                   hx-swap="innerHTML"
                   hx-push-url="true"
                   class="btn-touch border border-navy bg-white text-navy hover:bg-navy hover:text-white dark:border-white/25 dark:bg-night-card dark:text-white dark:hover:bg-white/10">Hoy</a>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <a href="/agenda/semana?fecha=<?= $e($date) ?>" class="btn-touch bg-navy text-white hover:opacity-90">Semana</a>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                <a href="/agenda/buscador?desde=<?= $e($date) ?>"
                   class="font-medium text-navy underline underline-offset-2 hover:text-gold dark:text-gold-light">Buscar hueco</a>
                <a href="/agenda/series/nueva?fecha=<?= $e($date) ?>"
                   class="font-medium text-navy underline underline-offset-2 hover:text-gold dark:text-gold-light">Nueva serie</a>
            </div>
            <a href="/agenda/citas/nueva?fecha=<?= $e($date) ?>" class="btn-touch btn-touch-primary">+ Nueva cita</a>
        </div>
    </div>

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
            <?php $minWidth = 56 + max(1, count($providers)) * 220; ?>
            <div style="min-width: <?= $minWidth ?>px">
                <!-- Cabecera de dentistas (pegajosa al hacer scroll vertical) -->
                <div class="sticky top-0 z-30 flex border-b border-gray-200 dark:border-white/10">
                    <div class="sticky left-0 z-40 w-14 shrink-0 border-r border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-night-elevated"></div>
                    <?php foreach ($providers as $pv): ?>
                        <div class="flex-1 border-r border-gray-200 bg-navy px-2 py-2 last:border-r-0 dark:border-white/10">
                            <p class="truncate text-sm font-semibold text-white"><?= $e($pv['name']) ?></p>
                            <p class="truncate text-[11px] text-gold-light"><?= $pv['type'] === 'guest' ? 'Invitado' : 'Interno' ?><?= $pv['specialty'] ? ' · ' . $e($pv['specialty']) : '' ?></p>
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

                    <?php foreach ($providers as $pv): ?>
                        <div class="relative flex-1 border-r border-gray-200 last:border-r-0 dark:border-white/10" style="height: <?= $totalHeight ?>px">
                            <?php for ($m = $startMin - ($startMin % 60); $m < $endMin; $m += 60): ?>
                                <?php if ($m < $startMin) continue; ?>
                                <div class="absolute inset-x-0 border-t border-gray-100 dark:border-white/10" style="top: <?= ($m - $startMin) * $pxPerMin ?>px"></div>
                            <?php endfor; ?>

                            <!-- Horarios libres: clic = crear cita prellenada
                                 (fecha, hora y dentista de la columna). -->
                            <?php for ($m = $startMin - ($startMin % 30); $m + 30 <= $endMin; $m += 30): ?>
                                <?php if ($m < $startMin) continue;
                                $slotHora = str_pad((string) intdiv($m, 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT); ?>
                                <a href="/agenda/citas/nueva?fecha=<?= rawurlencode($date) ?>&amp;hora=<?= rawurlencode($slotHora) ?>&amp;dentista=<?= (int) $pv['id'] ?>"
                                   title="Agendar cita a las <?= $e($slotHora) ?> con <?= $e($pv['name']) ?>"
                                   class="group absolute inset-x-0 flex items-start justify-center transition hover:bg-gold/15"
                                   style="top: <?= ($m - $startMin) * $pxPerMin ?>px; height: <?= (int) (30 * $pxPerMin) ?>px">
                                    <span class="mt-1 text-[10px] font-semibold text-navy opacity-0 transition group-hover:opacity-100 dark:text-gold-light">+ Agendar</span>
                                </a>
                            <?php endfor; ?>

                            <?php foreach ($byProvider[(int) $pv['id']] ?? [] as $a):
                                $apptStart = (int) date('H', strtotime($a['starts_at'])) * 60 + (int) date('i', strtotime($a['starts_at']));
                                $duration = max(15, (int) $a['duration_minutes']);
                                $top = max(2, ($apptStart - $startMin) * $pxPerMin);
                                $height = max(44, $duration * $pxPerMin);
                                $label = $statuses[(string) $a['status']] ?? (string) $a['status'];
                            ?>
                                <a class="absolute left-1 right-1 z-10 flex flex-col justify-between rounded-md border-l-4 shadow-sm transition hover:brightness-95 <?= $colorFor((string) $a['status']) ?>"
                                   href="/agenda/citas/<?= (int) $a['id'] ?>?desde=<?= rawurlencode('/agenda?fecha=' . $date) ?>"
                                   style="top: <?= (int) $top ?>px; height: <?= (int) $height ?>px"
                                   title="<?= $e($a['patient_phone']) ?>">
                                    <div class="flex items-center justify-between gap-1 px-2 pt-1">
                                        <span class="truncate text-xs font-semibold"><?= $e($a['patient_name']) ?></span>
                                        <span class="shrink-0 text-[10px] opacity-80"><?= $e(date('H:i', strtotime($a['starts_at']))) ?></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-1 px-2 pb-1">
                                        <span class="truncate text-[10px] opacity-80"><?= $e($a['procedures'] ?? 'Consulta') ?> · <?= $e($a['chair_name']) ?></span>
                                        <span class="shrink-0 rounded bg-black/5 px-1 text-[9px] font-semibold uppercase dark:bg-white/10"><?= $e($label) ?></span>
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
            Cada columna es un dentista; la posición vertical es la hora. Cita abierta = clic en la ficha; espacio libre = clic para agendar.
        </p>
    <?php endif; ?>
<?php endif; ?>
</div>
