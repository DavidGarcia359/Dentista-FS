@php $h = $history ?? null; @endphp

<div class="card p-5">
    <form method="POST" action="{{ route('patients.history', $patient) }}">
        @csrf
        @method('PATCH')

        <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Historia clínica</h3>
        <p class="mb-4 text-xs text-gray-500 dark:text-gray-400">Solo visible para el dentista y el administrador.</p>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <x-input-label value="Padecimientos (antecedentes)" />
                <textarea name="pathological_history" rows="3"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                          placeholder="Ej. Hipertensión, diabetes, cirugías…">{{ $h?->pathological_history }}</textarea>
            </div>
            <div>
                <x-input-label value="Alergias" />
                <textarea name="allergies" rows="3"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                          placeholder="Ej. Penicilina, látex…">{{ $h?->allergies }}</textarea>
            </div>
            <div>
                <x-input-label value="Medicamentos en uso" />
                <textarea name="medications" rows="3"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">{{ $h?->medications }}</textarea>
            </div>
            <div>
                <x-input-label value="Observaciones dentales" />
                <textarea name="dental_observations" rows="3"
                          class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                          placeholder="Odontograma provisional en texto (digital pendiente).">{{ $h?->dental_observations }}</textarea>
            </div>

            <div class="space-y-2">
                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Embarazo</p>
                <label class="flex items-center gap-2 text-sm dark:text-gray-200"><input type="radio" name="pregnancy" value="1" @checked($h?->pregnancy === true) class="text-gold focus:ring-gold"> Sí</label>
                <label class="flex items-center gap-2 text-sm dark:text-gray-200"><input type="radio" name="pregnancy" value="0" @checked($h?->pregnancy === false) class="text-gold focus:ring-gold"> No</label>
                <label class="flex items-center gap-2 text-sm dark:text-gray-200"><input type="radio" name="pregnancy" value="" @checked($h?->pregnancy === null) class="text-gold focus:ring-gold"> Desconocido</label>
            </div>

            <div class="space-y-2">
                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Fumador</p>
                <label class="flex items-center gap-2 text-sm dark:text-gray-200"><input type="radio" name="smoking" value="1" @checked($h?->smoking === true) class="text-gold focus:ring-gold"> Sí</label>
                <label class="flex items-center gap-2 text-sm dark:text-gray-200"><input type="radio" name="smoking" value="0" @checked($h?->smoking === false) class="text-gold focus:ring-gold"> No</label>
                <label class="flex items-center gap-2 text-sm dark:text-gray-200"><input type="radio" name="smoking" value="" @checked($h?->smoking === null) class="text-gold focus:ring-gold"> Desconocido</label>
            </div>
        </div>

        <div class="mt-4 space-y-2 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-night-elevated">
            <label class="flex cursor-pointer items-center justify-between gap-2 text-sm">
                <span>
                    <span class="font-medium text-navy dark:text-white">Consentimiento informado</span>
                    <br>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $h?->consent_agreed_at ? 'Firmado el '.$h->consent_agreed_at->format('d/m/Y') : 'Sin firma registrada' }}</span>
                </span>
                <input type="checkbox" name="consent" value="1" @checked($h?->consent_agreed_at !== null) class="h-5 w-5 rounded border-gray-300 text-gold focus:ring-gold dark:border-white/15 dark:bg-night-card">
            </label>
            <label class="flex cursor-pointer items-center justify-between gap-2 text-sm">
                <span>
                    <span class="font-medium text-navy dark:text-white">Aviso de privacidad</span>
                    <br>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $h?->privacy_agreed_at ? 'Aceptado el '.$h->privacy_agreed_at->format('d/m/Y') : 'Sin aceptación registrada' }}</span>
                </span>
                <input type="checkbox" name="privacy" value="1" @checked($h?->privacy_agreed_at !== null) class="h-5 w-5 rounded border-gray-300 text-gold focus:ring-gold dark:border-white/15 dark:bg-night-card">
            </label>
        </div>

        <div class="mt-4">
            <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                Guardar historia clínica
            </button>
        </div>
    </form>
</div>