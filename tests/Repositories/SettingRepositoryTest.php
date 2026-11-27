<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\SettingRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas unitarias de SettingRepository: lectura con caché y upsert de claves.
 * Si MySQL no está disponible, la clase se omite.
 */
final class SettingRepositoryTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static SettingRepository $repo;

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
        self::$repo = new SettingRepository($pdo);
    }

    public function testInsertaActualizaYDevuelveNullSiNoExiste(): void
    {
        $this->assertNull(self::$repo->get('clinic_missing_key'));

        self::$repo->set('clinic_name', 'Dental FS Navojoa');
        $this->assertSame('Dental FS Navojoa', self::$repo->get('clinic_name'));

        // Actualiza la misma clave (upsert) y persiste en BD.
        self::$repo->set('clinic_name', 'Dental FS Centro');
        $this->assertSame('Dental FS Centro', self::$repo->get('clinic_name'));

        $freshRepo = new SettingRepository(self::$pdo);
        $this->assertSame('Dental FS Centro', $freshRepo->get('clinic_name'));
    }
}
