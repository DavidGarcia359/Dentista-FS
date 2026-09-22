<x-app-layout>
    @php $tabs = []; @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">{{ $patient->full_name }}</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <a href="{{ route('patients.index') }}" class="text-navy underline hover:text-gold dark:text-white">&larr; Pacientes</a>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($canClinical)
                    <a href="{{ route('availability.index') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        Agendar cita
                    </a>
                @endif
                @can('manage.patients')
                    <a href="{{ route('patients.edit', $patient) }}" class="rounded-lg bg-navy px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">
                        Editar
                    </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @if (session('success'))
                <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            <div x-data="{ tab: 'ficha' }">
                <!-- Pestañas -->
                <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 pb-3 dark:border-white/10">
                    <button @click="tab='ficha'" :class="tab==='ficha' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Ficha</button>

                    @can('manage.medical_history')
                    <button @click="tab='historia'" :class="tab==='historia' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Historia clínica</button>
                    @endcan

                    @can('manage.medical_history')
                    <button @click="tab='notas'" :class="tab==='notas' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Notas de evolución</button>
                    @endcan

                    @if ($canClinical)
                    <button @click="tab='adjuntos'" :class="tab==='adjuntos' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Adjuntos</button>
                    @endif

                    @can('view.presupuestos')
                    <button @click="tab='presupuestos'" :class="tab==='presupuestos' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Presupuestos</button>
                    @endcan

                    @can('view.payments')
                    <button @click="tab='pagos'" :class="tab==='pagos' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Pagos</button>
                    @endcan

                    @canany(['view.patients', 'view.patients.contact'])
                    <button @click="tab='citas'" :class="tab==='citas' ? 'bg-navy text-white' : 'bg-white text-navy border dark:bg-night-card dark:text-white dark:border-white/15'"
                            class="rounded-lg px-4 py-2 text-sm font-semibold transition">Citas</button>
                    @endcanany
                </div>

                <!-- Ficha -->
                <div x-show="tab==='ficha'" class="mt-4">
                    @include('pacientes._ficha')
                </div>

                @can('manage.medical_history')
                <div x-show="tab==='historia'" class="mt-4">
                    @include('pacientes._historia', ['history' => $medicalHistory])
                </div>
                @endcan

                @can('manage.medical_history')
                <div x-show="tab==='notas'" class="mt-4">
                    @include('pacientes._notas', ['clinicalNotes' => $clinicalNotes])
                </div>
                @endcan

                @if ($canClinical)
                <div x-show="tab==='adjuntos'" class="mt-4">
                    @include('pacientes._adjuntos', ['attachments' => $attachments])
                </div>
                @endif

                @can('view.presupuestos')
                <div x-show="tab==='presupuestos'" class="mt-4">
                    @include('pacientes._presupuestos', ['treatmentPlans' => $treatmentPlans])
                </div>
                @endcan

                @can('view.payments')
                <div x-show="tab==='pagos'" class="mt-4">
                    @include('pacientes._pagos', ['payments' => $payments, 'treatmentPlans' => $treatmentPlans])
                </div>
                @endcan

                @canany(['view.patients', 'view.patients.contact'])
                <div x-show="tab==='citas'" class="mt-4">
                    @include('pacientes._citas')
                </div>
                @endcanany
            </div>
        </div>
    </div>
</x-app-layout>