<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Buscar disponibilidad</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">Encuentra huecos libres y agenda en 1-2 toques.</p>
            </div>
            <a href="{{ route('appointments.index') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                &larr; Volver a la agenda
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <form method="GET" action="{{ route('availability.index') }}" class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <x-input-label for="dentista" value="Dentista" />
                    <select id="dentista" name="dentista" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        <option value="0" @selected($filters['dentista'] === 0)>Cualquiera</option>
                        @foreach ($providers as $provider)
                            <option value="{{ $provider->id }}" @selected($filters['dentista'] === (int) $provider->id)>{{ $provider->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label for="procedimiento" value="Procedimiento (tipo de cita)" />
                    <select id="procedimiento" name="procedimiento" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        <option value="0" @selected($filters['procedimiento'] === 0)>Consulta general (30 min)</option>
                        @foreach ($procedures as $procedure)
                            <option value="{{ $procedure->id }}" @selected($filters['procedimiento'] === (int) $procedure->id)>
                                {{ $procedure->name }} ({{ $procedure->default_duration_minutes }} min)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label for="desde" value="Desde" />
                    <input type="date" id="desde" name="desde"
                           value="{{ $filters['desde'] }}"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>

                <div>
                    <x-input-label for="hasta" value="Hasta" />
                    <input type="date" id="hasta" name="hasta"
                           value="{{ $filters['hasta'] }}"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>

                <div class="flex items-end">
                    <button type="submit" class="w-full rounded-lg bg-navy px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">
                        Buscar huecos
                    </button>
                </div>
            </form>

            @if ($slots->count())
                <h3 class="mt-6 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    {{ $slots->count() }} hueco(s) libre(s)
                </h3>

                <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($slots as $slot)
                        <a href="{{ route('appointments.create', [
                            'fecha' => $slot['start']->format('Y-m-d'),
                            'hora' => $slot['start']->format('H:i'),
                            'dentista' => $slot['provider_id'],
                            'procedimiento' => $filters['procedimiento'],
                            'duracion' => $slot['end']->diffInMinutes($slot['start']),
                        ]) }}"
                           class="card flex items-center justify-between p-3 transition hover:border-gold hover:shadow-md active:scale-[0.98]">
                            <div>
                                <p class="text-sm font-semibold text-navy dark:text-white">{{ $slot['start']->format('d/m/Y') }}</p>
                                <p class="text-sm font-bold text-gold">{{ $slot['start']->format('H:i') }} – {{ $slot['end']->format('H:i') }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $slot['provider_name'] }}</p>
                            </div>
                            <span class="rounded-full bg-gold/20 px-3 py-1 text-xs font-semibold text-navy">Agendar</span>
                        </a>
                    @endforeach
                </div>
            @elseif ($request->hasAny(['dentista', 'procedimiento']))
                <p class="mt-6 rounded-lg border border-gray-200 bg-white px-4 py-6 text-center text-sm text-gray-500 dark:border-white/10 dark:bg-night-card dark:text-gray-400">
                    No se encontraron huecos en el rango seleccionado. Prueba ampliar la búsqueda.
                </p>
            @endif
        </div>
    </div>
</x-app-layout>