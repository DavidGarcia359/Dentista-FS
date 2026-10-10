# Dental FS

Sistema administrativo para consultorio dental (Navojoa, Sonora, México).

**PHP 8.2+ puro, sin framework** — por decisión explícita del cliente (ver `docs/`
y el Plan de Acción): estructura MVC propia, enrutador propio, PDO con sentencias
preparadas, migraciones `.sql` propias, autenticación por sesión nativa y control
de acceso por roles.

## Requisitos

- PHP 8.2+ (local: XAMPP en `C:\xampp\php\php.exe`, no está en el PATH)
- MySQL/MariaDB (XAMPP), utf8mb4, base `dentista_fs`
- Composer solo para autoload/PSR-4 y PHPUnit (opcional en desarrollo: el
  proyecto trae su propio autoload en `public/index.php` y `tests/bootstrap.php`)

## Instalación

```bat
copy .env.example .env            &:: ajustar credenciales de BD
C:\xampp\php\php.exe scripts\migrate.php --seed
C:\xampp\php\php.exe -S localhost:8000 -t public
```

Abrir `http://localhost:8000` (usuarios de ejemplo con `--seed`:
`admin@demo.test` / `password`, y variantes `dentista@` / `asistente@`).

## Pruebas

```bat
C:\xampp\php\php.exe vendor\bin\phpunit
```

PHPUnit 11 con base SQLite en memoria. TDD obligatorio para las reglas críticas
(empalmes de citas, disponibilidad, regla de recordatorios); los CRUDs simples no
requieren ese rigor.

## Estructura

```
public/index.php        Punto de entrada único (rutas → controladores → Response)
src/Core/               Env, Database (PDO), Router, Request/Response, Session,
                        Csrf, Auth, Gate, View, Migrator
src/Controllers/        AuthController, DashboardController (más por fase)
src/Repositories/       PDO + sentencias preparadas por entidad (sin ORM)
config/permissions.php  ÚNICA fuente de la matriz de roles/permisos
views/                  Plantillas PHP nativas (includes/partials) + layout
database/migrations/    .sql numerados aplicados por scripts/migrate.php
scripts/migrate.php     Migrador propio (registra en schema_migrations) [--seed]
tests/                  PHPUnit (router, gate, csrf, migrator, auth)
docs/                   Requerimientos, decisiones pendientes
```

> **Nota sobre la estructura.** El árbol es intencional y sigue el Plan de
> Acción: MVC propio sin framework, sin build (Tailwind/Alpine por CDN) y con
> una carpeta por responsabilidad. `views/` vive en la raíz porque las
> plantillas no son clases PHP con namespace; `src/` solo contiene código con
> namespace `Dental\`. Las carpetas que faltan **se crean cuando su fase las
> necesita** (no se dejan vacías): `src/Services/` con la interfaz
> `ReminderSender` (Fase 1), `storage/` para adjuntos fuera de `public/` ya
> reservado en `.gitignore` (Fase 2), `public/manifest.json` + SW y
> `scripts/backup.php` (Fase 3). El sistema de diseño de las vistas está en
> `.opencode/skills/dental-design/SKILL.md`. `node_modules/` y las cachés de
> PHPUnit que puedan verse en disco son sobras locales de la versión Laravel,
> están ignoradas por git y no forman parte de la estructura.

## Ramas

- `main` — integraciones aprobadas (no tocar directamente).
- `dev` — base de las fases; las funciones salen como `feature/*` desde `dev`.
- `feature/nucleo-php` — Fase 0 del núcleo PHP puro (este trabajo).
- `jb` — versión histórica en Laravel 12 (referencia de reglas de negocio y
  tests; conservada hasta que la reconstrucción la alcance).

## Fases (Plan de Acción)

- **Fase 0** — núcleo propio (router, PDO, migraciones, auth, roles) + CRUDs base.
- **Fase 1** — agenda: motor de citas, validación de empalmes, vistas día/semana,
  buscador de disponibilidad, reprogramación, recordatorios WhatsApp.
- **Fase 2** — expediente, presupuestos, pagos y reportes.
- **Fase 3** — cierre: PWA, auditoría/consentimiento, capacitación, despliegue.

## Pendientes

> Mapeo completo tarjeta por tarjeta (Trello ↔ repo) en `docs/ESTADO_TRELLO.md`.

### Hecho
- ✅ Fase 0, semana 1: núcleo (router, PDO, migraciones, auth+roles, CSRF),
  layout con el sistema de diseño navy/gold + modo oscuro, 31 tests PHPUnit
  y prueba de humo E2E 12/12.
- ✅ Fase 0, semana 2: migraciones del modelo inicial (patients, providers,
  chairs, procedures) y CRUDs base completos — pacientes (búsqueda y borrado
  lógico), dentistas (interno/invitado, activar/desactivar), sillones,
  procedimientos (anticipo 50%) y usuarios (activar/desactivar con
  protecciones). Seeders de catálogo en `migrate.php --seed`. Humo CRUD 24/24.

### Inmediato — Fase 0, semana 2
- [ ] Validar con el cliente precios, duraciones y horario real (reunión).

### Fase 1 — Agenda (prioridad máxima)
- [ ] Motor de citas + validación de empalmes en backend (TDD).
- [ ] Vistas de día/semana por dentista (CSS Grid + Alpine).
- [ ] Buscador de disponibilidad; reprogramación y seguimientos ("agendar siguiente").
- [ ] Recordatorios WhatsApp: interfaz `ReminderSender`, plantillas y pantalla de envío.

### Fase 2 — Expediente, presupuestos, pagos y reportes
- [ ] Historia clínica y adjuntos (MIME validado, fuera de `public`).
- [ ] Presupuestos/planes de tratamiento; pagos y anticipos 50%.
- [ ] Reportes con exportación CSV.

### Fase 3 — Cierre
- [ ] PWA (manifest + service worker mínimo).
- [ ] Respaldos: script propio (mysqldump + copia de archivos) + cron.
- [ ] Bitácora de auditoría, aviso de privacidad y consentimiento.
- [ ] Capacitación, despliegue y corrección de errores con datos reales.

### Pendientes de negocio (ver `docs/DECISIONES_PENDIENTES.md`)
- [ ] Precios reales, horario laboral, firma digital, odontograma, hosting,
      soporte post-entrega.
- [ ] Confirmar columna huérfana `patients.dentist_id` (sin migración ni uso) para eliminarla.
