# README Interno — Núcleo propio (PHP puro)

Documentación técnica interna del núcleo MVC propio de Dental FS.
Abreviado: **no framework, sin ORM, sin build**. Todo vive en `src/Core/`, `src/Repositories/`, `database/migrations/` y `scripts/migrate.php`.

---

## 1. Punto de entrada

`public/index.php` — único punto de entrada. Flujo:

1. Carga `.env` mediante `Env::load()`.
2. Inicia sesión nativa (`Session::start()`).
3. Construye el `Router` y registra todas las rutas (`GET`/`POST`).
4. Dispatch: busca la ruta, ejecuta el handler, maneja excepciones (`NotFoundException` → 404, `MethodNotAllowedException` → 405, `Throwable` → 500 con `error_log`).
5. Envía la `Response`.

La fábrica de `Auth` es **perezosa**: la BD solo se toca si la ruta la necesita.

---

## 2. Router (`src/Core/Router.php`)

Enrutador ligero propio (~100 líneas).

### API pública

| Método | Firma | Descripción |
|---|---|---|
| `get` | `get(string $path, callable $handler, ?string $name = null): void` | Registra una ruta GET |
| `post` | `post(string $path, callable $handler, ?string $name = null): void` | Registra una ruta POST |
| `dispatch` | `dispatch(string $method, string $path): array` | Resuelve la ruta; retorna `{handler, params, name}` |
| `url` | `url(string $name, array $params = []): string` | Construye URL de ruta con nombre |

### Parámetros de ruta

Sintaxis en la ruta: `{param}`. Ejemplo: `/pacientes/{id}` se compila a la regex `#^/pacientes/(?P<id>[^/]+)$#`. Los valores capturados se entregan al handler en `$params`.

### Excepciones

- `NotFoundException` — ninguna ruta coincide con el path (404).
- `MethodNotAllowedException` — el path coincide con otra ruta pero con distinto método HTTP (405).

### Convención de handlers

Los handlers de ruta reciben `(Request $request, array $params)` y devuelven `Response`. El `exit` solo vive en `Response::send()` desde `index.php`.

---

## 3. Capa de datos / BD (`src/Core/Database.php`)

Conexión PDO única, perezosa (singleton).

```php
Database::instance(): PDO
```

- Lee credenciales de `.env`: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- DSN: `mysql:host=...;port=...;dbname=...;charset=utf8mb4`.
- `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`.
- `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`.
- `PDO::ATTR_EMULATE_PREPARES => false` (sentencias preparadas reales).
- Zona horaria: `SET time_zone = '-07:00'` (America/Hermosillo).
- `Database::set(?PDO $pdo)` permite inyectar una conexión distinta (usado en tests).

Todos los repositorios reciben `PDO` por constructor y usan sentencias preparadas. No hay ORM.

---

## 4. Migraciones (`.sql` numerados + `scripts/migrate.php`)

### `scripts/migrate.php`

Uso:

```bat
C:\xampp\php\php.exe scripts\migrate.php [--seed]
```

### Qué hace

1. Carga `.env` y establece zona horaria.
2. Conecta al servidor MySQL (sin BD específica) y **crea la base de datos** si no existe (`CREATE DATABASE ... CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`).
3. Instancia `Database` (PDO sobre la BD objetivo).
4. Ejecuta `Migrator` sobre el directorio `database/migrations/`.
5. Si se pasa `--seed`, inserta datos de ejemplo **solo si las tablas están vacías** (idempotente, seguro re-ejecutar):
   - Usuarios: admin, dentista, asistente (contraseña `password`, salvo admin que usa `SEED_ADMIN_PASSWORD`).
   - Sillones (2), dentistas/proveedores (2), procedimientos (6).

### `Migrator` (`src/Core/Migrator.php`)

- Lee los archivos `.sql` numerados de `database/migrations/`.
- Registra cada migración aplicada en la tabla `schema_migrations`.
- Aplica solo las que no están registradas (usa `IF NOT EXISTS` en los SQL para compatibilidad con BD existentes).
- Orden alfabético = orden numérico (001 → 022).

### Listado de migraciones (22)

| # | Archivo | Contenido |
|---|---|---|
| 001 | `001_create_users.sql` | users (con `is_active`) + password_reset_tokens |
| 002 | `002_create_patients.sql` | patients (borrado lógico vía `deleted_at`) |
| 003 | `003_create_providers.sql` | providers (dentistas, interno/invitado) |
| 004 | `004_create_chairs.sql` | chairs (sillones) |
| 005 | `005_create_procedures.sql` | procedures (duración, precio, anticipo 50%) |
| 006 | `006_create_appointments.sql` | appointments (citas) |
| 007 | `007_create_appointment_procedure.sql` | appointment_procedure (pivote N:M) |
| 008 | `008_create_appointment_status_history.sql` | historial de cambios de estatus |
| 009 | `009_create_settings.sql` | settings (horario JSON, reglas, plantillas) |
| 010 | `010_create_provider_blocks.sql` | provider_blocks (vacaciones/feriados/inasistencia) |
| 011 | `011_widen_patients_phone.sql` | amplía patients.phone a 20 caracteres |
| 012 | `012_create_reminders.sql` | reminders (recordatorios pendientes) |
| 013 | `013_create_appointment_series.sql` | appointment_series (series mensuales) |
| 014 | `014_create_clinical_notes.sql` | clinical_notes (notas de evolución) |
| 015 | `015_replace_clinical_notes.sql` | ajuste de tabla clinical_notes |
| 016 | `016_create_medical_histories.sql` | medical_histories (historia clínica 1:1) |
| 017 | `017_create_attachments.sql` | attachments (adjuntos del expediente) |
| 018 | `018_create_login_attempts.sql` | login_attempts (rate limiting) |
| 019 | `019_add_consent_to_medical_histories.sql` | consentimiento de privacidad |
| 020 | `020_create_audit_logs.sql` | audit_logs (bitácora de auditoría) |
| 021 | `021_create_payments_and_plans.sql` | treatment_plans, treatment_plan_items, payments |
| 022 | `022_add_treatment_plan_to_appointments.sql` | relación cita → presupuesto |

---

## 5. Otros componentes del núcleo

### `src/Core/Env.php`
Carga `.env` (formato `CLAVE=valor`, ignora comentarios y líneas vacías). Método estático `Env::get(string $key, mixed $default = null)`.

### `src/Core/Session.php`
Sesión nativa de PHP (`session_start()`), flash de 1 request (`Session::flash()` / `Session::pull()`), expiración por inactividad (`Session::enforceIdle()`: 60 min).

### `src/Core/Csrf.php`
Token CSRF propio por sesión. `Csrf::field()` genera el input oculto; `Csrf::verify()` valida el token enviado.

### `src/Core/Auth.php`
Autenticación por sesión + `password_hash()` / `password_verify()`. Métodos: `check()`, `user()`, `id()`, `can(string $ability)`. La fábrica es perezosa en `index.php`.

### `src/Core/Gate.php`
Control de acceso por matriz de permisos (`config/permissions.php`). Roles: `admin` (implícito, acceso total), `dentist`, `assistant`.

### `src/Core/View.php`
Render de plantillas PHP nativas (sin motor de plantillas). `View::render(string $template, array $data, ?string $layout)` inyecta layout opcional; `View::partial(string $template, array $data)` renderiza solo el partial.

### `src/Core/Response.php`
`Response::html(string $body, int $status = 200)`, `Response::text(...)`, `Response::redirect(string $url)`. El `exit` solo en `Response::send()`.

### `src/Core/Request.php`
Envoltura mínima de globals. `Request::fromGlobals()`, `$request->method()`, `$request->path()`, `$request->input(string $key, mixed $default)`, `$request->query(string $key, mixed $default)`, `$request->header(string $key, mixed $default)` (detecta `HX-Request` de HTMX).

---

## 6. Convenciones

- Código, tablas y clases en inglés; textos de UI en español (es-MX).
- Namespace `Dental\` (PSR-4 → `src/`).
- Autoload propio en `public/index.php` y `tests/bootstrap.php` (sin depender de Composer; `composer.json` declara PSR-4 para cuando haya red).
- Commits: Conventional Commits en español (`feat:`, `fix:`, `chore:`).
- `.env` nunca se sube al repo (está en `.gitignore`). Usar `.env.example`.
- Zona horaria `America/Hermosillo`, locale `es`/`es_MX`, fechas `dd/mm/aaaa`, moneda MXN.

---

## 7. Comandos

| Acción | Comando |
|---|---|
| Servidor de desarrollo | `C:\xampp\php\php.exe -S localhost:8000 -t public` |
| Migraciones + seed | `C:\xampp\php\php.exe scripts\migrate.php --seed` |
| Solo migraciones | `C:\xampp\php\php.exe scripts\migrate.php` |
| Tests | `C:\xampp\php\php.exe vendor\bin\phpunit` |
| Arrancar MySQL (XAMPP) | `Start-Process C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini` |

> `php` no está en el PATH de Windows; usar siempre la ruta completa `C:\xampp\php\php.exe`.

---

## 8. Arquitectura en capas

```
public/index.php          → punto de entrada (router único)
src/Core/Router.php       → enrutado
src/Core/Controller.php   → base de controladores (guard, CSRF, render, flash)
src/Controllers/*         → controladores por módulo (heredan Controller)
src/Core/Database.php     → conexión PDO singleton
src/Repositories/*        → acceso a datos (PDO + preparadas, sin ORM)
src/Services/*            → lógica de negocio (citas, recordatorios, disponibilidad, etc.)
src/Contracts/*           → interfaces (ej. ReminderSender)
config/permissions.php    → matriz de roles/permisos
views/                    → plantillas PHP nativas (layouts, partials, componentes)
database/migrations/*.sql → migraciones numeradas (001-022)
scripts/migrate.php       → aplicador de migraciones + --seed
```

---

> Nota: este documento es interno para el equipo de desarrollo. Para el usuario final (capacitación por rol), ver `DEPLOY.md` sección 6. Para decisiones de negocio pendientes, ver `docs/DECISIONES_PENDIENTES.md`.
