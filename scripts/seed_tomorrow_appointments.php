<?php

declare(strict_types=1);

require __DIR__ . '/../src/Core/Env.php';
require __DIR__ . '/../src/Core/Database.php';
require __DIR__ . '/../src/Services/WhatsApp.php';

Dental\Core\Env::load(__DIR__ . '/../.env');
date_default_timezone_set('America/Hermosillo');
$pdo = Dental\Core\Database::connect();

$now = date('Y-m-d H:i:s');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

// 1. Asegurar cliente "Prueba" con 6421088115
$stmt = $pdo->prepare('SELECT id FROM patients WHERE first_name = ? AND deleted_at IS NULL LIMIT 1');
$stmt->execute(['Prueba']);
$pruebaRow = $stmt->fetch(PDO::FETCH_ASSOC);

if ($pruebaRow) {
    $pruebaId = (int) $pruebaRow['id'];
    $pdo->prepare('UPDATE patients SET phone = ?, last_name = ?, updated_at = ? WHERE id = ?')
        ->execute(['6421088115', 'Bot', $now, $pruebaId]);
    echo "Cliente Prueba actualizado (ID: {$pruebaId}, Tel: 6421088115)\n";
} else {
    $pdo->prepare(
        'INSERT INTO patients (first_name, last_name, phone, email, birth_date, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute(['Prueba', 'Bot', '6421088115', 'prueba@dentalfs.test', '2000-01-01', 'Cliente de prueba para bot WhatsApp', $now, $now]);
    $pruebaId = (int) $pdo->lastInsertId();
    echo "Cliente Prueba creado (ID: {$pruebaId}, Tel: 6421088115)\n";
}

// 2. Obtener IDs de compañeros y dentistas
$getPatientId = static function (PDO $pdo, string $firstName): int {
    $s = $pdo->prepare('SELECT id FROM patients WHERE first_name = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1');
    $s->execute([$firstName]);
    $r = $s->fetch(PDO::FETCH_ASSOC);

    return $r ? (int) $r['id'] : 0;
};

$drErickRow = $pdo->query("SELECT id FROM providers WHERE name LIKE '%Erick%' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$drErickId = $drErickRow ? (int) $drErickRow['id'] : 1;
$draEjemploId = 1;

$chairRow = $pdo->query('SELECT id FROM chairs WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$chairId = $chairRow ? (int) $chairRow['id'] : 1;

$procRow = $pdo->query('SELECT id FROM procedures WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$procId = $procRow ? (int) $procRow['id'] : 1;

// 3. Limpiar citas previas de mañana de estos pacientes para evitar choques de horario al re-ejecutar
$schedule = [
    ['patient_id' => $pruebaId, 'name' => 'Prueba Bot', 'phone' => '6421088115', 'provider_id' => $drErickId, 'time' => '09:00:00'],
    ['patient_id' => $getPatientId($pdo, 'David'), 'name' => 'David Compañero', 'phone' => '6421570898', 'provider_id' => $drErickId, 'time' => '10:00:00'],
    ['patient_id' => $getPatientId($pdo, 'Laura'), 'name' => 'Laura Compañera', 'phone' => '6421300279', 'provider_id' => $drErickId, 'time' => '11:00:00'],
    ['patient_id' => $getPatientId($pdo, 'Jesus'), 'name' => 'Jesus Compañero', 'phone' => '6421096204', 'provider_id' => $drErickId, 'time' => '12:00:00'],
    ['patient_id' => $getPatientId($pdo, 'Brayan'), 'name' => 'Brayan Compañero', 'phone' => '6421157598', 'provider_id' => $drErickId, 'time' => '13:00:00'],
    ['patient_id' => $getPatientId($pdo, 'Erick'), 'name' => 'Erick Dentista / Proyecto', 'phone' => '6421088115', 'provider_id' => $draEjemploId, 'time' => '16:00:00'],
];

// Marcar como enviados los recordatorios viejos de hoy para que solo queden pendientes los de mañana
$pdo->exec('DELETE FROM appointments WHERE id >= 523');
$pdo->exec("UPDATE reminders SET status = 'sent', sent_at = NOW() WHERE status = 'pending'");

foreach ($schedule as $slot) {
    if ($slot['patient_id'] <= 0) {
        continue;
    }

    $startsAt = $tomorrow . ' ' . $slot['time'];
    $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + 30 * 60);

    // Verificar si ya existe cita a esa hora mañana
    $chk = $pdo->prepare('SELECT id FROM appointments WHERE starts_at = ? AND provider_id = ? LIMIT 1');
    $chk->execute([$startsAt, $slot['provider_id']]);
    $existingAppt = $chk->fetch(PDO::FETCH_ASSOC);

    if ($existingAppt) {
        $apptId = (int) $existingAppt['id'];
        $pdo->prepare("UPDATE appointments SET patient_id = ?, status = 'scheduled', updated_at = ? WHERE id = ?")
            ->execute([$slot['patient_id'], $now, $apptId]);
        $pdo->prepare('DELETE FROM reminders WHERE appointment_id = ?')->execute([$apptId]);
    } else {
        $ins = $pdo->prepare(
            "INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 30, 'scheduled', 'Cita de prueba para bot WhatsApp', ?, ?)"
        );
        $ins->execute([$slot['patient_id'], $slot['provider_id'], $chairId, $startsAt, $endsAt, $now, $now]);
        $apptId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO appointment_procedure (appointment_id, procedure_id) VALUES (?, ?)'
        )->execute([$apptId, $procId]);

        $pdo->prepare(
            "INSERT INTO appointment_status_history (appointment_id, from_status, to_status, user_id, created_at, updated_at)
             VALUES (?, NULL, 'scheduled', 1, ?, ?)"
        )->execute([$apptId, $now, $now]);
    }

    $normalizedPhone = Dental\Services\WhatsApp::normalize($slot['phone']) ?? ('52' . $slot['phone']);
    $scheduledAt = date('Y-m-d 18:00:00'); // Hoy a las 18:00 para que ya esté listo para enviar

    $pdo->prepare(
        "INSERT INTO reminders (appointment_id, channel, status, scheduled_at, recipient_phone, created_at, updated_at)
         VALUES (?, 'whatsapp', 'pending', ?, ?, ?, ?)"
    )->execute([$apptId, $scheduledAt, $normalizedPhone, $now, $now]);

    echo "Cita creada mañana ({$startsAt}): {$slot['name']} ({$normalizedPhone}) -> Appt #{$apptId}\n";
}
