<div class="grid gap-4 md:grid-cols-2">
    <!-- Lista -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Evolución</h3>

        <div class="space-y-3">
            @forelse ($clinicalNotes as $note)
                <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-navy dark:text-white">
                            {{ $note->created_at->format('d/m/Y H:i') }}
                            @if ($note->appointment)<span class="text-gray-400">· cita del {{ $note->appointment->starts_at->format('d/m') }}</span>@endif
                        </p>
                        <p class="text-xs text-gray-400">{{ $note->user?->name }}</p>
                    </div>
                    <p class="mt-1 whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-200">{{ $note->body }}</p>
                </div>
            @empty
                <p class="text-sm text-gray-400">Aún no hay notas de evolución.</p>
            @endforelse
        </div>
    </div>

    <!-- Captura -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Nueva nota de evolución</h3>

        <form method="POST" action="{{ route('patients.notes', $patient) }}" class="space-y-3">
            @csrf
            <div>
                <x-input-label value="¿De qué cita es?" />
                <select name="appointment_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    <option value="">Sin relación a cita</option>
                    @foreach ($patient->appointments->sortByDesc('starts_at')->take(10) as $a)
                        <option value="{{ $a->id }}">{{ $a->starts_at->format('d/m/Y H:i') }} — {{ $a->provider?->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label value="Contenido *" />
                <textarea name="body" rows="5" required
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                          placeholder="Ej. Paciente tolera bien, se ajusta brackets…"></textarea>
            </div>
            <button type="submit" class="rounded-lg bg-navy px-6 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">
                Agregar nota
            </button>
        </form>
    </div>
</div>