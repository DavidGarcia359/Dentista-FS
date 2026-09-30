<h1 class="mb-4 text-2xl font-bold text-navy">Dashboard</h1>

<p class="text-gray-600">
    Hola <strong><?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?></strong>,
    has iniciado sesión con el rol <strong><?= htmlspecialchars($user['role'] ?? '', ENT_QUOTES) ?></strong>.
</p>

<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="rounded-xl border border-navy/10 bg-white p-4">
        <p class="text-sm text-gray-500">Agenda</p>
        <p class="font-semibold text-navy">Próximamente (Fase 1)</p>
    </div>
    <div class="rounded-xl border border-navy/10 bg-white p-4">
        <p class="text-sm text-gray-500">Expediente</p>
        <p class="font-semibold text-navy">Próximamente (Fase 2)</p>
    </div>
    <div class="rounded-xl border border-navy/10 bg-white p-4">
        <p class="text-sm text-gray-500">Reportes</p>
        <p class="font-semibold text-navy">Próximamente (Fase 2)</p>
    </div>
    <div class="rounded-xl border border-navy/10 bg-white p-4">
        <p class="text-sm text-gray-500">Usuarios</p>
        <p class="font-semibold text-navy">Próximamente (Fase 0, sem. 2)</p>
    </div>
</div>

<p class="mt-6 text-sm text-gray-500">
    Núcleo PHP puro — Fase 0 del Plan de Acción.
</p>
