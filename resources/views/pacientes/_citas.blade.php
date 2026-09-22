<div class="card p-4">
    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Citas del paciente</h3>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-white/5">
            <thead class="text-left text-xs uppercase tracking-wide text-gray-400">
                <tr>
                    <th class="py-2">Fecha y hora</th>
                    <th class="py-2">Dentista</th>
                    <th class="py-2">Procedimientos</th>
                    <th class="py-2">Estatus</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($patient->appointments as $appointment)
                    <tr class="transition hover:bg-gold/5 dark:hover:bg-white/5">
                        <td class="py-2.5">
                            @can('manage.appointments')
                                <a href="{{ route('appointments.edit', $appointment) }}" class="font-medium text-navy hover:underline dark:text-white">
                                    {{ $appointment->starts_at->format('d/m/Y H:i') }}
                                </a>
                            @else
                                {{ $appointment->starts_at->format('d/m/Y H:i') }}
                            @endcan
                        </td>
                        <td class="py-2.5 text-gray-600 dark:text-gray-300">{{ $appointment->provider?->name }}</td>
                        <td class="py-2.5 text-gray-600 dark:text-gray-300">{{ $appointment->procedures->pluck('name')->take(2)->join(', ') ?: '—' }}</td>
                        <td class="py-2.5">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ match ($appointment->status->value) {
                                'completed' => 'bg-green-100 text-green-700',
                                'cancelled' => 'bg-red-100 text-red-600',
                                'no_show' => 'bg-gray-100 text-gray-500',
                                'in_attention' => 'bg-amber-100 text-amber-700',
                                default => 'bg-blue-100 text-blue-700',
                            } }}">{{ $appointment->status->label() }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8 text-center text-gray-400">Sin citas registradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>