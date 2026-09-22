<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TreatmentPlanController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas autenticadas del sistema Dental FS
|--------------------------------------------------------------------------
*/

Route::redirect('/', '/dashboard');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'can:view.dashboard'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    // ---- Agenda (Fase 1) -------------------------------------------------
    Route::get('/agenda', [AppointmentController::class, 'day'])
        ->middleware('can:view.appointments')
        ->name('appointments.index');

    Route::get('/agenda/semana', [AppointmentController::class, 'week'])
        ->middleware('can:view.appointments')
        ->name('appointments.week');

    Route::get('/agenda/disponibilidad', [AvailabilityController::class, 'search'])
        ->middleware('can:view.appointments')
        ->name('availability.index');

    Route::get('/agenda/citas/nueva', [AppointmentController::class, 'create'])
        ->middleware('can:manage.appointments')
        ->name('appointments.create');

    Route::post('/agenda/citas', [AppointmentController::class, 'store'])
        ->middleware('can:manage.appointments')
        ->name('appointments.store');

    Route::get('/agenda/citas/{appointment}', [AppointmentController::class, 'edit'])
        ->middleware('can:manage.appointments')
        ->name('appointments.edit');

    Route::patch('/agenda/citas/{appointment}', [AppointmentController::class, 'update'])
        ->middleware('can:manage.appointments')
        ->name('appointments.update');

    Route::post('/agenda/citas/{appointment}/estatus', [AppointmentController::class, 'status'])
        ->middleware('can:manage.appointments')
        ->name('appointments.status');

    Route::get('/agenda/citas/{appointment}/siguiente', [AppointmentController::class, 'nextForm'])
        ->middleware('can:manage.appointments')
        ->name('appointments.next');

    Route::post('/agenda/citas/{appointment}/siguiente', [AppointmentController::class, 'storeNext'])
        ->middleware('can:manage.appointments')
        ->name('appointments.store-next');

    Route::post('/agenda/citas/{appointment}/serie', [AppointmentController::class, 'storeSeries'])
        ->middleware('can:manage.appointments')
        ->name('appointments.series');

    Route::delete('/agenda/citas/{appointment}', [AppointmentController::class, 'destroy'])
        ->middleware('can:manage.appointments')
        ->name('appointments.destroy');

    // ---- Recordatorios (Fase 1) ------------------------------------------
    Route::get('/recordatorios', [ReminderController::class, 'index'])
        ->middleware('can:view.reminders')
        ->name('reminders.index');

    Route::post('/recordatorios/{reminder}/abrir', [ReminderController::class, 'openAndSend'])
        ->middleware('can:manage.reminders')
        ->name('reminders.send');

    Route::post('/recordatorios/{reminder}/responder', [ReminderController::class, 'respond'])
        ->middleware('can:manage.reminders')
        ->name('reminders.respond');

    // ---- Pacientes (Fase 2) ----------------------------------------------
    Route::get('/pacientes', [PatientController::class, 'index'])->name('patients.index');
    Route::get('/pacientes/nuevo', [PatientController::class, 'create'])
        ->middleware('can:manage.patients')->name('patients.create');
    Route::post('/pacientes', [PatientController::class, 'store'])
        ->middleware('can:manage.patients')->name('patients.store');

    Route::get('/pacientes/{patient}', [PatientController::class, 'show'])->name('patients.show');
    Route::get('/pacientes/{patient}/editar', [PatientController::class, 'edit'])
        ->middleware('can:manage.patients')->name('patients.edit');
    Route::patch('/pacientes/{patient}', [PatientController::class, 'update'])
        ->middleware('can:manage.patients')->name('patients.update');
    Route::delete('/pacientes/{patient}', [PatientController::class, 'destroy'])
        ->middleware('can:manage.patients')->name('patients.destroy');

    Route::patch('/pacientes/{patient}/historia', [PatientController::class, 'updateHistory'])
        ->middleware('can:manage.medical_history')->name('patients.history');
    Route::post('/pacientes/{patient}/notas', [PatientController::class, 'storeNote'])
        ->middleware('can:manage.medical_history')->name('patients.notes');

    // ---- Adjuntos (Fase 2) ------------------------------------------------
    Route::post('/pacientes/{patient}/adjuntos', [AttachmentController::class, 'store'])
        ->name('attachments.store');
    Route::get('/adjuntos/{attachment}', [AttachmentController::class, 'stream'])
        ->name('attachments.stream');
    Route::delete('/adjuntos/{attachment}', [AttachmentController::class, 'destroy'])
        ->name('attachments.destroy');

    // ---- Presupuestos (Fase 2) --------------------------------------------
    Route::get('/pacientes/{patient}/presupuestos', [TreatmentPlanController::class, 'index'])
        ->middleware('can:view.presupuestos')->name('plans.index');
    Route::post('/pacientes/{patient}/presupuestos', [TreatmentPlanController::class, 'store'])
        ->middleware('can:manage.presupuestos')->name('plans.store');
    Route::patch('/presupuestos/{plan}', [TreatmentPlanController::class, 'update'])
        ->middleware('can:manage.presupuestos')->name('plans.update');
    Route::post('/presupuestos/{plan}/estatus', [TreatmentPlanController::class, 'status'])
        ->middleware('can:manage.presupuestos')->name('plans.status');
    Route::delete('/presupuestos/{plan}', [TreatmentPlanController::class, 'destroy'])
        ->middleware('can:manage.presupuestos')->name('plans.destroy');

    // ---- Pagos (Fase 2) ---------------------------------------------------
    Route::post('/pacientes/{patient}/pagos', [PaymentController::class, 'store'])
        ->middleware('can:manage.payments')->name('payments.store');
    Route::delete('/pagos/{payment}', [PaymentController::class, 'destroy'])
        ->middleware('can:manage.payments')->name('payments.destroy');

    // ---- Reportes (Fase 2) ------------------------------------------------
    Route::get('/reportes', [ReportController::class, 'index'])
        ->middleware('can:view.reports')->name('reports.index');
    Route::get('/reportes/exportar/{reporte}', [ReportController::class, 'export'])
        ->middleware('can:view.reports')->name('reports.export');

    // ---- Configuración (Fase 1/2) ----------------------------------------
    Route::get('/configuracion', [SettingsController::class, 'index'])
        ->middleware('can:manage.settings')->name('settings.index');
    Route::post('/configuracion/horario', [SettingsController::class, 'updateHours'])
        ->middleware('can:manage.settings')->name('settings.hours');
    Route::post('/configuracion/recordatorios', [SettingsController::class, 'updateReminders'])
        ->middleware('can:manage.settings')->name('settings.reminders');
    Route::post('/configuracion/bloqueos', [SettingsController::class, 'storeBlock'])
        ->middleware('can:manage.settings')->name('settings.blocks.store');
    Route::delete('/configuracion/bloqueos/{block}', [SettingsController::class, 'destroyBlock'])
        ->middleware('can:manage.settings')->name('settings.blocks.destroy');

    // ---- Usuarios (Fase 3) ------------------------------------------------
    Route::get('/usuarios', [UserController::class, 'index'])
        ->middleware('can:manage.users')
        ->name('users.index');
    Route::get('/usuarios/nuevo', [UserController::class, 'create'])
        ->middleware('can:manage.users')
        ->name('users.create');
    Route::post('/usuarios', [UserController::class, 'store'])
        ->middleware('can:manage.users')
        ->name('users.store');
    Route::get('/usuarios/{user}/editar', [UserController::class, 'edit'])
        ->middleware('can:manage.users')
        ->name('users.edit');
    Route::patch('/usuarios/{user}', [UserController::class, 'update'])
        ->middleware('can:manage.users')
        ->name('users.update');
    Route::post('/usuarios/{user}/alternar', [UserController::class, 'toggle'])
        ->middleware('can:manage.users')
        ->name('users.toggle');

    // ---- Perfil -----------------------------------------------------------
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';