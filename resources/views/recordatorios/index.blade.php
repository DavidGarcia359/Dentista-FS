<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Recordatorios pendientes</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $dueCount }} recordatorio(s) por enviar ahora.</p>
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
                    @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            @forelse ($due as $reminder)
                @php
                    $appt = $reminder->appointment;
                    $link = $reminder->status === \App\Enums\ReminderStatus::Sent ? null : app(\App\Services\ReminderService::class)->waLink($reminder);
                @endphp

                <div class="card mb-3 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-base font-semibold text-navy dark:text-white">
                                {{ $appt?->patient?->full_name ?: 'Paciente' }}
                                <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-night-elevated dark:text-gray-300">
                                    {{ $appt?->starts_at->format('d/m/Y H:i') }}
                                </span>
                            </p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $appt?->provider?->name }} · {{ $appt?->procedures?->pluck('name')->take(2)->join(', ') ?: 'Consulta' }}</p>
                            <p class="mt-1 text-xs text-gray-400">WhatsApp: {{ $reminder->recipient_phone ? '+'.preg_replace('/(\d{2})(\d{3})(\d{4})/', '$1 $2 $3', $reminder->recipient_phone) : 'sin teléfono' }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($link)
                                <form method="POST" action="{{ route('reminders.send', $reminder) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-green-700">
                                        Abrir WhatsApp y marcar enviado
                                    </button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('reminders.respond', $reminder) }}" class="card flex flex-wrap items-center gap-2 border p-2">
                                @csrf
                                <input type="hidden" name="response" value="confirmed">
                                <button type="submit" class="rounded-lg bg-white px-3 py-2 text-xs font-medium text-navy transition hover:bg-gold/10 dark:bg-night-card dark:text-white dark:hover:bg-white/10">Confirmó</button>
                            </form>
                            <form method="POST" action="{{ route('reminders.respond', $reminder) }}" class="card flex flex-wrap items-center gap-2 border p-2">
                                @csrf
                                <input type="hidden" name="response" value="rescheduled">
                                <button type="submit" class="rounded-lg bg-white px-3 py-2 text-xs font-medium text-blue-800 transition hover:bg-blue-50 dark:bg-night-card">Reprogramó</button>
                            </form>
                            <form method="POST" action="{{ route('reminders.respond', $reminder) }}" class="card flex flex-wrap items-center gap-2 border p-2">
                                @csrf
                                <input type="hidden" name="response" value="cannot_attend">
                                <button type="submit" class="rounded-lg bg-white px-3 py-2 text-xs font-medium text-red-700 transition hover:bg-red-50 dark:bg-night-card">
                                    No asistirá (cancela cita)
                                </button>
                            </form>
                        </div>
                    </div>

                    @if ($reminder->response || $reminder->notes)
                        <div class="mt-3 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm dark:border-white/10 dark:bg-night-elevated">
                            <span class="font-medium dark:text-gray-200">{{ $reminder->response?->label() }}</span>
                            @if ($reminder->notes)<span class="text-gray-500 dark:text-gray-400"> · {{ $reminder->notes }}</span>@endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="card p-10 text-center">
                    <p class="text-lg font-semibold text-navy dark:text-white">No hay recordatorios por enviar</p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Se generan solos al agendar: citas antes de 12:00 avisan la tarde anterior; las de tarde, esa mañana.
                    </p>
                </div>
            @endforelse

            <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
                Regla actual: recuerda en Configuración &rarr; Recordatorios. Los mensajes usan WhatsApp normal (wa.me) sin costo.
            </p>
        </div>
    </div>
</x-app-layout>