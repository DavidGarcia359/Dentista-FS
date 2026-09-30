<h1 class="section-title mb-4">Dashboard</h1>

<p class="text-gray-600 dark:text-night-muted">
    Hola <strong class="text-navy dark:text-white"><?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?></strong>,
    has iniciado sesión con el rol <strong class="text-navy dark:text-white"><?= htmlspecialchars($user['role'] ?? '', ENT_QUOTES) ?></strong>.
</p>

<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Agenda</p>
        <p class="font-semibold text-navy dark:text-white">Próximamente (Fase 1)</p>
    </div>
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Expediente</p>
        <p class="font-semibold text-navy dark:text-white">Próximamente (Fase 2)</p>
    </div>
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Reportes</p>
        <p class="font-semibold text-navy dark:text-white">Próximamente (Fase 2)</p>
    </div>
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Usuarios</p>
        <p class="font-semibold text-navy dark:text-white">Próximamente (Fase 0, sem. 2)</p>
    </div>
</div>

<p class="mt-6 text-sm text-gray-500 dark:text-night-muted">
    Núcleo PHP puro — Fase 0 del Plan de Acción.
</p>
