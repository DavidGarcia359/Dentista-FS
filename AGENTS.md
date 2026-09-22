# AGENTS.md — Dental FS

Instrucciones para agentes de IA y futuras sesiones de desarrollo de **Dental FS**,
sistema administrativo de un consultorio dental (Navojoa, Sonora, México).

## Reglas no negociables

- **Archivos de configuración** (`.env`), credenciales y datos reales de pacientes: NUNCA se suben al repo.
  Los seeders solo usan datos de ejemplo. No escribir datos de pacientes en logs.
- **No tocar `main`** directamente. Se trabaja en `dev` o en ramas `feature/*` que salen de `dev`.
  No hacer push ni merge sin que el usuario lo pida.
- **No filmar/registrar datos clínicos** fuera de la BD. La auditoría y el borrado lógico SIEMPRE se aplican.
- Buscar/instalar dependencias solo con justificación. Preferir lo simple y mantenible.
- Ante ambigüedad: elegir la opción más simple, registrarla en `docs/DECISIONES_PENDIENTES.md` y continuar.

## Stack y entorno

- PHP 8.2+ (local: 8.2.12 en XAMPP `C:\xampp\php\php.exe`; objetivo de producción 8.3+), Laravel 12, Blade + Alpine.js + Tailwind CSS, Vite (assets compilados en `public/build` — NO ignorarlos, el despliegue puede no tener Node).
- MySQL/MariaDB (utf8mb4). Zona horaria `America/Hermosillo`, locale `es`/`es_MX`, fechas `dd/mm/aaaa`, moneda MXN.
- Colas con driver `database`, scheduler vía cron. Sin Redis, sin Docker obligatorio.
- Composer local: `C:\Tools\composer\composer.phar` (o `composer.bat`). PHP no siempre está en el PATH;
  probar `php -v` y, si falla, usar la ruta completa del XAMPP.
- Tests con PHPUnit (sqlite en memoria). Correr: `php artisan test`.
- Estilo: Pint (`php vendor\bin\pint` con `C:\xampp\php\php.exe`).

## Estructura clave

- `config/permissions.php` — ÚNICA fuente de la matriz de roles/permisos. Se verifica en backend vía Gates (`AppServiceProvider::registerPermissions`).
- `app/Enums/` — `Role`, `ProviderType`, `AppointmentStatus`, `ReminderStatus`, `ReminderResponse`.
- `app/Models/` — `User`, `Patient`, `Provider`, `Chair`, `Procedure`, `Appointment`, `AppointmentStatusHistory`, `Reminder`, `Setting`, `AuditLog`.
- `database/seeders/` — datos de ejemplo (2 sillones, 3 dentistas, 1 usuario por rol, catálogo de procedimientos, settings).
- `resources/css/app.css` — tokens de marca (azul marino `#0B2447` y dorado `#D4AF37`, provisionales) y utilidades táctiles (`btn-touch-*`).

## Convenciones

- Código, tablas y clases en inglés; textos de UI en español (es-MX); comentarios breves en español.
- Commits: Conventional Commits en español (ej. `feat:`, `chore:`, `fix:`).
- Roles (valores): `admin`, `dentist`, `assistant` (ver `config/permissions.php`).

## Fases pendientes

- Fase 1 (PRIORIDAD): agenda con validación de empalmes en backend, buscador de disponibilidad,
  recordatorios WhatsApp (interfaz `ReminderSender`, MVP sin API de pago).
- Fase 2 (solo cuando la Fase 1 esté usable): expedientes, historia clínica, adjuntos, presupuestos, pagos, reportes.
- Ver `docs/REQUERIMIENTOS.md` y `docs/DECISIONES_PENDIENTES.md`.