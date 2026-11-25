<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Database;
use Dental\Core\Env;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class DatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Database::set(null);
        $this->resetEnv();
    }

    protected function tearDown(): void
    {
        Database::set(null);
        $this->resetEnv();

        parent::tearDown();
    }

    private function resetEnv(): void
    {
        $prop = new ReflectionProperty(Env::class, 'vars');
        $prop->setAccessible(true);
        $prop->setValue(null, []);
    }

    public function testSetAndInstanceReturnInjectedPdo(): void
    {
        $pdo = new PDO('sqlite::memory:');

        Database::set($pdo);

        $this->assertSame($pdo, Database::instance());
    }

    public function testConnectBuildsPgsqlDsnAndAttemptsConnection(): void
    {
        Env::set('DB_CONNECTION', 'pgsql');
        Env::set('SUPABASE_HOST', '127.0.0.1');
        Env::set('SUPABASE_PORT', '59998');
        Env::set('SUPABASE_DB', 'test_db');
        Env::set('SUPABASE_USER', 'test_user');
        Env::set('SUPABASE_PASSWORD', 'secret');
        Env::set('DB_SSLMODE', 'disable');

        $this->expectException(PDOException::class);

        Database::connect();
    }

    public function testConnectBuildsMysqlDsnAndAttemptsConnection(): void
    {
        Env::set('DB_CONNECTION', 'mysql');
        Env::set('DB_HOST', '127.0.0.1');
        Env::set('DB_PORT', '59999');
        Env::set('DB_DATABASE', 'dentista_fs_test');
        Env::set('DB_USERNAME', 'root');
        Env::set('DB_PASSWORD', '');

        $this->expectException(PDOException::class);

        Database::connect();
    }
}