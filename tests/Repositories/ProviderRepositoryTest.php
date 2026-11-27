<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\ProviderRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias de ProviderRepository: alta, edición, orden por activos y activación.
 * Si MySQL no está disponible, la clase se omite.
 */
final class ProviderRepositoryTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static ProviderRepository $repo;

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
        self::$repo = new ProviderRepository($pdo);
    }

    public function testCreaActualizaYOrdenaActivosPrimero(): void
    {
        $id1 = self::$repo->create([
            'name' => 'Dr. Álvarez',
            'type' => 'internal',
            'specialty' => '',
            'phone' => '',
            'email' => '',
        ]);
        $id2 = self::$repo->create([
            'name' => 'Dra. Zapata',
            'type' => 'guest',
            'specialty' => 'Ortodoncia',
            'phone' => '6421234567',
            'email' => 'zapata@dentalfs.test',
        ]);

        $found = self::$repo->find($id1);
        $this->assertNotNull($found);
        $this->assertNull($found['specialty']);

        self::$repo->update($id1, [
            'name' => 'Dr. Álvarez Castro',
            'type' => 'internal',
            'specialty' => 'Endodoncia',
            'phone' => '6427654321',
            'email' => 'alvarez@dentalfs.test',
        ]);
        $updated = self::$repo->find($id1);
        $this->assertSame('Endodoncia', $updated['specialty']);

        // Desactiva al primero: los activos deben aparecer antes en all().
        self::$repo->setActive($id1, false);
        $all = self::$repo->all();
        $this->assertSame($id2, (int) $all[0]['id']);
        $this->assertSame(0, (int) self::$repo->find($id1)['is_active']);
    }
}
