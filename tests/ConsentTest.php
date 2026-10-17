<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\MedicalHistoryRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Fase 3: aviso de privacidad y consentimiento — stampConsent marca
 * privacy_agreed_at y/o consent_agreed_at, crea la fila 1:1 si no existe
 * y no pisa un sello ya puesto con el otro checkbox.
 */
final class ConsentTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static MedicalHistoryRepository $repo;
    private static int $patient;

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
        self::$repo = new MedicalHistoryRepository($pdo);

        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Cons', 'Patient', '6443330000', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();
    }

    public function testStampCreaFilaYMarcaPrivacidad(): void
    {
        self::$repo->stampConsent(self::$patient, true, false);

        $row = self::$repo->forPatient(self::$patient);
        $this->assertNotNull($row);
        $this->assertNotNull($row['privacy_agreed_at']);
        $this->assertNull($row['consent_agreed_at']);
    }

    public function testStampConsentNoPisaElSelloDePrivacidad(): void
    {
        $before = self::$repo->forPatient(self::$patient)['privacy_agreed_at'];

        self::$repo->stampConsent(self::$patient, false, true);

        $row = self::$repo->forPatient(self::$patient);
        $this->assertSame($before, $row['privacy_agreed_at']);
        $this->assertNotNull($row['consent_agreed_at']);
    }

    public function testStampAmbos(): void
    {
        self::$pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                          VALUES ('Ambos', 'Consent', '6443330001', NOW(), NOW())");
        $pid = (int) self::$pdo->lastInsertId();

        self::$repo->stampConsent($pid, true, true);

        $row = self::$repo->forPatient($pid);
        $this->assertNotNull($row['privacy_agreed_at']);
        $this->assertNotNull($row['consent_agreed_at']);

        self::$pdo->prepare('DELETE FROM patients WHERE id = ?')->execute([$pid]);
    }
}
