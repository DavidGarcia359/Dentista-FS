<x-app-layout>
    @php $isEdit = ! empty($patient); @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">{{ $isEdit ? 'Editar paciente' : 'Nuevo paciente' }}</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <a href="{{ $isEdit ? route('patients.show', $patient) : route('patients.index') }}" class="text-navy underline hover:text-gold dark:text-white">&larr; Volver</a>
                </p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $isEdit ? route('patients.update', $patient) : route('patients.store') }}" class="card space-y-4 p-5">
                @csrf
                @if ($isEdit)
                    @method('PATCH')
                @endif

                @if ($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                    </div>
                @endif

                <div>
                    <x-input-label for="first_name" value="Nombre(s) *" />
                    <x-text-input id="first_name" name="first_name" class="mt-1 block w-full"
                                  :value="old('first_name', $isEdit ? $patient->first_name : '')" required />
                </div>

                <div>
                    <x-input-label for="last_name" value="Apellido(s)" />
                    <x-text-input id="last_name" name="last_name" class="mt-1 block w-full"
                                  :value="old('last_name', $isEdit ? $patient->last_name : '')" />
                </div>

                <div>
                    <x-input-label for="phone" value="Teléfono (WhatsApp)" />
                    <x-text-input id="phone" name="phone" type="tel" class="mt-1 block w-full" placeholder="644 123 4567"
                                  :value="old('phone', $isEdit ? $patient->phone : '')" />
                    <p class="mt-1 text-xs text-gray-400">Se guarda normalizado y se usa en los recordatorios.</p>
                </div>

                <div>
                    <x-input-label for="email" value="Correo" />
                    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                                  :value="old('email', $isEdit ? $patient->email : '')" />
                </div>

                <div>
                    <x-input-label for="birth_date" value="Fecha de nacimiento" />
                    <input type="date" id="birth_date" name="birth_date"
                           value="{{ old('birth_date', $isEdit && $patient->birth_date ? $patient->birth_date->format('Y-m-d') : '') }}"
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>

                <div>
                    <x-input-label for="referred_by" value="¿Quién lo refirió?" />
                    <x-text-input id="referred_by" name="referred_by" class="mt-1 block w-full"
                                  placeholder="Ej. Google, recomendación, puerta…"
                                  :value="old('referred_by', $isEdit ? $patient->referred_by : '')" />
                </div>

                <div>
                    <x-input-label for="notes" value="Notas generales" />
                    <textarea id="notes" name="notes" rows="3"
                              class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">{{ old('notes', $isEdit ? $patient->notes : '') }}</textarea>
                </div>

                <div class="flex items-center gap-3">
                    <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                        {{ $isEdit ? 'Guardar cambios' : 'Registrar paciente' }}
                    </button>
                    <a href="{{ $isEdit ? route('patients.show', $patient) : route('patients.index') }}"
                       class="rounded-lg border border-gray-300 bg-white px-6 py-3 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        Cancelar
                    </a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>