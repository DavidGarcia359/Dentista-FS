@php
    use App\Support\Money;
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Reportes</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">Solo el administrador puede consultarlos.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <form method="GET" action="{{ route('reports.index') }}" class="card mb-6 flex flex-wrap items-end gap-3 p-4">
                <div>
                    <x-input-label value="Desde" />
                    <input type="date" name="desde" value="{{ $from->format('Y-m-d') }}"
                           class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>
                <div>
                    <x-input-label value="Hasta" />
                    <input type="date" name="hasta" value="{{ $to->format('Y-m-d') }}"
                           class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>
                <button type="submit" class="rounded-lg bg-navy px-5 py-2 text-sm font-medium text-white transition hover:opacity-90">Aplicar</button>
            </form>

            <div class="grid gap-4 md:grid-cols-2">
                <!-- Ingresos -->
                <div class="card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Ingresos del periodo</h3>
                        <a href="{{ route('reports.export', ['reporte' => 'income', 'desde' => $from->format('d/m/Y'), 'hasta' => $to->format('d/m/Y')]) }}"
                           class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">CSV</a>
                    </div>

                    <p class="mt-2 text-2xl font-bold text-navy dark:text-white">{{ Money::format($reports['income']['total']) }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $reports['income']['count'] }} pago(s) registrados</p>

                    <div class="mt-3 space-y-1 text-sm">
                        @foreach ($reports['income']['byMethod'] as $method => $data)
                            <div class="flex justify-between">
                                <span class="text-gray-500 dark:text-gray-400">{{ \App\Enums\PaymentMethod::from($method)->label() }}</span>
                                <span class="font-medium text-navy dark:text-white">{{ Money::format($data['total']) }} <span class="text-xs text-gray-400">({{ $data['count'] }})</span></span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Pacientes nuevos -->
                <div class="card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Pacientes nuevos por fuente</h3>
                        <a href="{{ route('reports.export', ['reporte' => 'sources', 'desde' => $from->format('d/m/Y'), 'hasta' => $to->format('d/m/Y')]) }}"
                           class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">CSV</a>
                    </div>

                    <div class="mt-3 space-y-1 text-sm">
                        @forelse ($reports['sources'] as $source => $count)
                            <div class="flex justify-between">
                                <span class="text-gray-500 dark:text-gray-400">{{ $source }}</span>
                                <span class="font-medium text-navy dark:text-white">{{ $count }}</span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-400">Sin pacientes nuevos en el periodo.</p>
                        @endforelse
                    </div>
                </div>

                <!-- Tratamientos más solicitados -->
                <div class="card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Tratamientos más solicitados</h3>
                        <a href="{{ route('reports.export', ['reporte' => 'procedures', 'desde' => $from->format('d/m/Y'), 'hasta' => $to->format('d/m/Y')]) }}"
                           class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">CSV</a>
                    </div>

                    <div class="mt-3 space-y-1 text-sm">
                        @forelse ($reports['procedures'] as $row)
                            <div class="flex justify-between">
                                <span class="text-gray-500 dark:text-gray-400">{{ $row->name }}</span>
                                <span class="font-medium text-navy dark:text-white">{{ $row->total }} cita(s)</span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-400">Sin datos en el periodo.</p>
                        @endforelse
                    </div>
                </div>

                <!-- Precio cobrado vs base -->
                <div class="card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Precio cobrado vs base (firma)</h3>
                        <a href="{{ route('reports.export', ['reporte' => 'pricing']) }}"
                           class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">CSV</a>
                    </div>

                    <div class="mt-3 space-y-1 text-sm">
                        @forelse ($reports['pricing'] as $row)
                            <div class="flex justify-between gap-2">
                                <span class="truncate text-gray-500 dark:text-gray-400">{{ $row['name'] }}</span>
                                <span class="font-medium {{ $row['diferencia'] >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                    ${{ number_format($row['cobrado'], 2) }} vs ${{ number_format($row['base'], 2) }}
                                </span>
                            </div>
                        @empty
                            <p class="text-sm text-gray-400">Sin presupuestos aceptados.</p>
                        @endforelse
                    </div>
                </div>

                <!-- Asistencia -->
                <div class="card p-4 md:col-span-2">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Asistencia y cancelaciones</h3>
                        <a href="{{ route('reports.export', ['reporte' => 'attendance', 'desde' => $from->format('d/m/Y'), 'hasta' => $to->format('d/m/Y')]) }}"
                           class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">CSV</a>
                    </div>

                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($reports['attendance'] as $row)
                            <div class="rounded-lg border border-gray-200 p-3 text-center dark:border-white/10">
                                <p class="text-2xl font-bold text-navy dark:text-white">{{ $row['count'] }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $row['label'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>