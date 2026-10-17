<h1 class="section-title mb-4">Bitácora de auditoría</h1>

<?= \Dental\Core\View::partial('partials/flash', ['status' => $status ?? null]) ?>

<form method="get" action="/bitacora" class="mb-4 flex flex-wrap items-end gap-3">
    <label class="block">
        <span class="text-sm font-medium text-gray-700 dark:text-night-text">Filtrar por acción</span>
        <select name="action" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white">
            <option value="">Todas</option>
            <?php foreach ($actions as $a): ?>
                <option value="<?= htmlspecialchars($a, ENT_QUOTES) ?>" <?= $currentAction === $a ? 'selected' : '' ?>>
                    <?= htmlspecialchars($a, ENT_QUOTES) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit" class="btn-touch btn-touch-primary">Filtrar</button>
    <?php if ($currentAction !== ''): ?>
        <a href="/bitacora" class="btn-touch">Limpiar</a>
    <?php endif; ?>
</form>

<div class="card overflow-x-auto">
    <?php if ($result['items'] === []): ?>
        <p class="px-4 py-6 text-sm text-gray-500 dark:text-night-muted">Sin registros.</p>
    <?php else: ?>
        <table class="min-w-full divide-y divide-gray-200 dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-night-elevated">
                <tr>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Fecha</th>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Usuario</th>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Acción</th>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Entidad</th>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">Detalles</th>
                    <th class="px-4 py-3 text-start text-sm font-semibold text-navy dark:text-white">IP</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                <?php foreach ($result['items'] as $log): ?>
                    <tr class="hover:bg-gold/10 transition">
                        <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-600 dark:text-night-muted">
                            <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $log['created_at'])), ENT_QUOTES) ?>
                        </td>
                        <td class="px-4 py-3 text-sm font-medium text-navy dark:text-white">
                            <?= htmlspecialchars((string) ($log['user_name'] ?? '—'), ENT_QUOTES) ?>
                        </td>
                        <td class="px-4 py-3 text-sm">
                            <?php
                            $actionLabels = [
                                'login' => 'Inicio de sesión',
                                'login_failed' => 'Intento fallido',
                                'logout' => 'Cierre de sesión',
                                'login_blocked' => 'Login bloqueado (rate limit)',
                                'patient_create' => 'Paciente creado',
                                'patient_update' => 'Paciente editado',
                                'patient_delete' => 'Paciente eliminado',
                                'medical_history_update' => 'Historia clínica guardada',
                                'consent_stamp' => 'Consentimiento registrado',
                                'appointment_create' => 'Cita creada',
                                'appointment_status' => 'Estatus de cita cambiado',
                                'appointment_reschedule' => 'Cita reprogramada',
                                'clinical_note_add' => 'Nota de evolución',
                                'attachment_upload' => 'Archivo subido',
                                'attachment_delete' => 'Archivo eliminado',
                                'settings_update' => 'Configuración modificada',
                                'user_create' => 'Usuario creado',
                                'user_update' => 'Usuario editado',
                                'user_toggle' => 'Usuario activado/desactivado',
                            ];
                            echo htmlspecialchars($actionLabels[$log['action']] ?? $log['action'], ENT_QUOTES);
                            ?>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-night-muted">
                            <?php if ($log['entity_type'] !== null): ?>
                                <?= htmlspecialchars((string) $log['entity_type'], ENT_QUOTES) ?>
                                <?php if ($log['entity_id'] !== null): ?>
                                    #<?= (int) $log['entity_id'] ?>
                                <?php endif; ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500 dark:text-night-muted">
                            <?php if (! empty($log['details'])): ?>
                                <div class="w-56 max-w-full truncate" title="<?= htmlspecialchars((string) $log['details'], ENT_QUOTES) ?>">
                                    <?= htmlspecialchars((string) $log['details'], ENT_QUOTES) ?>
                                </div>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-600 dark:text-night-muted">
                            <?= htmlspecialchars((string) ($log['ip_address'] ?? '—'), ENT_QUOTES) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php if ($result['pages'] > 1): ?>
    <nav class="mt-4 flex flex-col gap-2 text-sm sm:flex-row sm:items-center sm:justify-between">
        <span class="text-gray-500 dark:text-night-muted">
            Página <?= $result['page'] ?> de <?= $result['pages'] ?> (<?= number_format($result['total']) ?> registros)
        </span>
        <div class="flex gap-2">
            <?php if ($result['page'] > 1): ?>
                <a href="/bitacora?page=<?= $result['page'] - 1 ?><?= $currentAction !== '' ? '&action=' . urlencode($currentAction) : '' ?>"
                   class="btn-touch">← Anterior</a>
            <?php endif; ?>
            <?php if ($result['page'] < $result['pages']): ?>
                <a href="/bitacora?page=<?= $result['page'] + 1 ?><?= $currentAction !== '' ? '&action=' . urlencode($currentAction) : '' ?>"
                   class="btn-touch">Siguiente →</a>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
