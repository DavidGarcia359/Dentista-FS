<x-app-layout>
    @php
        $isEdit = ! empty($appointment);
        $defaults = $isEdit
            ? [
                'fecha' => $appointment->starts_at->format('Y-m-d'),
                'hora' => $appointment->starts_at->format('H:i'),
                'provider_id' => $appointment->provider_id,
                'chair_id' => $appointment->chair_id,
                'duration' => $appointment->duration_minutes,
                'notes' => $appointment->notes,
            ]
            : $presets;
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">{{ $isEdit ? 'Ficha de la cita' : 'Nueva cita' }}</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <a href="{{ $isEdit ? route('appointments.index', ['fecha' => $appointment->starts_at->format('Y-m-d')]) : route('appointments.index', ['fecha' => $defaults['fecha']]) }}"
                       class="text-navy underline hover:text-gold dark:text-white">&larr; Volver a la agenda</a>
                </p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (! empty($alternatives) && count($alternatives))
                <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm">
                    <p class="font-semibold text-blue-800">Horarios disponibles más cercanos:</p>
                    <ul class="mt-1 list-inside list-disc text-blue-700">
                        @foreach ($alternatives as $slot)
                            <li>
                                {{ $slot['start']->format('d/m/Y H:i') }} ({{ $slot['provider_name'] }})
                                <a href="{{ route('appointments.create', [
                                    'fecha' => $slot['start']->format('Y-m-d'),
                                    'hora' => $slot['start']->format('H:i'),
                                    'dentista' => $slot['provider_id'],
                                    'duracion' => $slot['end']->diffInMinutes($slot['start']),
                                ]) }}" class="font-semibold text-navy underline">Tomar este hueco</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST"
                  action="{{ $isEdit ? route('appointments.update', $appointment) : route('appointments.store') }}"
                  x-data="appointmentForm()" @submit="captureTimezone()">
                @csrf
                @if ($isEdit)
                    @method('PATCH')
                @endif

                <input type="hidden" name="timezone" id="timezone-input">

                <div class="grid gap-4 md:grid-cols-2">
                    <!-- Paciente -->
                    <div class="card p-4">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Paciente</h3>

                        @if ($isEdit)
                            <input type="hidden" name="patient_id" value="{{ $appointment->patient_id }}">
                            <p class="text-lg font-semibold text-navy dark:text-white">{{ $appointment->patient?->full_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $appointment->patient?->phone ?: 'Sin teléfono' }}</p>
                        @else
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                                <input type="checkbox" x-model="newPatient" class="rounded border-gray-300 text-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                <span class="ms-1">¿Es un paciente nuevo?</span>
                            </label>

                            <template x-if="!newPatient">
                                <div>
                                    <x-input-label for="patient_id" :value="__('Paciente existente')" />
                                    <select name="patient_id" id="patient_id"
                                            class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                        <option value="">Selecciona…</option>
                                        @foreach ($patients as $patient)
                                            <option value="{{ $patient->id }}" @selected($defaults['patient_id'] == $patient->id)>
                                                {{ $patient->full_name }} · {{ $patient->phone ?: 'sin teléfono' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </template>

                            <template x-if="newPatient">
                                <div class="space-y-3">
                                    <div>
                                        <x-input-label for="new_patient_name" value="Nombre completo" />
                                        <x-text-input id="new_patient_name" name="new_patient_name" class="mt-1 block w-full"
                                                      placeholder="Ej. María López García" :value="old('new_patient_name')" />
                                    </div>
                                    <div>
                                        <x-input-label for="new_patient_phone" value="Teléfono (WhatsApp)" />
                                        <x-text-input id="new_patient_phone" name="new_patient_phone" type="tel"
                                                      class="mt-1 block w-full" placeholder="644 123 4567" :value="old('new_patient_phone')" />
                                        <p class="mt-1 text-xs text-gray-400">Se usa para el recordatorio por WhatsApp.</p>
                                    </div>
                                </div>
                            </template>
                        @endif
                    </div>

                    <!-- Dentista / Sillón -->
                    <div class="card p-4">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Asignación</h3>

                        <div class="space-y-3">
                            <div>
                                <x-input-label for="provider_id" :value="__('Dentista')" />
                                <select name="provider_id" id="provider_id" required
                                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                    <option value="">Selecciona…</option>
                                    @foreach ($providers as $provider)
                                        <option value="{{ $provider->id }}" @selected($defaults['provider_id'] == $provider->id)>
                                            {{ $provider->name }} ({{ $provider->specialty ?: $provider->type->label() }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <x-input-label for="chair_id" :value="__('Sillón (dejar vacío = automático)')" />
                                <select name="chair_id" id="chair_id"
                                        class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                    <option value="">Automático</option>
                                    @foreach ($chairs as $chair)
                                        <option value="{{ $chair->id }}" @selected(($defaults['chair_id'] ?? 0) == $chair->id)>
                                            Sillón {{ $chair->number }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Fecha/Hora/Duración -->
                    <div class="card p-4">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Horario</h3>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <x-input-label for="fecha" :value="__('Fecha')" />
                                <input type="date" name="fecha" id="fecha" required
                                       value="{{ old('fecha', $defaults['fecha']) }}"
                                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                            </div>
                            <div>
                                <x-input-label for="hora" :value="__('Hora')" />
                                <input type="time" name="hora" id="hora" required
                                       value="{{ old('hora', $defaults['hora']) }}"
                                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                            </div>
                            <div class="col-span-2">
                                <x-input-label for="duration" :value="__('Duración (minutos)')" />
                                <input type="number" name="duration" id="duration" min="15" step="5" max="600"
                                       value="{{ old('duration', $defaults['duration']) }}"
                                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                <p class="mt-1 text-xs text-gray-400" id="duration-text"></p>
                            </div>
                        </div>
                    </div>

                    <!-- Procedimientos -->
                    <div class="card p-4">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Procedimientos</h3>

                        <div class="max-h-56 space-y-1.5 overflow-y-auto">
                            @forelse ($procedures as $procedure)
                                <label class="flex cursor-pointer items-center justify-between rounded-lg border border-gray-200 px-3 py-2 text-sm transition has-checked:border-gold has-checked:bg-gold/10 dark:border-white/10">
                                    <span class="flex items-center gap-2">
                                        <input type="checkbox" name="procedures[]" value="{{ $procedure->id }}"
                                               data-duration="{{ $procedure->default_duration_minutes }}"
                                               class="procedure-check rounded border-gray-300 text-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                                               @checked(in_array($procedure->id, $selectedProcedures ?? []))>
                                        <span class="font-medium text-navy dark:text-white">{{ $procedure->name }}</span>
                                    </span>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $procedure->default_duration_minutes }} min</span>
                                </label>
                            @empty
                                <p class="text-sm text-gray-400">Aún no hay procedimientos en el catálogo.</p>
                            @endforelse
                        </div>
                    </div>

                    <!-- Notas -->
                    <div class="card p-4 md:col-span-2">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Notas / motivo de la consulta</h3>
                        <textarea name="notes" rows="3"
                                  class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                                  placeholder="Ej. Dolor en molar superior, revisar empaste…">{{ old('notes', $defaults['notes'] ?? '') }}</textarea>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                        {{ $isEdit ? 'Guardar cambios' : 'Registrar cita' }}
                    </button>
                    <a href="{{ $isEdit ? route('appointments.index', ['fecha' => $appointment->starts_at->format('Y-m-d')]) : route('appointments.index') }}"
                       class="rounded-lg border border-gray-300 bg-white px-6 py-3 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        Cancelar
                    </a>
                </div>
            </form>

            @if ($isEdit)
                @include('agenda._appointment-actions', ['appointment' => $appointment])
            @endif
        </div>
    </div>

    <script>
        function appointmentForm() {
            return {
                newPatient: false,
                captureTimezone() {
                    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                    document.getElementById('timezone-input').value = tz;
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            const checks = document.querySelectorAll('.procedure-check');
            const duration = document.getElementById('duration');
            const text = document.getElementById('duration-text');

            const format = (d) => d ? '≈ ' + Math.floor(d / 60) + ' h ' + (d % 60 ? (d % 60) + ' min' : '') : '';
            const refresh = () => {
                if (duration.value) text.textContent = format(parseInt(duration.value, 10));
            };

            const autoSum = () => {
                const total = [...checks].filter(c => c.checked).reduce((sum, c) => sum + parseInt(c.dataset.duration, 10), 0);
                if (total > 0) {
                    duration.value = total;
                    refresh();
                }
            };

            checks.forEach(c => c.addEventListener('change', autoSum));
            duration.addEventListener('input', refresh);
            refresh();
        });
    </script>
</x-app-layout>