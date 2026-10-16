<?php
$e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$isToday = $date === date('Y-m-d');
$badge = static function (string $status) use ($statuses): string {
    $label = $statuses[$status] ?? $status;
    $classes = match ($status) {
        'scheduled' => 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300',
        'confirmed' => 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300',
        'in_attention' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
        'completed' => 'bg-navy/10 text-navy dark:bg-white/10 dark:text-white',
        'rescheduled' => 'bg-purple-100 text-purple-800 dark:bg-purple-500/15 dark:text-purple-300',
        default => 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-night-muted',
    };

    return '<span class="rounded-full px-2 py-0.5 text-xs font-medium ' . $classes . '">' . htmlspecialchars($label, ENT_QUOTES) . '</span>';
};
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="section-title">Agenda — <?= $e(date('d/m/Y', strtotime($date))) ?><?= $isToday ? ' (hoy)' : '' ?></h1>
    <a href="/agenda/citas/nueva" class="btn-touch btn-touch-primary">+ Nueva cita</a>
</div>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<div class="mb-4 flex items-center gap-3 text-sm">
    <a href="/agenda?fecha=<?= $e($prev) ?>" class="font-medium text-navy underline hover:text-gold dark:text-gold-light">&larr; Día anterior</a>
    <?php if (! $isToday): ?>
        <a href="/agenda" class="font-medium text-navy underline hover:text-gold dark:text-gold-light">Hoy</a>
    <?php endif; ?>
    <a href="/agenda?fecha=<?= $e($next) ?>" class="font-medium text-navy underline hover:text-gold dark:text-gold-light">Día siguiente &rarr;</a>
</div>

<div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
        <thead class="bg-gray-50 dark:bg-night-elevated">
            <tr>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Hora</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Paciente</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Teléfono</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Dentista</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Sillón</th>
                <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Estatus</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            <?php if (empty($appointments)): ?>
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-night-muted">
                        No hay citas para este día.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($appointments as $a): ?>
                <tr class="hover:bg-gold/10 transition">
                    <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white">
                        <?= $e(date('H:i', strtotime($a['starts_at']))) ?>–<?= $e(date('H:i', strtotime($a['ends_at']))) ?>
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($a['patient_name']) ?></td>
                    <td class="px-4 py-3 text-sm text-gray-500 dark:text-night-muted"><?= $e($a['patient_phone']) ?></td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($a['provider_name']) ?></td>
                    <td class="px-4 py-3 text-sm text-gray-700 dark:text-night-text"><?= $e($a['chair_name']) ?></td>
                    <td class="px-4 py-3 text-sm"><?= $badge((string) $a['status']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
