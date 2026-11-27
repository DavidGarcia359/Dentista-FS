<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\PatientRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias de PatientRepository: alta, búsqueda, edición y borrado lógico.
 * Si MySQL no está disponible, la clase se omite.
 */
final class PatientRepositoryTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static PatientRepository $repo;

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
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ],
        );
        (new Migrator($pdo, DENTAL_FS_ROOT . '/database/migrations'))->migrate();

        self::$pdo = $pdo;
        self::$repo = new PatientRepository($pdo);
    }

    public function testCreaYBuscaPacientePorId(): void
    {
        $id = self::$repo->create([
            'first_name' => 'Ana',
            'last_name' => 'López',
            'phone' => '6421002030',
            'email' => '',
            'birth_date' => '',
            'referred_by' => '',
            'notes' => 'Alergia a penicilina',
        ]);

        $this->assertGreaterThan(0, $id);
        $patient = self::$repo->find($id);
        $this->assertNotNull($patient);
        $this->assertSame('Ana', $patient['first_name']);
        $this->assertSame('López', $patient['last_name']);
        $this->assertNull($patient['email']);
        $this->assertNull($patient['birth_date']);
        $this->assertSame('Alergia a penicilina', $patient['notes']);
    }

    public function testBuscaPorNombreApellidoOTelefono(): void
    {
        self::$repo->create([
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'phone' => '6429998877',
            'email' => 'carlos@example.com',
            'birth_date' => '1990-05-15',
            'referred_by' => 'Google',
            'notes' => '',
        ]);

        $byName = self::$repo->all('carlos');
        $this->assertCount(1, $byName);
        $this->assertSame('Mendoza', $byName[0]['last_name']);

        $byPhone = self::$repo->all('9998877');
        $this->assertCount(1, $byPhone);
        $this->assertSame('Carlos', $byPhone[0]['first_name']);
    }

    public function testActualizaPacienteExistente(): void
    {
        $id = self::$repo->create([
            'first_name' => 'Elena',
            'last_name' => 'Ruiz',
            'phone' => '6421112233',
            'email' => '',
            'birth_date' => '',
            'notes' => '',
        ]);

        self::$repo->update($id, [
            'first_name' => 'Elena Sofía',
            'last_name' => 'Ruiz Gómez',
            'phone' => '6421112244',
            'email' => 'elena@example.com',
            'birth_date' => '1995-08-20',
            'referred_by' => 'Recomendación',
            'notes' => 'Prefiere turno vespertino',
        ]);

        $updated = self::$repo->find($id);
        $this->assertNotNull($updated);
        $this->assertSame('Elena Sofía', $updated['first_name']);
        $this->assertSame('6421112244', $updated['phone']);
        $this->assertSame('elena@example.com', $updated['email']);
    }

    public function testSoftDeleteOcultaPacienteDeConsultas(): void
    {
        $id = self::$repo->create([
            'first_name' => 'Borrado',
            'last_name' => 'Temporal',
            'phone' => '6420000001',
            'email' => '',
            'birth_date' => '',
            'notes' => '',
        ]);

        self::$repo->softDelete($id);

        $this->assertNull(self::$repo->find($id));
        $matches = self::$repo->all('Borrado');
        $this->assertSame([], $matches);
    }
}
