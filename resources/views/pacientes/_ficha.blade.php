<div class="grid gap-4 md:grid-cols-2">
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Contacto</h3>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Teléfono</dt><dd class="font-medium text-navy dark:text-white">{{ $patient->phone ? '+'.$patient->phone : '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Correo</dt><dd class="font-medium text-navy dark:text-white">{{ $patient->email ?: '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Nacimiento</dt><dd class="font-medium text-navy dark:text-white">{{ $patient->birth_date?->format('d/m/Y') ?: '—' }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Referido por</dt><dd class="font-medium text-navy dark:text-white">{{ $patient->referred_by ?: '—' }}</dd></div>
        </dl>
    </div>

    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Resumen</h3>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Citas registradas</dt><dd class="font-medium text-navy dark:text-white">{{ $patient->appointments->count() }}</dd></div>
            <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Próxima cita</dt>
                <dd class="font-medium text-navy dark:text-white">
                    @php $next = $patient->appointments->where('status', \App\Enums\AppointmentStatus::Scheduled)->sortBy('starts_at')->first(); @endphp
                    {{ $next ? $next->starts_at->format('d/m/Y H:i') : '—' }}
                </dd>
            </div>
            @if (isset($canClinical) && $canClinical)
                <div class="flex justify-between gap-2"><dt class="text-gray-500 dark:text-gray-400">Total pagado</dt><dd class="font-medium text-navy dark:text-white">${{ number_format($patient->paidAmount(), 2) }}</dd></div>
            @endif
        </dl>
    </div>

    <div class="card p-4 md:col-span-2">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Notas generales</h3>
        <p class="whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-200">{{ $patient->notes ?: 'Sin notas.' }}</p>

        @can('manage.patients')
        <form method="POST" action="{{ route('patients.destroy', $patient) }}" class="mt-4 border-t border-gray-100 pt-4 dark:border-white/10"
              onsubmit="return confirm('¿Eliminar el expediente y sus citas? Esta acción no se puede deshacer.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-sm font-medium text-red-700 transition hover:bg-red-100">
                Eliminar expediente
            </button>
        </form>
        @endcan
    </div>
</div>