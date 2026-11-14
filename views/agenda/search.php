<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$f = $filters;
$dayNames = [
    'Monday' => 'lunes', 'Tuesday' => 'martes', 'Wednesday' => 'miércoles',
    'Thursday' => 'jueves', 'Friday' => 'viernes', 'Saturday' => 'sábado', 'Sunday' => 'domingo',
];
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Buscador de disponibilidad</h1>
    <a href="/agenda" class="text-sm font-medium text-navy underline hover:text-gold dark:text-gold-light">&larr; Volver a la agenda</a>
</div>

<div class="card mb-4 p-6">
    <form method="get" action="/agenda/buscador" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Desde</span>
            <input type="date" name="desde" min="<?= date('Y-m-d') ?>" value="<?= $e($f['desde']) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Hasta</span>
            <input type="date" name="hasta" min="<?= date('Y-m-d') ?>" value="<?= $e($f['hasta']) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Procedimiento</span>
            <select name="procedimiento"
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="0">— Duración manual —</option>
                <?php foreach ($procedures as $pr): ?>
                    <option value="<?= (int) $pr['id'] ?>" <?= (int) $f['procedimiento'] === (int) $pr['id'] ? 'selected' : '' ?>>
                        <?= $e($pr['name']) ?> (<?= (int) $pr['default_duration_minutes'] ?> min)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Duración (min)</span>
            <input type="number" name="duracion" min="15" max="600" step="5" value="<?= (int) $f['duracion'] ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>
        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Dentista</span>
            <select name="dentista"
                    class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                <option value="0">Cualquiera</option>
                <?php foreach ($providers as $pr): ?>
                    <option value="<?= (int) $pr['id'] ?>" <?= (int) $f['dentista'] === (int) $pr['id'] ? 'selected' : '' ?>>
                        <?= $e($pr['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="flex items-end sm:col-span-2 lg:col-span-5">
            <button type="submit" class="btn-touch btn-touch-primary">Buscar huecos</button>
        </div>
    </form>
</div>

<p class="mb-3 text-sm text-gray-500 dark:text-night-muted">
    <?= count($slots) ?> hueco<?= count($slots) === 1 ? '' : 's' ?> disponible<?= count($slots) === 1 ? '' : 's' ?>.
    El enlace "Agendar" abre el formulario ya rellenado con el hueco elegido.
</p>

<?php if ($slots === []): ?>
    <div class="card p-8 text-center text-sm text-gray-500 dark:text-night-muted">
        No hay huecos libres en ese rango con esos criterios. Prueba otros días, otro dentista o una duración menor.
    </div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($slots as $slot): ?>
            <?php
            $day = date('w', strtotime($slot['fecha']));
            $dayName = $dayNames[date('D', strtotime($slot['fecha']))] ?? '';
            $href = '/agenda/citas/nueva?fecha=' . urlencode($slot['fecha'])
                . '&hora=' . urlencode($slot['hora'])
                . '&dentista=' . (int) $slot['provider_id']
                . '&sillon=' . (int) $slot['chair_id']
                . '&duracion=' . (int) $slot['duration']
                . ($f['procedimiento'] > 0 ? '&procedimiento=' . (int) $f['procedimiento'] : '');
            ?>
            <div class="card flex flex-wrap items-center justify-between gap-3 p-4"
                 data-fecha="<?= $e($slot['fecha']) ?>" data-hora="<?= $e($slot['hora']) ?>"
                 data-provider="<?= (int) $slot['provider_id'] ?>" data-chair="<?= (int) $slot['chair_id'] ?>">
                <div>
                    <p class="font-semibold text-navy dark:text-gold-light">
                        <?= $e(date('d/m/Y', strtotime($slot['fecha']))) ?> (<?= $e($dayName) ?>) · <?= $e($slot['hora']) ?>–<?= $e(date('H:i', strtotime($slot['end']))) ?>
                    </p>
                    <p class="text-sm text-gray-500 dark:text-night-muted">
                        <?= $e($slot['provider_name']) ?> · Sillón <?= $e($slot['chair_name']) ?> · <?= (int) $slot['duration'] ?> min
                    </p>
                </div>
                <a href="<?= $e($href) ?>" class="btn-touch btn-touch-primary">Agendar</a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
