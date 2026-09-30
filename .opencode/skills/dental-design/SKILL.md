---
name: dental-design
description: Design system of Dental FS — brand colors (navy #0B2447 / gold #D4AF37), dark mode "night" palette, Figtree font, touch-friendly buttons, cards, nav topbar and visual-comfort rules ported from the Laravel branch. Use when creating or editing any view, layout, component, CSS or Tailwind config in this project, or when the user mentions diseño, colores, estilo, modo oscuro, dark mode, branding, botones, tablas, tarjetas or "el mismo estilo que Laravel".
---

# Dental FS — Sistema de diseño (portado de la rama Laravel `jb`)

Este skill reproduce **exactamente** el estilo visual que ya existe en la rama histórica
`jb` (Laravel + Vite + Tailwind). Cualquier vista nueva del núcleo PHP puro debe usar
este sistema para que la interfaz no cambie.

## Fuentes originales (consulta con `git show` si necesitas el código completo)

- `git show jb:resources/css/app.css` — tokens CSS, clases de componentes, confort visual.
- `git show jb:tailwind.config.js` — paleta Tailwind, darkMode, fuente.
- `git show jb:resources/views/layouts/navigation.blade.php` — topbar/nav completo.
- `git show jb:resources/views/layouts/app.blade.php` — layout base + script anti-parpadeo.
- Vista PHP actual que debe heredar esto: `views/layouts/main.php`.

## Paleta de marca (provisional hasta el logo oficial)

| Token | Hex | Uso |
|---|---|---|
| `navy` (DEFAULT) | `#0B2447` | Topbar, botones primarios, títulos |
| `navy-dark` | `#071A35` | Texto sobre dorado, hover profundo |
| `navy-light` | `#12315F` | Hover de botón primario |
| `gold` (DEFAULT) | `#D4AF37` | Acentos, borde de activo, iconos |
| `gold-light` | `#E6C97C` | Enlaces sobre navy, hover dorado |
| `gold-dark` | `#A8871F` | Estados activos de dorado |
| `surface` | `#F5F7FB` | Fondo de página en claro |
| texto base (claro) | `#2C3A52` | Body (azul pizarra suave, no negro puro) |

**Regla de contraste:** navy sobre dorado (`text-navy-dark` en botones dorados), nunca
texto blanco puro sobre dorado. `theme-color` del PWA/manifest: `#0B2447`.

## Modo oscuro "night" (cuidado de la vista)

| Token | Hex | Uso |
|---|---|---|
| `night` | `#0B1526` | Fondo de página (`dark:bg-night`) |
| `night-card` | `#111E34` | Tarjetas/header (`dark:bg-night-card`) |
| `night-elevated` | `#182A44` | Menús elevados, dropdowns |
| `night-text` | `#E2E9F3` | Texto en oscuro (**sustituye a `white` puro**) |
| `night-muted` | `#9FB0C8` | Texto secundario en oscuro |

Reglas no negociables del modo oscuro:

- `darkMode: 'class'` en el config de Tailwind + clase `dark` en `<html>`.
- El blanco puro deslumbra: en oscuro usar `dark:text-night-text` (o mapear
  `.dark .dark\:text-white { color: var(--color-night-text); }` como en `app.css`).
- Bordes en oscuro: `dark:border-white/10`; divisores: `dark:divide-white/5`.
- `caret-color` dorado en inputs/select/textarea en oscuro.
- `::selection` dorado translúcido (25% en claro, 35% en oscuro).
- Transición suave de tema: `transition: background-color .25s, color .25s, border-color .25s`
  en `body` y `.min-h-screen`.
- `[x-cloak] { display:none !important }` para evitar parpadeo de Alpine.

### Persistencia del tema (sin parpadeo)

Clave de localStorage: **`dentalfs-theme`** (`'dark'` | `'light'`). Script **antes** del
CSS en `<head>`:

```html
<script>
    (function () {
        const stored = localStorage.getItem('dentalfs-theme');
        const dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>
```

Toggle (Alpine): alterna `document.documentElement.classList.toggle('dark')` y guarda en
`dentalfs-theme`. Iconos: sol (`M12 3v1.5...` paths del nav de `jb`) / luna (`M21.752 15.002...`).

## Tipografía

- Fuente: **Figtree** 400/500/600/700 vía `https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap`
  con `preconnect` a `https://fonts.bunny.net`. Fallback: `defaultTheme.fontFamily.sans`.
- Body: `font-sans antialiased`, color `var(--text-base)`.

## Componentes (clases de `app.css`, `@layer components`)

Como el núcleo PHP puro usa **Tailwind CDN (sin build)**, `@apply` no existe: define estas
clases en un bloque `<style>` con CSS plano (mismas reglas):

| Clase | Receta |
|---|---|
| `.btn-touch` | `inline-flex; align-items:center; justify-content:center; gap:.5rem; border-radius:.75rem; font-weight:600; transition; min-height:44px; padding:.75rem 1rem;` + `:active { transform: scale(.95) }` |
| `.btn-touch-primary` | `.btn-touch` + `background:#0B2447; color:#fff;` hover `#12315F` |
| `.btn-touch-gold` | `.btn-touch` + `background:#D4AF37; color:#071A35;` hover `#E6C97C` |
| `.card` | `background:#fff; border-radius:1rem; box-shadow:0 1px 2px rgb(0 0 0 / .05); border:1px solid #e5e7eb;` dark: `background:#111E34; border-color:rgb(255 255 255 / .1)` |
| `.section-title` | `font-size:1.25rem; font-weight:600; line-height:1.25; color:#0B2447;` dark: `color:#fff` |

**Tablet-first:** todo botón/acción tocable usa `btn-touch*` (mín. 44px de alto).

## Estructura de layout (topbar navy)

- Página: `<div class="min-h-screen bg-surface dark:bg-night">`.
- Nav: `bg-navy border-b border-white/10`, alto de barra `h-16`, contenido `max-w-7xl px-4 sm:px-6 lg:px-8`.
- Marca a la izquierda (logo dorado); enlaces de escritorio:
  inactivo `text-gold-light hover:text-white hover:border-white/40`,
  activo `text-white border-gold`, todos `border-b-2 px-3 pt-1 text-sm font-medium transition`.
- Menú móvil (hamburguesa Alpine `open`): inactivo `text-gold-light`,
  activo `bg-white/10 text-white border-gold border-l-4`, ítems `block w-full px-4 py-3`.
- Usuario a la derecha: nombre + badge de rol `rounded-full bg-white/10 px-2 py-0.5 text-xs text-white`;
  dropdown con `night-elevated`.
- Header de página (opcional): `bg-white shadow-sm border-b border-gray-200 dark:bg-night-card dark:border-white/10`, inner `max-w-7xl mx-auto py-4 px-4`.
- Permisos: los enlaces se muestran según la matriz de `config/permissions.php`
  (`@can` en Blade → `Gate::allows()` en PHP puro; ocultar, no deshabilitar).

## Patrones de contenido (usados en vistas de `jb`)

- Tarjetas/KPI: `.card` + `p-4`; etiqueta `text-sm text-gray-500 dark:text-night-muted`, valor `font-semibold text-navy dark:text-white`.
- Tablas: encabezado `px-4 py-3` texto gris, filas `divide-y divide-gray-100 dark:divide-white/5`,
  hover de fila `hover:bg-gold/5 dark:hover:bg-white/5`.
- Badges de estado: `rounded-full px-2.5 py-1 text-xs font-semibold` con fondo semitransparente
  (éxito verde, error rojo, rol `bg-navy/10 text-navy dark:bg-white/10 dark:text-white`).
- Formularios: inputs `rounded-lg border border-gray-300 px-3 py-2.5 focus:border-navy focus:outline-none`
  (en oscuro: `dark:border-white/15 dark:bg-night-elevated`), labels `text-sm font-medium text-gray-700 dark:text-night-text`.
- Errores: `rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700`.
- Fondo del `select`/`option` en oscuro debe pintarse explícitamente (Chrome usa el color del sistema).

## Al editar vistas del núcleo PHP puro

1. Extiende el `tailwind.config` de `views/layouts/main.php` con la paleta completa
   (navy con `dark/light`, gold con `light/dark`, `surface`, `night.*`) y `darkMode: 'class'`.
2. Añade tokens CSS (`:root` y `.dark`), las clases de componentes y las reglas de confort
   visual en un `<style>` (CSS plano, sin `@apply`).
3. Inserta el script anti-parpadeo del tema antes del CSS y el toggle con `dentalfs-theme`.
4. Carga Figtree desde fonts.bunny.net con preconnect.
5. Respeta los patrones de topbar/tablas/badges listados arriba; UI en español es-MX.
6. Si dudas de un detalle, compara con la vista homóloga de `jb`
   (`git show jb:resources/views/...`) — ese diseño es la referencia.
