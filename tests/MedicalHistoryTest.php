<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\MedicalHistoryRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tarjeta "Historia clínica": MedicalHistoryRepository guarda un único
 * registro por paciente (upsert), normaliza embarazo/tabaquismo a ?bool
 * (sí/no/desconocido) y cae en cascada al borrar el paciente. Permisos
 * medical_history se prueban en el humo E2E.
 */
final class MedicalHistoryTest extends TestCase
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
        // Strict de MySQL 8.0 por defecto: sin esto, bindear bool crudo ('')
        // a TINYINT pasaría en modo non-strict y fallaría en producción.
        $pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
        (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate();

        self::$pdo = $pdo;
        self::$repo = new MedicalHistoryRepository($pdo);

        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                    VALUES ('Hist', 'Clinica', '6441110000', NOW(), NOW())");
        self::$patient = (int) $pdo->lastInsertId();
    }

    public function testSinHistoriaDevuelveNull(): void
    {
        $this->assertNull(self::$repo->forPatient(self::$patient));
    }

    public function testSaveInsertaYDevuelveElRegistro(): void
    {
        self::$repo->save(self::$patient, $this->data([
            'pathological_history' => 'Diabetes tipo 2',
            'allergies' => 'Penicilina',
            'medications' => 'Metformina 850mg',
            'pregnancy' => false,
            'smoking' => null,
            'dental_observations' => 'Bruxismo leve',
        ]));

        $row = self::$repo->forPatient(self::$patient);
        $this->assertNotNull($row);
        $this->assertSame('Diabetes tipo 2', $row['pathological_history']);
        $this->assertSame('Penicilina', $row['allergies']);
        $this->assertSame('Metformina 850mg', $row['medications']);
        $this->assertNotFalse($row['pregnancy']);
        $this->assertNull($row['smoking']);
        $this->assertSame('Bruxismo leve', $row['dental_observations']);
        $this->assertNotNull($row['updated_at']);
    }

    public function testSaveSegundaVezActualizaSinDuplicar(): void
    {
        self::$repo->save(self::$patient, $this->data([
            'pathological_history' => 'Hipertensión controlada',
            'allergies' => 'Ninguna',
            'medications' => 'Losartán',
            'pregnancy' => null,
            'smoking' => true,
            'dental_observations' => 'Revisión anual',
        ]));

        $row = self::$repo->forPatient(self::$patient);
        $this->assertSame('Hipertensión controlada', $row['pathological_history']);
        $this->assertSame('Ninguna', $row['allergies']);
        $this->assertNull($row['pregnancy']);
        $this->assertNotFalse($row['smoking']);
        $this->assertSame(1, (int) self::$pdo->query(
            'SELECT COUNT(*) FROM medical_histories WHERE patient_id = ' . self::$patient
        )->fetchColumn());
    }

    public function testCamposVaciosQuedanNull(): void
    {
        self::$repo->save(self::$patient, $this->data([
            'pathological_history' => '',
            'allergies' => '',
            'medications' => '',
            'dental_observations' => '',
        ]));

        $row = self::$repo->forPatient(self::$patient);
        $this->assertNull($row['pathological_history']);
        $this->assertNull($row['allergies']);
        $this->assertNull($row['medications']);
        $this->assertNull($row['dental_observations']);
    }

    public function testBoolishNormalizaSelects(): void
    {
        $this->assertNull(MedicalHistoryRepository::boolish(''));
        $this->assertNull(MedicalHistoryRepository::boolish(null));
        $this->assertTrue(MedicalHistoryRepository::boolish('1'));
        $this->assertTrue(MedicalHistoryRepository::boolish('true'));
        $this->assertFalse(MedicalHistoryRepository::boolish('0'));
        $this->assertFalse(MedicalHistoryRepository::boolish('false'));
    }

    public function testBorrarPacienteBorraLaHistoria(): void
    {
        self::$pdo->exec("INSERT INTO patients (first_name, last_name, phone, created_at, updated_at)
                          VALUES ('Borra', 'Historia', '6441110001', NOW(), NOW())");
        $pid = (int) self::$pdo->lastInsertId();
        self::$repo->save($pid, $this->data(['pathological_history' => 'Se borra con el paciente']));
        $this->assertNotNull(self::$repo->forPatient($pid));

        self::$pdo->prepare('DELETE FROM patients WHERE id = ?')->execute([$pid]);

        $this->assertNull(self::$repo->forPatient($pid));
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function data(array $overrides = []): array
    {
        return $overrides + [
            'pathological_history' => '',
            'allergies' => '',
            'medications' => '',
            'pregnancy' => null,
            'smoking' => null,
            'dental_observations' => '',
        ];
    }
}
