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
- **TDD para reglas críticas** (empalmes de citas, disponibilidad, recordatorios): la prueba se escribe
  antes que el código. Los CRUDs simples no requieren ese rigor.

## Stack y entorno (reescritura PHP puro)

- **Por decisión del cliente y del Plan de Acción (24 sep 2026): PHP puro, SIN framework.**
  PHP 8.2+ (local: **8.2.35** en XAMPP `C:\xampp\php\php.exe` — actualizado 22-oct-2026 por
  PHP2Shell CVE-2026-109618/109619; versión anterior en `C:\xampp\php-8.2.12.bak`; se conserva
  `session.upload_progress.enabled = Off` como defensa extra; producción ≥ 8.2.35 según
  `DEPLOY.md` §5, objetivo 8.3+),
  estructura MVC propia, enrutador propio (`src/Core/Router.php`), PDO con sentencias
  preparadas (sin ORM), migraciones `.sql` numeradas (`scripts/migrate.php`),
  autenticación por sesión nativa + `password_hash()` + CSRF propio,
  control de acceso por matriz de permisos (`config/permissions.php` + `src/Core/Gate.php`).
- Front: plantillas PHP nativas, Alpine.js + Tailwind (CDN en Fase 0), marca azul marino
  `#0B2447` y dorado `#D4AF37` (provisionales).
- MySQL/MariaDB (utf8mb4). Zona horaria `America/Hermosillo`, locale `es`/`es_MX`,
  fechas `dd/mm/aaaa`, moneda MXN. Sin Redis, sin Docker obligatorio.
- Composer (`C:\Tools\composer\composer.phar`): SOLO autoload PSR-4 + PHPUnit.
  La red del entorno local puede fallar; el repo incluye autoload propio en
  `public/index.php` y `tests/bootstrap.php` como respaldo.
- Tests: `C:\xampp\php\php.exe vendor\bin\phpunit` (PHPUnit 11; 23 archivos,
  151 tests, 704 aserciones; varias clases crean la BD MySQL temporal
  `dentista_fs_phpunit` — auto-skip si XAMPP MySQL no corre).
- El histórico en **Laravel 12 vive en la rama `jb`** como referencia de reglas de
  negocio, esquema y tests; NO usarlo como base de código nuevo.

## Estructura clave

- `public/index.php` — punto de entrada único; fábrica perezosa de `Auth` (la BD solo
  se toca si la ruta la necesita); manejo de `NotFoundException` (404),
  `MethodNotAllowedException` (405) y errores internos (500 con `error_log`).
- `src/Core/` — `Env` (.env propio), `Database` (PDO), `Router`, `Request`/`Response`,
  `Session` (flash de 1 request), `Csrf`, `Auth`, `Gate`, `View` (render con layout),
  `Migrator` (aplica `.sql` y registra en `schema_migrations`), `Nav` (menú por permiso),
  `Audit` (bitácora estática), `Controller` (base con guard/CSRF/render).
- `src/Controllers/` — `Auth`, `Dashboard`, `Patient`, `Appointment`, `Provider`,
  `Chair`, `Procedure`, `User`, `Settings`, `Availability`, `Reminder`, `Series`,
  `TreatmentPlan`, `Payment`, `Report`, `Attachment`, `AuditLog`
  (todos extienden `Core\Controller`: guard de permisos, CSRF y render con nav).
- `src/Repositories/` — PDO + preparadas por entidad: `User`, `Patient`,
  `MedicalHistory`, `Provider`, `Chair`, `Procedure`, `Appointment`,
  `AppointmentStatusHistory`, `ProviderBlock`, `Setting`, `Reminder`,
  `AppointmentSeries`, `ClinicalNote`, `Attachment`, `LoginAttempt`,
  `AuditLog`, `Payment`, `TreatmentPlan` (sin ORM).
- `src/Services/` — `AppointmentService` (horario/bloqueos/empalmes),
  `AppointmentSeriesService`, `AvailabilityService` (buscador de huecos),
  `ReminderRules`, `ReminderService`, `AttachmentService` (MIME real),
  `WhatsApp` (normalización de teléfonos + links wa.me).
- `src/Contracts/` — `ReminderSender` (interfaz; MVP manual, futuro Cloud API).
- `config/permissions.php` — ÚNICA fuente de la matriz de roles/permisos (portada de `jb`).
  Roles: `admin` (acceso total, implícito), `dentist`, `assistant`.
- `views/` — `layouts/main.php` (topbar navy, toggle de modo oscuro, dropdown de usuario
  con logout CSRF), `layouts/guest.php` (degradado navy para login), `partials/head.php`
  (paleta + tokens + componentes CSS), `components/logo.php`, `auth/login.php`,
  `dashboard.php`, `errors/404.php`. El sistema de diseño completo (paleta, modo night,
  componentes, confort visual) está en `.opencode/skills/dental-design/SKILL.md`.
- `database/migrations/001_create_users.sql` — users (con `is_active`) + password_reset_tokens,
  con `IF NOT EXISTS` para ser compatible con la BD existente de XAMPP.
- `docs/DECISIONES_PENDIENTES.md` — decisiones tomadas y pendientes con el cliente.

## Convenciones

- Código, tablas y clases en inglés; textos de UI en español (es-MX); comentarios breves en español.
- Namespace `Dental\` (PSR-4 → `src/`). Commits: Conventional Commits en español (ej. `feat:`, `chore:`, `fix:`).
- Roles (valores): `admin`, `dentist`, `assistant` (ver `config/permissions.php`).
- Handlers de ruta: reciben `(Request $request, array $params)` y devuelven `Response`
  (el `exit` solo vive en `Response::send()` de `index.php`).

## Comandos

- Tests: `C:\xampp\php\php.exe vendor\bin\phpunit`
- Migraciones: `C:\xampp\php\php.exe scripts\migrate.php [--seed]`
- Desarrollo: `C:\xampp\php\php.exe -S localhost:8000 -t public`
- php NO está en el PATH. Para MariaDB: `Start-Process C:\xampp\mysql\bin\mysqld.exe -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini'`

## Estado de fases

- **Reescritura PHP puro (rama `feature/nucleo-php`) — Fases 0-2 completas + Fase 3 hecha:**
  - Fase 0: núcleo (router, PDO, migraciones, auth+roles), sistema de diseño (navy/gold,
    modo oscuro) y CRUDs base.
  - Fase 1: agenda completa (citas con validación de empalmes, vistas día/semana,
    buscador de disponibilidad, series mensuales, recordatorios WhatsApp con plantillas
    y respuestas).
  - Fase 2: expediente (historia clínica, notas de evolución, adjuntos con MIME real),
    presupuestos con partidas/estatus/anticipos 50%, pagos con recibo imprimible,
    reportes (ingresos, pacientes por fuente, tratamientos, asistencia) con exportación CSV.
  - Fase 3: PWA (manifest + service worker), aviso de privacidad/consentimiento,
    bitácora de auditoría, rate limiting + sesión por inactividad, respaldos/restauración,
    capacitación (`DEPLOY.md`).
  - Tests: 151 (704 aserciones) + humos E2E.
  - Pendiente operativo: UAT, corrección post-despliegue, merge a main, entrega final.
- **Rama `jb` (histórico Laravel):** Fases 0-3 construidas (agenda, expediente,
  presupuestos, pagos, reportes, usuarios, modo oscuro). 54 tests verdes. Sirve de
  referencia; NO usar como base de código nuevo.
- Pendiente de confirmar con el cliente: ver `docs/DECISIONES_PENDIENTES.md`
  (precios reales, horario, firma digital, odontograma, hosting, soporte post-entrega).
