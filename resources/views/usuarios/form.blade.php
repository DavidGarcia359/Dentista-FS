<x-app-layout>
    @php $isEdit = ! empty($user); @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-navy dark:text-white">{{ $isEdit ? 'Editar usuario' : 'Nuevo usuario' }}</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <a href="{{ route('users.index') }}" class="text-navy underline hover:text-gold dark:text-white">&larr; Volver a usuarios</a>
                </p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-2xl px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $isEdit ? route('users.update', $user) : route('users.store') }}" class="card space-y-4 p-5">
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
                    <x-input-label for="name" value="Nombre completo *" />
                    <x-text-input id="name" name="name" class="mt-1 block w-full"
                                  :value="old('name', $isEdit ? $user->name : '')" required />
                </div>

                <div>
                    <x-input-label for="email" value="Correo (usuario) *" />
                    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                                  :value="old('email', $isEdit ? $user->email : '')" required />
                </div>

                <div>
                    <x-input-label for="role" value="Rol *" />
                    <select id="role" name="role" required
                            class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected(old('role', $isEdit ? $user->role->value : 'assistant') === $role->value)>
                                {{ $role->label() }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-400">El rol define qué módulos ve el usuario.</p>
                </div>

                <div>
                    <x-input-label for="password" value="{{ $isEdit ? 'Contraseña (dejar en blanco para no cambiar)' : 'Contraseña *' }}" />
                    <x-text-input id="password" name="password" type="password" class="mt-1 block w-full"
                                  autocomplete="new-password"
                                  :required="! $isEdit" />
                </div>

                <div>
                    <x-input-label for="password_confirmation" value="Confirmar contraseña" />
                    <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full"
                                  autocomplete="new-password" />
                </div>

                <div class="flex items-center gap-3">
                    <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                        {{ $isEdit ? 'Guardar cambios' : 'Crear usuario' }}
                    </button>
                    <a href="{{ route('users.index') }}"
                       class="rounded-lg border border-gray-300 bg-white px-6 py-3 text-sm font-medium text-navy transition hover:border-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                        Cancelar
                    </a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>