<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Agenda del día</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $date->isoFormat('dddd D \\de MMMM \\de YYYY') }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('appointments.index', ['fecha' => $date->copy()->subDay()->format('Y-m-d')]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">&larr; Ayer</a>

                <form method="GET" action="{{ route('appointments.index') }}" class="flex items-center gap-2">
                    <input type="date" name="fecha" value="{{ $date->format('Y-m-d') }}"
                           class="rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    <button type="submit" class="rounded-lg bg-navy px-3 py-2 text-sm font-medium text-white transition hover:opacity-90">Ir</button>
                </form>

                <a href="{{ route('appointments.index', ['fecha' => $date->copy()->addDay()->format('Y-m-d')]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Mañana &rarr;</a>

                <a href="{{ route('appointments.week', ['fecha' => $date->format('Y-m-d')]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Semana</a>

                <a href="{{ route('availability.index') }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">Buscar huecos</a>

                @can('manage.appointments')
                    <a href="{{ route('appointments.create', ['fecha' => $date->format('Y-m-d')]) }}"
                       class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-navy transition hover:bg-gold-dark">+ Nueva cita</a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if ($closed)
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-6 text-center">
                    <p class="font-semibold text-amber-800">El consultorio está cerrado este día.</p>
                    <p class="text-sm text-amber-700">Ajusta el horario en Configuración &rarr; Horario de atención.</p>
                </div>
            @else
                @include('agenda._day-grid', ['open' => $open, 'providers' => $providers, 'appointments' => $appointments])
            @endif
        </div>
    </div>
</x-app-layout>