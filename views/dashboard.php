<h1 class="section-title mb-4">Dashboard</h1>

<p class="text-gray-600 dark:text-night-muted">
    Hola <strong class="text-navy dark:text-white"><?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?></strong>,
    has iniciado sesión con el rol <strong class="text-navy dark:text-white"><?= htmlspecialchars($user['role'] ?? '', ENT_QUOTES) ?></strong>.
</p>

<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <a href="/pacientes" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Expediente</p>
        <p class="font-semibold text-navy dark:text-white">Pacientes</p>
    </a>
    <a href="/dentistas" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Equipo</p>
        <p class="font-semibold text-navy dark:text-white">Dentistas</p>
    </a>
    <a href="/sillones" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Consultorio</p>
        <p class="font-semibold text-navy dark:text-white">Sillones</p>
    </a>
    <a href="/procedimientos" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Catálogo</p>
        <p class="font-semibold text-navy dark:text-white">Procedimientos</p>
    </a>
    <a href="/usuarios" class="card p-4 transition hover:bg-gold/10">
        <p class="text-sm text-gray-500 dark:text-night-muted">Administración</p>
        <p class="font-semibold text-navy dark:text-white">Usuarios</p>
    </a>
    <div class="card p-4">
        <p class="text-sm text-gray-500 dark:text-night-muted">Fase 1</p>
        <p class="font-semibold text-navy dark:text-white">Agenda — próximamente</p>
    </div>
</div>

<p class="mt-6 text-sm text-gray-500 dark:text-night-muted">
    Núcleo PHP puro — Fase 0 del Plan de Acción.
</p>
