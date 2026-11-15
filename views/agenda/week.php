<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$nombresDomingo = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$abrevMes = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$today = date('Y-m-d');
$weekStart = $days[0];
$weekEndPrev = date('Y-m-d', strtotime($weekStart . ' -7 days'));
$weekEndNext = date('Y-m-d', strtotime($weekStart . ' +7 days'));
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
<div id="agenda-week" class="mb-4">

    <!-- Línea 1: título + rango de la semana -->
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="section-title">Agenda de la semana</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-night-muted">
                Semana del <?= $e(date('d/m/Y', strtotime($weekStart))) ?> al <?= $e(date('d/m/Y', strtotime($weekStart . ' +6 days'))) ?>
            </p>
        </div>
        <p class="text-xs font-medium text-gray-400 dark:text-night-muted">
            Toca un día para ver su agenda completa
        </p>
    </div>

    <!-- Línea 2: controles (un nivel debajo del título) -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="/agenda/semana?fecha=<?= $e($weekEndPrev) ?>"
               hx-get="/agenda/semana?fecha=<?= $e($weekEndPrev) ?>"
               hx-target="#agenda-week"
               hx-swap="innerHTML"
               hx-push-url="true"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Anterior</a>
            <a href="/agenda/semana"
               hx-get="/agenda/semana"
               hx-target="#agenda-week"
               hx-swap="innerHTML"
               hx-push-url="true"
               class="btn-touch border border-navy bg-white text-navy hover:bg-navy hover:text-white dark:border-white/25 dark:bg-night-card dark:text-white dark:hover:bg-white/10">Esta semana</a>
            <a href="/agenda/semana?fecha=<?= $e($weekEndNext) ?>"
               hx-get="/agenda/semana?fecha=<?= $e($weekEndNext) ?>"
               hx-target="#agenda-week"
               hx-swap="innerHTML"
               hx-push-url="true"
               class="btn-touch border border-gray-300 bg-white text-navy hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Siguiente &rarr;</a>
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <a href="/agenda?fecha=<?= $e($weekStart) ?>" class="btn-touch bg-navy text-white hover:opacity-90">Día</a>
            <a href="/agenda/citas/nueva?fecha=<?= $e(max($today, $weekStart)) ?>" class="btn-touch btn-touch-primary">+ Nueva cita</a>
        </div>
    </div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="card overflow-x-auto p-0">
    <div class="grid min-w-[900px] grid-cols-7 divide-x divide-gray-200 dark:divide-white/5">
        <?php foreach ($days as $day):
            $isToday = $day === $today;
            $w = (int) date('w', strtotime($day));
            $d = (int) date('j', strtotime($day));
            $m = (int) date('n', strtotime($day));
            $dayAppointments = $byDate[$day] ?? [];
        ?>
            <div class="min-h-[420px]">
                <a href="/agenda?fecha=<?= $e($day) ?>" class="block border-b border-gray-200 px-2 py-2 transition hover:opacity-90 dark:border-white/10 <?= $isToday ? 'bg-gold/20' : 'bg-gray-50 dark:bg-night-elevated' ?>">
                    <p class="text-xs font-semibold <?= $isToday ? 'text-navy dark:text-white' : 'text-gray-600 dark:text-gray-300' ?>"><?= $e($nombresDomingo[$w]) ?></p>
                    <p class="text-sm font-bold <?= $isToday ? 'text-navy dark:text-white' : 'text-gray-500 dark:text-gray-400' ?>"><?= $d ?> <?= $e($abrevMes[$m]) ?><?= $isToday ? ' · hoy' : '' ?></p>
                </a>

                <div class="space-y-2 p-2">
                    <?php if (empty($dayAppointments)): ?>
                        <p class="py-6 text-center text-xs text-gray-300 dark:text-night-muted">—</p>
                    <?php endif; ?>
                    <?php foreach ($dayAppointments as $a):
                        $label = $statuses[(string) $a['status']] ?? (string) $a['status'];
                    ?>
                        <a href="/agenda/citas/<?= (int) $a['id'] ?>?desde=<?= rawurlencode('/agenda/semana?fecha=' . $weekStart) ?>"
                           class="block rounded-md border-l-4 px-2 py-2 shadow-sm transition hover:brightness-95 <?= $colorFor((string) $a['status']) ?>"
                           title="<?= $e($a['patient_phone']) ?>">
                            <p class="truncate text-xs font-semibold"><?= $e($a['patient_name']) ?></p>
                            <p class="truncate text-[11px] opacity-80"><?= $e(date('H:i', strtotime($a['starts_at']))) ?> · <?= $e($a['provider_name']) ?></p>
                            <p class="truncate text-[10px] opacity-70"><?= $e($label) ?> · <?= $e($a['chair_name']) ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<p class="mt-2 text-xs text-gray-500 dark:text-night-muted">
    Día resaltado = hoy. Cada tarjeta abre la ficha de la cita.
</p>
</div>
