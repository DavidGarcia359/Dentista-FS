<?php

declare(strict_types=1);

/*
 * Seed intensivo de datos ficticios locales para pruebas de volumen en Dental FS.
 * Uso: C:\xampp\php\php.exe scripts/seed_local_heavy.php
 *
 * Solo usa datos de ejemplo ficticios. Idempotente por paciente (teléfono) y cita
 * (provider_id + starts_at).
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'Dental\\')) {
        return;
    }
    $path = $root . '/src/' . str_replace('\\', '/', substr($class, 7)) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Services\ReminderRules;

Env::load($root . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Hermosillo'));

$pdo = Database::instance();
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');

echo "=== Seed intensivo local Dental FS ===\n";
echo "Fecha base: $today\n\n";

$providerIds = array_map('intval', $pdo->query('SELECT id FROM providers WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$chairIds = array_map('intval', $pdo->query('SELECT id FROM chairs WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$procedureRows = $pdo->query('SELECT id, name, default_duration_minutes, base_price FROM procedures WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$userId = (int) ($pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 1);

if ($providerIds === [] || $chairIds === [] || $procedureRows === []) {
    fwrite(STDERR, "Faltan catálogos base (providers, chairs o procedures). Ejecuta primero: php scripts/migrate.php --seed\n");
    exit(1);
}

// Limpiar bloqueos de demostración antiguos ("Congreso de odontología") que tapaban días enteros
$pdo->exec("DELETE FROM provider_blocks WHERE reason LIKE '%Congreso%'");

// -------- 1. Pacientes ficticios adicionales (18 pacientes en total) --------
$pacientes = [
    ['María', 'García López', '526471234567', 'maria.garcia@example.com', '1985-03-12', 'Recomendación', 'Revisión cada 6 meses.'],
    ['Carlos', 'Ruiz Méndez', '526472345678', 'carlos.ruiz@example.com', '1978-07-20', 'Web', 'Hipertensión controlada.'],
    ['Lucía', 'Fernández Vásquez', '526473456789', 'lucia.fernandez@example.com', '1992-11-05', 'Redes sociales', 'Control periódico.'],
    ['Javier', 'Silva Castro', '526474567890', 'javier.silva@example.com', '1965-01-30', 'Paciente anterior', 'Diabetes tipo 2.'],
    ['Elena', 'Morales Rojas', '526475678901', 'elena.morales@example.com', '2001-09-18', 'Recomendación', 'Alergia a penicilina.'],
    ['Roberto', 'Herrera Núñez', '526476789012', null, '1973-05-22', 'Caminó por la calle', 'Primera visita.'],
    ['Sofía', 'Ramírez Díaz', '526477890123', 'sofia.ramirez@example.com', '1988-12-03', 'Redes sociales', 'Bruxismo nocturno.'],
    ['Andrés', 'Valenzuela Soto', '526421112233', 'andres.v@example.com', '1990-04-14', 'Google Maps', 'Sensibilidad dental.'],
    ['Patricia', 'Quintero Félix', '526421112244', 'paty.quintero@example.com', '1982-08-25', 'Recomendación', 'Ortodoncia previa.'],
    ['Miguel', 'Cota Ibarra', '526421112255', null, '1970-02-11', 'Familiar', 'Requiere prótesis parcial.'],
    ['Valeria', 'Mendívil Cruz', '526421112266', 'valeria.m@example.com', '1997-06-30', 'Instagram', 'Limpieza semestral.'],
    ['Fernando', 'Salazar Ochoa', '526421112277', 'fer.salazar@example.com', '1984-10-09', 'Web', 'Extracción pendiente.'],
    ['Gabriela', 'Bórquez Leyva', '526421112288', 'gaby.borquez@example.com', '1995-01-19', 'Recomendación', 'Resinas estéticas.'],
    ['Diego', 'Armenta Vega', '526421112299', null, '2003-07-07', 'Caminó por la calle', 'Valoración general.'],
    ['Carmen', 'Zazueta Pérez', '526421113300', 'carmen.z@example.com', '1968-11-28', 'Paciente anterior', 'Guarda oclusal.'],
    ['Héctor', 'Espinoza Gil', '526421113311', 'hector.e@example.com', '1989-03-04', 'Facebook', 'Dolor en molar inferior.'],
    ['Natalia', 'Gaxiola Torres', '526421113322', 'natalia.g@example.com', '1994-05-16', 'Recomendación', 'Blanqueamiento / limpieza.'],
    ['Raúl', 'Paredes Beltrán', '526421113333', null, '1976-09-21', 'Web', 'Revisión anual.'],
];

$patientIds = [];
$findPatient = $pdo->prepare('SELECT id FROM patients WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
$insertPatient = $pdo->prepare(
    'INSERT INTO patients (first_name, last_name, phone, email, birth_date, referred_by, notes, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

foreach ($pacientes as [$first, $last, $phone, $email, $birth, $referred, $notes]) {
    $findPatient->execute([$phone]);
    $existingId = $findPatient->fetchColumn();

    if ($existingId !== false) {
        $patientIds[] = ['id' => (int) $existingId, 'phone' => $phone];
        continue;
    }

    $insertPatient->execute([$first, $last, $phone, $email, $birth, $referred, $notes, $now, $now]);
    $patientIds[] = ['id' => (int) $pdo->lastInsertId(), 'phone' => $phone];
}

echo 'Pacientes listos: ' . count($patientIds) . "\n";

// -------- 2. Generación masiva de citas (-14 días a +14 días) --------
$slotsMorning = ['09:00', '10:00', '11:00', '12:00'];
$slotsAfternoon = ['15:00', '16:00', '17:00', '18:00'];
$allSlots = array_merge($slotsMorning, $slotsAfternoon);

$findAppt = $pdo->prepare(
    'SELECT id FROM appointments WHERE provider_id = ? AND starts_at = ? AND deleted_at IS NULL LIMIT 1'
);
$insertAppt = $pdo->prepare(
    'INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$insertProc = $pdo->prepare('INSERT IGNORE INTO appointment_procedure (appointment_id, procedure_id) VALUES (?, ?)');
$insertHistory = $pdo->prepare(
    'INSERT INTO appointment_status_history (appointment_id, from_status, to_status, user_id, notes, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$findReminder = $pdo->prepare('SELECT id FROM reminders WHERE appointment_id = ? LIMIT 1');
$insertReminder = $pdo->prepare(
    'INSERT INTO reminders (appointment_id, scheduled_at, sent_at, status, channel, recipient_phone, response, notes, user_id, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

$createdCount = 0;
$remindersCount = 0;
$cursor = 0;

for ($dayOffset = -14; $dayOffset <= 14; $dayOffset++) {
    $date = date('Y-m-d', strtotime(($dayOffset >= 0 ? '+' : '') . $dayOffset . ' days'));
    $dow = (int) date('w', strtotime($date)); // 0=domingo, 6=sábado

    // Domingos cerrados
    if ($dow === 0) {
        continue;
    }

    // Sábados solo horario de mañana
    $daySlots = $dow === 6 ? ['09:00', '10:00', '11:30', '12:30'] : $allSlots;

    foreach ($providerIds as $pIdx => $providerId) {
        $chairId = $chairIds[$pIdx % count($chairIds)];

        // Seleccionar 2-4 horarios por dentista por día para tener agenda nutrida con huecos visibles
        foreach ($daySlots as $sIdx => $hora) {
            if (($dayOffset + $pIdx + $sIdx) % 3 === 1 && $dayOffset !== 0) {
                continue;
            }

            // En el día de hoy dejamos un par de espacios libres para probar "hora muerta"
            if ($dayOffset === 0 && $hora === '10:00' && $pIdx === 0) {
                continue;
            }

            $patient = $patientIds[$cursor % count($patientIds)];
            $proc = $procedureRows[$cursor % count($procedureRows)];
            $duration = max(15, min(60, (int) $proc['default_duration_minutes']));
            $cursor++;

            $startsAt = $date . ' ' . $hora . ':00';
            $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + $duration * 60);

            if ($dayOffset < 0) {
                $pool = ['completed', 'completed', 'completed', 'completed', 'cancelled', 'no_show', 'rescheduled'];
                $status = $pool[$cursor % count($pool)];
            } elseif ($dayOffset === 0) {
                if ($hora < '12:00') {
                    $status = $sIdx === 0 ? 'completed' : 'confirmed';
                } elseif ($hora < '15:00') {
                    $status = 'in_attention';
                } else {
                    $status = ($sIdx % 2 === 0) ? 'scheduled' : 'confirmed';
                }
            } else {
                // Próximos días: mezcla de por confirmar (scheduled) y confirmadas (confirmed)
                $pool = ['scheduled', 'scheduled', 'confirmed', 'scheduled', 'confirmed', 'rescheduled'];
                $status = $pool[$cursor % count($pool)];
            }

            $notesByStatus = [
                'completed' => 'Atención concluida sin complicaciones.',
                'confirmed' => 'Paciente confirmó asistencia por WhatsApp.',
                'in_attention' => 'Paciente en sillón actualmente.',
                'scheduled' => 'Pendiente de confirmar asistencia.',
                'cancelled' => 'Cancelada por el paciente con aviso.',
                'no_show' => 'No se presentó a la cita.',
                'rescheduled' => 'Solicitó cambio de horario.',
            ];

            $findAppt->execute([$providerId, $startsAt]);
            if ($findAppt->fetchColumn() !== false) {
                continue;
            }

            $insertAppt->execute([
                $patient['id'],
                $providerId,
                $chairId,
                $startsAt,
                $endsAt,
                $duration,
                $status,
                $notesByStatus[$status],
                $now,
                $now,
            ]);
            $apptId = (int) $pdo->lastInsertId();
            $createdCount++;

            $insertProc->execute([$apptId, (int) $proc['id']]);
            $insertHistory->execute([$apptId, null, $status, $userId, 'Generado por seed intensivo local.', $now, $now]);

            // Crear recordatorio para citas programadas/confirmadas/completadas
            if (in_array($status, ['scheduled', 'confirmed', 'completed'], true)) {
                $findReminder->execute([$apptId]);
                if ($findReminder->fetchColumn() === false) {
                    $dueAt = ReminderRules::dueAt($startsAt)->format('Y-m-d H:i:s');
                    $remStatus = ($dayOffset < 0 || $status === 'confirmed' || $status === 'completed') ? 'sent' : 'pending';
                    $sentAt = $remStatus === 'sent' ? $now : null;
                    $resp = $status === 'confirmed' || $status === 'completed' ? 'confirmed' : null;
                    $respNotes = $resp !== null ? 'Confirmado.' : null;
                    $remUser = $remStatus === 'sent' ? $userId : null;

                    $insertReminder->execute([
                        $apptId,
                        $dueAt,
                        $sentAt,
                        $remStatus,
                        'whatsapp_manual',
                        $patient['phone'],
                        $resp,
                        $respNotes,
                        $remUser,
                        $now,
                        $now,
                    ]);
                    $remindersCount++;
                }
            }
        }
    }
}

// -------- 3. Pagos y presupuestos del mes actual para Reportes --------
$completedAppts = $pdo->query(
    "SELECT a.id, a.patient_id, a.provider_id, a.starts_at,
            COALESCE(pr.base_price, 500.00) AS price,
            COALESCE(pr.id, 1) AS procedure_id,
            COALESCE(pr.name, 'Consulta') AS procedure_name
     FROM appointments a
     LEFT JOIN appointment_procedure ap ON ap.appointment_id = a.id
     LEFT JOIN procedures pr ON pr.id = ap.procedure_id
     WHERE a.deleted_at IS NULL AND a.status = 'completed'
     ORDER BY a.starts_at"
)->fetchAll(PDO::FETCH_ASSOC);

$findPayment = $pdo->prepare('SELECT id FROM payments WHERE appointment_id = ? AND deleted_at IS NULL LIMIT 1');
$insertPayment = $pdo->prepare(
    'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
     VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?)'
);

$methods = ['cash', 'transfer', 'card', 'cash'];
$paymentsCreated = 0;
foreach ($completedAppts as $idx => $ca) {
    $findPayment->execute([(int) $ca['id']]);
    if ($findPayment->fetchColumn() !== false) {
        continue;
    }
    $method = $methods[$idx % count($methods)];
    $amount = max(300.00, (float) $ca['price']);
    $receivedAt = (string) $ca['starts_at'];
    $insertPayment->execute([
        (int) $ca['patient_id'],
        (int) $ca['id'],
        $amount,
        $method,
        $receivedAt,
        'Pago de cita (' . $ca['procedure_name'] . ')',
        $userId,
        $receivedAt,
        $receivedAt,
    ]);
    $paymentsCreated++;
}

// -------- 4. Horas muertas de ejemplo para hoy y mañana --------
$blocks = [
    [$providerIds[0], $today . ' 09:30:00', $today . ' 10:00:00', 'Colchón entre citas (tolerancia)', 'dead_time'],
    [$providerIds[0], date('Y-m-d', strtotime('+1 day')) . ' 13:00:00', date('Y-m-d', strtotime('+1 day')) . ' 15:00:00', 'Pulido de placa / guarda', 'dead_time'],
];

$findBlock = $pdo->prepare('SELECT id FROM provider_blocks WHERE provider_id = ? AND starts_at = ? AND ends_at = ? LIMIT 1');
$insertBlock = $pdo->prepare(
    'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$blocksCreated = 0;
foreach ($blocks as [$provId, $bStart, $bEnd, $reason, $type]) {
    $findBlock->execute([$provId, $bStart, $bEnd]);
    if ($findBlock->fetchColumn() !== false) {
        continue;
    }
    $insertBlock->execute([$provId, $bStart, $bEnd, $reason, $type, $now, $now]);
    $blocksCreated++;
}

echo "Citas nuevas creadas: $createdCount\n";
echo "Recordatorios nuevos creados: $remindersCount\n";
echo "Pagos del mes creados: $paymentsCreated\n";
echo "Horas muertas de ejemplo creadas: $blocksCreated\n";
echo "=== Seed intensivo completado ===\n";
