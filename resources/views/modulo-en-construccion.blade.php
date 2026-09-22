<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">
            {{ $modulo }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="card p-8 text-center">
                <span class="text-gold">
                    <svg class="mx-auto h-14 w-14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                    </svg>
                </span>
                <h3 class="mt-4 text-xl font-semibold text-navy dark:text-white">Módulo «{{ $modulo }}»</h3>
                <p class="mt-2 text-gray-600 dark:text-gray-300">
                    Este módulo se implementa en la <strong>{{ $fase }}</strong>.
                </p>
                <a href="{{ route('dashboard') }}" class="btn-touch-primary mt-6">Volver al inicio</a>
            </div>
        </div>
    </div>
</x-app-layout>