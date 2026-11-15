<?php
/**
 * Navegación de pestañas para Configuración.
 * Variables esperadas:
 *   $activeTab         ('clinic' | 'accessibility')
 *   $canManageSettings (bool)
 */
$activeTab = $activeTab ?? 'clinic';
$canManageSettings = $canManageSettings ?? false;
?>
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <h1 class="section-title">
            <?= $canManageSettings ? 'Configuración' : 'Accesibilidad y apariencia' ?>
        </h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-night-muted">
            <?= $activeTab === 'accessibility'
                ? 'Personaliza tonos claros, tonos oscuros, tamaño de fuente y zoom para este dispositivo.'
                : 'Horarios, reglas de agenda, privacidad, recordatorios y categorías del consultorio.' ?>
        </p>
    </div>

    <nav aria-label="Pestañas de configuración"
         class="flex flex-wrap gap-2 rounded-xl border border-gray-200 bg-white p-1 dark:border-white/10 dark:bg-night-card">
        <?php if ($canManageSettings): ?>
            <a href="/configuracion"
               class="inline-flex min-h-[44px] flex-1 sm:flex-none items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition <?= $activeTab === 'clinic'
                   ? 'bg-navy text-white shadow-sm'
                   : 'text-navy hover:bg-gold/10 dark:text-night-text dark:hover:bg-white/5' ?>">
                <span>Consultorio</span>
            </a>
        <?php endif; ?>

        <a href="/configuracion/accesibilidad"
           class="inline-flex min-h-[44px] flex-1 sm:flex-none items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition <?= $activeTab === 'accessibility'
               ? 'bg-navy text-white shadow-sm'
               : 'text-navy hover:bg-gold/10 dark:text-night-text dark:hover:bg-white/5' ?>">
            <span>Accesibilidad</span>
        </a>
    </nav>
</div>
