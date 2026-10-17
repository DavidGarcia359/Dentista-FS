<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\ClinicalNoteRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Notas de evolución por cita": ClinicalNoteRepository asocia
 * notas de texto a una cita con el autor; al borrar la cita caen en
 * cascada. La autoría y los permisos (medical_history) se prueban en el
 * humo E2E. Si MySQL no está disponible, la clase se omite.
 */
final class ClinicalNoteTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static ClinicalNoteRepository $repo;
    private static int $patient;
    private static int $provider;
    private static int $chair;
    private static int $user;

    public static function setUpBeforeClass(): void
    {
        try {
            $server = new PDO(
                'mysql:host=127.0.0.1;connect_timeout=3;charset=utf8mb4',
                'root',
                '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\PDOException $e) {
            self::markTestSkipped('MySQL no disponible: ' . $e->getMessage());
        }

        $server->exec('DROP DATABASE IF EXISTS `' . self::DB . '`');
        $server->exec('CREATE DATABASE `' . self::DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=' . self::DB . ';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate();

        self::$pdo = $pdo;

        $pdo->exec("INSERT INTO providers (name, type, is_active, created_at, updated_at)
                    VALUES ('Dentista Notas', 'internal', 1, NOW(), NOW())");
        self::$provider = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at)
                    VALUES ('Sillon Notas', 1, 1, NOW(), NOW())");
        self::$chair = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Pac', 'Notas', '6441234567', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                    VALUES ('Dentista Notas User', 'notes@phpunit.test', 'x', 'dentist', 1, NOW(), NOW())");
        self::$user = (int) $pdo->lastInsertId();

        self::$repo = new ClinicalNoteRepository($pdo);
    }

    public function testCreaNotaYLaListaConSuAutor(): void
    {
        $appointment = $this->makeAppointment('2027-03-08 10:00:00');

        $id = self::repo()->create($appointment, self::$user, 'Limpieza profunda; sensibilidad leve en 21.');
        $this->assertGreaterThan(0, $id);

        $notes = self::repo()->forAppointment($appointment);
        $this->assertCount(1, $notes);
        $this->assertSame('Limpieza profunda; sensibilidad leve en 21.', $notes[0]['body']);
        $this->assertSame(self::$user, (int) $notes[0]['user_id']);
        $this->assertSame('Dentista Notas User', $notes[0]['user_name']);
        $this->assertNotNull($notes[0]['created_at']);
    }

    public function testVariasNotasMasRecientePrimero(): void
    {
        $appointment = $this->makeAppointment('2027-03-09 10:00:00');

        $first = self::repo()->create($appointment, self::$user, 'Primera evolución.');
        // Fuerza un instante distinto para el orden.
        self::$pdo
            ->prepare('UPDATE clinical_notes SET created_at = DATE_SUB(created_at, INTERVAL 1 MINUTE) WHERE id = ?')
            ->execute([$first]);
        self::repo()->create($appointment, self::$user, 'Segunda evolución.');

        $notes = self::repo()->forAppointment($appointment);
        $this->assertCount(2, $notes);
        $this->assertSame('Segunda evolución.', $notes[0]['body']);
        $this->assertSame('Primera evolución.', $notes[1]['body']);
    }

    public function testNotaSinUsuarioSeConserva(): void
    {
        $appointment = $this->makeAppointment('2027-03-10 10:00:00');
        self::repo()->create($appointment, self::$user, 'Antes de borrar el usuario.');

        // Borra el autor: la FK es ON DELETE SET NULL.
        self::$pdo->prepare('DELETE FROM users WHERE id = ?')->execute([self::$user]);

        $notes = self::repo()->forAppointment($appointment);
        $this->assertCount(1, $notes);
        $this->assertNull($notes[0]['user_id']);
        $this->assertNull($notes[0]['user_name']);
        $this->assertSame('Antes de borrar el usuario.', $notes[0]['body']);

        // Recrea el usuario para el resto de la clase.
        self::$pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                          VALUES ('Dentista Notas User', 'notes@phpunit.test', 'x', 'dentist', 1, NOW(), NOW())");
        self::$user = (int) self::$pdo->lastInsertId();
    }

    public function testBorrarLaCitaBorraSusNotas(): void
    {
        $appointment = $this->makeAppointment('2027-03-11 10:00:00');
        self::repo()->create($appointment, self::$user, 'Se borra con la cita.');
        self::repo()->create($appointment, null, 'También esta.');

        self::$pdo->prepare('DELETE FROM appointments WHERE id = ?')->execute([$appointment]);

        $this->assertSame([], self::repo()->forAppointment($appointment));
        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM clinical_notes WHERE appointment_id = ?');
        $stmt->execute([$appointment]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
        // Las notas de otras citas no se ven afectadas.
        $others = (int) self::$pdo->query('SELECT COUNT(*) FROM clinical_notes')->fetchColumn();
        $this->assertGreaterThan(0, $others);
    }

    public function testCitaSinNotasDevuelveListaVacia(): void
    {
        $appointment = $this->makeAppointment('2027-03-12 10:00:00');
        $this->assertSame([], self::repo()->forAppointment($appointment));
    }

    private static function repo(): ClinicalNoteRepository
    {
        return self::$repo;
    }

    private function makeAppointment(string $startsAt): int
    {
        $endsAt = date('Y-m-d H:i:s', strtotime($startsAt) + 3600);
        $stmt = self::$pdo->prepare(
            'INSERT INTO appointments
                (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, \'scheduled\', NOW(), NOW())'
        );
        $stmt->execute([self::$patient, self::$provider, self::$chair, $startsAt, $endsAt]);

        return (int) self::$pdo->lastInsertId();
    }
}
