# Dental FS

Sistema administrativo para el consultorio dental **Dental FS** (Navojoa, Sonora, México).
Laravel 12 · Blade + Alpine.js + Tailwind CSS · MySQL/MariaDB · tablet-first.

## Requisitos

- PHP 8.2+ (recomendado 8.3+ en servidor) con extensiones: `fileinfo, mbstring, openssl, pdo_mysql, zip, intl, gd, sodium`.
- Composer 2.
- MySQL/MariaDB (utf8mb4). En local puede usarse XAMPP/Laragon o `php artisan serve`.
- Node.js + npm solo para desarrollar (los assets compilados están en `public/build`).

## Configuración inicial

```bash
cp .env.example .env
php artisan key:generate
# edita .env: DB_CONNECTION=mysql, DB_DATABASE=dentista_fs, DB_USERNAME, DB_PASSWORD,
#            APP_NAME="Dental FS", APP_LOCALE=es, APP_FAKER_LOCALE=es_MX
#            SESSION_LIFETIME=60
php artisan migrate --seed
php artisan serve
```

La zona horaria ya está fijada en `config/app.php` a `America/Hermosillo`.

## Usuarios de ejemplo (seeders)

| Rol          | Correo                  | Contraseña |
|--------------|-------------------------|------------|
| Admin        | admin@dentalfs.test     | password   |
| Dentista     | dentista@dentalfs.test  | password   |
| Asistente    | asistente@dentalfs.test | password   |

> Cambia estas contraseñas antes de usar el sistema con datos reales.

## Desarrollo

```bash
npm install
npm run dev        # Vite en desarrollo
npm run build      # assets de producción (compilados y versionados en public/build)
php artisan test   # pruebas (PHPUnit, SQLite en memoria)
C:\xampp\php\php.exe vendor\bin\pint   # estilo de código (si php no está en PATH)
```

## Estructura relevante

- `config/permissions.php` — matriz de roles y permisos (único lugar de configuración).
- `app/Enums/` — roles, tipos de prestador, estatus de cita, recordatorios.
- `app/Models/` — modelos del dominio (Fase 1).
- `database/seeders/` — datos de ejemplo (2 sillones, 3 dentistas, usuarios por rol, catálogo de procedimientos, configuraciones).
- `resources/css/app.css` — tokens de marca (azul marino/dorado) y utilidades táctiles.
- `public/manifest.json` e iconos — PWA instalable en la tablet.

## Rama de trabajo

Se trabaja en `dev` o ramas `feature/*`. La Fase 0 se quedó en la rama `jb` por indicación del cliente.
`main` solo recibe integraciones aprobadas. No se hace push sin indicación expresa.

## Más información

- Reglas para sesiones de desarrollo: `AGENTS.md`
- Contexto completo y fases: `docs/REQUERIMIENTOS.md`
- Decisiones y pendientes con el cliente: `docs/DECISIONES_PENDIENTES.md`