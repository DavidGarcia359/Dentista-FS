<x-guest-layout>
    <div class="px-6 py-8 sm:px-8">
        <h2 class="text-2xl font-bold text-navy dark:text-white">Iniciar sesión</h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Sistema Dental FS</p>

        <!-- Session Status -->
        <x-auth-session-status class="mt-4" :status="session('status')" />

        <form method="POST" action="{{ route('login') }}" class="mt-6">
            @csrf

            <!-- Email Address -->
            <div>
                <x-input-label for="email" :value="__('Correo electrónico')" />
                <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <!-- Password -->
            <div class="mt-4">
                <x-input-label for="password" :value="__('Contraseña')" />

                <x-text-input id="password" class="mt-1 block w-full"
                                type="password"
                                name="password"
                                required autocomplete="current-password" />

                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div class="mt-6 flex items-center justify-between gap-4">
                @if (Route::has('password.request'))
                    <a class="text-sm text-navy underline hover:text-navy-light focus:outline-none dark:text-white" href="{{ route('password.request') }}">
                        ¿Olvidaste tu contraseña?
                    </a>
                @endif

                <button type="submit" class="btn-touch-primary ms-auto">
                    Entrar
                </button>
            </div>
        </form>
    </div>
</x-guest-layout>