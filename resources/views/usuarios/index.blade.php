<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">Usuarios</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $users->total() }} usuario(s) con acceso al sistema</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('users.index') }}" class="flex items-center gap-2">
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo"
                           class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                    <button type="submit" class="rounded-lg bg-navy px-4 py-2 text-sm font-medium text-white transition hover:opacity-90">Buscar</button>
                </form>

                <a href="{{ route('users.create') }}" class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                    + Nuevo usuario
                </a>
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

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm dark:bg-night-card dark:border-white/10">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/5">
                        <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500 dark:bg-night-elevated dark:text-gray-400">
                            <tr>
                                <th class="px-4 py-3">Nombre</th>
                                <th class="px-4 py-3">Correo</th>
                                <th class="px-4 py-3">Rol</th>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @forelse ($users as $user)
                                <tr class="transition hover:bg-gold/5 dark:hover:bg-white/5">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-3">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-navy text-sm font-semibold text-gold">
                                                {{ strtoupper(substr($user->name, 0, 1)) }}
                                            </span>
                                            <span class="font-semibold text-navy dark:text-white">
                                                {{ $user->name }}
                                                @if ($user->is(auth()->user()))
                                                    <span class="ml-1 rounded bg-gold/20 px-1.5 py-0.5 text-xs font-medium text-navy dark:text-white">(yo)</span>
                                                @endif
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $user->email }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full bg-navy/10 px-2.5 py-1 text-xs font-semibold text-navy dark:bg-white/10 dark:text-white">{{ $user->role->label() }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($user->is_active)
                                            <span class="rounded-full bg-green-100 px-2.5 py-1 text-xs font-semibold text-green-700">Activo</span>
                                        @else
                                            <span class="rounded-full bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-700">Desactivado</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center justify-end gap-2">
                                            <a href="{{ route('users.edit', $user) }}"
                                               class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-navy transition hover:border-gold dark:border-white/15 dark:text-white">
                                                Editar
                                            </a>

                                            @if (! $user->is(auth()->user()))
                                                <form method="POST" action="{{ route('users.toggle', $user) }}" onsubmit="return confirm('¿{{ $user->is_active ? 'Desactivar' : 'Reactivar' }} a {{ $user->name }}?')">
                                                    @csrf
                                                    <button type="submit"
                                                            class="rounded-lg border px-3 py-1.5 text-xs font-medium transition {{ $user->is_active ? 'border-red-200 text-red-700 hover:border-red-400' : 'border-green-200 text-green-700 hover:border-green-400' }}">
                                                        {{ $user->is_active ? 'Desactivar' : 'Reactivar' }}
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-10 text-center text-gray-400">No se encontraron usuarios.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">{{ $users->links() }}</div>
        </div>
    </div>
</x-app-layout>