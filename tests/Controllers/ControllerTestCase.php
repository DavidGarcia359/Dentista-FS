<?php

declare(strict_types=1);

namespace Tests\Controllers;

use Dental\Controllers\AppointmentController;
use Dental\Controllers\AttachmentController;
use Dental\Controllers\AuditLogController;
use Dental\Controllers\AuthController;
use Dental\Controllers\ChairController;
use Dental\Controllers\DashboardController;
use Dental\Controllers\PatientController;
use Dental\Controllers\PaymentController;
use Dental\Controllers\ProcedureController;
use Dental\Controllers\ProviderController;
use Dental\Controllers\ReminderController;
use Dental\Controllers\ReportController;
use Dental\Controllers\SeriesController;
use Dental\Controllers\SettingsController;
use Dental\Controllers\TreatmentPlanController;
use Dental\Controllers\UserController;
use Dental\Core\Auth;
use Dental\Core\Csrf;
use Dental\Core\Database;
use Dental\Core\Gate;
use Dental\Core\Migrator;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\AppointmentSeriesRepository;
use Dental\Repositories\AttachmentRepository;
use Dental\Repositories\AuditLogRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\ClinicalNoteRepository;
use Dental\Repositories\LoginAttemptRepository;
use Dental\Repositories\MedicalHistoryRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\PaymentRepository;
use Dental\Repositories\ProcedureCategoryRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\ReminderRepository;
use Dental\Repositories\ReportRepository;
use Dental\Repositories\SettingRepository;
use Dental\Repositories\TreatmentPlanRepository;
use Dental\Repositories\UserRepository;
use Dental\Services\AppointmentSeriesService;
use Dental\Services\AppointmentService;
use Dental\Services\AttachmentService;
use Dental\Services\DatabaseStorageService;
use Dental\Services\ReminderService;
use Dental\Services\ScheduleService;
use Dental\Services\WhatsAppManualSender;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/bootstrap.php';

/**
 * Base común de los tests de controladores: BD MySQL de prueba con
 * repositorios y servicios reales, sesión real y factories que replican
 * el cableado de public/index.php.
 *
 * Cada clase puede aislarse aún más con `protected const DB`.
 */
abstract class ControllerTestCase extends TestCase
{
    protected const DB = 'dentista_fs_phpunit';

    protected static ?PDO $pdo = null;

    protected int $adminId;
    protected int $dentistId;
    protected int $assistantId;
    protected int $patientId;
    protected int $providerId;
    protected int $chairId;
    protected int $procedureId;
    protected int $categoryId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        try {
            $server = new PDO(
                'mysql:host=127.0.0.1;connect_timeout=3;charset=utf8mb4',
                'root',
                '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (PDOException $e) {
            self::markTestSkipped('MySQL no disponible: ' . $e->getMessage());
        }

        $db = static::DB;
        $server->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=' . $db . ';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        (new Migrator($pdo, DENTAL_FS_ROOT . '/database/migrations'))->migrate();

        self::$pdo = $pdo;
        Database::set($pdo);
    }

    public static function tearDownAfterClass(): void
    {
        Database::set(null);
        DatabaseStorageService::clearCache();
        self::$pdo = null;

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        $_POST = [];
        $_GET = [];
        $_FILES = [];
        unset($_SERVER['HTTP_HX_REQUEST'], $_SERVER['REMOTE_ADDR']);

        $this->reiniciarCacheDeSettings();
        $this->vaciarTablas();
        $this->sembrar();
    }

    /**
     * SettingRepository guarda un caché estático por conexión; al truncar la
     * BD hay que descartarlo para que cada prueba lea el estado real.
     */
    private function reiniciarCacheDeSettings(): void
    {
        $reflection = new \ReflectionClass(SettingRepository::class);
        foreach (['cache', 'loaded'] as $property) {
            $reflection->getProperty($property)->setValue(null, []);
        }
    }

    /** @return list<string> */
    private function tablas(): array
    {
        $rows = self::$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_filter(
            array_map('strval', $rows),
            static fn (string $table): bool => $table !== 'schema_migrations',
        ));
    }

    private function vaciarTablas(): void
    {
        $pdo = self::$pdo;
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->tablas() as $table) {
            $pdo->exec("TRUNCATE TABLE `$table`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // Las migraciones siembran estos dos catálogos; se restauran aquí.
        $pdo->exec(
            "INSERT INTO settings (`key`, `value`, created_at, updated_at) VALUES (
                'business_hours',
                '{\"lunes\":{\"v\":\"09:00\",\"c\":\"19:00\"},\"martes\":{\"v\":\"09:00\",\"c\":\"19:00\"},\"miércoles\":{\"v\":\"09:00\",\"c\":\"19:00\"},\"jueves\":{\"v\":\"09:00\",\"c\":\"19:00\"},\"viernes\":{\"v\":\"09:00\",\"c\":\"19:00\"},\"sábado\":{\"v\":\"09:00\",\"c\":\"14:00\"},\"domingo\":null}',
                NOW(), NOW()
            )"
        );
        $pdo->exec(
            "INSERT INTO procedure_categories (name, created_at, updated_at) VALUES
                ('General', NOW(), NOW()),
                ('Limpieza', NOW(), NOW()),
                ('Ortodoncia', NOW(), NOW()),
                ('Cirugía', NOW(), NOW())"
        );
    }

    /** Fixtures mínimos compartidos por todos los controladores. */
    private function sembrar(): void
    {
        $hash = password_hash('Secreto123!', PASSWORD_DEFAULT);

        $this->adminId = $this->crearUsuario('Administrador', 'admin@phpunit.test', 'admin', $hash);
        $this->dentistId = $this->crearUsuario('Dentista', 'dentista@phpunit.test', 'dentist', $hash);
        $this->assistantId = $this->crearUsuario('Asistente', 'asistente@phpunit.test', 'assistant', $hash);

        $stmt = self::$pdo->prepare(
            'INSERT INTO providers (name, type, specialty, is_active, created_at, updated_at)
             VALUES (?, ?, ?, 1, NOW(), NOW())'
        );
        $stmt->execute(['Dra. Sofía Ramírez', 'internal', 'Ortodoncia']);
        $this->providerId = (int) self::$pdo->lastInsertId();

        $stmt = self::$pdo->prepare(
            'INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES (?, 1, ?, NOW(), NOW())'
        );
        $stmt->execute(['Sillón 1', 1]);
        $this->chairId = (int) self::$pdo->lastInsertId();

        $this->categoryId = (int) self::$pdo->query('SELECT id FROM procedure_categories ORDER BY id LIMIT 1')->fetchColumn();
        $categoria = (string) self::$pdo->query('SELECT name FROM procedure_categories ORDER BY id LIMIT 1')->fetchColumn();

        $stmt = self::$pdo->prepare(
            'INSERT INTO procedures (name, category, default_duration_minutes, base_price, requires_deposit, deposit_amount, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, 0, NULL, 1, NOW(), NOW())'
        );
        $stmt->execute(['Consulta general', $categoria, 60, 500.00]);
        $this->procedureId = (int) self::$pdo->lastInsertId();

        $this->patientId = $this->crearPaciente();
    }

    // ---------------------------------------------------------------------
    // Sesión, request y aserciones
    // ---------------------------------------------------------------------

    protected function loginAs(string $role): void
    {
        $id = match ($role) {
            'admin' => $this->adminId,
            'dentist' => $this->dentistId,
            'assistant' => $this->assistantId,
            default => $this->crearUsuario('Sin permisos', 'sinpermisos@phpunit.test', $role),
        };

        $_SESSION['user_id'] = $id;
        $_SESSION['_token'] = $this->csrfToken();
    }

    protected function csrfToken(): string
    {
        return Csrf::token();
    }

    protected function request(array $body = [], array $query = [], string $method = 'POST'): Request
    {
        return new Request($method, '/phpunit', $query, $body);
    }

    protected function formRequest(array $body = []): Request
    {
        return $this->request($body + ['_token' => $this->csrfToken()]);
    }

    protected function assertLoginRedirect(Response $response): void
    {
        $this->assertSame(302, $response->status());
        $this->assertSame('/login', $response->headers()['Location'] ?? null);
    }

    protected function assertRedirect(Response $response, string $to): void
    {
        $this->assertSame(302, $response->status());
        $this->assertSame($to, $response->headers()['Location'] ?? null);
    }

    protected function assertForbidden(Response $response): void
    {
        $this->assertSame(403, $response->status());
    }

    protected function assertOk(Response $response): void
    {
        $this->assertSame(200, $response->status());
    }

    protected function assertFlash(string $message, string $type = 'success'): void
    {
        $flash = $_SESSION['_flash_new']['status'] ?? null;

        $this->assertIsArray($flash);
        $this->assertSame($type, $flash['type'] ?? null);
        $this->assertStringContainsString($message, (string) ($flash['message'] ?? ''));
    }

    // ---------------------------------------------------------------------
    // Acceso a datos y factories de controladores
    // ---------------------------------------------------------------------

    protected function contar(string $table): int
    {
        return (int) self::$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }

    /** @return array<string, mixed>|null */
    protected function fila(string $sql, array $params = []): ?array
    {
        $stmt = self::$pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    protected function filas(string $sql, array $params = []): array
    {
        $stmt = self::$pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    protected function auditoria(string $action): ?array
    {
        return $this->fila('SELECT * FROM audit_logs WHERE action = ? ORDER BY id DESC LIMIT 1', [$action]);
    }

    protected function auth(): Auth
    {
        return new Auth(
            new UserRepository(self::$pdo),
            new Gate(require DENTAL_FS_ROOT . '/config/permissions.php'),
        );
    }

    /** Cabecera de almacenamiento aislada para los tests de adjuntos. */
    protected function storageRoot(): string
    {
        return sys_get_temp_dir() . '/dentista_fs_ctrl_' . preg_replace('/[^a-z0-9_]/i', '', static::DB);
    }

    /** Construye el controlador pidiendo solo su nombre corto (sin "Controller"). */
    protected function makeController(string $name): object
    {
        $pdo = self::$pdo;
        $auth = $this->auth();
        $settings = new SettingRepository($pdo);
        $patients = new PatientRepository($pdo);
        $appointments = new AppointmentRepository($pdo);
        $providers = new ProviderRepository($pdo);
        $chairs = new ChairRepository($pdo);
        $procedures = new ProcedureRepository($pdo);
        $plans = new TreatmentPlanRepository($pdo);
        $payments = new PaymentRepository($pdo);
        $attachments = new AttachmentRepository($pdo);
        $blocks = new ProviderBlockRepository($pdo);
        $schedule = new ScheduleService($settings, $blocks);
        $reminders = new ReminderService(
            new ReminderRepository($pdo),
            $settings,
            new WhatsAppManualSender(),
        );
        $attachmentService = new AttachmentService($this->storageRoot());

        return match ($name) {
            'Auth' => new AuthController($auth, new LoginAttemptRepository($pdo)),
            'Dashboard' => new DashboardController($auth, $appointments, $settings),
            'Chair' => new ChairController($auth, $chairs, $settings),
            'Provider' => new ProviderController($auth, $providers, $settings),
            'Procedure' => new ProcedureController($auth, $procedures, new ProcedureCategoryRepository($pdo)),
            'User' => new UserController($auth, new UserRepository($pdo)),
            'Patient' => new PatientController(
                $auth,
                $patients,
                new MedicalHistoryRepository($pdo),
                $attachments,
                $settings,
                $payments,
                $plans,
            ),
            'Appointment' => new AppointmentController(
                $auth,
                new AppointmentService($appointments, $schedule),
                $appointments,
                $schedule,
                $patients,
                $providers,
                $chairs,
                $procedures,
                $settings,
                $reminders,
                new ClinicalNoteRepository($pdo),
                $plans,
                $blocks,
                $payments,
                $attachments,
                $attachmentService,
            ),
            'Series' => new SeriesController(
                $auth,
                new AppointmentSeriesService(
                    new AppointmentSeriesRepository($pdo),
                    $appointments,
                    new AppointmentService($appointments, $schedule),
                ),
                $patients,
                $providers,
                $chairs,
                $procedures,
                $reminders,
            ),
            'Reminder' => new ReminderController($auth, $reminders, $appointments, $settings),
            'Attachment' => new AttachmentController($auth, $attachments, $patients, $attachmentService),
            'Payment' => new PaymentController(
                $auth,
                $payments,
                $patients,
                $plans,
                $settings,
                $attachments,
                $attachmentService,
            ),
            'TreatmentPlan' => new TreatmentPlanController(
                $auth,
                $plans,
                $patients,
                $payments,
                $procedures,
                $providers,
                $settings,
            ),
            'Settings' => new SettingsController(
                $auth,
                $settings,
                $blocks,
                $providers,
                new ProcedureCategoryRepository($pdo),
            ),
            'Report' => new ReportController(
                $auth,
                new ReportRepository($pdo),
                $payments,
                $settings,
            ),
            'AuditLog' => new AuditLogController(
                $auth,
                new AuditLogRepository($pdo),
                $settings,
            ),
            default => throw new \InvalidArgumentException('Controlador de prueba desconocido: ' . $name),
        };
    }

    // ---------------------------------------------------------------------
    // Creadores de fixtures
    // ---------------------------------------------------------------------

    protected function crearUsuario(
        string $name,
        string $email,
        string $role,
        ?string $hash = null,
        bool $active = true,
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $name,
            $email,
            $hash ?? password_hash('Secreto123!', PASSWORD_DEFAULT),
            $role,
            $active ? 1 : 0,
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    protected function crearPaciente(
        string $firstName = 'Ana',
        string $lastName = 'Pérez',
        string $phone = '6441234567',
        array $extra = [],
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO patients (first_name, last_name, phone, email, birth_date, referred_by, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $firstName,
            $lastName,
            $phone,
            $extra['email'] ?? null,
            $extra['birth_date'] ?? null,
            $extra['referred_by'] ?? null,
            $extra['notes'] ?? null,
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    protected function crearDentista(string $name = 'Dr. Juan López', array $extra = []): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO providers (name, type, specialty, user_id, phone, email, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $name,
            $extra['type'] ?? 'internal',
            $extra['specialty'] ?? null,
            $extra['user_id'] ?? null,
            $extra['phone'] ?? '6441112233',
            $extra['email'] ?? 'dentista@ejemplo.test',
            $extra['is_active'] ?? 1,
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    protected function crearSillon(string $name = 'Sillón de prueba', int $sort = 2): int
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES (?, 1, ?, NOW(), NOW())'
        );
        $stmt->execute([$name, $sort]);

        return (int) self::$pdo->lastInsertId();
    }

    protected function crearProcedimiento(
        string $name = 'Limpieza dental',
        ?string $category = null,
        float $price = 350.00,
        int $duration = 45,
    ): int {
        $stmt = self::$pdo->prepare(
            'INSERT INTO procedures (name, category, default_duration_minutes, base_price, requires_deposit, deposit_amount, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, 0, NULL, 1, NOW(), NOW())'
        );
        $stmt->execute([
            $name,
            $category ?? (string) self::$pdo->query('SELECT name FROM procedure_categories ORDER BY id LIMIT 1')->fetchColumn(),
            $duration,
            $price,
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    protected function proximoMartes(string $hora = '10:00:00'): string
    {
        return date('Y-m-d ' . $hora, strtotime('next Tuesday'));
    }

    protected function crearCita(
        string $startsAt,
        ?int $patientId = null,
        ?int $providerId = null,
        ?int $chairId = null,
        string $status = 'scheduled',
    ): int {
        $endsAt = date('Y-m-d H:i:s', strtotime($startsAt . ' +1 hour'));
        $stmt = self::$pdo->prepare(
            'INSERT INTO appointments (patient_id, provider_id, chair_id, starts_at, ends_at, duration_minutes, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 60, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $patientId ?? $this->patientId,
            $providerId ?? $this->providerId,
            $chairId ?? $this->chairId,
            $startsAt,
            $endsAt,
            $status,
        ]);

        return (int) self::$pdo->lastInsertId();
    }
}
