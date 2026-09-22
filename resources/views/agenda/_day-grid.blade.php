@php
    $dayStart = $open['start'];
    $dayEnd = $open['end'];
    $totalMinutes = max(240, $dayStart->diffInMinutes($dayEnd));
    $ppm = 1.0; // píxeles por minuto
    $totalHeight = $totalMinutes * $ppm;
    $dayStartMins = $dayStart->format('G') * 60 + $dayStart->format('i');
@endphp

<div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-night-card">
    <!-- Cabecera de dentistas -->
    <div class="flex min-w-[800px] border-b border-gray-200 dark:border-white/10">
        <div class="w-14 shrink-0 border-r border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-night-elevated"></div>
        @forelse ($providers as $provider)
            <div class="flex-1 border-r border-gray-200 bg-navy px-2 py-2 last:border-r-0">
                <p class="truncate text-sm font-semibold text-white">{{ $provider->name }}</p>
                <p class="truncate text-[11px] text-gold-light">{{ $provider->specialty ?: $provider->type->label() }}</p>
            </div>
        @empty
            <div class="flex-1 py-3 text-center text-sm text-gray-400">Sin dentistas</div>
        @endforelse
    </div>

    <!-- Cuerpo: regla de horas + columnas -->
    <div class="flex min-w-[800px]">
        <div class="relative w-14 shrink-0 border-r border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-night-elevated" style="height: {{ $totalHeight }}px">
            @for ($h = 0; $h < 24; $h++)
                <div class="absolute right-2 text-[11px] font-medium text-gray-500 dark:text-gray-400" style="top: {{ $h * 60 * $ppm - 8 }}px">
                    {{ str_pad($h, 2, '0', STR_PAD_LEFT) }}:00
                </div>
            @endfor
        </div>

        @forelse ($providers as $provider)
            <div class="relative flex-1 border-r border-gray-200 last:border-r-0 dark:border-white/10" style="height: {{ $totalHeight }}px">
                @for ($h = 0; $h < 24; $h++)
                    <div class="absolute inset-x-0 border-t border-gray-100 dark:border-white/10" style="top: {{ $h * 60 * $ppm }}px; height: {{ 60 * $ppm }}px"></div>
                @endfor

                @foreach ($appointments->get($provider->id, collect()) as $appointment)
                    @php
                        $apptStartMins = $appointment->starts_at->format('G') * 60 + $appointment->starts_at->format('i');
                        $top = max(2, ($apptStartMins - $dayStartMins) * $ppm);
                        $length = max(15, $appointment->starts_at->diffInMinutes($appointment->ends_at));
                        $isScheduled = $appointment->status->is(App\Enums\AppointmentStatus::Scheduled);
                        $colors = match ($appointment->status->value) {
                            'completed' => 'border-green-400 bg-green-50 text-green-900',
                            'in_attention' => 'border-amber-400 bg-amber-50 text-amber-900',
                            'confirmed' => 'border-blue-300 bg-blue-50 text-blue-900',
                            'rescheduled' => 'border-purple-300 bg-purple-50 text-purple-900',
                            default => 'border-gold bg-navy text-white',
                        };
                    @endphp
                    <a href="{{ route('appointments.edit', $appointment) }}"
                       class="absolute left-1 right-1 z-10 flex flex-col justify-between rounded-md border-l-4 {{ $colors }} px-2 py-1 shadow-sm transition hover:shadow-md active:scale-[0.98]"
                       style="top: {{ $top }}px; height: {{ max(40, $length * $ppm) }}px">
                        <div class="flex items-center justify-between gap-1">
                            <span class="truncate text-xs font-semibold">{{ $appointment->patient?->full_name ?: 'Sin paciente' }}</span>
                            <span class="shrink-0 text-[10px] {{ $isScheduled ? 'text-gold-light' : 'text-gray-500 dark:text-gray-400' }}">{{ $appointment->starts_at->format('H:i') }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-1">
                            <span class="truncate text-[10px] opacity-80">
                                {{ $appointment->procedures->pluck('name')->take(2)->join(', ') ?: 'Consulta' }}
                            </span>
                            <span class="shrink-0 rounded px-1 text-[9px] font-semibold uppercase {{ $isScheduled ? 'bg-gold text-navy' : 'bg-black/5 text-gray-700 dark:text-gray-200' }}">{{ mb_substr($appointment->status->label(), 0, 9) }}</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @empty
            <div class="flex flex-1 items-center justify-center py-20 text-gray-400">
                No hay dentistas activos en este consultorio.
            </div>
        @endforelse
    </div>
</div>

<p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
    Toca cualquier cita para verla o reprogramarla.
</p>