<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\UserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias de UserRepository: creación, búsqueda por email, edición y activación.
 * Si MySQL no está disponible, la clase se omite.
 */
final class UserRepositoryTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static UserRepository $repo;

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
        self::$repo = new UserRepository($pdo);
    }

    public function testCreaUsuarioYLoEncuentraPorEmailInsensibleAMayusculas(): void
    {
        $hash = password_hash('Secret123!', PASSWORD_DEFAULT);
        $id = self::$repo->create('Asistente Uno', 'asistente@dentalfs.test', $hash, 'assistant');

        $this->assertGreaterThan(0, $id);

        $byId = self::$repo->find($id);
        $this->assertNotNull($byId);
        $this->assertSame('Asistente Uno', $byId['name']);
        $this->assertSame(1, (int) $byId['is_active']);

        $byEmail = self::$repo->findByEmail('ASISTENTE@dentalfs.test');
        $this->assertNotNull($byEmail);
        $this->assertSame($id, (int) $byEmail['id']);
        $this->assertNull(self::$repo->findByEmail('noexiste@dentalfs.test'));
    }

    public function testActualizaDatosYContrasena(): void
    {
        $hash1 = password_hash('OldPass1!', PASSWORD_DEFAULT);
        $id = self::$repo->create('Dr. Prueba', 'dr@dentalfs.test', $hash1, 'dentist');

        // Actualiza sin cambiar contraseña
        self::$repo->update($id, 'Dr. Prueba Editado', 'dr2@dentalfs.test', 'admin', null);
        $user = self::$repo->find($id);
        $this->assertNotNull($user);
        $this->assertSame('Dr. Prueba Editado', $user['name']);
        $this->assertSame('admin', $user['role']);
        $this->assertSame($hash1, $user['password']);

        // Actualiza contraseña explícitamente
        $hash2 = password_hash('NewPass2!', PASSWORD_DEFAULT);
        self::$repo->updatePassword($id, $hash2);
        $afterPass = self::$repo->find($id);
        $this->assertNotNull($afterPass);
        $this->assertSame($hash2, $afterPass['password']);
    }

    public function testDesactivaYReactivaUsuario(): void
    {
        $id = self::$repo->create('Recepción', 'recepcion@dentalfs.test', 'hash', 'assistant');

        self::$repo->setActive($id, false);
        $inactive = self::$repo->find($id);
        $this->assertSame(0, (int) $inactive['is_active']);

        self::$repo->setActive($id, true);
        $active = self::$repo->find($id);
        $this->assertSame(1, (int) $active['is_active']);

        $all = self::$repo->all();
        $this->assertGreaterThanOrEqual(1, count($all));
        $this->assertArrayNotHasKey('password', $all[0]);
    }
}
