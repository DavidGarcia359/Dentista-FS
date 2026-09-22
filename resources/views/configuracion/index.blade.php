@php
    $schedule = app(\App\Services\ScheduleService::class);
    $hours = $schedule->businessHours();
    $template = setting('reminder_template', \App\Services\ReminderService::defaultTemplate());
    $policy = setting('appointment_policy', '');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Configuración</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">Solo el administrador puede cambiarla.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
            @endif

            <!-- Horario de atención -->
            <div class="card mb-6 p-5">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Horario de atención</h3>

                <form method="POST" action="{{ route('settings.hours') }}" class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    @foreach ($days as $day)
                        <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                            <label class="flex items-center justify-between gap-2">
                                <span class="font-medium text-navy dark:text-white">{{ ucfirst($day) }}</span>
                                <label class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                                    <input type="checkbox" name="closed_{{ $day }}" value="1"
                                           @checked(empty($hours[$day]))
                                           class="rounded border-gray-300 text-gold focus:ring-gold dark:border-white/15 dark:bg-night-card" onchange="this.closest('div').querySelectorAll('.hours').forEach(el => el.disabled = this.checked)">
                                    Cerrado
                                </label>
                            </label>
                            <div class="mt-2 flex items-center gap-2">
                                <input type="time" name="open_{{ $day }}" value="{{ $hours[$day]['v'] ?? '09:00' }}"
                                       class="hours w-full rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                                       @disabled(empty($hours[$day]))>
                                <span class="text-gray-400">a</span>
                                <input type="time" name="close_{{ $day }}" value="{{ $hours[$day]['c'] ?? '18:00' }}"
                                       class="hours w-full rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                                       @disabled(empty($hours[$day]))>
                            </div>
                        </div>
                    @endforeach

                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-gold px-6 py-2.5 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                            Guardar horario
                        </button>
                    </div>
                </form>
            </div>

            <!-- Recordatorios -->
            <div class="card mb-6 p-5">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Recordatorios por WhatsApp</h3>

                <form method="POST" action="{{ route('settings.reminders') }}" class="space-y-4">
                    @csrf
                    <div>
                        <x-input-label value="Plantilla del mensaje" />
                        <textarea name="reminder_template" rows="3"
                                  class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">{{ $template }}</textarea>
                        <p class="mt-1 text-xs text-gray-400">
                            Variables: <code>{nombre}</code>, <code>{fecha}</code>, <code>{hora}</code>, <code>{dentista}</code>, <code>{reglamento}</code>
                        </p>
                    </div>
                    <div>
                        <x-input-label value="Reglamento / política de cancelación (se agrega con {reglamento})" />
                        <textarea name="appointment_policy" rows="2"
                                  class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                                  placeholder="Ej. Si no puedes asistir, avísanos al menos 4 horas antes.">{{ $policy }}</textarea>
                    </div>
                    <button type="submit" class="rounded-lg bg-gold px-6 py-2.5 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                        Guardar recordatorios
                    </button>
                </form>
            </div>

            <!-- Bloqueos -->
            <div class="card mb-6 p-5">
                <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Bloqueos de agenda (vacaciones / festivos / ausencias)</h3>

                <form method="POST" action="{{ route('settings.blocks.store') }}" class="grid gap-3 sm:grid-cols-6">
                    @csrf
                    <div class="sm:col-span-2">
                        <x-input-label value="Dentista" />
                        <select name="provider_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                            <option value="">Todos (festivo/puente)</option>
                            @foreach ($providers as $provider)
                                <option value="{{ $provider->id }}">{{ $provider->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label value="Tipo" />
                        <select name="type" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                            @foreach (\App\Enums\ProviderBlockType::cases() as $t)
                                <option value="{{ $t->value }}">{{ $t->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label value="Inicio" />
                        <input type="date" name="fecha_desde" required
                               class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    </div>
                    <div>
                        <x-input-label value="Fin" />
                        <input type="date" name="fecha_hasta" required
                               class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    </div>
                    <div class="flex items-end">
                        <input type="text" name="reason" placeholder="Motivo"
                               class="w-full rounded-lg border border-gray-300 px-2 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    </div>
                    <div class="sm:col-span-6">
                        <button type="submit" class="rounded-lg bg-navy px-6 py-2.5 text-sm font-semibold text-white transition hover:opacity-90">
                            Agregar bloqueo
                        </button>
                    </div>
                </form>

                @if ($blocks->count())
                    <ul class="mt-4 space-y-2">
                        @foreach ($blocks as $block)
                            <li class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-white/10">
                                <span>
                                    <span class="font-medium text-navy dark:text-white">{{ $block->provider?->name ?: 'Todos' }}</span>
                                    <span class="text-gray-500 dark:text-gray-400">· {{ $block->starts_at->format('d/m/Y') }} – {{ $block->ends_at->format('d/m/Y') }}</span>
                                    <span class="ms-1 text-xs text-gray-400">{{ $block->type->label() }}{{ $block->reason ? ' — '.$block->reason : '' }}</span>
                                </span>
                                <form method="POST" action="{{ route('settings.blocks.destroy', $block) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded px-2 py-1 text-xs text-red-600 transition hover:bg-red-50">Quitar</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>