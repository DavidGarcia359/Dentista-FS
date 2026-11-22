<?php
/**
 * Documento autocontenido de la Bitácora de Auditoría:
 * funciona tanto en navegador (Imprimir / Guardar como PDF) como descargado
 * en disco (.html) sin depender de recursos externos.
 */
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$qs = (string) ($queryString ?? '');
$dlHtmlUrl = '/bitacora/documento?' . ($qs !== '' ? ($qs . '&descargar=1') : 'descargar=1');
$dlCsvUrl = '/bitacora/exportar' . ($qs !== '' ? ('?' . $qs) : '');
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reporte de Bitácora de Auditoría — <?= $e($clinicName) ?></title>
    <script>
        (function () {
            try {
                var t = localStorage.getItem('dentalfs-theme');
                var dark = t ? t === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (dark) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>
    <style>
        :root { --navy:#0B2447; --gold:#D4AF37; --line:#CBD5E1; --muted:#475569; --bg-soft:#F8FAFC; --bg-page:#EEF2F7; --bg-surface:#FFFFFF; --text:#0F172A; --text-soft:#334155; --row-alt:#FAFCFF; --th-bg:#F1F5F9; --th-line:#CBD5E1; --shadow:0 4px 16px rgba(15,23,42,0.06); }
        html.dark { --line:#334155; --muted:#94A3B8; --bg-soft:#182A44; --bg-page:#0B1526; --bg-surface:#111E34; --text:#E2E9F3; --text-soft:#CBD5E1; --row-alt:#16263E; --th-bg:#182A44; --th-line:#334155; --shadow:0 4px 16px rgba(0,0,0,0.35); }
        * { box-sizing: border-box; }
        body { margin:0; padding:24px; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif; color:var(--text); background:var(--bg-page); font-size:13px; line-height:1.45; }
        .toolbar {
            max-width: 1120px;
            margin: 0 auto 16px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: var(--bg-surface);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 12px 16px;
        }
        .toolbar-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 14px;
            border-radius: 8px;
            border: 1px solid var(--line);
            background: var(--bg-surface);
            color: var(--text);
            font-weight: 600;
            font-size: 12px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-primary {
            background: var(--navy);
            border-color: var(--text);
            color: #FFFFFF;
        }
        .btn:hover { opacity: 0.9; }
        .sheet {
            max-width: 1120px;
            margin: 0 auto;
            background: var(--bg-surface);
            border: 1px solid var(--line);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow);
        }
        .header {
            background: var(--navy);
            color: #FFFFFF;
            padding: 22px 26px;
            border-bottom: 4px solid var(--gold);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 16px;
        }
        .header h1 {
            margin: 0;
            font-size: 20px;
            letter-spacing: 0.2px;
        }
        .header .sub {
            margin: 4px 0 0;
            font-size: 12px;
            color: #E6C97C;
        }
        .meta {
            text-align: right;
            font-size: 12px;
            color: #E2E8F0;
        }
        .meta strong { color: #FFFFFF; }
        .section {
            padding: 18px 26px;
            border-bottom: 1px solid var(--line);
        }
        .section:last-child { border-bottom: none; }
        .section-heading {
            margin: 0 0 12px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--text);
            border-left: 4px solid var(--gold);
            padding-left: 8px;
        }
        .filters-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 14px;
        }
        .filter-pill {
            background: var(--bg-soft);
            border: 1px solid var(--line);
            border-radius: 999px;
            padding: 4px 10px;
            font-size: 11px;
            color: var(--text-soft);
            font-weight: 600;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
        }
        .kpi {
            background: var(--bg-soft);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 10px 12px;
        }
        .kpi-label { font-size: 10px; text-transform: uppercase; color: var(--muted); font-weight: 700; }
        .kpi-value { font-size: 20px; font-weight: 800; color: var(--text); margin-top: 2px; }
        .user-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            font-size: 12px;
        }
        .user-table th, .user-table td {
            border: 1px solid var(--line);
            padding: 6px 10px;
            text-align: left;
        }
        .user-table th {
            background: var(--bg-soft);
            color: var(--text);
            font-size: 11px;
            text-transform: uppercase;
        }
        .log-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        .log-table thead th {
            background: var(--th-bg);
            color: var(--text);
            border: 1px solid var(--th-line);
            padding: 8px 9px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
        }
        .log-table tbody td {
            border: 1px solid var(--line);
            padding: 8px 9px;
            vertical-align: top;
        }
        .log-table tbody tr:nth-child(even) {
            background: var(--row-alt);
        }
        .badge {
            display: inline-block;
            border-radius: 999px;
            padding: 2px 8px;
            font-size: 10px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .mono { font-family: Consolas, "Courier New", monospace; font-size: 11px; color: var(--muted); }
        .summary-text { font-weight: 600; color: var(--text); margin: 0 0 6px; }
        .field-list {
            margin: 0;
            padding: 0;
            list-style: none;
            display: flex;
            flex-wrap: wrap;
            gap: 4px 10px;
            font-size: 11px;
            color: var(--text-soft);
        }
        .field-list li strong { color: var(--text); }
        .footer {
            padding: 14px 26px;
            background: var(--bg-soft);
            border-top: 1px solid var(--line);
            font-size: 11px;
            color: var(--muted);
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
                @media print {
            html.dark { --bg-page:#FFFFFF; --bg-surface:#FFFFFF; --text:#0F172A; --text-soft:#334155; --bg-soft:#F8FAFC; --line:#CBD5E1; --muted:#475569; --row-alt:#FAFCFF; --th-bg:#F1F5F9; --th-line:#CBD5E1; --shadow:none; }
            body { background:#FFFFFF; padding:0; font-size:11px; color:#0F172A; }
            .toolbar { display:none !important; }
            .sheet { box-shadow:none; border:none; border-radius:0; max-width:none; }
            .header { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .badge, .kpi, .log-table thead th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .log-table tr { page-break-inside: avoid; }
            thead { display: table-header-group; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Documento de Bitácora de Auditoría</strong>
            <span style="color: var(--muted); font-size: 12px; margin-left: 8px;"><?= number_format((int) $totalCount) ?> movimiento(s) incluidos</span>
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ Imprimir / Guardar como PDF</button>
            <?php if (empty($isDownload)): ?>
                <a class="btn" href="<?= $e($dlHtmlUrl) ?>">💾 Descargar archivo (.html)</a>
                <a class="btn" href="<?= $e($dlCsvUrl) ?>">📊 Descargar Excel (.csv)</a>
                <a class="btn" href="/bitacora<?= $qs !== '' ? '?' . $e($qs) : '' ?>">&larr; Volver a la bitácora</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <h1><?= $e($clinicName) ?> — Bitácora de Auditoría</h1>
                <p class="sub">Desglose cronológico y detallado de movimientos del sistema</p>
            </div>
            <div class="meta">
                <div>Generado: <strong><?= $e($generatedAt) ?></strong></div>
                <div>Emitido por: <strong><?= $e($generatedBy) ?></strong></div>
                <div>Total de movimientos: <strong><?= number_format((int) $totalCount) ?></strong></div>
            </div>
        </div>

        <div class="section">
            <h2 class="section-heading">Criterios y resumen ejecutivo</h2>

            <div class="filters-bar">
                <?php foreach (($filterSummary ?? []) as $fs): ?>
                    <span class="filter-pill"><?= $e($fs) ?></span>
                <?php endforeach; ?>
            </div>

            <div class="summary-grid">
                <div class="kpi">
                    <div class="kpi-label">Total registros</div>
                    <div class="kpi-value"><?= number_format((int) $totalCount) ?></div>
                </div>
                <?php foreach (($moduleSummary ?? []) as $mod): ?>
                    <div class="kpi">
                        <div class="kpi-label"><?= $e($mod['label']) ?></div>
                        <div class="kpi-value"><?= number_format((int) $mod['count']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (! empty($userSummary)): ?>
                <table class="user-table">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th style="text-align: right;">Movimientos registrados</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($userSummary as $us): ?>
                            <tr>
                                <td><strong><?= $e($us['name']) ?></strong></td>
                                <td><?= $e($us['role'] !== '' ? $us['role'] : '—') ?></td>
                                <td style="text-align: right; font-weight: 700;"><?= number_format((int) $us['count']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="section">
            <h2 class="section-heading">Desglose detallado de movimientos</h2>

            <?php if (empty($items)): ?>
                <p style="color: var(--muted);">No hay movimientos registrados para los criterios seleccionados.</p>
            <?php else: ?>
                <table class="log-table">
                    <thead>
                        <tr>
                            <th style="width: 11%;">Fecha / Hora</th>
                            <th style="width: 15%;">Usuario / IP</th>
                            <th style="width: 17%;">Módulo y Acción</th>
                            <th style="width: 17%;">Entidad</th>
                            <th style="width: 40%;">Desglose del movimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $log): ?>
                            <tr>
                                <td>
                                    <strong><?= $e($log['date_formatted']) ?></strong><br>
                                    <span class="mono"><?= $e($log['time_formatted']) ?></span><br>
                                    <span class="mono">#<?= (int) $log['id'] ?></span>
                                </td>
                                <td>
                                    <strong><?= $e($log['user_name']) ?></strong>
                                    <?php if ($log['user_role'] !== ''): ?>
                                        <br><span style="color: var(--muted); font-size: 11px;"><?= $e($log['user_role']) ?></span>
                                    <?php endif; ?>
                                    <br><span class="mono">IP: <?= $e($log['ip_address']) ?></span>
                                </td>
                                <td>
                                    <span class="badge" style="background: <?= $e($log['module_print_bg']) ?>; color: <?= $e($log['module_print_text']) ?>;">
                                        <?= $e($log['module_label']) ?>
                                    </span><br>
                                    <strong><?= $e($log['action_label']) ?></strong><br>
                                    <span class="mono"><?= $e($log['action']) ?></span>
                                </td>
                                <td>
                                    <strong><?= $e($log['entity_label']) ?></strong>
                                    <?php if ($log['entity_reference'] !== ''): ?>
                                        <br><span style="color: var(--muted); font-size: 11px;"><?= $e($log['entity_reference']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <p class="summary-text"><?= $e($log['summary']) ?></p>
                                    <?php if (! empty($log['fields'])): ?>
                                        <ul class="field-list">
                                            <?php foreach ($log['fields'] as $fld): ?>
                                                <li><strong><?= $e($fld['label']) ?>:</strong> <?= $e($fld['value']) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="footer">
            <span><?= $e($clinicName) ?> · Documento generado automáticamente desde el sistema administrativo.</span>
            <span>Fecha de emisión: <?= $e($generatedAt) ?></span>
        </div>
    </div>
</body>
</html>
