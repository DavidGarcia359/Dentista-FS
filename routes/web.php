<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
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
    // Fase 1: Agenda
    Route::get('/agenda', fn () => view('modulo-en-construccion', ['modulo' => 'Agenda', 'fase' => 'Fase 1']))
        ->middleware('can:view.appointments')
        ->name('appointments.index');

    // Fase 1: Recordatorios
    Route::get('/recordatorios', fn () => view('modulo-en-construccion', ['modulo' => 'Recordatorios', 'fase' => 'Fase 1']))
        ->middleware('can:view.reminders')
        ->name('reminders.index');

    // Fase 2: Pacientes / expedientes (la asistente solo ve datos de contacto)
    Route::get('/pacientes', function () {
        abort_unless(
            auth()->user()->hasPermission('view.patients') || auth()->user()->hasPermission('view.patients.contact'),
            403
        );

        return view('modulo-en-construccion', ['modulo' => 'Pacientes', 'fase' => 'Fase 2']);
    })
        ->name('patients.index');

    // Fase 2: Reportes
    Route::get('/reportes', fn () => view('modulo-en-construccion', ['modulo' => 'Reportes', 'fase' => 'Fase 2']))
        ->middleware('can:view.reports')
        ->name('reports.index');

    // Fase 2: Usuarios (solo administrador)
    Route::get('/usuarios', fn () => view('modulo-en-construccion', ['modulo' => 'Usuarios', 'fase' => 'Fase 2']))
        ->middleware('can:manage.users')
        ->name('users.index');

    // Fase 1/2: Configuración (solo administrador)
    Route::get('/configuracion', fn () => view('modulo-en-construccion', ['modulo' => 'Configuración', 'fase' => 'Fase 1']))
        ->middleware('can:manage.settings')
        ->name('settings.index');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
