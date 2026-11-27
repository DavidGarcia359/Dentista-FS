<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\ChairRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias de ChairRepository: CRUD de sillones y validación de orden único.
 * Si MySQL no está disponible, la clase se omite.
 */
final class ChairRepositoryTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static ChairRepository $repo;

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
        self::$repo = new ChairRepository($pdo);
    }

    public function testCreaOrdenaActualizaYEliminaSillon(): void
    {
        $id2 = self::$repo->create('Sillón B', 2, true);
        $id1 = self::$repo->create('Sillón A', 1, true);

        $all = self::$repo->all();
        $this->assertCount(2, $all);
        $this->assertSame('Sillón A', $all[0]['name']);
        $this->assertSame('Sillón B', $all[1]['name']);

        $this->assertTrue(self::$repo->sortExists(1));
        $this->assertFalse(self::$repo->sortExists(1, $id1));
        $this->assertFalse(self::$repo->sortExists(99));

        self::$repo->update($id2, 'Sillón B2', 3, false);
        $updated = self::$repo->find($id2);
        $this->assertNotNull($updated);
        $this->assertSame('Sillón B2', $updated['name']);
        $this->assertSame(3, (int) $updated['sort']);
        $this->assertSame(0, (int) $updated['is_active']);

        self::$repo->delete($id2);
        $this->assertNull(self::$repo->find($id2));
    }
}
