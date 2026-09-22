@php
    $totalPaid = $payments->sum('amount');
@endphp

<div class="grid gap-4 md:grid-cols-2">
    <!-- Registrar pago -->
    @can('manage.payments')
    <div class="card p-4">
        <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Registrar pago</h3>
        <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">Asocia el pago a un presupuesto aceptado para llevar el saldo.</p>

        <form method="POST" action="{{ route('payments.store', $patient) }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <x-input-label value="Monto *" />
                    <input type="number" step="0.01" min="0.01" name="amount" required
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white" placeholder="0.00">
                </div>
                <div>
                    <x-input-label value="Método *" />
                    <select name="method" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        @foreach (\App\Enums\PaymentMethod::cases() as $m)
                            <option value="{{ $m->value }}">{{ $m->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label value="Fecha y hora" />
                    <input type="datetime-local" name="received_at" value="{{ now()->format('Y-m-d\TH:i') }}" required
                           class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                </div>
                <div>
                    <x-input-label value="Presupuesto (opcional)" />
                    <select name="treatment_plan_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        <option value="">Sin asociar</option>
                        @foreach ($treatmentPlans->where('status', \App\Enums\TreatmentPlanStatus::Accepted) as $plan)
                            <option value="{{ $plan->id }}">#{{ $plan->id }} — saldo ${{ number_format($plan->balance(), 2) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <x-input-label value="Notas" />
                <input type="text" name="notes" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"
                       placeholder="Ej. Abono de tratamiento, transferencia…">
            </div>
            <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                Registrar pago
            </button>
        </form>
    </div>
    @endcan

    <!-- Historial -->
    <div class="card p-4">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Pagos ({{ $payments->count() }})</h3>
            <button onclick="window.print()" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">
                Imprimir recibo
            </button>
        </div>

        <p class="mb-3 text-sm dark:text-gray-200">
            Total cobrado: <span class="font-bold text-navy dark:text-white">${{ number_format($totalPaid, 2) }}</span>
        </p>

        <div class="space-y-2">
            @forelse ($payments as $payment)
                <div class="print:shadow-none rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-navy dark:text-white">
                                ${{ number_format((float) $payment->amount, 2) }}
                                <span class="font-normal text-gray-500 dark:text-gray-400">· {{ $payment->method->label() }}</span>
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $payment->received_at->format('d/m/Y H:i') }}
                                @if ($payment->treatmentPlan)<span class="text-gray-400">· presupuesto #{{ $payment->treatmentPlan->id }}</span>@endif
                                @if ($payment->user)<span class="text-gray-400">· {{ $payment->user->name }}</span>@endif
                            </p>
                            @if ($payment->notes)<p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $payment->notes }}</p>@endif
                        </div>
                        @can('manage.payments')
                            <form method="POST" action="{{ route('payments.destroy', $payment) }}" onsubmit="return confirm('¿Eliminar este pago?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded px-1 text-xs text-red-600 transition hover:bg-red-50">Eliminar</button>
                            </form>
                        @endcan
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-400">Sin pagos registrados.</p>
            @endforelse
        </div>
    </div>
</div>