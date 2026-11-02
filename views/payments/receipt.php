<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$pay = $payment;
$method = $methodLabels[$pay['method']] ?? $pay['method'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibo #<?= (int) $pay['id'] ?> — <?= $e($clinicName) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Georgia, 'Times New Roman', serif;
            background: #f5f5f5;
            color: #1a1a1a;
            display: flex;
            justify-content: center;
            padding: 2rem 1rem;
        }
        .receipt {
            background: #fff;
            width: 100%;
            max-width: 420px;
            padding: 2rem;
            border: 1px solid #ddd;
            box-shadow: 0 2px 8px rgba(0,0,0,.08);
        }
        .clinic {
            text-align: center;
            border-bottom: 2px solid #1e3a5f;
            padding-bottom: 1rem;
            margin-bottom: 1rem;
        }
        .clinic h1 {
            font-size: 1.5rem;
            color: #1e3a5f;
            letter-spacing: .05em;
        }
        .clinic p {
            font-size: .8rem;
            color: #666;
            margin-top: .25rem;
        }
        .receipt-title {
            text-align: center;
            font-size: .9rem;
            text-transform: uppercase;
            letter-spacing: .2em;
            color: #555;
            margin-bottom: 1rem;
        }
        .meta {
            display: flex;
            justify-content: space-between;
            font-size: .85rem;
            margin-bottom: .5rem;
        }
        .meta .label { color: #666; }
        .meta .value { font-weight: bold; }
        .divider {
            border: none;
            border-top: 1px dashed #ccc;
            margin: 1rem 0;
        }
        .patient-name {
            font-size: 1.1rem;
            font-weight: bold;
            margin-bottom: .25rem;
        }
        .amount-box {
            text-align: center;
            padding: 1rem 0;
            border-top: 2px solid #1e3a5f;
            border-bottom: 2px solid #1e3a5f;
            margin: 1rem 0;
        }
        .amount-box .amount {
            font-size: 2rem;
            font-weight: bold;
            color: #1e3a5f;
        }
        .amount-box .method {
            font-size: .85rem;
            color: #666;
            margin-top: .25rem;
        }
        .footer {
            text-align: center;
            font-size: .75rem;
            color: #888;
            margin-top: 1.5rem;
        }
        .plan-ref {
            font-size: .85rem;
            color: #555;
            margin-top: .5rem;
        }
        .policy-title {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .12em;
            color: #666;
            margin-top: 1rem;
        }
        .policy-text {
            font-size: .78rem;
            color: #555;
            line-height: 1.5;
            margin-top: .35rem;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .receipt { border: none; box-shadow: none; max-width: 100%; }
            .no-print { display: none !important; }
        }
        @media (max-width: 480px) {
            .receipt { padding: 1.25rem; }
            .clinic h1 { font-size: clamp(1.1rem, 4vw, 1.5rem); word-break: break-word; }
        }
    </style>
</head>
<body>
    <div class="receipt">
        <div class="clinic">
            <h1><?= $e($clinicName) ?></h1>
            <p>Recibo de pago</p>
        </div>

        <div class="receipt-title">Comprobante</div>

        <div class="meta">
            <span class="label">Recibo No.</span>
            <span class="value">#<?= (int) $pay['id'] ?></span>
        </div>
        <div class="meta">
            <span class="label">Fecha</span>
            <span class="value"><?= $e(date('d/m/Y H:i', strtotime((string) $pay['received_at']))) ?></span>
        </div>

        <hr class="divider">

        <p class="patient-name">Paciente: <?= $e($pay['patient_name'] ?? '—') ?></p>

        <?php if (! empty($pay['notes'])): ?>
            <p class="plan-ref">Concepto: <?= $e($pay['notes']) ?></p>
        <?php endif; ?>

        <?php if (! empty($pay['treatment_plan_id'])): ?>
            <p class="plan-ref">Presupuesto: #<?= (int) $pay['treatment_plan_id'] ?></p>
        <?php endif; ?>

        <div class="amount-box">
            <div class="amount">$<?= number_format((float) $pay['amount'], 2) ?></div>
            <div class="method">Método: <?= $e($method) ?></div>
        </div>

        <?php if (! empty($depositPolicy)): ?>
            <p class="policy-title">Políticas de anticipo</p>
            <p class="policy-text"><?= nl2br($e($depositPolicy)) ?></p>
        <?php endif; ?>

        <p class="footer">
            Gracias por su preferencia.<br>
            <?= $e($clinicName) ?> — <?= $e(date('d/m/Y')) ?>
        </p>
    </div>

    <div class="no-print" style="text-align:center; margin-top:1.5rem;">
        <button onclick="window.print()"
                style="min-height:44px; padding:.75rem 1.5rem; border-radius:.75rem; border:none; background:#0B2447; color:#fff; font-weight:600; font-size:1rem; cursor:pointer;">
            Imprimir recibo
        </button>
    </div>

    <script>
        // Auto-imprimir solo al abrir desde la ficha (?auto=1); el botón manual siempre está.
        if (new URLSearchParams(location.search).get('auto') === '1') {
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 300);
            });
        }
    </script>
</body>
</html>
