<?php
/**
 * Error de base de datos. El diagnosticador (public/index.php) indica el motivo:
 * servidor caído, BD inexistente, credenciales o migraciones pendientes.
 */
$reason = $reason ?? 'server_down';

$guias = [
    'server_down' => [
        'detail' => 'La aplicación está bien; lo que no está iniciado es el servicio de MySQL.<br>'
            . 'Suele pasar tras un reinicio, corte de luz o cuando la computadora se despierta de suspensión.',
        'steps' => [
            'En la PC del consultorio: ejecuta <code class="rounded bg-white/60 px-1 dark:bg-white/10">scripts\iniciar-servicios.bat</code> '
                . '(o abre XAMPP y presiona <strong>Start</strong> junto a MySQL).<br>'
                . 'En hosting (InfinityFree): revisa las credenciales de BD en el archivo <code class="rounded bg-white/60 px-1 dark:bg-white/10">.env</code>.',
            'Espera unos segundos y presiona <strong>Reintentar</strong>.',
        ],
    ],
    'missing_database' => [
        'detail' => 'MySQL está iniciado, pero la base de datos configurada en <code class="rounded bg-white/60 px-1 dark:bg-white/10">.env</code> '
            . 'no existe (o tiene otro nombre).',
        'steps' => [
            'Ejecuta <code class="rounded bg-white/60 px-1 dark:bg-white/10">php scripts/migrate.php --seed</code> '
                . '(en Windows: <code class="rounded bg-white/60 px-1 dark:bg-white/10">C:\xampp\php\php.exe scripts\migrate.php --seed</code>). '
                . 'El script crea la base de datos, aplica las migraciones y carga datos de ejemplo.',
            'Si cambiaste <code class="rounded bg-white/60 px-1 dark:bg-white/10">DB_DATABASE</code>, confirma que el nombre coincida en <code class="rounded bg-white/60 px-1 dark:bg-white/10">.env</code>.',
            'Presiona <strong>Reintentar</strong>.',
        ],
    ],
    'access_denied' => [
        'detail' => 'La base de datos rechazó las credenciales configuradas en <code class="rounded bg-white/60 px-1 dark:bg-white/10">.env</code>.',
        'steps' => [
            'Revisa <code class="rounded bg-white/60 px-1 dark:bg-white/10">DB_USERNAME</code> y '
                . '<code class="rounded bg-white/60 px-1 dark:bg-white/10">DB_PASSWORD</code> en <code class="rounded bg-white/60 px-1 dark:bg-white/10">.env</code>.',
            'Corrígelas y presiona <strong>Reintentar</strong>.',
        ],
    ],
    'missing_tables' => [
        'detail' => 'La base de datos existe, pero le faltan tablas: todavía no se aplicaron las migraciones.',
        'steps' => [
            'Ejecuta <code class="rounded bg-white/60 px-1 dark:bg-white/10">php scripts/migrate.php --seed</code> '
                . '(en Windows: <code class="rounded bg-white/60 px-1 dark:bg-white/10">C:\xampp\php\php.exe scripts\migrate.php --seed</code>).',
            'Presiona <strong>Reintentar</strong>.',
        ],
    ],
];

$guia = $guias[$reason] ?? $guias['server_down'];
?>
<div class="py-16 text-center">
    <p class="text-5xl font-bold text-navy dark:text-white"><?= htmlspecialchars($title ?? 'Error de base de datos', ENT_QUOTES, 'UTF-8') ?></p>
    <p class="mt-3 text-gray-600 dark:text-night-muted"><?= $guia['detail'] ?></p>

    <div class="mx-auto mt-6 max-w-md rounded-lg border border-amber-200 bg-amber-50 p-4 text-start text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
        <p class="font-semibold">Para solucionarlo:</p>
        <ol class="mt-2 list-decimal space-y-1 ps-5">
            <?php foreach ($guia['steps'] as $step): ?>
                <li><?= $step ?></li>
            <?php endforeach; ?>
        </ol>
    </div>

    <button type="button" onclick="location.reload()" class="btn-touch btn-touch-primary mt-6">Reintentar</button>
</div>
