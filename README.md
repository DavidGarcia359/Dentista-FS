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
