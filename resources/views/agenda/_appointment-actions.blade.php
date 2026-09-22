@php
    use App\Enums\AppointmentStatus;
    $isCompleted = $appointment->status->is(AppointmentStatus::Completed);
@endphp

<div class="mt-6 grid gap-4 md:grid-cols-2">
    <!-- Cambio de estatus -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Estatus</h3>

        <form method="POST" action="{{ route('appointments.status', $appointment) }}" class="space-y-3">
            @csrf
            <select name="new_status" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                @foreach ([AppointmentStatus::Confirmed, AppointmentStatus::InAttention, AppointmentStatus::Completed, AppointmentStatus::Cancelled, AppointmentStatus::NoShow] as $status)
                    <option value="{{ $status->value }}" @selected($appointment->status->is($status))>{{ $status->label() }}</option>
                @endforeach
            </select>
            <input type="text" name="notes" placeholder="Motivo (opcional)"
                   class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
            <button type="submit" class="w-full rounded-lg bg-navy px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">
                Aplicar estatus
            </button>
        </form>

        <div class="mt-4 border-t border-gray-200 pt-3 dark:border-white/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Historial</p>
            <ol class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                @forelse ($appointment->statusHistory as $event)
                    <li>
                        <span class="font-medium">{{ $event->created_at->format('d/m H:i') }}</span>
                        → {{ $event->to_status?->label() }}
                        @if ($event->notes)<span class="text-gray-400">({{ $event->notes }})</span>@endif
                    </li>
                @empty
                    <li>Sin cambios registrados.</li>
                @endforelse
            </ol>
        </div>
    </div>

    <!-- Acciones rápidas -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Acciones</h3>
        <div class="space-y-2">
            @if ($isCompleted)
                <a href="{{ route('appointments.next', $appointment) }}"
                   class="block w-full rounded-lg bg-gold px-4 py-2.5 text-center text-sm font-semibold text-navy transition hover:bg-gold-dark">
                    Agendar siguiente cita
                </a>
            @endif
            <form method="POST" action="{{ route('appointments.series', $appointment) }}">
                @csrf
                <div class="flex items-center gap-2">
                    <label class="text-sm text-gray-600 dark:text-gray-300">Serie mensual:</label>
                    <input type="number" name="months" min="2" max="24" value="6"
                           class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    <button type="submit" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        Generar
                    </button>
                </div>
                <p class="mt-1 text-xs text-gray-400">Crea N visitas mensuales (ej. ortodoncia). Se editan individualmente.</p>
            </form>

            @if ($appointment->patient)
                <a href="{{ route('patients.show', $appointment->patient) }}"
                   class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-center text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    Abrir expediente del paciente
                </a>
            @endif

            <form method="POST" action="{{ route('appointments.destroy', $appointment) }}"
                  onsubmit="return confirm('¿Eliminar esta cita? No se mostrará en la agenda.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="w-full rounded-lg border border-red-300 bg-red-50 px-4 py-2.5 text-sm font-medium text-red-700 transition hover:bg-red-100">
                    Eliminar cita
                </button>
            </form>
        </div>
    </div>
</div>