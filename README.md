# Dental FS

Sistema administrativo para el consultorio dental **Dental FS** (Navojoa, Sonora, México).
Laravel 12 · Blade + Alpine.js + Tailwind CSS · MySQL/MariaDB · tablet-first · con modo oscuro.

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

Opcional: datos de demostración (pacientes, citas, recordatorios, plan de tratamiento y pago):

```bash
php artisan db:seed --class=DemoDataSeeder
```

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

## Cómo ejecutarlo:
```bash
1- Start-Process C:\xampp\mysql\bin\mysqld.exe -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini'
2- cd "C:ruta del repositorio\dentistaFS"
3- C:\xampp\php\php.exe -S localhost:8000 -t public
4- En el navegador: http://localhost:8000/
```

## Estructura relevante

- `config/permissions.php` — matriz de roles y permisos (único lugar de configuración).
- `app/Enums/` — roles, tipos de prestador, estatus de cita, recordatorios, planes de tratamiento y métodos de pago.
- `app/Models/` — modelos del dominio (Fase 1 y 2).
- `app/Services/` — `ScheduleService`, `AppointmentService` (empalmes), `AvailabilityService` (huecos), `ReminderService`, `WhatsAppManualSender`.
- `database/seeders/` — datos de ejemplo (2 sillones, 3 dentistas, usuarios por rol, catálogo de procedimientos, configuraciones) y `DemoDataSeeder`.
- `resources/css/app.css` — tokens de marca (azul marino/dorado), paleta `night` y utilidades táctiles.
- `tailwind.config.js` — `darkMode: 'class'` y paleta del modo oscuro (azul desaturado + blanco suave para cuidar la vista).
- `public/manifest.json` e iconos — PWA instalable en la tablet.

## Módulos

- **Agenda**: vista día y semana, alta/edición con validación de empalmes, buscador de disponibilidad, seguimientos, series, borrar.
- **Recordatorios**: casilla de pendientes con botones `wa.me`, marcar enviado y registrar respuesta.
- **Pacientes**: ficha, historia clínica, notas de evolución, adjuntos, presupuestos, pagos y citas.
- **Reportes** (solo admin): ingresos, pacientes nuevos, tratamientos, precio vs base, asistencia. Exportar CSV.
- **Configuración** (solo admin): horario laboral, regla de recordatorios, registro y bloqueos.
- **Usuarios** (solo admin): crear, editar y activar/desactivar. No se eliminan (se desactivan) para conservar auditoría.
- **Modo oscuro**: interruptor en el menú (escritorio y móvil), persiste en `localStorage`, respeta `prefers-color-scheme`.
  Paleta desaturada con blanco suave `#E2E9F3` para reducir el deslumbramiento.

## Fases implementadas

| Fase | Contenido |
|------|-----------|
| **0** | Base: marca, login, roles/perfiles, dashboard, migraciones, audit_logs, PWA. Rama `jb`. |
| **1** | Agenda: vista día/semana, validación de empalmes (2 sillones), búsqueda de huecos, recordatorios WhatsApp. |
| **2** | Expediente paciente (historia clínica, notas, adjuntos), presupuestos con partidas, pagos/anticipos, reportes (admin). |
| **3** | Usuarios (solo admin): crear/editar/activar-desactivar; no se eliminan (se desactivan) para conservar auditoría. |
| **Extra** | Modo oscuro con paleta para cuidar la vista (ver `docs/REQUERIMIENTOS.md`). |

> Detalle de cada fase en `docs/REQUERIMIENTOS.md`; contexto y decisiones tomadas en `docs/DECISIONES_PENDIENTES.md`.

## Fases pendientes y trabajo futuro

- **Fase 4**: no iniciada — pendiente de confirmar contenido (candidatas: odontograma interactivo, firma digital de presupuestos,
  WhatsApp Cloud API automático, portal de pacientes).
- **Fiabilidad/seguridad** pendiente de implementar: comando de backup (`php artisan backup:run`) con dump de BD + archivos
  y rotación; documentación de restauración. (Ver pagos/seguridad en docs.)
- **Pendientes de confirmar con el cliente**: lista real de precios/duraciones por procedimiento, horario laboral real,
  reglamento oficial de cancelación, logo definitivo, tamaño típico de adjuntos, y quién se encargará del soporte.
- **Pendientes de decisión técnica** (documentadas, sin resolver): ver `docs/DECISIONES_PENDIENTES.md`.

## Rama de trabajo

Se trabaja en `dev` o ramas `feature/*`. Fase 0, 1 y 2 quedaron en la rama `jb` por indicación del cliente.
`main` solo recibe integraciones aprobadas. No se hace push sin indicación expresa.

## Más información

- Reglas para sesiones de desarrollo: `AGENTS.md`
- Contexto completo y fases: `docs/REQUERIMIENTOS.md`
- Decisiones y pendientes con el cliente: `docs/DECISIONES_PENDIENTES.md`
