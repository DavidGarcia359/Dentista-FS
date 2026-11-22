<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$pay = $payment;
$method = $methodLabels[$pay['method']] ?? $pay['method'];
?>
<style>
    /* Estilos del recibo aislados bajo #receipt-sheet para no afectar la app. */
    #receipt-sheet .receipt-paper {
        background: #fff;
        color: #1a1a1a;
        font-family: Georgia, 'Times New Roman', serif;
        padding: 2rem;
        border: 1px solid #ddd;
        border-radius: .25rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, .08);
    }
    #receipt-sheet .rp-clinic {
        text-align: center;
        border-bottom: 2px solid #1e3a5f;
        padding-bottom: 1rem;
        margin-bottom: 1rem;
    }
    #receipt-sheet .rp-clinic h1 {
        font-size: clamp(1.15rem, 4vw, 1.5rem);
        color: #1e3a5f;
        letter-spacing: .05em;
        word-break: break-word;
    }
    #receipt-sheet .rp-clinic p { font-size: .8rem; color: #666; margin-top: .25rem; }
    #receipt-sheet .rp-title {
        text-align: center;
        font-size: .9rem;
        text-transform: uppercase;
        letter-spacing: .2em;
        color: #555;
        margin-bottom: 1rem;
    }
    #receipt-sheet .rp-meta {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        font-size: .85rem;
        margin-bottom: .5rem;
    }
    #receipt-sheet .rp-label { color: #666; }
    #receipt-sheet .rp-value { font-weight: 700; text-align: end; }
    #receipt-sheet .rp-divider { border: 0; border-top: 1px dashed #ccc; margin: 1rem 0; }
    #receipt-sheet .rp-patient { font-size: 1.1rem; font-weight: 700; margin-bottom: .25rem; }
    #receipt-sheet .rp-ref { font-size: .85rem; color: #555; margin-top: .5rem; word-break: break-word; }
    #receipt-sheet .rp-amount-box {
        text-align: center;
        padding: 1rem 0;
        border-top: 2px solid #1e3a5f;
        border-bottom: 2px solid #1e3a5f;
        margin: 1rem 0;
    }
    #receipt-sheet .rp-amount { font-size: 2rem; font-weight: 700; color: #1e3a5f; }
    #receipt-sheet .rp-method { font-size: .85rem; color: #666; margin-top: .25rem; }
    #receipt-sheet .rp-policy-title {
        font-size: .75rem;
        text-transform: uppercase;
        letter-spacing: .12em;
        color: #666;
        margin-top: 1rem;
    }
    #receipt-sheet .rp-policy-text { font-size: .78rem; color: #555; line-height: 1.5; margin-top: .35rem; }
    #receipt-sheet .rp-footer {
        text-align: center;
        font-size: .75rem;
        color: #888;
        margin-top: 1.5rem;
    }
    @media (max-width: 480px) {
        #receipt-sheet .receipt-paper { padding: 1.25rem; }
    }
    @media print {
        /* Solo se imprime el recibo: se ocultan barra, menú y botones. */
        body * { visibility: hidden !important; }
        #receipt-sheet .receipt-paper,
        #receipt-sheet .receipt-paper * { visibility: visible !important; }
        #receipt-sheet .receipt-paper {
            position: absolute;
            inset: 0 0 auto 0;
            width: 100%;
            max-width: none;
            margin: 0;
            border: 0;
            border-radius: 0;
            box-shadow: none;
            padding: 0;
        }
        #receipt-sheet .no-print { display: none !important; }
    }
</style>

<div id="receipt-sheet" class="mx-auto max-w-2xl">
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="section-title">Recibo #<?= (int) $pay['id'] ?></h1>
            <p class="text-sm text-gray-500 dark:text-night-muted">Comprobante de pago</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="/reportes/ingresos"
               class="btn-touch border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-night-card dark:text-night-text">← Volver a ingresos</a>
            <button type="button" onclick="window.print()" class="btn-touch btn-touch-primary">Imprimir recibo</button>
        </div>
    </div>

    <div class="receipt-paper">
        <div class="rp-clinic">
            <h1><?= $e($clinicName) ?></h1>
            <p>Recibo de pago</p>
        </div>

        <div class="rp-title">Comprobante</div>

        <div class="rp-meta">
            <span class="rp-label">Recibo No.</span>
            <span class="rp-value">#<?= (int) $pay['id'] ?></span>
        </div>
        <div class="rp-meta">
            <span class="rp-label">Fecha</span>
            <span class="rp-value"><?= $e(date('d/m/Y H:i', strtotime((string) $pay['received_at']))) ?></span>
        </div>

        <hr class="rp-divider">

        <p class="rp-patient">Paciente: <?= $e($pay['patient_name'] ?? '—') ?></p>

        <?php if (! empty($pay['notes'])): ?>
            <p class="rp-ref">Concepto: <?= $e($pay['notes']) ?></p>
        <?php endif; ?>

        <?php if (! empty($pay['treatment_plan_id'])): ?>
            <p class="rp-ref">Presupuesto: #<?= (int) $pay['treatment_plan_id'] ?></p>
        <?php endif; ?>

        <div class="rp-amount-box">
            <div class="rp-amount">$<?= number_format((float) $pay['amount'], 2) ?></div>
            <div class="rp-method">Método: <?= $e($method) ?></div>
        </div>

        <?php if (! empty($depositPolicy)): ?>
            <p class="rp-policy-title">Políticas de anticipo</p>
            <p class="rp-policy-text"><?= nl2br($e($depositPolicy)) ?></p>
        <?php endif; ?>

        <p class="rp-footer">
            Gracias por su preferencia.<br>
            <?= $e($clinicName) ?> — <?= $e(date('d/m/Y')) ?>
        </p>
    </div>
</div>

<script>
    // Auto-imprimir solo al abrir desde la ficha (?auto=1); el botón manual siempre está.
    if (new URLSearchParams(location.search).get('auto') === '1') {
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 300);
        });
    }
</script>
