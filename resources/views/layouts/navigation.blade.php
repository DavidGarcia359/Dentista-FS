<nav x-data="{ open: false }" class="bg-navy border-b border-white/10">
    <!-- Menú principal -->
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between">
            <div class="flex items-center">
                <!-- Marca -->
                <div class="flex items-center">
                    <a href="{{ route('dashboard') }}" class="focus:outline-none">
                        <x-application-logo :with-text="true" size="h-9 w-auto" />
                    </a>
                </div>

                <!-- Enlaces escritorio -->
                <nav class="hidden space-x-1 sm:ms-10 sm:flex" aria-label="Principal">
                    <a href="{{ route('dashboard') }}"
                       class="{{ request()->routeIs('dashboard') ? 'text-white border-gold' : 'text-gold-light hover:text-white hover:border-white/40' }} inline-flex items-center px-3 pt-1 border-b-2 text-sm font-medium focus:outline-none transition">
                        Inicio
                    </a>

                    @can('view.appointments')
                        <a href="{{ route('appointments.index') }}"
                           class="{{ request()->routeIs('appointments.*') ? 'text-white border-gold' : 'text-gold-light hover:text-white hover:border-white/40' }} inline-flex items-center px-3 pt-1 border-b-2 text-sm font-medium focus:outline-none transition">
                            Agenda
                        </a>
                    @endcan

                    @can('view.reminders')
                        <a href="{{ route('reminders.index') }}"
                           class="{{ request()->routeIs('reminders.*') ? 'text-white border-gold' : 'text-gold-light hover:text-white hover:border-white/40' }} inline-flex items-center px-3 pt-1 border-b-2 text-sm font-medium focus:outline-none transition">
                            Recordatorios
                        </a>
                    @endcan

                    @canany(['view.patients', 'view.patients.contact'])
                        <a href="{{ route('patients.index') }}"
                           class="{{ request()->routeIs('patients.*') ? 'text-white border-gold' : 'text-gold-light hover:text-white hover:border-white/40' }} inline-flex items-center px-3 pt-1 border-b-2 text-sm font-medium focus:outline-none transition">
                            Pacientes
                        </a>
                    @endcanany

                    @can('view.reports')
                        <a href="{{ route('reports.index') }}"
                           class="{{ request()->routeIs('reports.*') ? 'text-white border-gold' : 'text-gold-light hover:text-white hover:border-white/40' }} inline-flex items-center px-3 pt-1 border-b-2 text-sm font-medium focus:outline-none transition">
                            Reportes
                        </a>
                    @endcan
                </nav>
            </div>

            <!-- Usuario (escritorio) -->
            <div class="hidden sm:ms-6 sm:flex sm:items-center">
                <button type="button" x-data="{ dark: document.documentElement.classList.contains('dark') }"
                        @click="dark = !dark; document.documentElement.classList.toggle('dark', dark); localStorage.setItem('dentalfs-theme', dark ? 'dark' : 'light')"
                        class="me-1 inline-flex items-center rounded-lg p-2 text-gold-light transition hover:text-white focus:outline-none"
                        :title="dark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'">
                    <svg x-show="!dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1.5M12 19.5V21M4.5 12H3m18 0h-1.5M6.14 6.14l-1.06-1.06M18.92 18.92l-1.06-1.06M6.14 17.86l-1.06 1.06M18.92 5.08l-1.06 1.06M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <svg x-show="dark" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/>
                    </svg>
                </button>

                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-2 rounded-lg border border-transparent px-3 py-2 text-sm font-medium text-gold-light transition hover:text-white focus:outline-none">
                            <div>{{ Auth::user()->name }}</div>
                            <span class="rounded-full bg-white/10 px-2 py-0.5 text-xs text-white">{{ Auth::user()->role->label() }}</span>
                            <div class="ms-1">
                                <svg class="h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            Mi perfil
                        </x-dropdown-link>

                        @can('manage.users')
                            <x-dropdown-link :href="route('users.index')">
                                Usuarios
                            </x-dropdown-link>
                        @endcan

                        @can('manage.settings')
                            <x-dropdown-link :href="route('settings.index')">
                                Configuración
                            </x-dropdown-link>
                        @endcan

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault(); this.closest('form').submit();">
                                Cerrar sesión
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburguesa -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center rounded-md p-2 text-gold-light hover:text-white hover:bg-white/10 focus:outline-none">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Menú responsivo -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden border-t border-white/10 sm:hidden">
        <div class="space-y-1 pb-3 pt-2">
            <a href="{{ route('dashboard') }}"
               class="{{ request()->routeIs('dashboard') ? 'bg-white/10 text-white border-gold' : 'text-gold-light' }} block w-full border-l-4 px-4 py-3 text-base font-medium transition">
                Inicio
            </a>

            @can('view.appointments')
                <a href="{{ route('appointments.index') }}"
                   class="{{ request()->routeIs('appointments.*') ? 'bg-white/10 text-white border-gold' : 'text-gold-light' }} block w-full border-l-4 px-4 py-3 text-base font-medium transition">
                    Agenda
                </a>
            @endcan

            @can('view.reminders')
                <a href="{{ route('reminders.index') }}"
                   class="{{ request()->routeIs('reminders.*') ? 'bg-white/10 text-white border-gold' : 'text-gold-light' }} block w-full border-l-4 px-4 py-3 text-base font-medium transition">
                    Recordatorios
                </a>
            @endcan

            @canany(['view.patients', 'view.patients.contact'])
                <a href="{{ route('patients.index') }}"
                   class="{{ request()->routeIs('patients.*') ? 'bg-white/10 text-white border-gold' : 'text-gold-light' }} block w-full border-l-4 px-4 py-3 text-base font-medium transition">
                    Pacientes
                </a>
            @endcanany

            @can('view.reports')
                <a href="{{ route('reports.index') }}"
                   class="{{ request()->routeIs('reports.*') ? 'bg-white/10 text-white border-gold' : 'text-gold-light' }} block w-full border-l-4 px-4 py-3 text-base font-medium transition">
                    Reportes
                </a>
            @endcan
        </div>

        <!-- Opciones del usuario -->
        <div class="space-y-1 border-t border-white/10 pb-3 pt-4">
            <div class="px-4">
                <div class="text-base font-medium text-white">{{ Auth::user()->name }}</div>
                <div class="text-sm text-gold-light">{{ Auth::user()->role->label() }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <button type="button" x-data="{ dark: document.documentElement.classList.contains('dark') }"
                        @click="dark = !dark; document.documentElement.classList.toggle('dark', dark); localStorage.setItem('dentalfs-theme', dark ? 'dark' : 'light')"
                        class="flex w-full items-center gap-2 px-4 py-3 text-base text-gold-light transition hover:bg-white/10 hover:text-white">
                    <svg x-show="!dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1.5M12 19.5V21M4.5 12H3m18 0h-1.5M6.14 6.14l-1.06-1.06M18.92 18.92l-1.06-1.06M6.14 17.86l-1.06 1.06M18.92 5.08l-1.06 1.06M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <svg x-show="dark" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/>
                    </svg>
                    <span x-text="dark ? 'Modo claro' : 'Modo oscuro'"></span>
                </button>

                <a href="{{ route('profile.edit') }}" class="block px-4 py-3 text-base text-gold-light transition hover:text-white">
                    Mi perfil
                </a>

                @can('manage.users')
                    <a href="{{ route('users.index') }}" class="block px-4 py-3 text-base text-gold-light transition hover:text-white">
                        Usuarios
                    </a>
                @endcan

                @can('manage.settings')
                    <a href="{{ route('settings.index') }}" class="block px-4 py-3 text-base text-gold-light transition hover:text-white">
                        Configuración
                    </a>
                @endcan

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="block w-full px-4 py-3 text-start text-base text-gold-light transition hover:text-white">
                        Cerrar sesión
                    </button>
                </form>
            </div>
        </div>
    </div>
</nav>