<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
// $old solo trae valores del horario cuando incluye los días (no cuando
// vuelve de un error de reglamento o plantilla).
$hours = (is_array($old ?? null) && array_key_exists('lunes', $old)) ? $old : $hours;
$activeTab = 'clinic';
$canManageSettings = true;
require __DIR__ . '/../partials/settings_tabs.php';
?>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<?php if (! empty($errors)): ?>
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-300">
        <?php foreach ($errors as $err): ?>
            <p><?= $e($err) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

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
    $topTables = array_slice($dbStorage['tables'] ?? [], 0, 8);
?>
<div id="memoria-bd" class="card mb-6 p-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 class="text-lg font-semibold text-navy dark:text-white">Memoria de la base de datos</h2>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $badgeClass ?>">
                    <?= $e($dbStorage['status_label'] ?? '') ?>
                </span>
            </div>
            <p class="mt-1 text-xs text-gray-500 dark:text-night-muted">
                Monitoreo del espacio disponible en <?= $e($dbStorage['engine_label'] ?? 'la base de datos') ?>.
                El sistema emite una alerta preventiva al superar el <strong>70%</strong> de uso y una alerta crítica al llegar al <strong>85%</strong>.
                En InfinityFree el plan gratis incluye <strong>5 GB de disco</strong> (web + base de datos).
            </p>
        </div>

        <form method="post" action="/configuracion/memoria-bd">
            <?= \Dental\Core\Csrf::field() ?>
            <input type="hidden" name="action" value="refresh">
            <button type="submit"
                    class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:bg-gold/10 dark:border-white/15 dark:text-night-text dark:hover:bg-white/5">
                ↻ Actualizar medición
            </button>
        </form>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 dark:border-white/10 dark:bg-night-elevated">
            <p class="text-xs text-gray-500 dark:text-night-muted">Memoria disponible (restante)</p>
            <p class="mt-1 text-xl font-bold text-navy dark:text-white"><?= $e($dbStorage['remaining_formatted'] ?? '') ?></p>
            <p class="text-xs font-medium text-emerald-600 dark:text-emerald-400"><?= $e($dbStorage['remaining_percent'] ?? '') ?>% libre</p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 dark:border-white/10 dark:bg-night-elevated">
            <p class="text-xs text-gray-500 dark:text-night-muted">Memoria ocupada</p>
            <p class="mt-1 text-xl font-bold text-navy dark:text-white"><?= $e($dbStorage['used_formatted'] ?? '') ?></p>
            <p class="text-xs text-gray-500 dark:text-night-muted">
                <?= $e($dbStorage['raw_used_percent'] ?? '') ?>% del límite (tablas: <?= $e($dbStorage['tables_formatted'] ?? '') ?>)
                <?php if (! empty($dbStorage['size_is_estimate'])): ?>
                    <span title="MySQL estima el tamaño de las tablas InnoDB">(≈)</span>
                <?php endif; ?>
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 dark:border-white/10 dark:bg-night-elevated">
            <p class="text-xs text-gray-500 dark:text-night-muted">Capacidad del hosting</p>
            <p class="mt-1 text-xl font-bold text-navy dark:text-white"><?= $e($dbStorage['limit_formatted'] ?? '') ?></p>
            <p class="text-xs text-gray-500 dark:text-night-muted">Motor: <?= $e($dbStorage['engine_label'] ?? '') ?></p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 dark:border-white/10 dark:bg-night-elevated">
            <p class="text-xs text-gray-500 dark:text-night-muted">Diagnóstico</p>
            <p class="mt-1 text-sm font-semibold text-navy dark:text-white"><?= $e($dbStorage['alert_title'] ?? '') ?></p>
            <p class="mt-0.5 text-xs text-gray-500 dark:text-night-muted">Verificado a las <?= $e($dbStorage['checked_at'] ?? '') ?></p>
        </div>
    </div>

    <div class="mt-4">
        <div class="relative h-3 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">
            <div class="h-full rounded-full transition-all duration-300 <?= $barColor ?>"
                 style="width: <?= max(2, (float) ($dbStorage['used_percent'] ?? 0)) ?>%"></div>
        </div>
        <div class="mt-1.5 flex justify-between text-[11px] text-gray-500 dark:text-night-muted">
            <span>0%</span>
            <span>70% · Alerta preventiva</span>
            <span>85% · Alerta crítica</span>
            <span>100% (<?= $e($dbStorage['limit_formatted'] ?? '') ?>)</span>
        </div>
    </div>

    <div class="mt-5 grid gap-6 border-t border-gray-100 pt-4 dark:border-white/10 lg:grid-cols-2">
        <div>
            <h3 class="text-sm font-semibold text-navy dark:text-white">Límite de memoria según tu servidor</h3>
            <p class="mt-0.5 text-xs text-gray-500 dark:text-night-muted">
                Ajusta el tope en MB para calcular el porcentaje restante. En <strong>InfinityFree</strong> el plan gratis da
                <strong>5 GB de disco</strong> para la web y la base de datos (<?= $e($dbStorage['engine_label'] ?? '') ?>),
                así que ese es el valor por defecto; ajústalo si tu contenido ocupa menos.
            </p>
            <form method="post" action="/configuracion/memoria-bd" class="mt-3 flex flex-wrap items-end gap-2.5">
                <?= \Dental\Core\Csrf::field() ?>
                <input type="hidden" name="action" value="save">
                <label class="block">
                    <span class="text-xs font-medium text-gray-700 dark:text-night-text">Capacidad total (MB)</span>
                    <input type="number" id="db-limit-mb-input" name="db_storage_limit_mb" min="10" max="1048576" required
                           value="<?= (int) ($dbStorage['limit_mb'] ?? 5120) ?>"
                           class="mt-1 w-36 rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </label>
                <button type="submit" class="btn-touch btn-touch-primary">Guardar límite</button>
            </form>
            <div class="mt-2 flex flex-wrap gap-1.5 text-xs">
                <button type="button" onclick="document.getElementById('db-limit-mb-input').value='5120'"
                        class="rounded border border-gray-200 px-2 py-1 text-gray-600 hover:bg-gold/10 dark:border-white/10 dark:text-night-muted">
                    5120 MB (5 GB · plan gratis InfinityFree)
                </button>
                <button type="button" onclick="document.getElementById('db-limit-mb-input').value='1024'"
                        class="rounded border border-gray-200 px-2 py-1 text-gray-600 hover:bg-gold/10 dark:border-white/10 dark:text-night-muted">
                    1024 MB (1 GB)
                </button>
                <button type="button" onclick="document.getElementById('db-limit-mb-input').value='400'"
                        class="rounded border border-gray-200 px-2 py-1 text-gray-600 hover:bg-gold/10 dark:border-white/10 dark:text-night-muted">
                    400 MB
                </button>
            </div>
        </div>

        <?php if ($topTables !== []): ?>
            <div>
                <h3 class="text-sm font-semibold text-navy dark:text-white">Tablas con mayor uso de memoria</h3>
                <div class="mt-2 overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-night-elevated">
                            <tr>
                                <th class="px-3 py-2 text-start font-semibold text-navy dark:text-white">Tabla</th>
                                <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Filas aprox.</th>
                                <th class="px-3 py-2 text-end font-semibold text-navy dark:text-white">Peso</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            <?php foreach ($topTables as $tb): ?>
                                <tr>
                                    <td class="px-3 py-1.5 text-gray-700 dark:text-night-text">
                                        <span class="font-medium"><?= $e($tb['label']) ?></span>
                                        <code class="ms-1 text-[10px] text-gray-400">(<?= $e($tb['name']) ?>)</code>
                                    </td>
                                    <td class="px-3 py-1.5 text-end text-gray-600 dark:text-night-muted"><?= number_format((int) $tb['rows']) ?></td>
                                    <td class="px-3 py-1.5 text-end font-semibold text-navy dark:text-white"><?= $e($tb['formatted']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-2">

    <div class="card p-6">
        <h2 class="mb-4 text-lg font-semibold text-navy dark:text-white">Horario de atención</h2>
        <form method="post" action="/configuracion/horario" class="space-y-3">
            <?= \Dental\Core\Csrf::field() ?>

            <?php foreach ($days as $day):
                $slot = $hours[$day] ?? null;
                $closed = $slot === null;
            ?>
                <div class="flex flex-wrap items-center gap-3 border-b border-gray-100 pb-3 last:border-0 dark:border-white/5">
                    <span class="w-24 text-sm font-medium capitalize text-gray-700 dark:text-night-text"><?= $e($day) ?></span>

                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" name="closed_<?= $e($day) ?>" value="1" <?= $closed ? 'checked' : '' ?>
                               class="h-4 w-4 rounded border-gray-300" onchange="this.closest('div').querySelectorAll('input[type=time]').forEach(t => t.disabled = this.checked)">
                        <span class="text-xs text-gray-500 dark:text-night-muted">Cerrado</span>
                    </label>

                    <input type="time" name="open_<?= $e($day) ?>" value="<?= $e($slot['v'] ?? '09:00') ?>" <?= $closed ? 'disabled' : '' ?>
                           class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <span class="text-xs text-gray-400">a</span>
                    <input type="time" name="close_<?= $e($day) ?>" value="<?= $e($slot['c'] ?? '19:00') ?>" <?= $closed ? 'disabled' : '' ?>
                           class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </div>
            <?php endforeach; ?>

            <button type="submit" class="btn-touch btn-touch-primary mt-2">Guardar horario</button>
        </form>
    </div>

    <div class="card p-6">
        <h2 class="mb-4 text-lg font-semibold text-navy dark:text-white">Nuevo bloqueo</h2>
        <form method="post" action="/configuracion/bloqueos" class="space-y-3">
            <?= \Dental\Core\Csrf::field() ?>

            <?php $ob = $old_block ?? null; ?>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Tipo *</span>
                <select name="type" required
                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <?php foreach ($types as $value => $label): ?>
                        <option value="<?= $e($value) ?>" <?= ($ob['type'] ?? '') === $value ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Dentista (vacío = global)</span>
                <select name="provider_id"
                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    <option value="">— Todos —</option>
                    <?php foreach ($providers as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) ($ob['providerId'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>>
                            <?= $e($p['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha inicio *</span>
                    <input type="date" name="start_date" required value="<?= $e($ob['startDate'] ?? '') ?>"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">Hora inicio</span>
                    <input type="time" name="start_time" value="<?= $e($ob['startTime'] ?? '09:00') ?>"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">Fecha fin *</span>
                    <input type="date" name="end_date" required value="<?= $e($ob['endDate'] ?? '') ?>"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </label>
                <label class="block">
                    <span class="text-sm font-medium text-gray-700 dark:text-night-text">Hora fin</span>
                    <input type="time" name="end_time" value="<?= $e($ob['endTime'] ?? '19:00') ?>"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                </label>
            </div>

            <label class="block">
                <span class="text-sm font-medium text-gray-700 dark:text-night-text">Motivo</span>
                <input type="text" name="reason" maxlength="255" value="<?= $e($ob['reason'] ?? '') ?>" placeholder="Ej. Vacaciones de verano"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
            </label>

            <button type="submit" class="btn-touch btn-touch-primary">Registrar bloqueo</button>
        </form>
    </div>
</div>

<!-- Bloqueos registrados (vacaciones, festivos, ausencias y horas muertas) con edición y cancelación -->
<div id="bloqueos-registrados" class="card mt-6 p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="text-lg font-semibold text-navy dark:text-white">Bloqueos y vacaciones registradas</h2>
            <p class="text-xs text-gray-500 dark:text-night-muted">
                Aquí puedes modificar fechas, horarios o cancelar vacaciones, festivos y ausencias de cualquier dentista.
            </p>
        </div>
        <span class="rounded-full bg-navy/10 px-2.5 py-0.5 text-xs font-semibold text-navy dark:bg-gold/15 dark:text-gold-light">
            <?= count($blocks ?? []) ?> registrado(s)
        </span>
    </div>

    <?php if (empty($blocks)): ?>
        <p class="py-4 text-center text-sm text-gray-500 dark:text-night-muted">
            No hay bloqueos ni vacaciones registradas.
        </p>
    <?php else: ?>
        <?php $allBlockTypes = $types + ['dead_time' => 'Hora muerta']; ?>
        <div class="space-y-3">
            <?php foreach ($blocks as $b):
                $bType = (string) ($b['type'] ?? 'absence');
                $tLabel = $allBlockTypes[$bType] ?? $bType;
                $sTs = strtotime((string) $b['starts_at']);
                $eTs = strtotime((string) $b['ends_at']);
                $sDate = $sTs ? date('Y-m-d', $sTs) : '';
                $sTime = $sTs ? date('H:i', $sTs) : '09:00';
                $eDate = $eTs ? date('Y-m-d', $eTs) : '';
                $eTime = $eTs ? date('H:i', $eTs) : '19:00';
                $badgeCls = match ($bType) {
                    'vacation' => 'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-200',
                    'holiday' => 'bg-purple-100 text-purple-800 dark:bg-purple-500/20 dark:text-purple-200',
                    'dead_time' => 'bg-gray-200 text-gray-700 dark:bg-white/10 dark:text-gray-300',
                    default => 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200',
                };
            ?>
                <div x-data="{ editing: false }"
                     class="rounded-xl border border-gray-200 bg-white p-4 transition dark:border-white/10 dark:bg-night-elevated/60">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $badgeCls ?>">
                                    <?= $e($tLabel) ?>
                                </span>
                                <span class="text-sm font-semibold text-navy dark:text-white">
                                    <?= $b['provider_name'] ? $e($b['provider_name']) : 'Global (todos los dentistas)' ?>
                                </span>
                            </div>
                            <p class="text-xs text-gray-600 dark:text-night-muted">
                                Del <strong class="text-navy dark:text-white"><?= $e($sTs ? date('d/m/Y H:i', $sTs) : $b['starts_at']) ?></strong>
                                al <strong class="text-navy dark:text-white"><?= $e($eTs ? date('d/m/Y H:i', $eTs) : $b['ends_at']) ?></strong>
                                <?php if (! empty($b['reason'])): ?>
                                    · <span><?= $e($b['reason']) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <button type="button"
                                    @click="editing = !editing"
                                    class="min-h-[38px] rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-gold-light"
                                    x-text="editing ? 'Cerrar edición' : 'Modificar'">
                            </button>
                            <form method="post" action="/configuracion/bloqueos/<?= (int) $b['id'] ?>/eliminar" class="inline"
                                  onsubmit="return confirm('¿Cancelar y eliminar este bloqueo (<?= $e($tLabel) ?>)?')">
                                <?= \Dental\Core\Csrf::field() ?>
                                <button type="submit"
                                        class="min-h-[38px] rounded-lg border border-red-300 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 transition hover:bg-red-100 dark:border-red-500/35 dark:bg-red-500/15 dark:text-red-300 dark:hover:bg-red-500/25">
                                    Cancelar bloqueo
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Formulario inline para modificar fechas, horarios, dentista, tipo y motivo -->
                    <form x-show="editing" x-cloak
                          method="post" action="/configuracion/bloqueos/<?= (int) $b['id'] ?>"
                          class="mt-4 space-y-3 border-t border-gray-200 pt-4 dark:border-white/10">
                        <?= \Dental\Core\Csrf::field() ?>

                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label class="block">
                                <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Tipo *</span>
                                <select name="type" required
                                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                                    <?php foreach ($allBlockTypes as $val => $lbl): ?>
                                        <option value="<?= $e($val) ?>" <?= $bType === $val ? 'selected' : '' ?>><?= $e($lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label class="block">
                                <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Dentista</span>
                                <select name="provider_id"
                                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                                    <option value="">— Todos (Global) —</option>
                                    <?php foreach ($providers as $p): ?>
                                        <option value="<?= (int) $p['id'] ?>" <?= (int) ($b['provider_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>>
                                            <?= $e($p['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>

                            <label class="block sm:col-span-2 lg:col-span-1">
                                <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Motivo</span>
                                <input type="text" name="reason" maxlength="255" value="<?= $e($b['reason'] ?? '') ?>"
                                       placeholder="Ej. Vacaciones"
                                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                            </label>

                            <label class="block">
                                <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Fecha inicio *</span>
                                <input type="date" name="start_date" required value="<?= $e($sDate) ?>"
                                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                            </label>

                            <label class="block">
                                <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Hora inicio</span>
                                <input type="time" name="start_time" value="<?= $e($sTime) ?>"
                                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                            </label>

                            <div class="grid grid-cols-2 gap-2">
                                <label class="block">
                                    <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Fecha fin *</span>
                                    <input type="date" name="end_date" required value="<?= $e($eDate) ?>"
                                           class="mt-1 w-full rounded-lg border border-gray-300 px-2.5 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                                </label>
                                <label class="block">
                                    <span class="text-xs font-medium text-gray-600 dark:text-night-muted">Hora fin</span>
                                    <input type="time" name="end_time" value="<?= $e($eTime) ?>"
                                           class="mt-1 w-full rounded-lg border border-gray-300 px-2.5 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
                                </label>
                            </div>
                        </div>

                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" @click="editing = false"
                                    class="btn-touch border border-gray-300 bg-white text-xs text-gray-700 dark:border-white/15 dark:bg-night-card dark:text-night-text">
                                Cancelar
                            </button>
                            <button type="submit" class="btn-touch btn-touch-primary text-xs">
                                Guardar cambios
                            </button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card mt-6 p-6">
    <h2 class="mb-1 text-lg font-semibold text-navy dark:text-white">Reglamento del consultorio</h2>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Texto que se agrega a los mensajes de recordatorio como <code class="rounded bg-gray-100 px-1 dark:bg-white/10"><?= $e('{reglamento}') ?></code>.
    </p>
    <form method="post" action="/configuracion/reglamento" class="space-y-3">
        <?= \Dental\Core\Csrf::field() ?>

        <textarea name="appointment_policy" rows="4" maxlength="2000" placeholder="Ej. Por favor, avísenos con al menos 24 horas de anticipación si necesita reprogramar…"
                  class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($policy ?? '') ?></textarea>
        <span class="block text-xs text-gray-500 dark:text-night-muted">Máximo 2000 caracteres.</span>

        <button type="submit" class="btn-touch btn-touch-primary">Guardar reglamento</button>
    </form>
</div>

<div class="card mt-6 p-6">
    <h2 class="mb-1 text-lg font-semibold text-navy dark:text-white">Aviso de privacidad</h2>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Texto que el paciente acepta en su ficha para registrar el consentimiento de privacidad.
    </p>
    <form method="post" action="/configuracion/privacidad" class="space-y-3">
        <?= \Dental\Core\Csrf::field() ?>

        <textarea name="privacy_notice" rows="4" maxlength="2000"
                  placeholder="Ej. Sus datos personales y clínicos se usan únicamente para su atención dental…"
                  class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($privacy ?? '') ?></textarea>
        <span class="block text-xs text-gray-500 dark:text-night-muted">Máximo 2000 caracteres.</span>

        <button type="submit" class="btn-touch btn-touch-primary">Guardar aviso</button>
    </form>
</div>

<div class="card mt-6 p-6">
    <h2 class="mb-1 text-lg font-semibold text-navy dark:text-white">Políticas de anticipo</h2>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Texto que se muestra en los presupuestos con anticipo y en los recibos de pago.
    </p>
    <form method="post" action="/configuracion/anticipo" class="space-y-3">
        <?= \Dental\Core\Csrf::field() ?>

        <textarea name="deposit_policy" rows="4" maxlength="2000"
                  placeholder="Ej. El anticipo no es reembolsable y se descuenta del total…"
                  class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($depositPolicy ?? '') ?></textarea>
        <span class="block text-xs text-gray-500 dark:text-night-muted">Máximo 2000 caracteres.</span>

        <button type="submit" class="btn-touch btn-touch-primary">Guardar políticas</button>
    </form>
</div>

<div class="card mt-6 p-6">
    <h2 class="mb-1 text-lg font-semibold text-navy dark:text-white">Plantilla de mensaje (WhatsApp)</h2>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Mensaje con el que se contacta al paciente desde la ficha de la cita.
        Variables disponibles:
        <?php foreach ($templateVars as $i => $var): ?>
            <code class="rounded bg-gray-100 px-1 dark:bg-white/10"><?= $e('{' . $var . '}') ?></code><?= $i < count($templateVars) - 1 ? ',' : '' ?>
        <?php endforeach; ?>
    </p>
    <form method="post" action="/configuracion/plantilla" class="space-y-3">
        <?= \Dental\Core\Csrf::field() ?>

        <textarea name="whatsapp_template" rows="5" maxlength="1000"
                  placeholder="Ej. Hola {paciente}, te recordamos tu cita…"
                  class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text"><?= $e($waTemplate ?? '') ?></textarea>
        <span class="block text-xs text-gray-500 dark:text-night-muted">Máximo 1000 caracteres.</span>

        <button type="submit" class="btn-touch btn-touch-primary">Guardar plantilla</button>
    </form>
</div>

<div class="card mt-6 p-6">
    <h2 class="mb-1 text-lg font-semibold text-navy dark:text-white">Reglas de recordatorio</h2>
    <p class="mb-3 text-xs text-gray-500 dark:text-night-muted">
        Cita antes de las <code class="rounded bg-gray-100 px-1 dark:bg-white/10"><?= $e($reminder['cutoff']) ?></code>
        → se recuerda el día anterior a las <code class="rounded bg-gray-100 px-1 dark:bg-white/10"><?= $e($reminder['before']) ?></code>;
        desde esa hora → el mismo día a las <code class="rounded bg-gray-100 px-1 dark:bg-white/10"><?= $e($reminder['after']) ?></code>.
        El paciente debe confirmar su asistencia hasta
        <code class="rounded bg-gray-100 px-1 dark:bg-white/10"><?= (int) $reminder['confirm'] ?> h</code>
        antes de la cita (se usa la variable <code class="rounded bg-gray-100 px-1 dark:bg-white/10">{confirmar_antes}</code> en la plantilla).
    </p>
    <form method="post" action="/configuracion/recordatorio" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <?= \Dental\Core\Csrf::field() ?>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Corte (cita antes/desde)</span>
            <input type="time" name="reminder_cutoff" required value="<?= $e($reminder['cutoff']) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Envío tarde anterior</span>
            <input type="time" name="reminder_before" required value="<?= $e($reminder['before']) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Envío mismo día</span>
            <input type="time" name="reminder_after" required value="<?= $e($reminder['after']) ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <label class="block">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Confirmación (horas antes)</span>
            <input type="number" name="reminder_confirm_hours" min="1" max="48" required value="<?= (int) $reminder['confirm'] ?>"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <div class="sm:col-span-2 lg:col-span-4">
            <button type="submit" class="btn-touch btn-touch-primary">Guardar reglas</button>
        </div>
    </form>
</div>

<div class="card mt-6 p-6">
    <h2 class="mb-1 text-lg font-semibold text-navy dark:text-white">Categorías de procedimientos</h2>
    <p class="mb-4 text-xs text-gray-500 dark:text-night-muted">
        Catálogo que se elige (sin escribir) al crear o editar un procedimiento.
        No aparece en la barra de navegación: vive aquí en Configuración.
    </p>

    <form method="post" action="/configuracion/categorias" class="mb-4 flex flex-wrap items-end gap-3">
        <?= \Dental\Core\Csrf::field() ?>

        <label class="block min-w-0 flex-1 sm:max-w-xs">
            <span class="text-sm font-medium text-gray-700 dark:text-night-text">Nueva categoría *</span>
            <input type="text" name="name" required maxlength="50" placeholder="Ej. Ortodoncia"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
        </label>

        <button type="submit" class="btn-touch btn-touch-primary">Agregar</button>
    </form>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-night-elevated">
                <tr>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Categoría</th>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Procedimientos</th>
                    <th class="px-4 py-3 text-end text-sm font-semibold text-navy dark:text-white">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <?php if (empty($categories)): ?>
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                            No hay categorías. Agrega la primera arriba.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($categories as $cat): ?>
                    <tr class="hover:bg-gold/10 transition">
                        <td class="px-4 py-2">
                            <form method="post" action="/configuracion/categorias/<?= (int) $cat['id'] ?>" class="flex items-center gap-2">
                                <?= \Dental\Core\Csrf::field() ?>
                                <input type="text" name="name" required maxlength="50" value="<?= $e($cat['name']) ?>"
                                       class="w-56 rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-navy focus:outline-none dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                                <button type="submit" class="text-sm font-medium text-navy underline hover:text-gold dark:text-white">Renombrar</button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text">
                            <?= (int) $cat['usage_count'] ?><?= (int) $cat['usage_count'] === 1 ? ' procedimiento' : ' procedimientos' ?>
                        </td>
                        <td class="px-4 py-3 text-end text-sm">
                            <form method="post" action="/configuracion/categorias/<?= (int) $cat['id'] ?>/eliminar" class="inline"
                                  onsubmit="return confirm('¿Eliminar la categoría <?= $e($cat['name']) ?>?')">
                                <?= \Dental\Core\Csrf::field() ?>
                                <button type="submit" class="font-medium text-red-600 underline hover:text-red-800 dark:text-red-400">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
