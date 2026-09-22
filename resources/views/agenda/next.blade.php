<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Agendar siguiente cita</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <a href="{{ route('appointments.index', ['fecha' => $appointment->starts_at->format('Y-m-d')]) }}" class="text-navy underline hover:text-gold dark:text-white">
                        &larr; Volver a la agenda
                    </a>
                </p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <div class="card p-5">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Paciente:
                    <span class="font-semibold text-navy dark:text-white">{{ $appointment->patient?->full_name }}</span>
                </p>
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Dentista:
                    <span class="font-semibold text-navy dark:text-white">{{ $appointment->provider?->name }}</span>
                </p>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                    Cita completada:
                    <span class="font-semibold text-navy dark:text-white">{{ $appointment->starts_at->format('d/m/Y H:i') }}</span>
                </p>
            </div>

            <form method="POST" action="{{ route('appointments.store-next', $appointment) }}" class="mt-4">
                @csrf
                <div class="card p-5">
                    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">¿Cuándo lo vemos de nuevo?</h3>
                    <p class="mb-3 text-xs text-gray-400">Puedes marcar varias opciones; cada una crea una cita en ese horario (misma hora que la original).</p>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($offsets as $label => $expr)
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 py-2.5 text-sm transition has-checked:border-gold has-checked:bg-gold/10 dark:border-white/10">
                                <input type="checkbox" name="offset[]" value="{{ $expr }}" class="rounded border-gray-300 text-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                <span class="font-medium text-navy dark:text-white">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-4">
                        <x-input-label for="notes" value="Nota para la(s) siguiente(s) cita(s) (opcional)" />
                        <textarea id="notes" name="notes" rows="2"
                                  class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"></textarea>
                    </div>
                </div>

                <div class="mt-4 flex items-center gap-3">
                    <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                        Agendar
                    </button>
                    <a href="{{ route('appointments.edit', $appointment) }}" class="rounded-lg border border-gray-300 bg-white px-6 py-3 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        Cancelar
                    </a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>