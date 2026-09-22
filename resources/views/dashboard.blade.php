<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">
            {{ __('Inicio') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <p class="text-lg text-gray-700 dark:text-gray-300">
                Hola, <span class="font-semibold text-navy dark:text-white">{{ Auth::user()->name }}</span>. ¿Qué vamos a hacer hoy?
            </p>

            <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                @can('view.appointments')
                    <a href="{{ route('appointments.index') }}" class="card flex min-h-[120px] flex-col justify-between p-5 transition hover:border-gold hover:shadow-md active:scale-[0.98]">
                        <span class="text-navy dark:text-gold">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5m-9-6h.008v.008H12v-.008zM12 15h.008v.008H12V15zm0 2.25h.008v.008H12v-.008zM9.75 15h.008v.008H9.75V15zm0 2.25h.008v.008H9.75v-.008zM7.5 15h.008v.008H7.5V15zm0 2.25h.008v.008H7.5v-.008z"/></svg>
                        </span>
                        <div>
                            <span class="block text-lg font-semibold text-navy dark:text-white">Agenda</span>
                            @if ($appointmentsToday !== null)
                                <span class="text-sm text-gray-500 dark:text-gray-300">{{ $appointmentsToday }} cita(s) hoy</span>
                            @endif
                        </div>
                    </a>
                @endcan

                @can('view.reminders')
                    <a href="{{ route('reminders.index') }}" class="card flex min-h-[120px] flex-col justify-between p-5 transition hover:border-gold hover:shadow-md active:scale-[0.98]">
                        <span class="text-navy dark:text-gold">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
                        </span>
                        <div>
                            <span class="block text-lg font-semibold text-navy dark:text-white">Recordatorios</span>
                            @if ($pendingRemindersToday !== null)
                                <span class="text-sm text-gray-500 dark:text-gray-300">{{ $pendingRemindersToday }} por enviar hoy</span>
                            @endif
                        </div>
                    </a>
                @endcan

                @canany(['view.patients', 'view.patients.contact'])
                    <a href="{{ route('patients.index') }}" class="card flex min-h-[120px] flex-col justify-between p-5 transition hover:border-gold hover:shadow-md active:scale-[0.98]">
                        <span class="text-navy dark:text-gold">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM3 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z"/></svg>
                        </span>
                        <div>
                            <span class="block text-lg font-semibold text-navy dark:text-white">Pacientes</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">Expedientes</span>
                        </div>
                    </a>
                @endcanany

                @can('view.reports')
                    <a href="{{ route('reports.index') }}" class="card flex min-h-[120px] flex-col justify-between p-5 transition hover:border-gold hover:shadow-md active:scale-[0.98]">
                        <span class="text-navy dark:text-gold">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/></svg>
                        </span>
                        <div>
                            <span class="block text-lg font-semibold text-navy dark:text-white">Reportes</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">Financieros y clínicos</span>
                        </div>
                    </a>
                @endcan

                @can('manage.users')
                    <a href="{{ route('users.index') }}" class="card flex min-h-[120px] flex-col justify-between p-5 transition hover:border-gold hover:shadow-md active:scale-[0.98]">
                        <span class="text-navy dark:text-gold">
                            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>
                        </span>
                        <div>
                            <span class="block text-lg font-semibold text-navy dark:text-white">Usuarios</span>
                            <span class="text-sm text-gray-500 dark:text-gray-300">Solo administrador</span>
                        </div>
                    </a>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>