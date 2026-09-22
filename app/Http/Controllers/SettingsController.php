<?php

namespace App\Http\Controllers;

use App\Enums\ProviderBlockType;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Models\ProviderBlock;
use App\Models\Setting;
use App\Services\ScheduleService;
use App\Support\Dates;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Configuración del consultorio: horario de atención, regla y plantilla de
 * recordatorios, y bloqueos de agenda (vacaciones/festivos/ausencias).
 */
class SettingsController extends Controller
{
    public function index(): View
    {
        $this->authorize('manage.settings');

        $days = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

        $businessHours = app(ScheduleService::class)->businessHours();

        $providers = Provider::orderBy('name')->get();
        $blocks = ProviderBlock::query()->with('provider')->orderBy('starts_at')->get();

        return view('configuracion.index', compact('days', 'businessHours', 'providers', 'blocks'));
    }

    public function updateHours(Request $request): RedirectResponse
    {
        $this->authorize('manage.settings');

        $days = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
        $hours = [];

        foreach ($days as $day) {
            if ($request->boolean('closed_'.$day)) {
                $hours[$day] = null;
                continue;
            }

            $open = $request->input('open_'.$day, '09:00');
            $close = $request->input('close_'.$day, '18:00');

            if (! $this->validTime($open) || ! $this->validTime($close) || $open >= $close) {
                return back()
                    ->withErrors(['horario' => "Horario inválido para $day: la apertura debe ser antes del cierre."])
                    ->withInput();
            }

            $hours[$day] = ['v' => $open, 'c' => $close];
        }

        Setting::updateOrCreate(['key' => 'business_hours'], ['value' => json_encode($hours, JSON_UNESCAPED_UNICODE)]);

        AuditLog::log('settings.business_hours_updated', new Setting(['key' => 'business_hours']), ['days' => count(array_filter($hours))]);

        return back()->with('success', 'Horario de atención actualizado.');
    }

    public function updateReminders(Request $request): RedirectResponse
    {
        $this->authorize('manage.settings');

        $request->validate([
            'reminder_template' => ['required', 'string', 'max:1000'],
            'appointment_policy' => ['nullable', 'string', 'max:2000'],
        ]);

        Setting::updateOrCreate(['key' => 'reminder_template'], ['value' => $request->input('reminder_template')]);
        Setting::updateOrCreate(['key' => 'appointment_policy'], ['value' => $request->input('appointment_policy')]);

        AuditLog::log('settings.reminders_updated', new Setting(['key' => 'reminder_template']));

        return back()->with('success', 'Recordatorios actualizados.');
    }

    public function storeBlock(Request $request): RedirectResponse
    {
        $this->authorize('manage.settings');

        $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'type' => ['required', 'in:vacation,holiday,absence'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $start = $this->atMinute($request->input('fecha_desde'), $request->input('hora_desde', '09:00'));
        $end = $this->atMinute($request->input('fecha_hasta'), $request->input('hora_hasta', '18:00'));

        if (! $start || ! $end || $end <= $start) {
            return back()->withErrors(['fecha' => 'El bloqueo debe tener fecha fin mayor a la fecha inicio.'])->withInput();
        }

        $block = ProviderBlock::create([
            'provider_id' => $request->input('provider_id') ?: null,
            'starts_at' => $start,
            'ends_at' => $end,
            'type' => $request->input('type'),
            'reason' => $request->input('reason'),
        ]);

        AuditLog::log('provider_block.created', $block);

        return back()->with('success', 'Bloqueo de agenda registrado.');
    }

    public function destroyBlock(ProviderBlock $block): RedirectResponse
    {
        $this->authorize('manage.settings');

        AuditLog::log('provider_block.deleted', $block);
        $block->delete();

        return back()->with('success', 'Bloqueo eliminado.');
    }

    protected function validTime(string $time): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
    }

    protected function atMinute(?string $date, string $time): ?Carbon
    {
        if (! $date) {
            return null;
        }

        return Dates::date($date)->setTimeFromTimeString($time);
    }
}