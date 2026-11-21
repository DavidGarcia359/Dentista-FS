<?php

declare(strict_types=1);

/*
 * Punto de entrada único de Dental FS (PHP puro, sin framework).
 * Rutas → controladores → Response. La BD solo se toca si una ruta la necesita.
 */

use Dental\Controllers\Api\BotApiController;
use Dental\Controllers\Api\ReminderApiController;
use Dental\Controllers\AppointmentController;
use Dental\Controllers\AttachmentController;
use Dental\Controllers\AuditLogController;
use Dental\Controllers\AuthController;
use Dental\Controllers\ChairController;
use Dental\Controllers\DashboardController;
use Dental\Controllers\PaymentController;
use Dental\Controllers\PatientController;
use Dental\Controllers\ProcedureController;
use Dental\Controllers\ProviderController;
use Dental\Controllers\ReminderController;
use Dental\Controllers\ReportController;
use Dental\Controllers\SeriesController;
use Dental\Controllers\SettingsController;
use Dental\Controllers\TreatmentPlanController;
use Dental\Controllers\UserController;
use Dental\Core\Auth;
use Dental\Core\Database;
use Dental\Core\Env;
use Dental\Core\Gate;
use Dental\Core\MethodNotAllowedException;
use Dental\Core\NotFoundException;
use Dental\Core\Request;
use Dental\Core\Response;
use Dental\Core\Router;
use Dental\Core\Session;
use Dental\Core\View;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\AppointmentSeriesRepository;
use Dental\Repositories\AttachmentRepository;
use Dental\Repositories\AuditLogRepository;
use Dental\Repositories\BotConversationRepository;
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
use Dental\Services\AppointmentService;
use Dental\Services\AppointmentSeriesService;
use Dental\Services\AttachmentService;
use Dental\Services\ReminderService;
use Dental\Services\ScheduleService;
use Dental\Services\WhatsAppManualSender;

$root = dirname(__DIR__);

// Autoload PSR-4 propio (Dental\ => src/). Con composer install se usa vendor/autoload.php.
if (is_file($root . '/vendor/autoload.php')) {
    try {
        require $root . '/vendor/autoload.php';
    } catch (Throwable $e) {
        // Autoloader heredado incompatible: seguimos con el autoload propio.
        error_log('vendor/autoload.php no usable: ' . $e->getMessage());
    }
}

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'Dental\\')) {
        return;
    }

    $path = $root . '/src/' . str_replace('\\', '/', substr($class, 7)) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

Env::load($root . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Hermosillo'));
Session::start();

// Expira la sesión si hubo inactividad (Fase 3); si expira, al login.
if (! Session::enforceIdle()) {
    Response::redirect('/login')->send();
    exit;
}

// Fábrica perezosa del servicio de autenticación (conexión PDO diferida).
$makeAuth = static function () use ($root): Auth {
    static $auth = null;

    if ($auth === null) {
        $auth = new Auth(
            new UserRepository(Database::instance()),
            new Gate(require $root . '/config/permissions.php'),
        );
    }

    return $auth;
};

$router = new Router();

$router->get('/', static fn (Request $request): Response => Response::redirect('/dashboard'));

$router->get(
    '/login',
    static fn (Request $request): Response => (new AuthController($makeAuth()))->showLogin($request),
    'login',
);
$router->post(
    '/login',
    static fn (Request $request): Response => (new AuthController($makeAuth(), new LoginAttemptRepository(Database::instance())))->login($request),
);
$router->post(
    '/logout',
    static fn (Request $request): Response => (new AuthController($makeAuth()))->logout($request),
);
$router->get(
    '/dashboard',
    static fn (Request $request): Response => (new DashboardController(
        $makeAuth(),
        new AppointmentRepository(Database::instance()),
        new SettingRepository(Database::instance()),
    ))->index($request),
    'dashboard',
);

// Fábricas perezosas de controladores CRUD (conexión PDO diferida).
$makePatients = static fn (): PatientController => new PatientController(
    $makeAuth(),
    new PatientRepository(Database::instance()),
    new MedicalHistoryRepository(Database::instance()),
    new AttachmentRepository(Database::instance()),
    new SettingRepository(Database::instance()),
    new PaymentRepository(Database::instance()),
    new TreatmentPlanRepository(Database::instance()),
);
$makePayments = static fn (): PaymentController => new PaymentController(
    $makeAuth(),
    new PaymentRepository(Database::instance()),
    new PatientRepository(Database::instance()),
    new TreatmentPlanRepository(Database::instance()),
    new SettingRepository(Database::instance()),
);
$makePlans = static fn (): TreatmentPlanController => new TreatmentPlanController(
    $makeAuth(),
    new TreatmentPlanRepository(Database::instance()),
    new PatientRepository(Database::instance()),
    new PaymentRepository(Database::instance()),
    new ProcedureRepository(Database::instance()),
    new ProviderRepository(Database::instance()),
    new SettingRepository(Database::instance()),
);
$makeAttachments = static fn (): AttachmentController => new AttachmentController(
    $makeAuth(),
    new AttachmentRepository(Database::instance()),
    new PatientRepository(Database::instance()),
    new AttachmentService($root . '/storage'),
);
$makeProviders = static fn (): ProviderController => new ProviderController(
    $makeAuth(),
    new ProviderRepository(Database::instance()),
    new SettingRepository(Database::instance()),
);
$makeChairs = static fn (): ChairController => new ChairController(
    $makeAuth(),
    new ChairRepository(Database::instance()),
    new SettingRepository(Database::instance()),
);
$makeProcedures = static fn (): ProcedureController => new ProcedureController(
    $makeAuth(),
    new ProcedureRepository(Database::instance()),
    new ProcedureCategoryRepository(Database::instance()),
);
$makeUsers = static fn (): UserController => new UserController(
    $makeAuth(),
    new UserRepository(Database::instance()),
);
$makeSettings = static fn (): SettingsController => new SettingsController(
    $makeAuth(),
    new SettingRepository(Database::instance()),
    new ProviderBlockRepository(Database::instance()),
    new ProviderRepository(Database::instance()),
    new ProcedureCategoryRepository(Database::instance()),
);
$makeAuditLogs = static fn (): AuditLogController => new AuditLogController(
    $makeAuth(),
    new AuditLogRepository(Database::instance()),
    new SettingRepository(Database::instance()),
);
$makeReports = static fn (): ReportController => new ReportController(
    $makeAuth(),
    new ReportRepository(Database::instance()),
);
$makeAppointments = static function () use ($makeAuth, $root): AppointmentController {
    $repo = new AppointmentRepository(Database::instance());
    $blocks = new ProviderBlockRepository(Database::instance());
    $schedule = new ScheduleService(
        new SettingRepository(Database::instance()),
        $blocks,
    );

    return new AppointmentController(
        $makeAuth(),
        new AppointmentService($repo, $schedule),
        $repo,
        $schedule,
        new PatientRepository(Database::instance()),
        new ProviderRepository(Database::instance()),
        new ChairRepository(Database::instance()),
        new ProcedureRepository(Database::instance()),
        new SettingRepository(Database::instance()),
        new ReminderService(
            new ReminderRepository(Database::instance()),
            new SettingRepository(Database::instance()),
            new WhatsAppManualSender(),
        ),
        new ClinicalNoteRepository(Database::instance()),
        new TreatmentPlanRepository(Database::instance()),
        $blocks,
        new BotConversationRepository(Database::instance()),
        new PaymentRepository(Database::instance()),
        new AttachmentRepository(Database::instance()),
        new AttachmentService($root . '/storage'),
    );
};
$makeReminders = static function () use ($makeAuth): ReminderController {
    return new ReminderController(
        $makeAuth(),
        new ReminderService(
            new ReminderRepository(Database::instance()),
            new SettingRepository(Database::instance()),
            new WhatsAppManualSender(),
        ),
        new AppointmentRepository(Database::instance()),
        new SettingRepository(Database::instance()),
        new BotConversationRepository(Database::instance()),
    );
};
$makeReminderApi = static function (): ReminderApiController {
    $pdo = Database::instance();
    $settings = new SettingRepository($pdo);
    $appointments = new AppointmentRepository($pdo);
    $reminders = new ReminderService(
        new ReminderRepository($pdo),
        $settings,
        new WhatsAppManualSender(),
    );

    return new ReminderApiController(
        $reminders,
        $appointments,
    );
};
$makeBotApi = static function (): BotApiController {
    $pdo = Database::instance();
    $settings = new SettingRepository($pdo);
    $blocks = new ProviderBlockRepository($pdo);
    $appointments = new AppointmentRepository($pdo);
    $reminders = new ReminderService(
        new ReminderRepository($pdo),
        $settings,
        new WhatsAppManualSender(),
    );

    return new BotApiController(
        new BotConversationRepository($pdo),
        new PatientRepository($pdo),
        new ProviderRepository($pdo),
        new ChairRepository($pdo),
        new ProcedureRepository($pdo),
        $appointments,
        $blocks,
        $settings,
        new ScheduleService($settings, $blocks),
        $reminders,
    );
};
$makeSeries = static function () use ($makeAuth): SeriesController {
    $repo = new AppointmentRepository(Database::instance());
    $schedule = new ScheduleService(
        new SettingRepository(Database::instance()),
        new ProviderBlockRepository(Database::instance()),
    );

    return new SeriesController(
        $makeAuth(),
        new AppointmentSeriesService(
            new AppointmentSeriesRepository(Database::instance()),
            $repo,
            new AppointmentService($repo, $schedule),
        ),
        new PatientRepository(Database::instance()),
        new ProviderRepository(Database::instance()),
        new ChairRepository(Database::instance()),
        new ProcedureRepository(Database::instance()),
        new ReminderService(
            new ReminderRepository(Database::instance()),
            new SettingRepository(Database::instance()),
            new WhatsAppManualSender(),
        ),
    );
};

$router->get('/pacientes', static fn (Request $r): Response => $makePatients()->index($r));
$router->get('/pacientes/nuevo', static fn (Request $r): Response => $makePatients()->create($r));
$router->post('/pacientes', static fn (Request $r): Response => $makePatients()->store($r));
$router->get('/pacientes/{id}', static fn (Request $r, array $p): Response => $makePatients()->show($r, $p));
$router->get('/pacientes/{id}/editar', static fn (Request $r, array $p): Response => $makePatients()->edit($r, $p));
$router->post('/pacientes/{id}', static fn (Request $r, array $p): Response => $makePatients()->update($r, $p));
$router->post('/pacientes/{id}/historia', static fn (Request $r, array $p): Response => $makePatients()->updateHistory($r, $p));
$router->post('/pacientes/{id}/consentimiento', static fn (Request $r, array $p): Response => $makePatients()->consent($r, $p));

// ---- Pagos y presupuestos (Fase 2) ------------------------------------
$router->post('/pacientes/{id}/pagos', static fn (Request $r, array $p): Response => $makePayments()->store($r, $p));
$router->post('/pacientes/{id}/pagos/{payment}/eliminar', static fn (Request $r, array $p): Response => $makePayments()->destroy($r, $p));
$router->get('/pagos', static fn (Request $r): Response => $makePayments()->index($r));
$router->get('/pagos/{payment}/recibo', static fn (Request $r, array $p): Response => $makePayments()->receipt($r, $p));
$router->get('/pacientes/{id}/presupuestos', static fn (Request $r, array $p): Response => $makePlans()->index($r, $p));
$router->get('/pacientes/{id}/presupuestos/nuevo', static fn (Request $r, array $p): Response => $makePlans()->create($r, $p));
$router->post('/pacientes/{id}/presupuestos', static fn (Request $r, array $p): Response => $makePlans()->store($r, $p));
$router->get('/pacientes/{id}/presupuestos/{plan}/editar', static fn (Request $r, array $p): Response => $makePlans()->edit($r, $p));
$router->post('/pacientes/{id}/presupuestos/{plan}', static fn (Request $r, array $p): Response => $makePlans()->update($r, $p));
$router->post('/pacientes/{id}/presupuestos/{plan}/estatus', static fn (Request $r, array $p): Response => $makePlans()->status($r, $p));
$router->post('/pacientes/{id}/presupuestos/{plan}/eliminar', static fn (Request $r, array $p): Response => $makePlans()->destroy($r, $p));
$router->post('/pacientes/{id}/archivos', static fn (Request $r, array $p): Response => $makeAttachments()->store($r, $p));
$router->get('/pacientes/{id}/archivos/{file}', static fn (Request $r, array $p): Response => $makeAttachments()->download($r, $p));
$router->post('/pacientes/{id}/archivos/{file}/eliminar', static fn (Request $r, array $p): Response => $makeAttachments()->destroy($r, $p));
$router->post('/pacientes/{id}/eliminar', static fn (Request $r, array $p): Response => $makePatients()->destroy($r, $p));

$router->get('/dentistas', static fn (Request $r): Response => $makeProviders()->index($r));
$router->get('/dentistas/nuevo', static fn (Request $r): Response => $makeProviders()->create($r));
$router->post('/dentistas', static fn (Request $r): Response => $makeProviders()->store($r));
$router->get('/dentistas/{id}/editar', static fn (Request $r, array $p): Response => $makeProviders()->edit($r, $p));
$router->post('/dentistas/{id}', static fn (Request $r, array $p): Response => $makeProviders()->update($r, $p));
$router->post('/dentistas/{id}/toggle', static fn (Request $r, array $p): Response => $makeProviders()->toggle($r, $p));

$router->get('/sillones', static fn (Request $r): Response => $makeChairs()->index($r));
$router->get('/sillones/nuevo', static fn (Request $r): Response => $makeChairs()->create($r));
$router->post('/sillones', static fn (Request $r): Response => $makeChairs()->store($r));
$router->get('/sillones/{id}/editar', static fn (Request $r, array $p): Response => $makeChairs()->edit($r, $p));
$router->post('/sillones/{id}', static fn (Request $r, array $p): Response => $makeChairs()->update($r, $p));
$router->post('/sillones/{id}/eliminar', static fn (Request $r, array $p): Response => $makeChairs()->destroy($r, $p));

$router->get('/procedimientos', static fn (Request $r): Response => $makeProcedures()->index($r));
$router->get('/procedimientos/nuevo', static fn (Request $r): Response => $makeProcedures()->create($r));
$router->post('/procedimientos', static fn (Request $r): Response => $makeProcedures()->store($r));
$router->get('/procedimientos/{id}/editar', static fn (Request $r, array $p): Response => $makeProcedures()->edit($r, $p));
$router->post('/procedimientos/{id}', static fn (Request $r, array $p): Response => $makeProcedures()->update($r, $p));
$router->post('/procedimientos/{id}/toggle', static fn (Request $r, array $p): Response => $makeProcedures()->toggle($r, $p));

$router->get('/usuarios', static fn (Request $r): Response => $makeUsers()->index($r));
$router->get('/usuarios/nuevo', static fn (Request $r): Response => $makeUsers()->create($r));
$router->post('/usuarios', static fn (Request $r): Response => $makeUsers()->store($r));
$router->get('/usuarios/{id}/editar', static fn (Request $r, array $p): Response => $makeUsers()->edit($r, $p));
$router->post('/usuarios/{id}', static fn (Request $r, array $p): Response => $makeUsers()->update($r, $p));
$router->post('/usuarios/{id}/toggle', static fn (Request $r, array $p): Response => $makeUsers()->toggle($r, $p));

$router->get('/configuracion', static fn (Request $r): Response => $makeSettings()->index($r));
$router->get('/configuracion/accesibilidad', static fn (Request $r): Response => $makeSettings()->accessibility($r));
$router->post('/configuracion/horario', static fn (Request $r): Response => $makeSettings()->updateHours($r));
$router->post('/configuracion/reglamento', static fn (Request $r): Response => $makeSettings()->updateRules($r));
$router->post('/configuracion/privacidad', static fn (Request $r): Response => $makeSettings()->updatePrivacy($r));
$router->post('/configuracion/anticipo', static fn (Request $r): Response => $makeSettings()->updateDepositPolicy($r));
$router->post('/configuracion/plantilla', static fn (Request $r): Response => $makeSettings()->updateTemplate($r));
$router->post('/configuracion/recordatorio', static fn (Request $r): Response => $makeSettings()->updateReminder($r));
$router->post('/configuracion/bloqueos', static fn (Request $r): Response => $makeSettings()->storeBlock($r));
$router->post('/configuracion/bloqueos/{id}/eliminar', static fn (Request $r, array $p): Response => $makeSettings()->destroyBlock($r, $p));
$router->post('/configuracion/bloqueos/{id}', static fn (Request $r, array $p): Response => $makeSettings()->updateBlock($r, $p));
$router->post('/configuracion/categorias', static fn (Request $r): Response => $makeSettings()->storeCategory($r));
$router->post('/configuracion/categorias/{id}', static fn (Request $r, array $p): Response => $makeSettings()->updateCategory($r, $p));
$router->post('/configuracion/categorias/{id}/eliminar', static fn (Request $r, array $p): Response => $makeSettings()->destroyCategory($r, $p));
$router->post('/configuracion/memoria-bd', static fn (Request $r): Response => $makeSettings()->updateStorageLimit($r));

// ---- Bitácora de auditoría (solo admin) -------------------------------
$router->get('/bitacora', static fn (Request $r): Response => $makeAuditLogs()->index($r));
$router->get('/bitacora/documento', static fn (Request $r): Response => $makeAuditLogs()->document($r));
$router->get('/bitacora/exportar', static fn (Request $r): Response => $makeAuditLogs()->exportCsv($r));

// ---- Reportes (Fase 2) ------------------------------------------------
$router->get('/reportes', static fn (Request $r): Response => $makeReports()->index($r));
$router->get('/reportes/ingresos', static fn (Request $r): Response => $makeReports()->income($r));
$router->get('/reportes/pacientes-nuevos', static fn (Request $r): Response => $makeReports()->patients($r));
$router->get('/reportes/tratamientos', static fn (Request $r): Response => $makeReports()->treatments($r));
$router->get('/reportes/asistencia', static fn (Request $r): Response => $makeReports()->attendance($r));

$router->get('/agenda', static fn (Request $r): Response => $makeAppointments()->day($r), 'agenda');
$router->get('/agenda/timeline', static fn (Request $r): Response => $makeAppointments()->timeline($r));
$router->get('/agenda/semana', static fn (Request $r): Response => $makeAppointments()->week($r));
$router->get('/agenda/series/nueva', static fn (Request $r): Response => $makeSeries()->create($r));
$router->post('/agenda/series', static fn (Request $r): Response => $makeSeries()->store($r));
$router->get('/agenda/citas/nueva', static fn (Request $r): Response => $makeAppointments()->create($r));
$router->post('/agenda/citas', static fn (Request $r): Response => $makeAppointments()->store($r));
$router->post('/agenda/bloqueos', static fn (Request $r): Response => $makeAppointments()->storeBlock($r));
$router->post('/agenda/bloqueos/liberar-tramo', static fn (Request $r): Response => $makeAppointments()->releaseSlot($r));
$router->post('/agenda/bloqueos/{id}/eliminar', static fn (Request $r, array $p): Response => $makeAppointments()->destroyBlock($r, $p));
// {id} después de las rutas estáticas: el router toma la primera coincidencia.
$router->get('/agenda/citas/{id}', static fn (Request $r, array $p): Response => $makeAppointments()->show($r, $p));
$router->post('/agenda/citas/{id}/estatus', static fn (Request $r, array $p): Response => $makeAppointments()->status($r, $p));
$router->post('/agenda/citas/{id}/reprogramar', static fn (Request $r, array $p): Response => $makeAppointments()->reschedule($r, $p));
$router->post('/agenda/citas/{id}/notas', static fn (Request $r, array $p): Response => $makeAppointments()->addNote($r, $p));

// ---- Recordatorios (Fase 1) ------------------------------------------
$router->get('/recordatorios', static fn (Request $r): Response => $makeReminders()->index($r));
$router->post('/recordatorios/{id}/abrir', static fn (Request $r, array $p): Response => $makeReminders()->send($r, $p));
$router->post('/recordatorios/{id}/responder', static fn (Request $r, array $p): Response => $makeReminders()->respond($r, $p));
$router->post('/recordatorios/whatsapp/{id}/borrar', static fn (Request $r, array $p): Response => $makeReminders()->dismissWhatsapp($r, $p));

// ---- API externa para automatización (n8n + WAHA + Gemini) -----------
$router->get('/api/reminders/due', static fn (Request $r): Response => $makeReminderApi()->due($r));
$router->post('/api/reminders/status', static fn (Request $r): Response => $makeReminderApi()->updateStatus($r));
$router->get('/api/bot/context', static fn (Request $r): Response => $makeBotApi()->context($r));
$router->get('/api/bot/availability', static fn (Request $r): Response => $makeBotApi()->availability($r));
$router->post('/api/bot/request', static fn (Request $r): Response => $makeBotApi()->createRequest($r));
$router->post('/api/bot/appointment-action', static fn (Request $r): Response => $makeBotApi()->appointmentAction($r));

$request = Request::fromGlobals();

try {
    $match = $router->dispatch($request->method(), $request->path());
    $response = ($match['handler'])($request, $match['params']);
} catch (NotFoundException) {
    $response = Response::html(View::render('errors/404', ['title' => 'No encontrado']), 404);
} catch (MethodNotAllowedException) {
    $response = Response::text('Método no permitido.', 405);
} catch (Throwable $e) {
    @mkdir($root . '/storage/logs', 0775, true);
    @file_put_contents(
        $root . '/storage/logs/app.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL,
        FILE_APPEND
    );

    // MySQL caído es el fallo más común (reinicio/suspensión): se explica
    // en vez del genérico "Error interno del servidor".
    $msg = strtolower($e->getMessage());
    $isDb = $e instanceof PDOException
        || str_contains($msg, 'sqlstate')
        || str_contains($msg, 'server has gone')
        || str_contains($msg, 'connection');

    $response = $isDb
        ? Response::html(View::render('errors/db', ['title' => 'Sin conexión con la base de datos']), 503)
        : Response::text('Error interno del servidor.', 500);
}

$response->send();
