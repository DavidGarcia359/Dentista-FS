<div class="grid gap-4 md:grid-cols-2">
    <!-- Subir -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Subir archivos</h3>
        <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
            Imágenes (JPG/PNG/GIF/WebP) o PDF, hasta 10&nbsp;MB cada uno. Se guardan fuera de la carpeta pública.
        </p>

        <form method="POST" action="{{ route('attachments.store', $patient) }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <label class="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-gray-300 px-4 py-8 text-center transition hover:border-gold dark:border-white/10">
                <svg class="mb-2 h-8 w-8 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                <span class="text-sm font-medium text-navy dark:text-white">Toca para seleccionar archivos</span>
                <span class="text-xs text-gray-400">Puedes elegir varios a la vez</span>
                <input type="file" name="files[]" multiple class="hidden" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf">
            </label>

            <div>
                <x-input-label value="¿De qué cita es?" />
                <select name="appointment_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    <option value="">Sin relación a cita</option>
                    @foreach ($patient->appointments->sortByDesc('starts_at')->take(10) as $a)
                        <option value="{{ $a->id }}">{{ $a->starts_at->format('d/m/Y H:i') }} — {{ $a->provider?->name }}</option>
                    @endforeach
                </select>
            </div>

            <button type="submit" class="rounded-lg bg-navy px-6 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">
                Subir archivos
            </button>
        </form>
    </div>

    <!-- Lista -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Adjuntos ({{ $attachments->count() }})</h3>

        <div class="space-y-2">
            @forelse ($attachments as $attachment)
                <div class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <div class="min-w-0">
                        <a href="{{ route('attachments.stream', $attachment) }}" target="_blank" class="block truncate text-sm font-medium text-navy underline hover:text-gold dark:text-white">
                            {{ $attachment->original_name }}
                        </a>
                        <p class="text-xs text-gray-400">
                            {{ number_format($attachment->size / 1024, 0) }} KB · {{ $attachment->createdBy?->name }} · {{ $attachment->created_at->format('d/m/Y') }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('attachments.destroy', $attachment) }}"
                          onsubmit="return confirm('¿Eliminar este archivo?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg px-2 py-1 text-xs text-red-600 transition hover:bg-red-50">Eliminar</button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-gray-400">Sin adjuntos.</p>
            @endforelse
        </div>
    </div>
</div>