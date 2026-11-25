<?php

declare(strict_types=1);

namespace Tests\Services;

use Dental\Core\Env;
use Dental\Repositories\SettingRepository;
use Dental\Services\DatabaseStorageService;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class DatabaseStorageServiceTest extends TestCase
{
    private PDO $pdo;
    private DatabaseStorageService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetEnv();
        DatabaseStorageService::clearCache();
        $_SESSION = [];

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE patients (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec("INSERT INTO patients (name) VALUES ('Ana'), ('Luis'), ('Sofía')");

        $this->service = new DatabaseStorageService($this->pdo, null);
    }

    protected function tearDown(): void
    {
        DatabaseStorageService::clearCache();
        $this->resetEnv();
        $_SESSION = [];

        parent::tearDown();
    }

    private function resetEnv(): void
    {
        $prop = new ReflectionProperty(Env::class, 'vars');
        $prop->setAccessible(true);
        $prop->setValue(null, []);
    }

    public function testFormatBytesAcrossUnitsAndNegativeInput(): void
    {
        $this->assertSame('0 B', DatabaseStorageService::formatBytes(-10));
        $this->assertSame('500 B', DatabaseStorageService::formatBytes(500));
        $this->assertSame('2 KB', DatabaseStorageService::formatBytes(2048));
        $this->assertSame('5.0 MB', DatabaseStorageService::formatBytes(5 * 1048576));
        $this->assertSame('150 MB', DatabaseStorageService::formatBytes(150 * 1048576));
        $this->assertSame('1.00 GB', DatabaseStorageService::formatBytes(1073741824));
    }

    public function testBuildReportLevelsOkWarningCriticalAndCap(): void
    {
        $limitMb = 100;
        $limitBytes = $limitMb * 1048576;

        $okReport = DatabaseStorageService::buildReport((int) ($limitBytes * 0.2), $limitMb, 'sqlite');
        $this->assertSame('ok', $okReport['level']);
        $this->assertFalse($okReport['is_alert']);
        $this->assertSame('SQLite', $okReport['engine_label']);

        $warnReport = DatabaseStorageService::buildReport((int) ($limitBytes * 0.75), $limitMb, 'pgsql');
        $this->assertSame('warning', $warnReport['level']);
        $this->assertTrue($warnReport['is_alert']);
        $this->assertSame('PostgreSQL (Supabase)', $warnReport['engine_label']);

        $critReport = DatabaseStorageService::buildReport((int) ($limitBytes * 1.2), $limitMb, 'mysql');
        $this->assertSame('critical', $critReport['level']);
        $this->assertTrue($critReport['is_alert']);
        $this->assertSame(100.0, $critReport['used_percent']);
        $this->assertSame(0, $critReport['remaining_bytes']);
    }

    public function testLimitMbDefaultsToSqliteLimitAndAnalyzeReturnsReport(): void
    {
        $this->assertSame(DatabaseStorageService::DEFAULT_SQLITE_LIMIT_MB, $this->service->limitMb());

        $report = $this->service->analyze(true);
        $this->assertSame('sqlite', $report['driver']);
        $this->assertSame(DatabaseStorageService::DEFAULT_SQLITE_LIMIT_MB, $report['limit_mb']);
        $this->assertGreaterThanOrEqual(0, $report['used_bytes']);
        $this->assertArrayHasKey('alert_title', $report);
    }

    public function testClearCacheResetsSessionAndStaticCache(): void
    {
        $_SESSION['_db_storage_cache'] = ['_ts' => time(), 'level' => 'ok'];
        DatabaseStorageService::clearCache();

        $this->assertArrayNotHasKey('_db_storage_cache', $_SESSION);
    }

    public function testIsInfinityFreeAndShouldShowModes(): void
    {
        $this->assertFalse(DatabaseStorageService::isInfinityFree());
        $this->assertFalse(DatabaseStorageService::shouldShow());

        Env::set('DB_HOST', 'sql123.infinityfree.com');
        $this->assertTrue(DatabaseStorageService::isInfinityFree());
        $this->assertTrue(DatabaseStorageService::shouldShow());

        Env::set('DB_STORAGE_INDICATOR', 'off');
        $this->assertFalse(DatabaseStorageService::shouldShow());

        Env::set('DB_STORAGE_INDICATOR', 'on');
        $this->assertTrue(DatabaseStorageService::shouldShow());
    }

    public function testCurrentReturnsNullWhenHiddenAndUsesSessionCacheWhenValid(): void
    {
        $this->assertNull(DatabaseStorageService::current());

        Env::set('DB_STORAGE_INDICATOR', 'on');
        $cached = ['_ts' => time(), 'level' => 'ok', 'summary' => 'cached'];
        $_SESSION['_db_storage_cache'] = $cached;

        $this->assertSame($cached, DatabaseStorageService::current());
    }

    public function testLimitMbRespectsSettingEnvAndDrivers(): void
    {
        $settings = $this->createStub(SettingRepository::class);
        $settings->method('get')->willReturn('250');

        $svcWithSetting = new DatabaseStorageService($this->pdo, $settings);
        $this->assertSame(250, $svcWithSetting->limitMb());

        Env::set('DB_STORAGE_LIMIT_MB', '512');
        $this->assertSame(512, $this->service->limitMb());

        $this->resetEnv();

        $pgPdo = $this->makeDriverPdo('pgsql');
        $pgSvc = new DatabaseStorageService($pgPdo, null);
        $this->assertSame(DatabaseStorageService::DEFAULT_PGSQL_LIMIT_MB, $pgSvc->limitMb());

        $myPdo = $this->makeDriverPdo('mysql');
        $mySvc = new DatabaseStorageService($myPdo, null);
        $this->assertSame(DatabaseStorageService::DEFAULT_MYSQL_LIMIT_MB, $mySvc->limitMb());

        Env::set('DB_HOST', 'sql100.infinityfree.com');
        $this->assertSame(DatabaseStorageService::DEFAULT_INFINITYFREE_LIMIT_MB, $mySvc->limitMb());
    }

    public function testAnalyzeSupportsPgsqlAndMysqlDrivers(): void
    {
        $pgPdo = new class ('sqlite::memory:') extends PDO {
            public function getAttribute(int $attribute): mixed
            {
                if ($attribute === PDO::ATTR_DRIVER_NAME) {
                    return 'pgsql';
                }

                return parent::getAttribute($attribute);
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $stmt = $this->prepare('SELECT 1');
                $stmt->execute();

                return new class ($stmt) extends PDOStatement {
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [
                            [
                                'name' => 'patients',
                                'bytes' => 4096,
                                'rows_est' => 15,
                                'db_total_bytes' => 8192,
                            ],
                        ];
                    }
                };
            }
        };

        $pgReport = (new DatabaseStorageService($pgPdo, null))->analyze(true);
        $this->assertSame('pgsql', $pgReport['driver']);
        $this->assertSame(8192, $pgReport['used_bytes']);
        $this->assertSame('Pacientes', $pgReport['tables'][0]['label']);

        $myPdo = new class ('sqlite::memory:') extends PDO {
            public function getAttribute(int $attribute): mixed
            {
                if ($attribute === PDO::ATTR_DRIVER_NAME) {
                    return 'mysql';
                }

                return parent::getAttribute($attribute);
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $stmt = $this->prepare('SELECT 1');
                $stmt->execute();

                return new class ($stmt) extends PDOStatement {
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [
                            ['Name' => 'small_tbl', 'Data_length' => 100, 'Index_length' => 50, 'Rows' => 2],
                            ['Name' => 'appointments', 'Data_length' => 1024, 'Index_length' => 512, 'Rows' => 10],
                        ];
                    }
                };
            }
        };

        $myReport = (new DatabaseStorageService($myPdo, null))->analyze(true);
        $this->assertSame('mysql', $myReport['driver']);
        $this->assertSame(1686, $myReport['used_bytes']);
        $this->assertSame('appointments', $myReport['tables'][0]['name']);
        $this->assertSame('Citas', $myReport['tables'][0]['label']);
    }

    private function makeDriverPdo(string $driver): PDO
    {
        return new class ('sqlite::memory:', $driver) extends PDO {
            public function __construct(string $dsn, private readonly string $driver)
            {
                parent::__construct($dsn);
            }

            public function getAttribute(int $attribute): mixed
            {
                if ($attribute === PDO::ATTR_DRIVER_NAME) {
                    return $this->driver;
                }

                return parent::getAttribute($attribute);
            }
        };
    }
}