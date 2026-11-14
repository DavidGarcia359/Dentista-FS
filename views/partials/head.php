<?php /** @var string|null $title */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B2447">
<link rel="manifest" href="/manifest.json">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<title><?= htmlspecialchars(($title ?? 'Dental FS') . ' · Dental FS', ENT_QUOTES) ?></title>

<!-- Tipografía: Figtree local en /vendor (funciona sin internet) -->
<link href="/vendor/fonts-local.css" rel="stylesheet">

<!-- Tema: antes del CSS para evitar parpadeo. Persiste en localStorage y respeta el sistema. -->
<script>
    (function () {
        const stored = localStorage.getItem('dentalfs-theme');
        const dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>

<!-- Tailwind: local en /vendor (funciona sin internet, sin CDNs) -->
<script src="/vendor/tailwind.js"></script>
<script>
    tailwind.config = {
        darkMode: 'class',
        theme: {
            extend: {
                fontFamily: { sans: ['Figtree', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                colors: {
                    navy: { DEFAULT: '#0B2447', dark: '#071A35', light: '#12315F' },
                    gold: { DEFAULT: '#D4AF37', light: '#E6C97C', dark: '#A8871F' },
                    surface: '#E3EAF5',
                    night: { DEFAULT: '#0B1526', card: '#111E34', elevated: '#182A44', text: '#E2E9F3', muted: '#9FB0C8' },
                },
            },
        },
    };
</script>

<!-- Alpine: local en /vendor (funciona sin internet) -->
<script defer src="/vendor/alpine.min.js"></script>

<!-- HTMX: local en /vendor (funciona sin internet) -->
<script defer src="/vendor/htmx.min.js"></script>

<!-- Service Worker: cache de assets estáticos (Fase 3). -->
<script>
    if ('serviceWorker' in navigator) {
        if ('caches' in window) {
            caches.delete('dentalfs-v1').catch(function () {});
        }
        navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).then(function (reg) {
            reg.update();
        }).catch(function () {});
    }
</script>

<!-- Tokens y componentes (CSS plano: el CDN no soporta @apply) -->
<style>
    :root {
        color-scheme: light;
        --color-navy: #0B2447;
        --color-navy-dark: #071A35;
        --color-navy-light: #12315F;
        --color-gold: #D4AF37;
        --color-gold-light: #E6C97C;
        /* Modo claro con color: fondo azul grisáceo y tarjetas tintadas.
           El blanco puro queda solo para campos de texto. */
        --color-surface: #E3EAF5;
        --color-card-light: #F6F9FD;
        --color-line: #C7D3E4;
        --color-night-card: #111E34;
        --color-night-elevated: #182A44;
        --color-night-text: #E2E9F3;
        --color-night-muted: #9FB0C8;
        --text-base: #2C3A52;
    }

    .dark {
        color-scheme: dark;
        --text-base: #D3DCE8;
    }

    body { color: var(--text-base); }

    /* Evita el parpadeo de los elementos Alpine antes de montarse. */
    [x-cloak] { display: none !important; }

    /* Botones tactiles grandes (tablet-first): altura minima 44px. */
    .btn-touch {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
        border-radius: .75rem; font-weight: 600; min-height: 44px; padding: .75rem 1rem;
        transition: background-color .15s ease, color .15s ease, transform .05s ease;
    }
    .btn-touch:active { transform: scale(.95); }
    .btn-touch-primary { background: var(--color-navy); color: #fff; }
    .btn-touch-primary:hover { background: var(--color-navy-light); }
    /* Texto navy sobre dorado para mantener contraste. */
    .btn-touch-gold { background: var(--color-gold); color: var(--color-navy-dark); }
    .btn-touch-gold:hover { background: var(--color-gold-light); }

    .card {
        background: var(--color-card-light); border-radius: 1rem; border: 1px solid var(--color-line);
        box-shadow: 0 1px 2px rgb(0 0 0 / .05);
    }
    .dark .card { background: var(--color-night-card); border-color: rgb(255 255 255 / .1); }

    /* Campos de texto en blanco para que destaquen sobre las tarjetas tintadas. */
    input, select, textarea { background: #fff; }
    .dark input, .dark select, .dark textarea { background: var(--color-night-elevated); }

    .section-title {
        font-size: 1.25rem; font-weight: 600; line-height: 1.25; color: var(--color-navy);
        border-inline-start: 4px solid var(--color-gold); padding-inline-start: .625rem;
    }
    .dark .section-title { color: #fff; }

    /* Confort visual (cuidado de la vista): el blanco puro deslumbra en oscuro.
       !important gana al CDN de Tailwind (inyectado despues en el head). */
    .dark .dark\:text-white, .dark .dark\:text-gray-100 { color: var(--color-night-text) !important; }
    .dark input, .dark select, .dark textarea { caret-color: var(--color-gold); }
    ::selection { background-color: rgb(212 175 55 / .25); }
    .dark ::selection { background-color: rgb(212 175 55 / .35); color: var(--color-night-text); }
    body, .min-h-screen { transition: background-color .25s ease, color .25s ease, border-color .25s ease; }
</style>
