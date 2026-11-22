<?php
/**
 * Documento autocontenido de reportes (formato igual al de bitácora):
 * funciona en navegador (Imprimir / Guardar como PDF) o descargado como .html.
 *
 * @var string $clinicName
 * @var string $generatedAt
 * @var string $generatedBy
 * @var string $title
 * @var string $from
 * @var string $to
 * @var list<array{label:string,value:string}> $summary
 * @var list<array{title:string,columns:list<string>,rows:list<list<string>>,empty:string}> $sections
 * @var bool $isDownload
 * @var string $queryString
 * @var string $filenameBase
 */
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$qs = (string) ($queryString ?? '');
$dlHtmlUrl = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') !== false
    ? strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') . '?' . ($qs !== '' ? ($qs . '&descargar=1') : 'descargar=1')
    : '?' . ($qs !== '' ? ($qs . '&descargar=1') : 'descargar=1');
$backUrl = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '/reportes';
$backUrl .= '?' . http_build_query(['from' => $from, 'to' => $to]);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> — <?= $e($clinicName) ?></title>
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
        html.dark {
            --line:#334155; --muted:#94A3B8; --bg-soft:#182A44; --bg-page:#0B1526; --bg-surface:#111E34; --text:#E2E9F3; --text-soft:#CBD5E1; --row-alt:#16263E; --th-bg:#182A44; --th-line:#334155; --shadow:0 4px 16px rgba(0,0,0,0.35);
        }
        * { box-sizing: border-box; }
        body { margin:0; padding:24px; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif; color:var(--text); background:var(--bg-page); font-size:13px; line-height:1.45; }
        .toolbar { max-width:1120px; margin:0 auto 16px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; background:var(--bg-surface); border:1px solid var(--line); border-radius:12px; padding:12px 16px; }
        .toolbar-actions { display:flex; flex-wrap:wrap; gap:8px; }
        .btn { display:inline-flex; align-items:center; gap:6px; padding:9px 14px; border-radius:8px; border:1px solid var(--line); background:var(--bg-surface); color:var(--text); font-weight:600; font-size:12px; text-decoration:none; cursor:pointer; }
        .btn-primary { background:var(--navy); border-color:var(--navy); color:#FFFFFF; }
        html.dark .btn-primary { border-color:#475569; }
        .btn:hover { opacity:0.9; }
        .sheet { max-width:1120px; margin:0 auto; background:var(--bg-surface); border:1px solid var(--line); border-radius:12px; overflow:hidden; box-shadow:var(--shadow); }
        .header { background:var(--navy); color:#FFFFFF; padding:22px 26px; border-bottom:4px solid var(--gold); display:flex; flex-wrap:wrap; justify-content:space-between; gap:16px; }
        .header h1 { margin:0; font-size:20px; letter-spacing:0.2px; }
        .header .sub { margin:4px 0 0; font-size:12px; color:#E6C97C; }
        .meta { text-align:right; font-size:12px; color:#E2E8F0; }
        .meta strong { color:#FFFFFF; }
        .section { padding:18px 26px; border-bottom:1px solid var(--line); }
        .section:last-child { border-bottom:none; }
        .section-heading { margin:0 0 12px; font-size:13px; text-transform:uppercase; letter-spacing:0.6px; color:var(--text); border-left:4px solid var(--gold); padding-left:8px; }
        .filters-bar { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
        .filter-pill { background:var(--bg-soft); border:1px solid var(--line); border-radius:999px; padding:4px 10px; font-size:11px; color:var(--text-soft); font-weight:600; }
        .summary-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px; }
        .kpi { background:var(--bg-soft); border:1px solid var(--line); border-radius:8px; padding:10px 12px; }
        .kpi-label { font-size:10px; text-transform:uppercase; color:var(--muted); font-weight:700; }
        .kpi-value { font-size:20px; font-weight:800; color:var(--text); margin-top:2px; }
        .data-table { width:100%; border-collapse:collapse; font-size:12px; }
        .data-table thead th { background:var(--th-bg); color:var(--text); border:1px solid var(--th-line); padding:8px 9px; text-align:left; font-size:11px; text-transform:uppercase; }
        .data-table tbody td { border:1px solid var(--line); padding:8px 9px; vertical-align:top; color:var(--text-soft); }
        .data-table tbody tr:nth-child(even) { background:var(--row-alt); }
        .footer { padding:14px 26px; background:var(--bg-soft); border-top:1px solid var(--line); font-size:11px; color:var(--muted); display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; }
        @media print {
            html.dark { --bg-page:#FFFFFF; --bg-surface:#FFFFFF; --text:#0F172A; --text-soft:#334155; --bg-soft:#F8FAFC; --line:#CBD5E1; --muted:#475569; --row-alt:#FAFCFF; --th-bg:#F1F5F9; --th-line:#CBD5E1; --shadow:none; }
            body { background:#FFFFFF; padding:0; font-size:11px; color:#0F172A; }
            .toolbar { display:none !important; }
            .sheet { box-shadow:none; border:none; border-radius:0; max-width:none; }
            .header, .kpi, .data-table thead th { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
            .data-table tr { page-break-inside:avoid; }
            thead { display:table-header-group; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong><?= $e($title) ?></strong>
            <span style="color:#64748B; font-size:12px; margin-left:8px;">Documento imprimible / PDF</span>
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ Imprimir / Guardar como PDF</button>
            <?php if (empty($isDownload)): ?>
                <a class="btn" href="<?= $e($dlHtmlUrl) ?>">💾 Descargar archivo (.html)</a>
                <a class="btn" href="<?= $e($backUrl) ?>">&larr; Volver al reporte</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <h1><?= $e($clinicName) ?> — <?= $e($title) ?></h1>
                <p class="sub">Reporte del sistema administrativo</p>
            </div>
            <div class="meta">
                <div>Periodo: <strong><?= $e(date('d/m/Y', strtotime($from))) ?> al <?= $e(date('d/m/Y', strtotime($to))) ?></strong></div>
                <div>Generado: <strong><?= $e($generatedAt) ?></strong></div>
                <div>Emitido por: <strong><?= $e($generatedBy) ?></strong></div>
            </div>
        </div>

        <div class="section">
            <h2 class="section-heading">Resumen</h2>
            <div class="filters-bar">
                <span class="filter-pill">Desde: <?= $e(date('d/m/Y', strtotime($from))) ?></span>
                <span class="filter-pill">Hasta: <?= $e(date('d/m/Y', strtotime($to))) ?></span>
            </div>
            <div class="summary-grid">
                <?php foreach ($summary as $kpi): ?>
                    <div class="kpi">
                        <div class="kpi-label"><?= $e($kpi['label']) ?></div>
                        <div class="kpi-value"><?= $e($kpi['value']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php foreach ($sections as $section): ?>
            <div class="section">
                <h2 class="section-heading"><?= $e($section['title']) ?></h2>
                <?php if (empty($section['rows'])): ?>
                    <p style="color:#64748B;"><?= $e($section['empty'] ?? 'Sin datos.') ?></p>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <?php foreach ($section['columns'] as $col): ?>
                                    <th><?= $e($col) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($section['rows'] as $row): ?>
                                <tr>
                                    <?php foreach ($row as $cell): ?>
                                        <td><?= $e($cell) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <div class="footer">
            <span><?= $e($clinicName) ?> · Documento generado automáticamente desde el sistema administrativo.</span>
            <span>Fecha de emisión: <?= $e($generatedAt) ?></span>
        </div>
    </div>
</body>
</html>
