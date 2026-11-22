<?php
use Dental\Support\AuditPresenter;

$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$f = $filters ?? ['action' => '', 'module' => '', 'user_id' => null, 'date_from' => '', 'date_to' => '', 'search' => ''];
$qs = (string) ($queryString ?? '');
$qsPrefix = $qs !== '' ? ('?' . $qs) : '';
$docUrl = '/bitacora/documento' . $qsPrefix;
$dlHtmlUrl = '/bitacora/documento?' . ($qs !== '' ? ($qs . '&descargar=1') : 'descargar=1');
$dlCsvUrl = '/bitacora/exportar' . $qsPrefix;
$hasFilters = $f['action'] !== '' || $f['module'] !== '' || $f['user_id'] !== null || $f['date_from'] !== '' || $f['date_to'] !== '' || $f['search'] !== '';
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="section-title">Bitácora de auditoría</h1>
        <p class="mt-1 text-xs text-gray-500 dark:text-night-muted">
            Desglose completo de movimientos del consultorio (citas, pagos, expedientes, accesos y ajustes).
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= $e($docUrl) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
           class="btn-touch btn-touch-primary text-xs">
            📄 Ver / Guardar PDF
        </a>
        <a href="<?= $e($dlHtmlUrl) ?>" hx-boost="false"
           class="btn-touch border border-navy/30 bg-white text-xs text-navy hover:border-gold dark:border-white/20 dark:bg-night-card dark:text-gold-light">
            💾 Guardar documento (.html)
        </a>
        <a href="<?= $e($dlCsvUrl) ?>" hx-boost="false"
           class="btn-touch border border-emerald-400 bg-emerald-50 text-xs text-emerald-900 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200">
            📊 Exportar Excel (.csv)
        </a>
    </div>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<!-- Tarjetas resumen por módulo -->
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
    <a href="/bitacora"
       class="card p-3 transition hover:border-gold <?= $f['module'] === '' ? 'ring-2 ring-gold/60' : '' ?>">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">Total filtrado</p>
        <p class="mt-1 text-2xl font-bold text-navy dark:text-white"><?= number_format((int) ($result['total'] ?? 0)) ?></p>
        <p class="text-[11px] text-gray-500 dark:text-night-muted">movimientos</p>
    </a>
    <?php foreach (($moduleSummary ?? []) as $modKey => $mod): ?>
        <?php
        $modParams = array_filter([
            'desde' => $f['date_from'],
            'hasta' => $f['date_to'],
            'modulo' => $f['module'] === $modKey ? '' : $modKey,
            'usuario' => $f['user_id'] !== null ? (string) $f['user_id'] : '',
            'q' => $f['search'],
        ], static fn (string $v): bool => $v !== '');
        $modHref = '/bitacora' . ($modParams !== [] ? ('?' . http_build_query($modParams)) : '');
        ?>
        <a href="<?= $e($modHref) ?>"
           class="card p-3 transition hover:border-gold <?= $f['module'] === $modKey ? 'ring-2 ring-gold/70' : '' ?>">
            <p class="truncate text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted"><?= $e($mod['label']) ?></p>
            <p class="mt-1 text-2xl font-bold text-navy dark:text-white"><?= number_format((int) $mod['count']) ?></p>
            <span class="mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-semibold <?= $mod['badge'] ?>">
                <?= $f['module'] === $modKey ? 'Activo' : 'Filtrar' ?>
            </span>
        </a>
    <?php endforeach; ?>
</div>

<!-- Filtros avanzados -->
<form method="get" action="/bitacora" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
    <label class="block">
        <span class="text-xs font-semibold text-gray-600 dark:text-night-muted">Desde</span>
        <input type="date" name="desde" value="<?= $e($f['date_from']) ?>"
               class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
    </label>

    <label class="block">
        <span class="text-xs font-semibold text-gray-600 dark:text-night-muted">Hasta</span>
        <input type="date" name="hasta" value="<?= $e($f['date_to']) ?>"
               class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
    </label>

    <label class="block">
        <span class="text-xs font-semibold text-gray-600 dark:text-night-muted">Módulo</span>
        <select name="modulo" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            <option value="">Todos los módulos</option>
            <?php foreach (AuditPresenter::MODULES as $mKey => $mMeta): ?>
                <option value="<?= $e($mKey) ?>" <?= $f['module'] === $mKey ? 'selected' : '' ?>>
                    <?= $e($mMeta['label']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="block">
        <span class="text-xs font-semibold text-gray-600 dark:text-night-muted">Acción</span>
        <select name="action" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            <option value="">Todas las acciones</option>
            <?php foreach ($actions as $a): ?>
                <option value="<?= $e($a) ?>" <?= $f['action'] === $a ? 'selected' : '' ?>>
                    <?= $e(AuditPresenter::actionLabel($a)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="block">
        <span class="text-xs font-semibold text-gray-600 dark:text-night-muted">Usuario</span>
        <select name="usuario" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            <option value="">Todos los usuarios</option>
            <?php foreach (($users ?? []) as $u): ?>
                <option value="<?= (int) $u['user_id'] ?>" <?= (int) ($f['user_id'] ?? 0) === (int) $u['user_id'] ? 'selected' : '' ?>>
                    <?= $e($u['user_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="block">
        <span class="text-xs font-semibold text-gray-600 dark:text-night-muted">Buscar texto / IP</span>
        <input type="text" name="q" value="<?= $e($f['search']) ?>" placeholder="Correo, motivo, IP…"
               class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
    </label>

    <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-6">
        <button type="submit" class="btn-touch btn-touch-primary text-sm">Aplicar filtros</button>
        <?php if ($hasFilters): ?>
            <a href="/bitacora" class="btn-touch border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-night-card dark:text-night-text">
                Limpiar filtros
            </a>
        <?php endif; ?>
        <span class="ms-auto text-xs text-gray-500 dark:text-night-muted">
            Mostrando <?= count($items ?? []) ?> de <?= number_format((int) ($result['total'] ?? 0)) ?> movimiento(s) · los documentos descargados respetan estos filtros.
        </span>
    </div>
</form>

<!-- Lista detallada de movimientos -->
<div class="card overflow-hidden">
    <?php if (empty($items)): ?>
        <p class="px-4 py-8 text-center text-sm text-gray-500 dark:text-night-muted">
            Sin registros que coincidan con los filtros seleccionados.
        </p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
                <thead class="bg-gray-50 dark:bg-night-elevated">
                    <tr>
                        <th class="px-4 py-3 text-start text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">Fecha / Hora</th>
                        <th class="px-4 py-3 text-start text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">Usuario</th>
                        <th class="px-4 py-3 text-start text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">Módulo y acción</th>
                        <th class="px-4 py-3 text-start text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">Entidad afectada</th>
                        <th class="px-4 py-3 text-start text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">Desglose detallado</th>
                        <th class="px-4 py-3 text-end text-xs font-semibold uppercase tracking-wide text-navy dark:text-white">Ficha</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    <?php foreach ($items as $log): ?>
                        <tr x-data="{ openDetail: false }" class="align-top transition hover:bg-gold/5">
                            <td class="whitespace-nowrap px-4 py-3 text-xs">
                                <p class="font-semibold text-navy dark:text-white"><?= $e($log['date_formatted']) ?></p>
                                <p class="font-mono text-[11px] text-gray-500 dark:text-night-muted"><?= $e($log['time_formatted']) ?></p>
                                <p class="mt-0.5 text-[10px] text-gray-400 dark:text-night-muted">#<?= (int) $log['id'] ?></p>
                            </td>

                            <td class="whitespace-nowrap px-4 py-3 text-xs">
                                <p class="font-semibold text-navy dark:text-white"><?= $e($log['user_name']) ?></p>
                                <?php if ($log['user_role'] !== ''): ?>
                                    <span class="mt-0.5 inline-block rounded-full bg-navy/10 px-2 py-0.5 text-[10px] font-medium text-navy dark:bg-gold/15 dark:text-gold-light">
                                        <?= $e($log['user_role']) ?>
                                    </span>
                                <?php endif; ?>
                                <p class="mt-1 font-mono text-[10px] text-gray-400 dark:text-night-muted">IP: <?= $e($log['ip_address']) ?></p>
                            </td>

                            <td class="px-4 py-3 text-xs">
                                <span class="inline-block rounded-full px-2 py-0.5 text-[10px] font-semibold <?= $log['module_badge'] ?>">
                                    <?= $e($log['module_label']) ?>
                                </span>
                                <p class="mt-1 font-semibold text-navy dark:text-white"><?= $e($log['action_label']) ?></p>
                                <p class="font-mono text-[10px] text-gray-400 dark:text-night-muted"><?= $e($log['action']) ?></p>
                            </td>

                            <td class="px-4 py-3 text-xs">
                                <?php if (! empty($log['entity_url'])): ?>
                                    <a href="<?= $e($log['entity_url']) ?>"
                                       class="font-semibold text-navy underline hover:text-gold dark:text-gold-light">
                                        <?= $e($log['entity_label']) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="font-semibold text-navy dark:text-white"><?= $e($log['entity_label']) ?></span>
                                <?php endif; ?>
                                <?php if ($log['entity_reference'] !== ''): ?>
                                    <p class="mt-0.5 max-w-[220px] break-words text-[11px] text-gray-600 dark:text-night-muted">
                                        <?= $e($log['entity_reference']) ?>
                                    </p>
                                <?php endif; ?>
                            </td>

                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium text-gray-800 dark:text-night-text"><?= $e($log['summary']) ?></p>
                                <?php if (! empty($log['fields'])): ?>
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        <?php foreach (array_slice($log['fields'], 0, 5) as $fld): ?>
                                            <span class="inline-flex items-baseline gap-1 rounded-md border border-gray-200 bg-gray-50 px-2 py-0.5 text-[11px] dark:border-white/10 dark:bg-night-elevated">
                                                <span class="font-semibold text-gray-500 dark:text-night-muted"><?= $e($fld['label']) ?>:</span>
                                                <span class="text-gray-800 dark:text-night-text"><?= $e($fld['value']) ?></span>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (count($log['fields']) > 5): ?>
                                            <span class="text-[11px] font-medium text-navy dark:text-gold-light">
                                                +<?= count($log['fields']) - 5 ?> más
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Desglose completo expandible -->
                                <div x-show="openDetail" x-cloak
                                     class="mt-3 space-y-2 rounded-xl border border-gray-200 bg-gray-50/90 p-3 dark:border-white/15 dark:bg-night-elevated">
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-1.5 dark:border-white/10">
                                        <span class="text-[11px] font-bold uppercase tracking-wide text-navy dark:text-gold-light">
                                            Desglose técnico del movimiento #<?= (int) $log['id'] ?>
                                        </span>
                                        <span class="font-mono text-[10px] text-gray-500 dark:text-night-muted">
                                            <?= $e($log['datetime_formatted']) ?> · IP <?= $e($log['ip_address']) ?>
                                        </span>
                                    </div>

                                    <?php if (! empty($log['fields'])): ?>
                                        <dl class="grid gap-1.5 sm:grid-cols-2">
                                            <?php foreach ($log['fields'] as $fld): ?>
                                                <div class="rounded-lg bg-white px-2.5 py-1.5 dark:bg-night-card">
                                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted"><?= $e($fld['label']) ?></dt>
                                                    <dd class="mt-0.5 break-words text-xs font-medium text-navy dark:text-white"><?= $e($fld['value']) ?></dd>
                                                </div>
                                            <?php endforeach; ?>
                                        </dl>
                                    <?php endif; ?>

                                    <?php if ($log['raw_json'] !== ''): ?>
                                        <div>
                                            <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-night-muted">Datos originales (JSON)</p>
                                            <pre class="max-h-40 overflow-auto rounded-lg bg-navy/95 p-2.5 font-mono text-[11px] text-gold-light"><?= $e($log['raw_json']) ?></pre>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-4 py-3 text-end text-xs">
                                <button type="button"
                                        @click="openDetail = !openDetail"
                                        class="min-h-[34px] rounded-lg border border-gray-300 bg-white px-2.5 py-1 font-semibold text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-elevated dark:text-gold-light"
                                        x-text="openDetail ? 'Ocultar' : 'Desglose'">
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (($result['pages'] ?? 1) > 1): ?>
    <?php
    $pageBase = '/bitacora?' . ($qs !== '' ? ($qs . '&page=') : 'page=');
    ?>
    <nav class="mt-4 flex flex-col gap-2 text-sm sm:flex-row sm:items-center sm:justify-between">
        <span class="text-gray-500 dark:text-night-muted">
            Página <?= (int) $result['page'] ?> de <?= (int) $result['pages'] ?> (<?= number_format((int) $result['total']) ?> registros)
        </span>
        <div class="flex gap-2">
            <?php if ($result['page'] > 1): ?>
                <a href="<?= $e($pageBase . ($result['page'] - 1)) ?>"
                   class="btn-touch border border-gray-300 bg-white text-navy dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Anterior</a>
            <?php endif; ?>
            <?php if ($result['page'] < $result['pages']): ?>
                <a href="<?= $e($pageBase . ($result['page'] + 1)) ?>"
                   class="btn-touch border border-gray-300 bg-white text-navy dark:border-white/15 dark:bg-night-card dark:text-white">Siguiente &rarr;</a>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
