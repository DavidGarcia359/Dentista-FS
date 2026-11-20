<?php
$activeTab = 'accessibility';
$canManageSettings = $canManageSettings ?? false;
require __DIR__ . '/../partials/settings_tabs.php';
?>

<div x-data="dentalAccessibility()" x-init="init()" class="space-y-6">
    <!-- Barra de estado y selector rápido de modo activo -->
    <div class="card p-4 sm:p-5">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div class="space-y-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-navy dark:text-night-text">Modo visual activo:</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-gold/20 px-3 py-0.5 text-xs font-semibold text-navy dark:text-gold-light"
                          x-text="state.theme === 'dark' ? 'Modo Oscuro' : 'Modo Claro'"></span>
                    <span class="text-xs text-gray-500 dark:text-night-muted"
                          x-text="'Fuente ' + state.fontSize + ' px · Zoom ' + state.zoom + '%'"></span>
                </div>
                <p class="text-xs text-gray-600 dark:text-night-muted">
                    Los tonos <strong>Claro</strong> y <strong>Oscuro</strong> son totalmente independientes: cambiar uno no modifica ni reinicia el otro.
                </p>
            </div>

            <div class="flex flex-wrap gap-2 shrink-0">
                <button type="button"
                        @click="setTheme('light')"
                        :aria-pressed="state.theme === 'light'"
                        :class="state.theme === 'light'
                            ? 'bg-navy text-white border-navy shadow-sm'
                            : 'bg-white text-navy border-gray-300 hover:bg-gold/10 dark:bg-night-elevated dark:text-night-text dark:border-white/15'"
                        class="inline-flex min-h-[44px] flex-1 sm:flex-none items-center justify-center gap-2 rounded-xl border px-4 py-2 text-sm font-semibold transition">
                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="4"/>
                        <path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/>
                    </svg>
                    <span>Modo Claro</span>
                </button>

                <button type="button"
                        @click="setTheme('dark')"
                        :aria-pressed="state.theme === 'dark'"
                        :class="state.theme === 'dark'
                            ? 'bg-gold text-navy-dark border-gold shadow-sm'
                            : 'bg-white text-navy border-gray-300 hover:bg-gold/10 dark:bg-night-elevated dark:text-night-text dark:border-white/15'"
                        class="inline-flex min-h-[44px] flex-1 sm:flex-none items-center justify-center gap-2 rounded-xl border px-4 py-2 text-sm font-semibold transition">
                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/>
                    </svg>
                    <span>Modo Oscuro</span>
                </button>
            </div>
        </div>

        <div x-show="notice" x-cloak
             class="mt-3 rounded-lg bg-gold/15 px-3 py-2 text-xs font-medium text-navy dark:text-gold-light"
             role="status"
             x-text="notice"></div>
    </div>

    <!-- Tonos claros y tonos oscuros independientes -->
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <!-- Tono Claro -->
        <section class="card p-4 sm:p-5 space-y-4" aria-labelledby="light-tones-heading">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="light-tones-heading" class="text-base font-semibold text-navy dark:text-night-text">
                        Tono Claro (independiente)
                    </h2>
                    <p class="text-xs text-gray-600 dark:text-night-muted">
                        Define cómo se ve la aplicación cuando activas el Modo Claro.
                    </p>
                </div>
                <template x-if="state.theme === 'dark'">
                    <button type="button"
                            @click="setTheme('light')"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-gold/50 bg-gold/10 px-3 py-1.5 text-xs font-semibold text-navy transition hover:bg-gold/20 dark:text-gold-light">
                        Ver en Modo Claro
                    </button>
                </template>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <template x-for="tone in lightTones" :key="tone.id">
                    <button type="button"
                            @click="pickLightTone(tone.id)"
                            :aria-pressed="state.lightTone === tone.id"
                            :class="state.lightTone === tone.id
                                ? 'border-navy ring-2 ring-gold bg-gold/10 dark:border-gold'
                                : 'border-gray-200 hover:border-gold/60 bg-white dark:bg-night-elevated dark:border-white/10'"
                            class="flex min-h-[44px] flex-col gap-2.5 rounded-xl border p-3 text-left transition">
                        <div class="flex w-full items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold text-navy dark:text-night-text" x-text="tone.name"></div>
                                <div class="mt-0.5 text-xs text-gray-600 dark:text-night-muted" x-text="tone.desc"></div>
                            </div>
                            <span x-show="state.lightTone === tone.id"
                                  class="shrink-0 rounded-full bg-navy px-2 py-0.5 text-[11px] font-semibold text-white dark:bg-gold dark:text-navy-dark">
                                Elegido
                            </span>
                        </div>

                        <!-- Mini muestra fiel al tono sin sobrescrituras -->
                        <div class="tone-fixed flex w-full items-center gap-2 rounded-lg border p-2"
                             :style="'background:' + tone.surface + '; border-color:' + tone.border">
                            <span class="tone-fixed h-6 w-6 shrink-0 rounded-md border"
                                  :style="'background:' + tone.card + '; border-color:' + tone.border"></span>
                            <span class="tone-fixed h-6 w-6 shrink-0 rounded-md"
                                  :style="'background:' + tone.accent"></span>
                            <span class="tone-fixed text-xs font-medium truncate"
                                  :style="'color:' + tone.text">Texto · AA</span>
                        </div>
                    </button>
                </template>
            </div>
        </section>

        <!-- Tono Oscuro -->
        <section class="card p-4 sm:p-5 space-y-4" aria-labelledby="dark-tones-heading">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="dark-tones-heading" class="text-base font-semibold text-navy dark:text-night-text">
                        Tono Oscuro (independiente)
                    </h2>
                    <p class="text-xs text-gray-600 dark:text-night-muted">
                        Define cómo se ve la aplicación cuando activas el Modo Oscuro.
                    </p>
                </div>
                <template x-if="state.theme === 'light'">
                    <button type="button"
                            @click="setTheme('dark')"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-lg border border-gold/50 bg-gold/10 px-3 py-1.5 text-xs font-semibold text-navy transition hover:bg-gold/20 dark:text-gold-light">
                        Ver en Modo Oscuro
                    </button>
                </template>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <template x-for="tone in darkTones" :key="tone.id">
                    <button type="button"
                            @click="pickDarkTone(tone.id)"
                            :aria-pressed="state.darkTone === tone.id"
                            :class="state.darkTone === tone.id
                                ? 'border-navy ring-2 ring-gold bg-gold/10 dark:border-gold'
                                : 'border-gray-200 hover:border-gold/60 bg-white dark:bg-night-elevated dark:border-white/10'"
                            class="flex min-h-[44px] flex-col gap-2.5 rounded-xl border p-3 text-left transition">
                        <div class="flex w-full items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold text-navy dark:text-night-text" x-text="tone.name"></div>
                                <div class="mt-0.5 text-xs text-gray-600 dark:text-night-muted" x-text="tone.desc"></div>
                            </div>
                            <span x-show="state.darkTone === tone.id"
                                  class="shrink-0 rounded-full bg-navy px-2 py-0.5 text-[11px] font-semibold text-white dark:bg-gold dark:text-navy-dark">
                                Elegido
                            </span>
                        </div>

                        <!-- Mini muestra fiel al tono oscuro -->
                        <div class="tone-fixed flex w-full items-center gap-2 rounded-lg border p-2"
                             :style="'background:' + tone.bg + '; border-color:' + tone.border">
                            <span class="tone-fixed h-6 w-6 shrink-0 rounded-md border"
                                  :style="'background:' + tone.card + '; border-color:' + tone.border"></span>
                            <span class="tone-fixed h-6 w-6 shrink-0 rounded-md"
                                  :style="'background:' + tone.elevated"></span>
                            <span class="tone-fixed text-xs font-medium truncate"
                                  :style="'color:' + tone.text">Texto · AA</span>
                        </div>
                    </button>
                </template>
            </div>
        </section>
    </div>

    <!-- Tamaño de fuente y Zoom -->
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Tamaño de fuente -->
        <section class="card p-4 sm:p-5 space-y-4" aria-labelledby="font-size-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 id="font-size-heading" class="text-base font-semibold text-navy dark:text-night-text">
                        Tamaño de fuente
                    </h2>
                    <p class="text-xs text-gray-600 dark:text-night-muted">
                        Escala textos, etiquetas y controles de lectura.
                    </p>
                </div>
                <span class="rounded-full bg-navy/10 px-3 py-1 text-xs font-semibold text-navy dark:bg-gold/15 dark:text-gold-light"
                      x-text="state.fontSize + ' px (' + Math.round((state.fontSize / 16) * 100) + '%)'"></span>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <template x-for="preset in fontPresets" :key="preset.value">
                    <button type="button"
                            @click="setFontSize(preset.value)"
                            :aria-pressed="state.fontSize === preset.value"
                            :class="state.fontSize === preset.value
                                ? 'bg-navy text-white border-navy ring-2 ring-gold/60'
                                : 'bg-white text-navy border-gray-200 hover:bg-gold/10 dark:bg-night-elevated dark:text-night-text dark:border-white/10'"
                            class="flex min-h-[44px] flex-col items-center justify-center rounded-xl border px-3 py-2 text-center transition">
                        <span class="text-sm font-semibold" x-text="preset.label"></span>
                        <span class="text-[11px] opacity-80" x-text="preset.value + ' px'"></span>
                    </button>
                </template>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button type="button"
                        @click="setFontSize(state.fontSize - 1)"
                        :disabled="state.fontSize <= 14"
                        aria-label="Reducir tamaño de fuente"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-gray-300 bg-white text-lg font-bold text-navy transition hover:bg-gold/10 disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    −
                </button>
                <input type="range"
                       min="14"
                       max="20"
                       step="1"
                       aria-label="Control deslizante de tamaño de fuente"
                       :value="state.fontSize"
                       @input="setFontSize($event.target.value)"
                       class="h-2 w-full cursor-pointer accent-gold">
                <button type="button"
                        @click="setFontSize(state.fontSize + 1)"
                        :disabled="state.fontSize >= 20"
                        aria-label="Aumentar tamaño de fuente"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-gray-300 bg-white text-lg font-bold text-navy transition hover:bg-gold/10 disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    +
                </button>
            </div>
        </section>

        <!-- Zoom de pantalla -->
        <section class="card p-4 sm:p-5 space-y-4" aria-labelledby="zoom-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 id="zoom-heading" class="text-base font-semibold text-navy dark:text-night-text">
                        Zoom de pantalla
                    </h2>
                    <p class="text-xs text-gray-600 dark:text-night-muted">
                        Ajusta la escala general de tarjetas, botones y agenda.
                    </p>
                </div>
                <span class="rounded-full bg-navy/10 px-3 py-1 text-xs font-semibold text-navy dark:bg-gold/15 dark:text-gold-light"
                      x-text="state.zoom + '%'"></span>
            </div>

            <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                <template x-for="z in zoomPresets" :key="z">
                    <button type="button"
                            @click="setZoom(z)"
                            :aria-pressed="state.zoom === z"
                            :class="state.zoom === z
                                ? 'bg-navy text-white border-navy ring-2 ring-gold/60'
                                : 'bg-white text-navy border-gray-200 hover:bg-gold/10 dark:bg-night-elevated dark:text-night-text dark:border-white/10'"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-xl border px-2 py-2 text-sm font-semibold transition"
                            x-text="z + '%'"></button>
                </template>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button type="button"
                        @click="setZoom(state.zoom - 5)"
                        :disabled="state.zoom <= 85"
                        aria-label="Reducir zoom"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-gray-300 bg-white text-lg font-bold text-navy transition hover:bg-gold/10 disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    −
                </button>
                <input type="range"
                       min="85"
                       max="120"
                       step="5"
                       aria-label="Control deslizante de zoom"
                       :value="state.zoom"
                       @input="setZoom($event.target.value)"
                       class="h-2 w-full cursor-pointer accent-gold">
                <button type="button"
                        @click="setZoom(state.zoom + 5)"
                        :disabled="state.zoom >= 120"
                        aria-label="Aumentar zoom"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-gray-300 bg-white text-lg font-bold text-navy transition hover:bg-gold/10 disabled:opacity-40 dark:border-white/15 dark:bg-night-elevated dark:text-night-text">
                    +
                </button>
            </div>
        </section>
    </div>

    <!-- Vista previa en vivo y restablecimiento -->
    <section class="card p-4 sm:p-5 space-y-4" aria-labelledby="preview-heading">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="preview-heading" class="text-base font-semibold text-navy dark:text-night-text">
                    Vista previa en vivo
                </h2>
                <p class="text-xs text-gray-600 dark:text-night-muted">
                    Comprueba legibilidad, botones táctiles y contraste antes de volver a la agenda.
                </p>
            </div>
            <button type="button"
                    @click="resetAll()"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-navy transition hover:bg-gold/10 dark:border-white/15 dark:bg-night-elevated dark:text-night-text dark:hover:bg-white/5">
                Restablecer valores predeterminados
            </button>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-night-elevated">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-gold/20 px-2.5 py-0.5 text-xs font-semibold text-navy dark:text-gold-light">
                            10:30 – 11:15
                        </span>
                        <span class="text-sm font-semibold text-navy dark:text-night-text">
                            María Guadalupe López · Sillón 1
                        </span>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-night-muted">
                        Limpieza dental y revisión · Total estimado: $500.00 MXN
                    </p>
                </div>

                <div class="flex flex-wrap gap-2 shrink-0">
                    <span class="btn-touch btn-touch-primary text-sm">Confirmar</span>
                    <span class="btn-touch btn-touch-gold text-sm">Cobrar</span>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    window.dentalAccessibility = function () {
        return {
            state: window.DentalAppearance ? window.DentalAppearance.get() : {
                theme: 'light',
                lightTone: 'clinical',
                darkTone: 'night',
                fontSize: 16,
                zoom: 100
            },
            notice: '',
            noticeTimer: null,
            lightTones: [
                {
                    id: 'clinical',
                    name: 'Azul Clínico',
                    desc: 'Original Dental FS suave.',
                    surface: '#E3EAF5',
                    card: '#F6F9FD',
                    accent: '#0B2447',
                    border: '#C7D3E4',
                    text: '#2C3A52'
                },
                {
                    id: 'pure',
                    name: 'Blanco Puro',
                    desc: 'Limpio y neutro.',
                    surface: '#F3F5F8',
                    card: '#FFFFFF',
                    accent: '#0F172A',
                    border: '#D4DCE6',
                    text: '#1E293B'
                },
                {
                    id: 'warm',
                    name: 'Crema Cálido',
                    desc: 'Menos brillo, tono papel.',
                    surface: '#F3ECE0',
                    card: '#FBF8F2',
                    accent: '#1E293B',
                    border: '#D7C8B2',
                    text: '#2E251B'
                },
                {
                    id: 'sage',
                    name: 'Menta Clínica',
                    desc: 'Verde suave relajante.',
                    surface: '#E2EFEA',
                    card: '#F5FAF8',
                    accent: '#0E322C',
                    border: '#B9D3C9',
                    text: '#1B342D'
                },
                {
                    id: 'contrast',
                    name: 'Alto Contraste',
                    desc: 'Bordes y texto intensos.',
                    surface: '#FFFFFF',
                    card: '#FFFFFF',
                    accent: '#051329',
                    border: '#475569',
                    text: '#090E17'
                }
            ],
            darkTones: [
                {
                    id: 'night',
                    name: 'Azul Noche',
                    desc: 'Original Dental FS nocturno.',
                    bg: '#0B1526',
                    card: '#111E34',
                    elevated: '#182A44',
                    border: 'rgba(255,255,255,0.14)',
                    text: '#E2E9F3'
                },
                {
                    id: 'amoled',
                    name: 'Negro AMOLED',
                    desc: 'Negro puro para OLED/móvil.',
                    bg: '#000000',
                    card: '#0B0F17',
                    elevated: '#151B26',
                    border: 'rgba(255,255,255,0.18)',
                    text: '#F0F6FC'
                },
                {
                    id: 'slate',
                    name: 'Gris Pizarra',
                    desc: 'Oscuro neutro equilibrado.',
                    bg: '#17191E',
                    card: '#21242B',
                    elevated: '#2B303A',
                    border: 'rgba(255,255,255,0.14)',
                    text: '#ECEEF2'
                },
                {
                    id: 'sepia',
                    name: 'Carbón Cálido',
                    desc: 'Oscuro cálido sin luz azul.',
                    bg: '#161310',
                    card: '#211C17',
                    elevated: '#2D2620',
                    border: 'rgba(240,224,200,0.16)',
                    text: '#ECE4D8'
                },
                {
                    id: 'contrast',
                    name: 'Alto Contraste',
                    desc: 'Blanco nítido y bordes altos.',
                    bg: '#05070B',
                    card: '#0F141E',
                    elevated: '#1A2333',
                    border: 'rgba(226,232,240,0.34)',
                    text: '#FFFFFF'
                }
            ],
            fontPresets: [
                { value: 14, label: 'Pequeña' },
                { value: 16, label: 'Normal' },
                { value: 18, label: 'Grande' },
                { value: 20, label: 'Extra grande' }
            ],
            zoomPresets: [85, 90, 100, 110, 120],
            init: function () {
                var self = this;
                if (window.DentalAppearance) {
                    self.state = window.DentalAppearance.get();
                }
                window.addEventListener('dentalfs:appearance-changed', function (ev) {
                    if (ev && ev.detail) self.state = ev.detail;
                });
            },
            flashNotice: function (msg) {
                var self = this;
                self.notice = msg;
                clearTimeout(self.noticeTimer);
                self.noticeTimer = setTimeout(function () {
                    self.notice = '';
                }, 4000);
            },
            setTheme: function (theme) {
                if (!window.DentalAppearance) return;
                this.state = window.DentalAppearance.set({ theme: theme });
            },
            pickLightTone: function (id) {
                if (!window.DentalAppearance) return;
                var tone = this.lightTones.find(function (t) { return t.id === id; });
                this.state = window.DentalAppearance.set({ lightTone: id });
                if (this.state.theme === 'dark') {
                    this.flashNotice('Tono Claro "' + (tone ? tone.name : id) + '" guardado sin cambiar tu Tono Oscuro actual.');
                } else {
                    this.flashNotice('Tono Claro cambiado a "' + (tone ? tone.name : id) + '".');
                }
            },
            pickDarkTone: function (id) {
                if (!window.DentalAppearance) return;
                var tone = this.darkTones.find(function (t) { return t.id === id; });
                this.state = window.DentalAppearance.set({ darkTone: id });
                if (this.state.theme === 'light') {
                    this.flashNotice('Tono Oscuro "' + (tone ? tone.name : id) + '" guardado sin cambiar tu Tono Claro actual.');
                } else {
                    this.flashNotice('Tono Oscuro cambiado a "' + (tone ? tone.name : id) + '".');
                }
            },
            setFontSize: function (val) {
                if (!window.DentalAppearance) return;
                this.state = window.DentalAppearance.set({ fontSize: parseInt(val, 10) });
            },
            setZoom: function (val) {
                if (!window.DentalAppearance) return;
                this.state = window.DentalAppearance.set({ zoom: parseInt(val, 10) });
            },
            resetAll: function () {
                if (!window.DentalAppearance) return;
                this.state = window.DentalAppearance.reset();
                this.flashNotice('Se restablecieron los tonos, fuente (16 px) y zoom (100%) predeterminados.');
            }
        };
    }
</script>
