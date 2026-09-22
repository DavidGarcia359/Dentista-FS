<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Pacientes</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $patients->total() }} registrado(s)</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('patients.index') }}" class="flex items-center gap-2">
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o teléfono"
                           class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    <button type="submit" class="rounded-lg bg-navy px-4 py-2 text-sm font-medium text-white transition hover:opacity-90">Buscar</button>
                </form>

                @can('manage.patients')
                    <a href="{{ route('patients.create') }}" class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                        + Nuevo paciente
                    </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-night-card">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/5">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500 dark:bg-night-elevated dark:text-gray-400">
                            <tr>
                                <th class="px-4 py-3">Nombre</th>
                                <th class="px-4 py-3">Teléfono</th>
                                <th class="px-4 py-3">Referido por</th>
                                <th class="px-4 py-3">Citas</th>
                                @if ($canClinical)
                                    <th class="px-4 py-3">Pagado</th>
                                @endif
                                <th class="px-4 py-3 text-right">Expediente</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @forelse ($patients as $patient)
                                <tr class="transition hover:bg-gold/5 dark:hover:bg-white/5">
                                    <td class="px-4 py-3 font-semibold text-navy dark:text-white">{{ $patient->full_name }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ preg_replace('/(\d{2})(\d{3})(\d{4})/', '+52 $1 $2 $3', (string) $patient->phone) }}</td>
                                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $patient->referred_by ?: '—' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $patient->appointments_count }}</td>
                                    @if ($canClinical)
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                            @if ($patient->payments_count > 0)
                                                ${{ number_format($patient->paidAmount(), 2) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('patients.show', $patient) }}"
                                           class="inline-block rounded-lg bg-navy px-3 py-1.5 text-xs font-semibold text-white transition hover:opacity-90">
                                            Ver {{ $canClinical ? 'expediente' : 'datos' }}
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center text-gray-400">
                                        No se encontraron pacientes.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">{{ $patients->links() }}</div>
        </div>
    </div>
</x-app-layout>