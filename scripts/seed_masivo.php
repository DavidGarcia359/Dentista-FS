<?php

declare(strict_types=1);

/*
 * Seed masivo de datos ficticios para Dental FS.
 * Uso: php scripts/seed_masivo.php
 *
 * Solo datos de ejemplo (nombres, teléfonos y correos inventados).
 * Idempotente: respeta llaves naturales (email,teléfono,nombre,provider+inicio).
 * Seguro de re-ejecutar: solo crea lo que falta.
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

use Dental\Core\Audit;
use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Services\ReminderRules;

Env::load($root . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Hermosillo'));

$pdo = Database::instance();
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');
mt_srand(20261119);

/** @return bool true si la consulta devuelve al menos una fila */
function exists(PDO $pdo, string $sql, array $params): bool
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn() !== false;
}

/** @return int id insertado */
function insertRow(PDO $pdo, string $sql, array $params): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $pdo->lastInsertId();
}

/** @return mixed elemento determinista de un arreglo */
function pick(array $items, int $index): mixed
{
    $values = array_values($items);

    return $values[abs($index) % count($values)];
}

$counts = [
    'users' => 0, 'providers' => 0, 'chairs' => 0, 'procedures' => 0,
    'patients' => 0, 'histories' => 0, 'appointments' => 0, 'procedures_appt' => 0,
    'status_history' => 0, 'reminders' => 0, 'clinical_notes' => 0,
    'plans' => 0, 'plan_items' => 0, 'payments' => 0, 'series' => 0,
    'blocks' => 0, 'audit' => 0, 'attachments' => 0, 'login_attempts' => 0,
];

echo "=== Seed masivo Dental FS (datos ficticios) ===\nBase: $today\n\n";

$pdo->beginTransaction();

try {
    // ---------- 1. Usuarios de ejemplo ----------
    $newUsers = [
        ['Dra. Fernanda López', 'dentista2@demo.test', 'dentist'],
        ['Dr. Ramón Aguilar', 'dentista3@demo.test', 'dentist'],
        ['Dra. Ximena Vázquez', 'dentista4@demo.test', 'dentist'],
        ['Dr. Isaac Robles', 'dentista5@demo.test', 'dentist'],
        ['Dra. Paulina Ortega', 'dentista6@demo.test', 'dentist'],
        ['Asistente Karla Díaz', 'asistente2@demo.test', 'assistant'],
        ['Asistente Iris Medina', 'asistente3@demo.test', 'assistant'],
        ['Asistente Nora Salas', 'asistente4@demo.test', 'assistant'],
        ['Coordinadora Lilia Vega', 'asistente5@demo.test', 'assistant'],
    ];
    $password = password_hash('password', PASSWORD_DEFAULT);
    foreach ($newUsers as [$name, $email, $role]) {
        if (exists($pdo, 'SELECT id FROM users WHERE email = ?', [$email])) {
            continue;
        }
        insertRow(
            $pdo,
            'INSERT INTO users (name, email, password, role, is_active, email_verified_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, 1, ?, ?, ?)',
            [$name, $email, $password, $role, $now, $now, $now]
        );
        $counts['users']++;
    }
    $userIds = array_map('intval', $pdo->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    $userNames = $pdo->query('SELECT id, name FROM users WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $adminId = (int) ($userIds[0] ?? 1);

    // ---------- 2. Dentistas ----------
    $newProviders = [
        ['Dra. Fernanda López', 'internal', 'Ortodoncia', '6441000001', 'fernanda@ejemplo.test'],
        ['Dr. Ramón Aguilar', 'internal', 'Endodoncia', '6441000002', 'ramon@ejemplo.test'],
        ['Dra. Ximena Vázquez', 'internal', 'Periodoncia', '6441000003', 'ximena@ejemplo.test'],
        ['Dr. Isaac Robles', 'internal', 'Cirugía oral', '6441000004', 'isaac@ejemplo.test'],
        ['Dra. Paulina Ortega', 'internal', 'Odontopediatría', '6441000005', 'paulina@ejemplo.test'],
        ['Dr. Emilio Cárdenas', 'guest', 'Prótesis', '6441000006', 'emilio@ejemplo.test'],
    ];
    foreach ($newProviders as [$name, $type, $specialty, $phone, $email]) {
        if (exists($pdo, 'SELECT id FROM providers WHERE name = ?', [$name])) {
            continue;
        }
        insertRow(
            $pdo,
            'INSERT INTO providers (name, type, specialty, phone, email, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
            [$name, $type, $specialty, $phone, $email, $now, $now]
        );
        $counts['providers']++;
    }
    $providerIds = array_map('intval', $pdo->query('SELECT id FROM providers WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

    // ---------- 3. Sillones ----------
    for ($i = 3; $i <= 8; $i++) {
        $name = 'Sillón ' . $i;
        if (exists($pdo, 'SELECT id FROM chairs WHERE name = ?', [$name])) {
            continue;
        }
        insertRow(
            $pdo,
            'INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES (?, 1, ?, ?, ?)',
            [$name, $i, $now, $now]
        );
        $counts['chairs']++;
    }
    $chairIds = array_map('intval', $pdo->query('SELECT id FROM chairs WHERE is_active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

    // ---------- 4. Categorías y procedimientos ----------
    $categories = ['Diagnóstico', 'Prevención', 'Restauración', 'Cirugía', 'Imagen', 'Prótesis', 'Ortodoncia', 'Endodoncia', 'Periodoncia', 'Estética'];
    foreach ($categories as $category) {
        $pdo->prepare('INSERT IGNORE INTO procedure_categories (name, created_at, updated_at) VALUES (?, ?, ?)')
            ->execute([$category, $now, $now]);
    }

    $catalog = [
        ['Valoración inicial', 'Diagnóstico', 30, 350, 0, null],
        ['Consulta de control', 'Diagnóstico', 20, 250, 0, null],
        ['Limpieza con ultrasonido', 'Prevención', 45, 650, 0, null],
        ['Aplicación de flúor', 'Prevención', 15, 200, 0, null],
        ['Sellado de fissuras', 'Prevención', 20, 300, 0, null],
        ['Resina anterior', 'Restauración', 30, 500, 0, null],
        ['Resina posterior', 'Restauración', 45, 700, 0, null],
        ['Incrustación de cerámica', 'Restauración', 60, 3200, 1, 1600],
        ['Extracción simple', 'Cirugía', 30, 700, 0, null],
        ['Extracción de tercer molar', 'Cirugía', 60, 1800, 1, 900],
        ['Biopsia oral', 'Cirugía', 45, 1500, 0, null],
        ['Radiografía panorámica', 'Imagen', 20, 450, 0, null],
        ['Cefalometría', 'Imagen', 20, 400, 0, null],
        ['Toma de impresiones', 'Prótesis', 30, 300, 0, null],
        ['Corona de porcelana', 'Prótesis', 60, 4500, 1, 2250],
        ['Puente fijo', 'Prótesis', 60, 6800, 1, 3400],
        ['Prótesis total superior', 'Prótesis', 60, 7500, 1, 3750],
        ['Ajuste de ortodoncia', 'Ortodoncia', 30, 800, 0, null],
        ['Colocación de brackets', 'Ortodoncia', 60, 2500, 1, 1250],
        ['Control de ortodoncia', 'Ortodoncia', 20, 500, 0, null],
        ['Tratamiento de conducto', 'Endodoncia', 60, 2800, 1, 1400],
        ['Repretamiento endodóntico', 'Endodoncia', 45, 1800, 0, null],
        ['Raspado y alisado radicular', 'Periodoncia', 45, 900, 0, null],
        ['Cirugía periodontal', 'Periodoncia', 60, 2400, 1, 1200],
        ['Blanqueamiento dental', 'Estética', 60, 2200, 1, 1100],
        ['Microabrasión de esmalte', 'Estética', 30, 900, 0, null],
        ['Guarda oclusal', 'Prótesis', 30, 1200, 1, 600],
        ['Control postoperatorio', 'Diagnóstico', 15, 0, 0, null],
    ];
    foreach ($catalog as [$name, $category, $duration, $price, $requiresDeposit, $deposit]) {
        if (exists($pdo, 'SELECT id FROM procedures WHERE name = ?', [$name])) {
            continue;
        }
        insertRow(
            $pdo,
            'INSERT INTO procedures (name, category, default_duration_minutes, base_price, requires_deposit, deposit_amount, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
            [$name, $category, $duration, $price, $requiresDeposit, $deposit, $now, $now]
        );
        $counts['procedures']++;
    }
    $procedureRows = $pdo->query(
        'SELECT id, name, default_duration_minutes, base_price FROM procedures WHERE is_active = 1 ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
    $procedureIds = array_map(static fn (array $r): int => (int) $r['id'], $procedureRows);

    // ---------- 5. Pacientes ficticios ----------
    $firstNames = ['Ana', 'Carlos', 'Lucía', 'Javier', 'Elena', 'Roberto', 'Sofía', 'Andrés', 'Patricia', 'Miguel', 'Valeria', 'Fernando', 'Gabriela', 'Diego', 'Carmen', 'Héctor', 'Natalia', 'Raúl', 'María', 'José', 'Cynthia', 'Emilio', 'Alicia', 'Rodrigo', 'Teresa', 'Iván', 'Diana', 'Arturo', 'Mónica', 'Salvador'];
    $lastNames = ['García López', 'Ruiz Méndez', 'Fernández Vásquez', 'Silva Castro', 'Morales Rojas', 'Herrera Núñez', 'Ramírez Díaz', 'Valenzuela Soto', 'Quintero Félix', 'Cota Ibarra', 'Mendívil Cruz', 'Salazar Ochoa', 'Bórquez Leyva', 'Armenta Vega', 'Zazueta Pérez', 'Espinoza Gil', 'Gaxiola Torres', 'Paredes Beltrán', 'Sánchez Ríos', 'López Cano', 'Vega Mendoza', 'Félix Guerra', 'Ortiz Barreras', 'Castillo Duarte', 'Navarro Carpio', 'Álvarez Vega', 'Rojas Sandoval', 'Meza Cabrera', 'Villanueva Paz', 'Corrales Lugo'];
    $sources = ['Recomendación', 'Web', 'Redes sociales', 'Google Maps', 'Familiar', 'Paciente anterior', 'Caminó por la calle'];
    $notesPool = ['Revisión periódica cada 6 meses.', 'Preferencia de horario por la tarde.', 'Paciente colaborador.', 'Requiere recordatorio por WhatsApp.', 'Tratamiento en curso.', 'Sin observaciones generales.'];

    $patientIds = [];
    $patientPhones = [];
    for ($i = 1; $i <= 150; $i++) {
        $phone = '5264' . str_pad((string) (100000 + $i), 6, '0', STR_PAD_LEFT);
        if (exists($pdo, 'SELECT id FROM patients WHERE phone = ? AND deleted_at IS NULL', [$phone])) {
            $stmt = $pdo->prepare('SELECT id FROM patients WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
            $stmt->execute([$phone]);
            $patientIds[] = (int) $stmt->fetchColumn();
            $patientPhones[] = $phone;
            continue;
        }
        $birth = date('Y-m-d', strtotime('-' . (18 + ($i % 52)) . ' years -' . ($i % 12) . ' months'));
        $id = insertRow(
            $pdo,
            'INSERT INTO patients (first_name, last_name, phone, email, birth_date, referred_by, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                pick($firstNames, $i * 7),
                pick($lastNames, $i * 11),
                $phone,
                'paciente' . $i . '@ejemplo.test',
                $birth,
                pick($sources, $i * 3),
                pick($notesPool, $i * 5),
                $now,
                $now,
            ]
        );
        $patientIds[] = $id;
        $patientPhones[] = $phone;
        $counts['patients']++;
    }

    // ---------- 6. Historias clínicas ----------
    $pathologies = ['Ninguna', 'Hipertensión controlada', 'Diabetes tipo 2', 'Asma', 'Alergia estacional', 'Reflujo gastroesofágico'];
    $allergiesList = ['Ninguna conocida', 'Penicilina', 'Ibuprofeno', 'Látex', 'Anestésico local'];
    $medsList = ['Ninguno', 'Losartán 50 mg', 'Metformina 850 mg', 'Salbutamol', 'Omeprazol 20 mg'];
    $observations = ['Sin hallazgos relevantes.', 'Revisar presión antes del procedimiento.', 'Evitar anestesia con epinefrina.', 'Control glucémico previo a cirugía.', 'Bruxismo nocturno reportado.'];
    foreach ($patientIds as $idx => $patientId) {
        if ($idx % 10 === 0) {
            continue;
        }
        if (exists($pdo, 'SELECT id FROM medical_histories WHERE patient_id = ?', [$patientId])) {
            continue;
        }
        insertRow(
            $pdo,
            'INSERT INTO medical_histories (patient_id, pathological_history, allergies, medications, pregnancy, smoking, dental_observations, privacy_agreed_at, consent_agreed_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $patientId,
                pick($pathologies, $idx * 3),
                pick($allergiesList, $idx * 5),
                pick($medsList, $idx * 7),
                $idx % 17 === 0 ? 1 : 0,
                $idx % 6 === 0 ? 1 : 0,
                pick($observations, $idx * 2),
                $now,
                $idx % 4 !== 0 ? $now : null,
                $now,
                $now,
            ]
        );
        $counts['histories']++;
    }

    // ---------- 7. Citas, procedimientos e historial de estatus ----------
    $slotsWeekday = ['09:00', '10:00', '11:00', '12:00', '15:00', '16:00', '17:00'];
    $slotsSaturday = ['09:00', '10:00', '11:00', '12:00'];
    $statusNotes = [
        'completed' => 'Atención finalizada sin complicaciones.',
        'confirmed' => 'Paciente confirmó su asistencia por WhatsApp.',
        'in_attention' => 'Paciente en sillón en este momento.',
        'scheduled' => 'Cita pendiente de confirmar.',
        'cancelled' => 'Cancelada por el paciente con aviso previo.',
        'no_show' => 'El paciente no se presentó a la cita.',
        'rescheduled' => 'Paciente solicitó cambio de horario.',
    ];
    $findAppt = $pdo->prepare('SELECT id FROM appointments WHERE provider_id = ? AND starts_at = ? AND deleted_at IS NULL LIMIT 1');
    $insertAppt = $pdo->prepare(
        'INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insertApptProc = $pdo->prepare('INSERT IGNORE INTO appointment_procedure (appointment_id, procedure_id) VALUES (?, ?)');
    $insertStatus = $pdo->prepare(
        'INSERT INTO appointment_status_history (appointment_id, from_status, to_status, user_id, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $findReminder = $pdo->prepare('SELECT id FROM reminders WHERE appointment_id = ? LIMIT 1');
    $insertReminder = $pdo->prepare(
        'INSERT INTO reminders (appointment_id, scheduled_at, sent_at, status, channel, recipient_phone, response, notes, user_id, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $findNote = $pdo->prepare('SELECT id FROM clinical_notes WHERE appointment_id = ? LIMIT 1');
    $insertNote = $pdo->prepare(
        'INSERT INTO clinical_notes (appointment_id, user_id, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
    );
    $noteBodies = [
        'Revisión general sin hallazgos. Se recomienda control en seis meses.',
        'Limpieza realizada sin complicaciones. Encías sanas.',
        'Restauración ajustada y pulida. Oclusión verificada.',
        'Extracción sin incidentes. Se entregan indicaciones postoperatorias.',
        'Se documenta movilidad dental leve. Se solicita radiografía de control.',
        'Paciente refiere sensibilidad al frío. Se aplica desensibilizante.',
    ];
    $responses = ['confirmed', 'rescheduled', 'cannot_attend'];

    for ($offset = -60; $offset <= 45; $offset++) {
        $date = date('Y-m-d', strtotime(($offset > 0 ? '+' : '') . $offset . ' days'));
        $dow = (int) date('w', strtotime($date));
        if ($dow === 0) {
            continue;
        }
        $dayIndex = $offset + 60;
        $slots = $dow === 6 ? $slotsSaturday : $slotsWeekday;

        foreach ($providerIds as $pIdx => $providerId) {
            $chairId = $chairIds[$pIdx % count($chairIds)];
            foreach ($slots as $sIdx => $hour) {
                // 60% de ocupación: quedan huecos visibles en la agenda.
                if (($dayIndex * 7 + $pIdx * 3 + $sIdx * 5) % 10 >= 6) {
                    continue;
                }
                $startsAt = $date . ' ' . $hour . ':00';
                $findAppt->execute([$providerId, $startsAt]);
                if ($findAppt->fetchColumn() !== false) {
                    continue;
                }

                $seq = $dayIndex * 100 + $pIdx * 10 + $sIdx;
                $patientIdx = ($seq * 13 + 5) % count($patientIds);
                $proc = $procedureRows[($seq * 7 + 3) % count($procedureRows)];
                $duration = (int) $proc['default_duration_minutes'];
                if ($duration < 15 || $duration > 45) {
                    $duration = 30;
                }
                $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + $duration * 60);

                if ($offset < 0) {
                    $pool = ['completed', 'completed', 'completed', 'completed', 'completed', 'cancelled', 'no_show', 'rescheduled'];
                    $status = pick($pool, $seq);
                } elseif ($offset === 0) {
                    $pool = ['completed', 'confirmed', 'in_attention', 'scheduled', 'confirmed', 'scheduled'];
                    $status = pick($pool, $seq);
                } else {
                    $pool = ['scheduled', 'confirmed', 'scheduled', 'confirmed', 'rescheduled', 'scheduled'];
                    $status = pick($pool, $seq);
                }

                $apptId = insertRow(
                    $pdo,
                    'INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $patientIds[$patientIdx],
                        $providerId,
                        $chairId,
                        $startsAt,
                        $endsAt,
                        $duration,
                        $status,
                        $statusNotes[$status],
                        $now,
                        $now,
                    ]
                );
                $counts['appointments']++;

                $insertApptProc->execute([$apptId, (int) $proc['id']]);
                $counts['procedures_appt']++;
                if ($seq % 4 === 0) {
                    $extraProc = $procedureRows[($seq * 3 + 9) % count($procedureRows)];
                    $insertApptProc->execute([$apptId, (int) $extraProc['id']]);
                    $counts['procedures_appt']++;
                }

                $historyBase = date('Y-m-d H:i:s', strtotime($startsAt) - 3 * 86400);
                $insertStatus->execute([$apptId, null, 'scheduled', pick($userIds, $seq), 'Cita creada desde seed masivo.', $historyBase, $historyBase]);
                $counts['status_history']++;
                if ($status !== 'scheduled') {
                    $insertStatus->execute([$apptId, 'scheduled', $status, pick($userIds, $seq + 1), 'Actualización de estatus desde seed masivo.', $startsAt, $startsAt]);
                    $counts['status_history']++;
                }

                if (in_array($status, ['scheduled', 'confirmed', 'completed'], true) && $seq % 10 !== 0) {
                    $findReminder->execute([$apptId]);
                    if ($findReminder->fetchColumn() === false) {
                        $dueAt = ReminderRules::dueAt($startsAt)->format('Y-m-d H:i:s');
                        $sent = strtotime($startsAt) < time() || $status === 'confirmed';
                        $response = $status === 'confirmed' ? 'confirmed' : ($seq % 9 === 0 ? pick($responses, $seq) : null);
                        $insertReminder->execute([
                            $apptId,
                            $dueAt,
                            $sent ? $dueAt : null,
                            $sent ? 'sent' : 'pending',
                            'whatsapp',
                            $patientPhones[$patientIdx],
                            $response,
                            $response !== null ? 'Respuesta registrada desde seed masivo.' : null,
                            $sent ? pick($userIds, $seq + 2) : null,
                            $now,
                            $now,
                        ]);
                        $counts['reminders']++;
                    }
                }

                if ($status === 'completed' && $seq % 3 === 0) {
                    $findNote->execute([$apptId]);
                    if ($findNote->fetchColumn() === false) {
                        $insertNote->execute([$apptId, pick($userIds, $seq + 3), pick($noteBodies, $seq), $now, $now]);
                        $counts['clinical_notes']++;
                    }
                }
            }
        }
    }

    // ---------- 8. Presupuestos y partidas ----------
    $planDescriptions = [
        'Tratamiento restaurador integral',
        'Rehabilitación con prótesis fija',
        'Plan de ortodoncia',
        'Tratamiento endodóntico y corona',
        'Limpieza y blanqueamiento',
        'Rehabilitación parcial inferior',
    ];
    $planStatuses = ['draft', 'accepted', 'accepted', 'completed', 'rejected'];
    foreach ($patientIds as $idx => $patientId) {
        if ($idx % 4 !== 0) {
            continue;
        }
        $description = pick($planDescriptions, $idx);
        if (exists($pdo, 'SELECT id FROM treatment_plans WHERE patient_id = ? AND description = ? AND deleted_at IS NULL', [$patientId, $description])) {
            continue;
        }
        $status = pick($planStatuses, $idx);
        $total = 0.0;
        $itemCount = 1 + ($idx % 3);
        $items = [];
        for ($j = 0; $j < $itemCount; $j++) {
            $proc = $procedureRows[($idx * 5 + $j * 3) % count($procedureRows)];
            $quantity = 1 + (($idx + $j) % 2);
            $price = max(200.0, (float) ($proc['base_price'] ?? 0));
            $items[] = [(int) $proc['id'], $quantity, $price];
            $total += $quantity * $price;
        }
        $planId = insertRow(
            $pdo,
            'INSERT INTO treatment_plans (patient_id, provider_id, status, description, notes, total, accepted_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $patientId,
                pick($providerIds, $idx),
                $status,
                $description,
                'Presupuesto generado con fines de demostración.',
                $total,
                in_array($status, ['accepted', 'completed'], true) ? $now : null,
                $now,
                $now,
            ]
        );
        $counts['plans']++;
        foreach ($items as [$procedureId, $quantity, $price]) {
            insertRow(
                $pdo,
                'INSERT INTO treatment_plan_items (treatment_plan_id, procedure_id, description, quantity, price, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$planId, $procedureId, 'Partida de ejemplo', $quantity, $price, $now, $now]
            );
            $counts['plan_items']++;
        }
    }

    // ---------- 9. Pagos ----------
    $methods = ['cash', 'transfer', 'card'];
    $completed = $pdo->query(
        'SELECT a.id, a.patient_id, a.starts_at, COALESCE(pr.base_price, 500) AS price, COALESCE(pr.name, \'Consulta\') AS pname
         FROM appointments a
         LEFT JOIN appointment_procedure ap ON ap.appointment_id = a.id
         LEFT JOIN procedures pr ON pr.id = ap.procedure_id
         WHERE a.deleted_at IS NULL AND a.status = \'completed\'
         ORDER BY a.id'
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($completed as $idx => $row) {
        if ((int) $row['id'] % 2 !== 0) {
            continue;
        }
        if (exists($pdo, 'SELECT id FROM payments WHERE appointment_id = ? AND deleted_at IS NULL', [(int) $row['id']])) {
            continue;
        }
        $amount = max(250.0, (float) $row['price']);
        $receivedAt = (string) $row['starts_at'];
        insertRow(
            $pdo,
            'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $row['patient_id'],
                (int) $row['id'],
                $amount,
                pick($methods, $idx),
                $receivedAt,
                'Pago de cita (' . $row['pname'] . ') - ejemplo',
                pick($userIds, $idx),
                $receivedAt,
                $receivedAt,
            ]
        );
        $counts['payments']++;
    }

    $plansWithMoney = $pdo->query(
        "SELECT id, patient_id, total, status FROM treatment_plans
         WHERE deleted_at IS NULL AND status IN ('accepted','completed') ORDER BY id"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($plansWithMoney as $idx => $plan) {
        if (exists($pdo, 'SELECT id FROM payments WHERE treatment_plan_id = ? AND deleted_at IS NULL', [(int) $plan['id']])) {
            continue;
        }
        $total = (float) $plan['total'];
        $receivedAt = date('Y-m-d H:i:s', strtotime('-' . (5 + ($idx % 40)) . ' days 12:00:00'));
        insertRow(
            $pdo,
            'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
             VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $plan['patient_id'],
                (int) $plan['id'],
                round($total * 0.5, 2),
                pick($methods, $idx + 1),
                $receivedAt,
                'Anticipo 50% del presupuesto - ejemplo',
                pick($userIds, $idx + 2),
                $receivedAt,
                $receivedAt,
            ]
        );
        $counts['payments']++;
        if ($plan['status'] === 'completed') {
            insertRow(
                $pdo,
                'INSERT INTO payments (patient_id, appointment_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
                 VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    (int) $plan['patient_id'],
                    (int) $plan['id'],
                    round($total * 0.5, 2),
                    pick($methods, $idx + 2),
                    date('Y-m-d H:i:s', strtotime($receivedAt) + 7 * 86400),
                    'Liquidación final del presupuesto - ejemplo',
                    pick($userIds, $idx + 3),
                    $receivedAt,
                    $receivedAt,
                ]
            );
            $counts['payments']++;
        }
    }

    // ---------- 10. Series de citas ----------
    for ($i = 1; $i <= 12; $i++) {
        $startDate = date('Y-m-d', strtotime('+' . (70 + $i * 3) . ' days'));
        $patientId = $patientIds[($i * 11) % count($patientIds)];
        $providerId = pick($providerIds, $i);
        $chairId = pick($chairIds, $i);
        $proc = $procedureRows[($i * 4) % count($procedureRows)];
        if (exists($pdo, 'SELECT id FROM appointment_series WHERE patient_id = ? AND start_date = ?', [$patientId, $startDate])) {
            continue;
        }
        $visits = 3 + ($i % 4);
        $seriesId = insertRow(
            $pdo,
            'INSERT INTO appointment_series (patient_id, provider_id, chair_id, procedure_id, duration_minutes, visits_planned, start_date, start_time, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'10:00:00\', ?, ?, ?)',
            [$patientId, $providerId, $chairId, (int) $proc['id'], 30, $visits, $startDate, 'Serie mensual de ejemplo.', $now, $now]
        );
        $counts['series']++;
        for ($v = 0; $v < $visits; $v++) {
            $visitDate = date('Y-m-d', strtotime($startDate . ' +' . ($v * 30) . ' days'));
            $startsAt = $visitDate . ' 10:00:00';
            if (exists($pdo, 'SELECT id FROM appointments WHERE provider_id = ? AND starts_at = ? AND deleted_at IS NULL', [$providerId, $startsAt])) {
                continue;
            }
            $apptId = insertRow(
                $pdo,
                'INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, series_id, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 30, \'scheduled\', ?, ?, ?, ?)',
                [$patientId, $providerId, $chairId, $startsAt, date('Y-m-d H:i:s', strtotime($startsAt) + 1800), 'Visita ' . ($v + 1) . ' de la serie.', $seriesId, $now, $now]
            );
            $counts['appointments']++;
            $insertApptProc->execute([$apptId, (int) $proc['id']]);
            $counts['procedures_appt']++;
            $insertStatus->execute([$apptId, null, 'scheduled', pick($userIds, $i + $v), 'Cita de serie creada desde seed masivo.', $now, $now]);
            $counts['status_history']++;
        }
    }

    // ---------- 11. Bloqueos de agenda ----------
    $nextSunday = date('Y-m-d', strtotime('next Sunday'));
    for ($w = 0; $w < 4; $w++) {
        $sunday = date('Y-m-d', strtotime($nextSunday . ' +' . ($w * 7) . ' days'));
        foreach (array_slice($providerIds, 0, 3) as $pIdx => $providerId) {
            $startsAt = $sunday . ' 09:00:00';
            $endsAt = $sunday . ' 14:00:00';
            if (exists($pdo, 'SELECT id FROM provider_blocks WHERE provider_id = ? AND starts_at = ?', [$providerId, $startsAt])) {
                continue;
            }
            insertRow(
                $pdo,
                'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$providerId, $startsAt, $endsAt, pick(['Vacaciones de ejemplo', 'Día administrativo', 'Capacitación del equipo'], $w + $pIdx), pick(['vacation', 'absence', 'holiday'], $w + $pIdx), $now, $now]
            );
            $counts['blocks']++;
        }
    }
    for ($d = 1; $d <= 10; $d++) {
        $date = date('Y-m-d', strtotime('+' . $d . ' days'));
        if ((int) date('w', strtotime($date)) === 0) {
            continue;
        }
        $providerId = pick($providerIds, $d);
        $startsAt = $date . ' 13:00:00';
        if (exists($pdo, 'SELECT id FROM provider_blocks WHERE provider_id = ? AND starts_at = ?', [$providerId, $startsAt])) {
            continue;
        }
        insertRow(
            $pdo,
            'INSERT INTO provider_blocks (provider_id, starts_at, ends_at, reason, type, created_at, updated_at)
             VALUES (?, ?, ?, ?, \'dead_time\', ?, ?)',
            [$providerId, $startsAt, $date . ' 15:00:00', 'Hora muerta para pulido y esterilización.', $now, $now]
        );
        $counts['blocks']++;
    }

    // ---------- 12. Bitácora de auditoría ----------
    if (!exists($pdo, "SELECT id FROM audit_logs WHERE details LIKE '%seed_masivo%' LIMIT 1", [])) {
        $auditEvents = array_slice($completed, 0, 60);
        foreach ($auditEvents as $idx => $row) {
            Audit::log(
                pick(['appointment_create', 'appointment_status', 'payment_create'], $idx),
                pick(['appointment', 'appointment', 'payment'], $idx),
                (int) $row['id'],
                ['seed' => 'seed_masivo', 'detalle' => 'Dato de ejemplo generado automáticamente.'],
                pick($userIds, $idx),
                (string) (pick($userNames, $idx) ?? 'Sistema')
            );
            $counts['audit']++;
        }
        foreach (array_slice($patientIds, 0, 40, true) as $idx => $patientId) {
            Audit::log(
                'patient_create',
                'patient',
                $patientId,
                ['seed' => 'seed_masivo', 'detalle' => 'Paciente ficticio de ejemplo.'],
                pick($userIds, $idx),
                (string) (pick($userNames, $idx) ?? 'Sistema')
            );
            $counts['audit']++;
        }
    }

    // ---------- 13. Adjuntos de ejemplo (PNG 1x1 real) ----------
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lY8AAAAASUVORK5CYII=', true);
    if ($png !== false) {
        for ($i = 1; $i <= 25; $i++) {
            $patientId = $patientIds[($i * 6) % count($patientIds)];
            $originalName = 'foto_ejemplo_' . $i . '.png';
            if (exists($pdo, 'SELECT id FROM attachments WHERE patient_id = ? AND original_name = ?', [$patientId, $originalName])) {
                continue;
            }
            $storedName = bin2hex(random_bytes(16)) . '.png';
            $dir = $root . '/storage/attachments/' . $patientId;
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                continue;
            }
            if (file_put_contents($dir . '/' . $storedName, $png) === false) {
                continue;
            }
            insertRow(
                $pdo,
                'INSERT INTO attachments (patient_id, appointment_id, original_name, stored_name, mime, size, created_by, created_at, updated_at)
                 VALUES (?, NULL, ?, ?, \'image/png\', ?, ?, ?, ?)',
                [$patientId, $originalName, $storedName, strlen($png), pick($userIds, $i), $now, $now]
            );
            $counts['attachments']++;
        }
    }

    // ---------- 14. Intentos de login de ejemplo ----------
    if ((int) $pdo->query('SELECT COUNT(*) FROM login_attempts')->fetchColumn() === 0) {
        for ($i = 1; $i <= 40; $i++) {
            insertRow(
                $pdo,
                'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, ?)',
                [
                    pick(['admin@demo.test', 'dentista@demo.test', 'noexiste@ejemplo.test'], $i),
                    pick(['127.0.0.1', '192.168.1.' . (20 + ($i % 30))], $i),
                    date('Y-m-d H:i:s', strtotime('-' . ($i % 30) . ' days ' . ($i % 24) . ':15:00')),
                ]
            );
            $counts['login_attempts']++;
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Error en seed masivo: " . $e->getMessage() . "\n");
    exit(1);
}

echo "Usuarios nuevos: {$counts['users']}\n";
echo "Dentistas nuevos: {$counts['providers']}\n";
echo "Sillones nuevos: {$counts['chairs']}\n";
echo "Procedimientos nuevos: {$counts['procedures']}\n";
echo "Pacientes nuevos: {$counts['patients']}\n";
echo "Historias clínicas: {$counts['histories']}\n";
echo "Citas nuevas: {$counts['appointments']}\n";
echo "Procedimientos de citas: {$counts['procedures_appt']}\n";
echo "Historial de estatus: {$counts['status_history']}\n";
echo "Recordatorios: {$counts['reminders']}\n";
echo "Notas clínicas: {$counts['clinical_notes']}\n";
echo "Presupuestos: {$counts['plans']} (partidas: {$counts['plan_items']})\n";
echo "Pagos: {$counts['payments']}\n";
echo "Series: {$counts['series']}\n";
echo "Bloqueos: {$counts['blocks']}\n";
echo "Entradas de bitácora: {$counts['audit']}\n";
echo "Adjuntos: {$counts['attachments']}\n";
echo "Intentos de login: {$counts['login_attempts']}\n";
echo "=== Seed masivo completado ===\n";
