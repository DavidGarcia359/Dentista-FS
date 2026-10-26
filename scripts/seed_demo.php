<?php

declare(strict_types=1);

/*
 * Seed de datos ficticios (demo) para Dental FS.
 * Uso: C:\xampp\php\php.exe scripts/seed_demo.php
 *
 * Todos los datos son de ejemplo/ficticios. Idempotente: solo inserta si
 * no existen registros previos (verifica por teléfono en patients).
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

Env::load($root . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Hermosillo'));

$pdo = Database::instance();
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');

echo "=== Seed de datos ficticios (demo) Dental FS ===\n";
echo "Fecha: $today $now\n\n";

// -------- Helper: existe paciente por teléfono --------
function patientExists(PDO $pdo, string $phone): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE phone = ? AND deleted_at IS NULL');
    $stmt->execute([$phone]);
    return (int) $stmt->fetchColumn() > 0;
}

// -------- 1. Pacientes ficticios --------
$pacientes = [
    ['María', 'García López', '526471234567', 'maria.garcia@example.com', '1985-03-12', 'Recomendación de Dra. López', 'Paciente constante, revisión cada 6 meses.'],
    ['Carlos', 'Ruiz Méndez', '526472345678', 'carlos.ruiz@example.com', '1978-07-20', 'Web', 'Hipertensión controlada.'],
    ['Lucía', 'Fernández Vásquez', '526473456789', 'lucia.fernandez@example.com', '1992-11-05', 'Redes sociales', 'Embarazo: no. Fuma: no.'],
    ['Javier', 'Silva Castro', '526474567890', 'javier.silva@example.com', '1965-01-30', 'Paciente anterior', 'Diabetes tipo 2.'],
    ['Elena', 'Morales Rojas', '526475678901', 'elena.morales@example.com', '2001-09-18', 'Recomendación', 'Alergia a penicilina.'],
    ['Roberto', 'Herrera Núñez', '526476789012', NULL, '1973-05-22', 'Caminó por la calle', 'Primer visita.'],
    ['Sofía', 'Ramírez Díaz', '526477890123', 'sofia.ramirez@example.com', '1988-12-03', 'Redes sociales', 'Bruxismo nocturno.'],
];

$patientIds = [];
foreach ($pacientes as [$first, $last, $phone, $email, $birth, $referred, $notes]) {
    if (patientExists($pdo, $phone)) {
        $stmt = $pdo->prepare('SELECT id FROM patients WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$phone]);
        $patientIds[] = (int) $stmt->fetchColumn();
        echo "Paciente ya existía: $first $last (id={$patientIds[count($patientIds)-1]})\n";
        continue;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO patients (first_name, last_name, phone, email, birth_date, referred_by, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$first, $last, $phone, $email, $birth, $referred, $notes, $now, $now]);
    $id = (int) $pdo->lastInsertId();
    $patientIds[] = $id;
    echo "Paciente creado: $first $last (id=$id)\n";
}

echo "\nTotal pacientes: " . count($patientIds) . "\n\n";

// -------- IDs de referencia existentes --------
// providers: 1=Dra. Ejemplo (internal), 2=Especialista Invitado (guest)
// chairs: 1=Sillón 1, 2=Sillón 2
// procedures: 1=Consulta(30m), 2=Limpieza(45m), 3=Extracción(30m), 4=Resina(30m), 5=Radiografía(15m), 6=Placa dental(60m)
// users: 1=admin@demo.test, 2=dentista@demo.test, 3=asistente@demo.test, 4=admin@gmail.com

$providerIds = [1, 2];
$chairIds = [1, 2];
$procedureIds = [1, 2, 3, 4, 5, 6];
$userId = 4; // admin@gmail.com

// -------- 2. Citas ficticios --------
// Estados: scheduled, confirmed, in_attention, completed, cancelled, no_show, rescheduled
$citas = [
    // Paciente, provider, chair, fecha, hora, duracion, status, notas
    [0, 0, 0, date('Y-m-d', strtotime('-2 days')), '09:00', 30, 'completed', 'Consulta de rutina. Revisión general.'],
    [1, 1, 1, date('Y-m-d', strtotime('-2 days')), '11:30', 45, 'completed', 'Limpieza dental profunda.'],
    [2, 0, 0, date('Y-m-d', strtotime('-1 day')), '10:00', 30, 'completed', 'Resina en pieza 16.'],
    [3, 1, 1, date('Y-m-d', strtotime('-1 day')), '14:00', 30, 'cancelled', 'Paciente avisó que no podía asistir.'],
    [4, 0, 0, $today, '09:00', 30, 'confirmed', 'Revisión de empaste.'],
    [5, 1, 1, $today, '11:00', 60, 'in_attention', 'Extracción de pieza 38 (muelas del juicio).'],
    [6, 0, 0, $today, '15:30', 30, 'scheduled', 'Primera consulta. Valoración general.'],
    [0, 1, 1, date('Y-m-d', strtotime('+1 day')), '08:30', 30, 'scheduled', 'Control post-limpieza.'],
    [1, 0, 0, date('Y-m-d', strtotime('+1 day')), '12:00', 45, 'scheduled', 'Seguimiento de resina.'],
    [2, 1, 1, date('Y-m-d', strtotime('+2 days')), '16:00', 30, 'scheduled', 'Consulta de control.'],
    [3, 0, 0, date('Y-m-d', strtotime('+3 days')), '10:30', 15, 'scheduled', 'Radiografía de control.'],
    [4, 1, 1, date('Y-m-d', strtotime('+5 days')), '09:00', 60, 'scheduled', 'Colocación de placa dental (primera visita).'],
];

$appointmentIds = [];
$statusHistory = [];
$currentHour = (int) date('H');

foreach ($citas as $idx => [$pi, $pri, $chi, $fecha, $hora, $dur, $status, $notes]) {
    $patientId = $patientIds[$pi];
    $providerId = $providerIds[$pri];
    $chairId = $chairIds[$chi];
    $startsAt = $fecha . ' ' . $hora . ':00';
    $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + $dur * 60);

    // Si la cita ya existe para este paciente en esta fecha/hora, saltar
    $stmt = $pdo->prepare(
        'SELECT id FROM appointments WHERE patient_id = ? AND starts_at = ? AND deleted_at IS NULL LIMIT 1'
    );
    $stmt->execute([$patientId, $startsAt]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        $appointmentIds[] = (int) $existing;
        echo "Cita ya existía: $patientId / $startsAt (id={$appointmentIds[count($appointmentIds)-1]})\n";
        continue;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$patientId, $providerId, $chairId, $startsAt, $endsAt, $dur, $status, $notes, $now, $now]);
    $id = (int) $pdo->lastInsertId();
    $appointmentIds[] = $id;
    echo "Cita creada: $first $last / $startsAt (id=$id, $status)\n";

    // Historial de estatus inicial
    $statusHistory[] = [$id, null, $status, $userId, 'Cita creada desde seed de demo.'];
}

echo "\nTotal citas: " . count($appointmentIds) . "\n\n";

// -------- 3. Procedimientos por cita --------
$proceduresByAppointment = [
    0 => [1],        // Consulta
    1 => [2],        // Limpieza
    2 => [4],        // Resina
    3 => [],         // Cancelada, sin procedimiento
    4 => [4],        // Resina
    5 => [3],        // Extracción
    6 => [1],        // Consulta
    7 => [2],        // Limpieza
    8 => [4],        // Resina
    9 => [1],        // Consulta
    10 => [5],       // Radiografía
    11 => [6],       // Placa dental
];

foreach ($appointmentIds as $idx => $apptId) {
    $procs = $proceduresByAppointment[$idx] ?? [1];
    foreach ($procs as $procId) {
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO appointment_procedure (appointment_id, procedure_id) VALUES (?, ?)'
        );
        $stmt->execute([$apptId, $procId]);
    }
}
echo "Procedimientos por cita insertados.\n\n";

// -------- 4. Historial de estatus --------
foreach ($statusHistory as [$apptId, $from, $to, $uid, $note]) {
    $stmt = $pdo->prepare(
        'INSERT INTO appointment_status_history (appointment_id, from_status, to_status, user_id, notes, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$apptId, $from, $to, $uid, $note, $now, $now]);
}
echo "Historial de estatus insertado.\n\n";

// -------- 5. Recordatorios (reminders) --------
// Algunos pendientes, algunos enviados, algunos con respuesta
$reminders = [
    // appointment_index, scheduled_at, status, phone, response, notes
    [4, date('Y-m-d H:i:s', strtotime($today . ' 08:00:00')), 'pending', '526475678901', NULL, NULL],
    [5, date('Y-m-d H:i:s', strtotime($today . ' 08:00:00')), 'pending', '526476789012', NULL, NULL],
    [0, date('Y-m-d H:i:s', strtotime('-3 days 17:00:00')), 'sent', '526471234567', 'confirmed', 'Paciente confirmó asistencia.'],
    [1, date('Y-m-d H:i:s', strtotime('-3 days 17:00:00')), 'sent', '526472345678', 'cannot_attend', 'Paciente no podrá asistir.'],
    [2, date('Y-m-d H:i:s', strtotime('-2 days 17:00:00')), 'sent', '526473456789', 'rescheduled', 'Pidió reprogramar para la semana que viene.'],
    [6, date('Y-m-d H:i:s', strtotime($today . ' 08:00:00')), 'pending', '526477890123', NULL, NULL],
];

foreach ($reminders as [$idx, $scheduled, $status, $phone, $response, $notes]) {
    $apptId = $appointmentIds[$idx] ?? null;
    if ($apptId === null) {
        continue;
    }

    // Verificar si ya existe recordatorio para esta cita
    $stmt = $pdo->prepare('SELECT id FROM reminders WHERE appointment_id = ? LIMIT 1');
    $stmt->execute([$apptId]);
    if ($stmt->fetchColumn() !== false) {
        continue;
    }

    $sentAt = $status === 'sent' ? $now : NULL;
    $userIdSent = $status === 'sent' ? $userId : NULL;

    $stmt = $pdo->prepare(
        'INSERT INTO reminders (appointment_id, scheduled_at, sent_at, status, channel, recipient_phone, response, notes, user_id, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$apptId, $scheduled, $sentAt, $status, 'whatsapp', $phone, $response, $notes, $userIdSent, $now, $now]);
}
echo "Recordatorios insertados.\n\n";

// -------- 6. Historias clínicas (medical_histories) --------
$medicalHistories = [
    0 => ['Hipertensión arterial', 'Ninguna conocida', 'Losartán 50 mg', 0, 0, 'Controlar presión antes de procedimientos.'],
    1 => ['Diabetes tipo 2', 'Ninguna', 'Metformina 850 mg', 0, 0, 'Control glucémico previo a cirugía.'],
    2 => ['Ninguna', 'Penicilina', 'Ninguna', 0, 0, 'Evitar amoxicilina.'],
    3 => ['Asma', 'Ninguna', 'Salbutamol inhalador', 0, 1, 'Paciente fumador, informar riesgos.'],
];

foreach ($medicalHistories as $pi => [$diseases, $allergies, $meds, $preg, $smoke, $obs]) {
    $patientId = $patientIds[$pi] ?? null;
    if ($patientId === null) {
        continue;
    }

    $stmt = $pdo->prepare('SELECT id FROM medical_histories WHERE patient_id = ? LIMIT 1');
    $stmt->execute([$patientId]);
    if ($stmt->fetchColumn() !== false) {
        continue;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO medical_histories (patient_id, pathological_history, allergies, medications, pregnancy, smoking, dental_observations, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$patientId, $diseases, $allergies, $meds, $preg, $smoke, $obs, $now, $now]);
}
echo "Historias clínicas insertadas.\n\n";

// -------- 7. Notas de evolución (clinical_notes) --------
$clinicalNotes = [
    0 => 'Revisión general sin hallazgos. Se recomienda limpieza en 6 meses.',
    1 => 'Limpieza realizada sin complicaciones. Paciente colaborador.',
    2 => 'Resina composite en pieza 16. Ajuste oclusal verificado.',
    5 => 'Extracción de pieza 38 exitosa. Se entregaron instrucciones postoperatorias.',
];

foreach ($clinicalNotes as $idx => $body) {
    $apptId = $appointmentIds[$idx] ?? null;
    if ($apptId === null) {
        continue;
    }

    $stmt = $pdo->prepare('SELECT id FROM clinical_notes WHERE appointment_id = ? LIMIT 1');
    $stmt->execute([$apptId]);
    if ($stmt->fetchColumn() !== false) {
        continue;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO clinical_notes (appointment_id, user_id, body, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$apptId, $userId, $body, $now, $now]);
}
echo "Notas de evolución insertadas.\n\n";

// -------- 8. Presupuestos y pagos (treatment_plans, items, payments) --------
// Presupuesto para paciente 3 (Elena) - Placa dental
$stmt = $pdo->prepare('SELECT COUNT(*) FROM treatment_plans WHERE patient_id = ? AND deleted_at IS NULL');
$stmt->execute([$patientIds[3]]);
if ((int) $stmt->fetchColumn() === 0) {
    $stmt = $pdo->prepare(
        'INSERT INTO treatment_plans (patient_id, provider_id, status, description, notes, total, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$patientIds[3], 1, 'accepted', 'Prótesis dental completa superior', 'Paciente acepta anticipo 50%', 2500.00, $now, $now]);
    $planId = (int) $pdo->lastInsertId();

    // Partidas del presupuesto
    $stmt = $pdo->prepare(
        'INSERT INTO treatment_plan_items (treatment_plan_id, procedure_id, description, quantity, price, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$planId, 6, 'Placa dental superior', 1, 2500.00, $now, $now]);

    // Pago de anticipo (50% = 1250)
    $stmt = $pdo->prepare(
        'INSERT INTO payments (patient_id, treatment_plan_id, amount, method, received_at, notes, user_id, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$patientIds[3], $planId, 1250.00, 'cash', $now, 'Anticipo 50% de placa dental', $userId, $now, $now]);

    echo "Presupuesto y pago de anticipo insertados para paciente $patientIds[3].\n";
} else {
    echo "Presupuesto ya existía para paciente $patientIds[3].\n";
}

echo "\n=== Seed de datos ficticios completado ===\n";
