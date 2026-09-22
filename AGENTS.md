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
- `app/Enums/` — `Role`, `ProviderType`, `ProviderBlockType`, `AppointmentStatus`, `ReminderStatus`, `ReminderResponse`, `TreatmentPlanStatus`, `PaymentMethod`.
- `app/Models/` — `User`, `Patient`, `Provider`, `Chair`, `Procedure`, `Appointment`, `AppointmentStatusHistory`, `Reminder`, `Setting`, `AuditLog`, `ProviderBlock`, `MedicalHistory`, `ClinicalNote`, `Attachment`, `TreatmentPlan`, `TreatmentPlanItem`, `Payment`.
- `app/Services/` — lógica de dominio: `ScheduleService` (horario/bloqueos), `AppointmentService` (validación empalmes, estatus), `AvailabilityService` (huecos), `ReminderService` (regla de recordatorio), `WhatsAppManualSender` (MVP wa.me).
- `app/Contracts/ReminderSender.php` — interfaz para migrar después a WhatsApp Cloud API.
- `app/Support/` — helpers: `Dates`, `Phones` (normalización 52+10), `Money`, y `helpers.php` con `setting()`.
- `database/seeders/` — datos de ejemplo (2 sillones, 3 dentistas, 1 usuario por rol, catálogo de procedimientos, settings) + `DemoDataSeeder` (pacientes, citas, plan y pago de demostración).
- `resources/css/app.css` — tokens de marca (azul marino `#0B2447` y dorado `#D4AF37`, provisionales) y utilidades táctiles (`btn-touch-*`).

## Convenciones

- Código, tablas y clases en inglés; textos de UI en español (es-MX); comentarios breves en español.
- Commits: Conventional Commits en español (ej. `feat:`, `chore:`, `fix:`).
- Roles (valores): `admin`, `dentist`, `assistant` (ver `config/permissions.php`).
- Reglas de validación: evitar `|` dentro de regex de Laravel (se parten las reglas); usar `date_format:H:i` para horas.

## Estado de fases

- **Fase 0** (base), **Fase 1** (agenda) y **Fase 2** (expediente/presupuestos/pagos/reportes): implementadas en la rama `jb`.
- **Fase 3** (usuarios): implementada. CRUD de usuarios solo admin (`UserController`): crear/editar rol y contraseña
  (opcional en edición), activar/desactivar desde el listado. Un usuario desactivado no puede entrar (`LoginRequest`),
  no se permite desactivarse a sí mismo ni dejar de ser administrador desde el propio perfil. Al desactivar un
  dentista también se inactiva su ficha de doctor (`Provider.is_active`).
- Recordatorios: MVP manual con enlaces `wa.me` (interfaz `ReminderSender` preparada para WhatsApp Cloud API).
- Adjuntos: disco `local` (fuera de `public`), servidos con autorización (`AttachmentController::stream`).
- Demo data: `php artisan db:seed --class=DemoDataSeeder` (omite si ya hay pacientes).
- Pendiente de confirmar con el cliente: ver `docs/DECISIONES_PENDIENTES.md` (precios reales, horario, firma digital, odontograma).