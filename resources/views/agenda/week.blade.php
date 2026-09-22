<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy">Agenda de la semana</h2>
                <p class="text-sm text-gray-500">Semana del {{ $days->first()->format('d/m/Y') }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('appointments.week', ['fecha' => $days->first()->copy()->subWeek()->format('Y-m-d')]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold">&larr; Anterior</a>

                <a href="{{ route('appointments.week', ['fecha' => now()->format('Y-m-d')]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold">Esta semana</a>

                <a href="{{ route('appointments.week', ['fecha' => $days->last()->copy()->addWeek()->format('Y-m-d')]) }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold">Siguiente &rarr;</a>

                <a href="{{ route('appointments.index', ['fecha' => $days->first()->format('Y-m-d')]) }}"
                   class="rounded-lg bg-navy px-3 py-2 text-sm font-medium text-white transition hover:opacity-90">Día</a>

                <a href="{{ route('availability.index') }}"
                   class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold">Buscar huecos</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="grid min-w-[900px] grid-cols-7 divide-x divide-gray-200">
                    @foreach ($days as $day)
                        @php
                            $isToday = $day->isToday();
                            $dayAppointments = $appointments->get($day->format('Y-m-d'), collect());
                        @endphp
                        <div class="min-h-[420px]">
                            <div class="border-b border-gray-200 px-2 py-2 {{ $isToday ? 'bg-gold/20' : 'bg-gray-50' }}">
                                <p class="text-xs font-semibold {{ $isToday ? 'text-navy' : 'text-gray-600' }}">{{ ucfirst($day->isoFormat('dddd')) }}</p>
                                <p class="text-sm font-bold {{ $isToday ? 'text-navy' : 'text-gray-500' }}">{{ $day->format('d M') }}</p>
                            </div>

                            <div class="space-y-2 p-2">
                                @forelse ($dayAppointments as $appointment)
                                    <a href="{{ route('appointments.edit', $appointment) }}"
                                       class="block rounded-md border-l-4 border-navy bg-navy px-2 py-2 text-white transition hover:opacity-90 active:scale-[0.98]">
                                        <p class="truncate text-xs font-semibold">{{ $appointment->patient?->full_name ?: 'Sin paciente' }}</p>
                                        <p class="text-[11px] text-gold-light">
                                            {{ $appointment->starts_at->format('H:i') }} · {{ $appointment->provider?->name }}
                                        </p>
                                        <p class="text-[10px] text-white/70">{{ $appointment->status->label() }}</p>
                                    </a>
                                @empty
                                    <p class="py-6 text-center text-xs text-gray-300">—</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-app-layout>