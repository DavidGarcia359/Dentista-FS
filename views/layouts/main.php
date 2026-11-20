<?php
/** @var string $content @var array|null $user */
$user = $user ?? null;
$navPrimary = $nav['primary'] ?? [];
$navSecondary = $nav['secondary'] ?? [];
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
    <?= \Dental\Core\View::partial('partials/head', ['title' => $title ?? 'Dental FS']) ?>
</head>
<body class="font-sans antialiased" hx-boost="true">
    <div id="htmx-progress" class="pointer-events-none fixed inset-x-0 top-0 z-[100] h-0.5 origin-left scale-x-0 bg-gold opacity-0 transition-all duration-200"></div>
    <div class="min-h-screen bg-surface dark:bg-night">

        <!-- Barra principal (patron de navigation.blade.php de jb) -->
        <nav x-data="{ open: false }" class="border-b-2 border-gold/70 bg-navy">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex min-h-[4rem] items-center justify-between gap-3 py-1">
                    <!-- Marca -->
                    <a href="/dashboard" class="shrink-0 focus:outline-none">
                        <?= \Dental\Core\View::partial('components/logo', ['withText' => true, 'size' => 'h-9 w-auto']) ?>
                    </a>

                    <!-- Enlaces escritorio -->
                    <?= \Dental\Core\View::partial('components/navlinks', ['primary' => $navPrimary, 'secondary' => $navSecondary]) ?>

                    <!-- Usuario (escritorio) -->
                    <?php if ($user !== null): ?>
                        <div class="relative z-20 hidden shrink-0 lg:flex lg:items-center lg:gap-1.5">
                            <!-- Tema -->
                            <button type="button"
                                    x-data="{ dark: document.documentElement.classList.contains('dark') }"
                                    x-init="window.addEventListener('dentalfs:appearance-changed', function (e) { if (e.detail) dark = e.detail.theme === 'dark'; })"
                                    @click="dark = !dark; if (window.DentalAppearance) { window.DentalAppearance.set({ theme: dark ? 'dark' : 'light' }); } else { document.documentElement.classList.toggle('dark', dark); localStorage.setItem('dentalfs-theme', dark ? 'dark' : 'light'); }"
                                    class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg p-2 text-gold-light transition hover:bg-white/10 hover:text-white focus:outline-none"
                                    :title="dark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'">
                                <svg x-show="!dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1.5M12 19.5V21M4.5 12H3m18 0h-1.5M6.14 6.14l-1.06-1.06M18.92 18.92l-1.06-1.06M6.14 17.86l-1.06 1.06M18.92 5.08l-1.06 1.06M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                                </svg>
                                <svg x-show="dark" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/>
                                </svg>
                            </button>

                            <!-- Dropdown del usuario -->
                            <div class="relative" x-data="{ userOpen: false }" @click.outside="userOpen = false">
                                <button @click="userOpen = !userOpen"
                                        class="inline-flex min-h-[44px] items-center gap-2 rounded-lg border border-transparent px-2.5 py-2 text-sm font-medium text-gold-light transition hover:text-white focus:outline-none xl:px-3">
                                    <div class="max-w-[9rem] truncate xl:max-w-[14rem]"><?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?></div>
                                    <span class="hidden rounded-full bg-white/10 px-2 py-0.5 text-xs text-white 2xl:inline-flex"><?= htmlspecialchars(\Dental\Core\Role::label($user['role'] ?? ''), ENT_QUOTES) ?></span>
                                    <span class="ms-1">
                                        <svg class="h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                        </svg>
                                    </span>
                                </button>

                                <div x-show="userOpen" x-cloak
                                     class="absolute right-0 z-50 mt-2 w-48 rounded-xl border border-gray-200 bg-white py-1 shadow-lg dark:border-white/10 dark:bg-night-elevated">
                                    <a href="/configuracion/accesibilidad"
                                       class="block w-full px-4 py-2 text-start text-sm text-navy transition hover:bg-gold/10 dark:text-night-text dark:hover:bg-white/5">
                                        Accesibilidad
                                    </a>
                                    <form method="post" action="/logout" hx-boost="false">
                                        <?= \Dental\Core\Csrf::field() ?>
                                        <button type="submit"
                                                class="block w-full px-4 py-2 text-start text-sm text-navy transition hover:bg-gold/10 dark:text-night-text dark:hover:bg-white/5">
                                            Cerrar sesión
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Hamburguesa -->
                    <div class="-me-2 flex items-center lg:hidden">
                        <button @click="open = ! open"
                                aria-label="Abrir menú"
                                class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-md p-2 text-gold-light hover:text-white hover:bg-white/10 focus:outline-none">
                            <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Menu responsivo (móvil/tablet) -->
            <div :class="{'block': open, 'hidden': ! open}" class="hidden border-t border-white/10 lg:hidden">
                <?php $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH); ?>
                <div class="space-y-1 pb-3 pt-2">
                    <?php foreach ($navPrimary as $item): $active = $item['href'] === $path; ?>
                        <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES) ?>"
                           class="<?= $active
                               ? 'bg-white/10 text-white border-gold block w-full border-l-4 px-4 py-3 text-base font-medium transition'
                               : 'text-gold-light hover:bg-white/10 hover:text-white block w-full border-l-4 border-transparent px-4 py-3 text-base font-medium transition' ?>">
                            <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
                        </a>
                    <?php endforeach; ?>

                    <?php if ($navSecondary !== []): ?>
                        <div class="border-t border-white/10 pt-2 mt-2">
                            <p class="px-4 pb-1 text-xs font-semibold uppercase tracking-wide text-white/40">Más opciones</p>
                            <?php foreach ($navSecondary as $item): $active = $item['href'] === $path; ?>
                                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES) ?>"
                                   class="<?= $active
                                       ? 'bg-white/10 text-white border-gold block w-full border-l-4 px-4 py-3 text-base font-medium transition'
                                       : 'text-gold-light hover:bg-white/10 hover:text-white block w-full border-l-4 border-transparent px-4 py-3 text-base font-medium transition' ?>">
                                    <?= htmlspecialchars($item['label'], ENT_QUOTES) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($user !== null): ?>
                    <div class="space-y-1 border-t border-white/10 pb-3 pt-4">
                        <div class="px-4">
                            <div class="text-base font-medium text-white"><?= htmlspecialchars($user['name'] ?? '', ENT_QUOTES) ?></div>
                            <div class="text-sm text-gold-light"><?= htmlspecialchars(\Dental\Core\Role::label($user['role'] ?? ''), ENT_QUOTES) ?></div>
                        </div>

                        <div class="mt-3 space-y-1">
                            <button type="button"
                                    x-data="{ dark: document.documentElement.classList.contains('dark') }"
                                    x-init="window.addEventListener('dentalfs:appearance-changed', function (e) { if (e.detail) dark = e.detail.theme === 'dark'; })"
                                    @click="dark = !dark; if (window.DentalAppearance) { window.DentalAppearance.set({ theme: dark ? 'dark' : 'light' }); } else { document.documentElement.classList.toggle('dark', dark); localStorage.setItem('dentalfs-theme', dark ? 'dark' : 'light'); }"
                                    class="flex w-full items-center gap-2 px-4 py-3 text-base text-gold-light transition hover:bg-white/10 hover:text-white">
                                <svg x-show="!dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1.5M12 19.5V21M4.5 12H3m18 0h-1.5M6.14 6.14l-1.06-1.06M18.92 18.92l-1.06-1.06M6.14 17.86l-1.06 1.06M18.92 5.08l-1.06 1.06M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                                </svg>
                                <svg x-show="dark" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/>
                                </svg>
                                <span x-text="dark ? 'Modo claro' : 'Modo oscuro'"></span>
                            </button>

                            <form method="post" action="/logout" hx-boost="false">
                                <?= \Dental\Core\Csrf::field() ?>
                                <button type="submit"
                                        class="block w-full px-4 py-3 text-start text-base text-gold-light transition hover:text-white">
                                    Cerrar sesión
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </nav>

        <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
            <?= $content ?>
        </main>
    </div>
</body>
</html>
