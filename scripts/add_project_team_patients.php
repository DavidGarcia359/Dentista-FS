<?php

declare(strict_types=1);

require __DIR__ . '/../src/Core/Env.php';
require __DIR__ . '/../src/Core/Database.php';

Dental\Core\Env::load(__DIR__ . '/../.env');
$pdo = Dental\Core\Database::connect();

$team = [
    ['first_name' => 'David', 'last_name' => 'Compañero', 'phone' => '6421570898', 'email' => 'david@dentalfs.test'],
    ['first_name' => 'Laura', 'last_name' => 'Compañera', 'phone' => '6421300279', 'email' => 'laura@dentalfs.test'],
    ['first_name' => 'Jesus', 'last_name' => 'Compañero', 'phone' => '6421096204', 'email' => 'jesus@dentalfs.test'],
    ['first_name' => 'Brayan', 'last_name' => 'Compañero', 'phone' => '6421157598', 'email' => 'brayan@dentalfs.test'],
    ['first_name' => 'Erick', 'last_name' => 'Dentista / Proyecto', 'phone' => '6421088115', 'email' => 'erick@dentalfs.test'],
];

$now = date('Y-m-d H:i:s');

foreach ($team as $member) {
    // Check if phone or first_name exists
    $stmt = $pdo->prepare('SELECT id, first_name, last_name, phone FROM patients WHERE phone = ? OR (first_name = ? AND deleted_at IS NULL)');
    $stmt->execute([$member['phone'], $member['first_name']]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $update = $pdo->prepare('UPDATE patients SET first_name = ?, last_name = ?, phone = ?, updated_at = ? WHERE id = ?');
        $update->execute([$member['first_name'], $member['last_name'], $member['phone'], $now, $existing['id']]);
        echo "Actualizado: {$member['first_name']} (ID: {$existing['id']}, Tel: {$member['phone']})\n";
    } else {
        $insert = $pdo->prepare('INSERT INTO patients (first_name, last_name, phone, email, birth_date, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([$member['first_name'], $member['last_name'], $member['phone'], $member['email'], '2000-01-01', 'Compañero de proyecto', $now, $now]);
        $newId = $pdo->lastInsertId();
        echo "Creado: {$member['first_name']} (ID: {$newId}, Tel: {$member['phone']})\n";
    }
}

echo "\n--- VERIFICANDO DENTISTA DR. ERICK ---\n";
$stmt = $pdo->prepare('SELECT id, name FROM providers WHERE name LIKE ?');
$stmt->execute(['%Erick%']);
$erickProvider = $stmt->fetch(PDO::FETCH_ASSOC);

if ($erickProvider) {
    echo "Dr. Erick ya está como dentista (ID: {$erickProvider['id']}, Nombre: {$erickProvider['name']})\n";
} else {
    $now = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO providers (name, type, is_active, created_at, updated_at) VALUES (?, ?, 1, ?, ?)')
        ->execute(['Dr. Erick', 'internal', $now, $now]);
    $newProvId = $pdo->lastInsertId();
    echo "Dr. Erick agregado exitosamente como Dentista (ID: {$newProvId})\n";
}

