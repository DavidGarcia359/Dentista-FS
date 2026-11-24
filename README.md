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

## Cómo ejecutar el proyecto

**1. Arrancar MySQL (XAMPP):**

```bat
Start-Process C:\xampp\mysql\bin\mysqld.exe -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini'
```

**2. Configurar el entorno (primera vez):**

```bat
copy .env.example .env    &:: ajustar credenciales de BD si es necesario
```

**3. Migrar y sembrar datos de ejemplo (primera vez):**

```bat
C:\xampp\php\php.exe scripts\migrate.php --seed
```

El `--seed` crea usuarios, sillones, dentistas y catálogo de procedimientos
**solo si las tablas están vacías** (es seguro re-ejecutarlo).

**4. Arrancar el servidor de desarrollo (desde la carpeta del proyecto):**

```bat
cd "C:\Users\USER\Downloads\dentistaFS"
C:\xampp\php\php.exe -S localhost:8000 -t public
```

> La carpeta `public` es relativa: si ejecutas desde otro directorio (por ejemplo
> `C:\WINDOWS\system32`) el servidor fallará con "Directory public does not exist".

**5. Abrir** `http://localhost:8000` (redirige a `/login`).

**Cuentas:**

- Instalación nueva (con `--seed`): `admin@demo.test` / `password`
  (y variantes `dentista@demo.test`, `asistente@demo.test`, misma clave).
- Base de datos de desarrollo ya poblada: `admin@dentalfs.test` / `password`
  (roles `dentist` y `assistant` con el mismo patrón de correo).

> Nota: en Windows `php` no está en el PATH; usa siempre la ruta completa
> `C:\xampp\php\php.exe`. Para correr una sola migración o ver el estado,
> no hay comando aparte: `scripts/migrate.php` aplica todo lo pendiente y
> registra cada archivo en la tabla `schema_migrations`.

## En otra PC (equipo de compañeros)

Los usuarios **no están en el repo**: se crean en el MySQL de cada equipo.
Checklist de primera vez (además de instalar XAMPP y clonar el repo):

```bat
copy .env.example .env
C:\xampp\php\php.exe scripts\migrate.php --seed
C:\xampp\php\php.exe -S localhost:8000 -t public
```

- `migrate.php` **crea la base `dentista_fs` automáticamente** si no existe
  y aplica las 22 migraciones; `--seed` crea los usuarios solo si `users`
  está vacía.
- Después del seed, entrar con: `admin@demo.test` / `password`
  (o `dentista@demo.test` / `asistente@demo.test`, misma clave).
- Para llenar la aplicación con **datos ficticios de demostración en volumen**
  (150 pacientes, ~2900 citas, pagos, recordatorios, notas, presupuestos,
  bitácora, adjuntos, etc.), ejecutar después:
  `C:\xampp\php\php.exe scripts\seed_masivo.php`. Es seguro re-ejecutarlo:
  solo crea lo que falta. En Linux: `/opt/lampp/bin/php scripts/seed_masivo.php`.

**Si no deja entrar (usuarios inválidos):**

1. MySQL apagado → arrancarlo (paso 1 de arriba).
2. No corrieron `migrate.php --seed` en esa PC → ejecutarlo (es seguro
   re-ejecutarlo; no duplica datos).
3. Error *"Unknown database"* → ya no debería ocurrir (la crea el script);
   si aparece, revisar `DB_DATABASE` en `.env`.
4. Contraseña equivocada → recordar que es `password`, no la del correo real.


## Pruebas

El proyecto incluye un runner portátil (`scripts/test.php`) que funciona igual
en Linux y Windows. Resuelve PHPUnit automáticamente: usa `vendor/bin/phpunit`
si existe; si no, usa `tools/php/phpunit.phar`; y si tampoco existe, lo descarga
una sola vez. No requiere `composer install` para cargar el código del proyecto
(`tests/bootstrap.php` registra el autoload PSR-4).

**Linux / macOS:**

```bash
php scripts/test.php
```

**Windows (XAMPP, cmd):**

```bat
C:\xampp\php\php.exe scripts\test.php
```

**Windows (PowerShell):**

```powershell
& 'C:\xampp\php\php.exe' scripts\test.php
```

**Opciones útiles (argumentos PHPUnit):**

```bash
php scripts/test.php --filter RouterTest
php scripts/test.php --testsuite nucleo
php scripts/test.php --no-coverage
```

**Cobertura (opcional):** si hay un driver de cobertura disponible (PCOV o
Xdebug en modo `coverage`), el runner genera reportes automáticamente en
`coverage/html/`, `coverage/clover.xml` y `coverage/coverage.txt`. Si no hay
driver, los tests se ejecutan igual con aviso y sin cobertura.

Para instalar PCOV con un comando:

```bash
php scripts/install-pcov.php
```

En Windows descarga el DLL compatible con el PHP actual y lo guarda en
`tools/php/pcov.dll`; en Linux/macOS intenta compilar `tools/php/pcov.so`.
`scripts/test.php` carga esos binarios automáticamente, sin modificar `php.ini`.

**Estado actual:** PHPUnit 11, 23 archivos de test, 145 pruebas. Incluye tests
unitarios puros (router, gate, csrf, migrator, auth), reglas críticas
(empalmes, disponibilidad, series, recordatorios, presupuestos/pagos,
reportes) y pruebas que usan la BD temporal `dentista_fs_phpunit` (creada con
migraciones y borrada al terminar). Las pruebas de BD requieren MySQL/MariaDB
corriendo; si no responde, se marcan como *skipped* y el resto de la suite pasa
igual.

### Cobertura de código (opcional)

Para que `scripts/test.php` genere reportes de cobertura HTML/Clover/TXT,
necesita un driver de cobertura cargado en PHP: **PCOV** o **Xdebug** en modo
`coverage`. Si no hay ninguno, los tests se ejecutan igual con `--no-coverage`
y sin reportes.

#### Opción A: PCOV (más ligero)

```bash
php scripts/install-pcov.php
```

En Windows descarga el DLL compatible con el PHP actual y lo guarda en
`tools/php/pcov.dll`; en Linux/macOS intenta compilar `tools/php/pcov.so`.
`scripts/test.php` carga esos binarios automáticamente, sin modificar `php.ini`.

#### Opción B: Xdebug en Windows / XAMPP (PHP 8.2)

Este es el procedimiento probado para el entorno local del proyecto
(PHP **8.2.12 ZTS x64 VC19** en XAMPP):

**1. Descargar Xdebug**

Desde la página de descargas de Xdebug
(`https://xdebug.org/download.php`) bajar el DLL para tu versión exacta.
Para PHP 8.2 Thread Safe de 64 bits (VC19 / VS16):

```
https://xdebug.org/files/php_xdebug-3.5.3-8.2-ts-vs16-x86_64.dll
```

> Si usas una versión distinta de PHP (no ZTS, o 8.1/8.3), elige el DLL
> correspondiente en la tabla de Xdebug. El nombre sigue el patrón:
> `php_xdebug-<version>-<php>-<ts|nts>-vs<vc>-<arch>.dll`

**2. Instalar el DLL**

Copiar el archivo descargado a:

```
C:\xampp\php\ext\php_xdebug.dll
```

> Requiere permisos de escritura en `C:\xampp\php\ext\`. Si el explorador o el
> script no puede escribir, ejecuta la consola/PowerShell como administrador.

**3. Configurar php.ini**

Agregar al final de `C:\xampp\php\php.ini`:

```ini
[Xdebug]
zend_extension = "C:\xampp\php\ext\php_xdebug.dll"
xdebug.mode = coverage
xdebug.client_host = 127.0.0.1
xdebug.client_port = 9003
xdebug.start_with_request = trigger
```

> `zend_extension` **debe** usarse con Xdebug (no `extension=`). Si ya existe
> una línea `zend_extension` para otro motor (opcache, etc.), no la dupliques;
> agrega solo las directivas `xdebug.*`.

**4. Verificar que cargó**

```bat
C:\xampp\php\php.exe -m | findstr xdebug
```

Debería aparecer `Xdebug` en la lista de módulos (Zend Modules).

**5. Ejecutar los tests con cobertura**

```bat
C:\xampp\php\php.exe scripts\test.php
```

Si Xdebug está en modo `coverage`, el runner lo detecta automáticamente y
genera los reportes en:

- `coverage/html/` — informe HTML navegable (abrir `coverage/html/index.html`)
- `coverage/clover.xml` — XML para herramientas de CI
- `coverage/coverage.txt` — resumen por consola

Ejemplo de salida esperada:

```
Runtime:       PHP 8.2.12 with Xdebug 3.5.3
...
OK (145 tests, 473 assertions)

Generating code coverage report in Clover XML format ... done
Generating code coverage report in HTML format ... done
```

**6. Reiniciar Apache (solo si usas mod_php)**

Si ejecutas Dental FS a través de Apache (no solo CLI), reinicia Apache para
que cargue Xdebug. Si solo usas `php.exe -S` o `scripts/test.php`, no es
necesario reiniciar nada.

**Nota:** Xdebug en modo `coverage` añade una ligera sobrecarga. Se recomienda
dejar `xdebug.start_with_request = trigger` y activarlo solo cuando se vayan a
ejecutar pruebas con cobertura.


## Estructura

```
public/index.php        Punto de entrada único (rutas → controladores → Response)
src/Core/               Env, Database (PDO), Router, Request/Response, Session,
                        Csrf, Auth, Gate, View, Migrator, Controller, Nav, Audit
src/Controllers/        Auth, Dashboard, Patient, Appointment, Provider, Chair,
                        Procedure, User, Settings, Availability, Reminder,
                        Series, TreatmentPlan, Payment, Report, Attachment,
                        AuditLog
src/Repositories/       User, Patient, MedicalHistory, Provider, Chair,
                        Procedure, Appointment, AppointmentStatusHistory,
                        ProviderBlock, Setting, Reminder, AppointmentSeries,
                        ClinicalNote, Attachment, LoginAttempt, AuditLog,
                        Payment, TreatmentPlan (PDO, sin ORM)
src/Services/           AppointmentService, AppointmentSeriesService,
                        AvailabilityService, ReminderRules, ReminderService,
                        AttachmentService, WhatsApp
src/Contracts/          ReminderSender (interfaz)
config/permissions.php  ÚNICA fuente de la matriz de roles/permisos
views/                  Plantillas PHP nativas: layouts, partials, components,
                        y carpetas por módulo (patients, providers, chairs,
                        procedures, users, auth, errors, agenda, reminders,
                        series, plans, payments, reports, attachments,
                        settings, bitacora)
database/migrations/    .sql numerados (001-022) aplicados por scripts/migrate.php
scripts/migrate.php     Migrador propio (registra en schema_migrations) [--seed]
scripts/backup.php      Respaldos: mysqldump + storage/attachments + rotación
scripts/restore.php     Restauración de respaldo con confirmación
tests/                  PHPUnit (23 archivos, 151 tests, 704 aserciones)
docs/                   Requerimientos, decisiones, estado del Trello, DEPLOY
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
- `feature/nucleo-php` — Fase 0 completa del núcleo PHP puro (este trabajo).
- `jb` — versión histórica en Laravel 12 (referencia de reglas de negocio y
  tests; conservada hasta que la reconstrucción la alcance).

## Funcionalidad actual (Fase 2 ✅)

- Login/logout con CSRF, sesión y rate de roles (`admin`, `dentist`, `assistant`).
- Modo oscuro con persistencia (`dentalfs-theme`) y confort visual.
- Pacientes: alta, edición, búsqueda y borrado lógico (con "referido por").
- Dentistas: interno/invitado, activar/desactivar (no se eliminan).
- Sillones y catálogo de procedimientos (duración, precio, anticipo 50%).
- Usuarios: CRUD solo admin, con protecciones (no autodesactivación ni auto-cambio de rol).
- Navegación por permisos y páginas 403/404 propias.
- Agenda: citas con validación de empalmes, vistas día/semana, buscador de disponibilidad.
- Recordatorios WhatsApp: plantillas editables, pantalla de pendientes, respuestas.
- Series de citas mensuales (ortodoncia).
- Historia clínica, notas de evolución, adjuntos con MIME real.
- Presupuestos con partidas, estatus y anticipos 50%.
- Pagos (efectivo/transferencia/tarjeta) con recibo imprimible.
- Reportes: ingresos, pacientes por fuente, tratamientos, asistencia. Exportación CSV.
- Auditoría, consentimiento, PWA, respaldos y restauración.
- UI responsive: nav agrupada (primarios inline + dropdown "Más"), hamburger
  hasta 1024px, targets táctiles 44px, agenda con columna de horas sticky y
  ancho dinámico por dentista, dashboard con enlaces por permiso.

## Fases (Plan de Acción)

- **Fase 0** ✅ — núcleo propio (router, PDO, migraciones, auth, roles) + CRUDs base.
- **Fase 1** ✅ — agenda: motor de citas, validación de empalmes, vistas día/semana,
  buscador de disponibilidad, reprogramación, recordatorios WhatsApp.
- **Fase 2** ✅ — expediente, presupuestos, pagos y reportes.
- **Fase 3** — cierre: PWA, auditoría/consentimiento, capacitación, despliegue
  (todo hecho, pendiente merge a main y entrega final).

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
- ✅ Fase 1 (arranque): modelo de datos de citas — migraciones 006-008
  (`appointments`, `appointment_procedure`, `appointment_status_history`)
  con índices de empalmes y los 7 estatus de cita.
- ✅ Fase 1: horario laboral y bloqueos — migraciones 009-010 (`settings`
  con horario semanal JSON, `provider_blocks` con tipos vacation/holiday/
  absence). Página `/configuracion` (solo admin): editar horario por día,
  crear/eliminar bloqueos con validación de fechas.
- ✅ Fase 1: crear citas — `AppointmentRepository` (cita + procedimientos +
  historial de estatus en transacción), `AppointmentService` (horario de
  atención, bloqueos y empalmes), alta en `/dashboard/agenda/citas/nueva` y lista del
  día en `/dashboard/agenda`. Humo E2E 18/18.
- ✅ Fase 1: reglamento editable — texto de política de cancelación en
  `/configuracion` (settings `appointment_policy`, máx. 2000), listo como
  variable `{reglamento}` para los recordatorios.
- ✅ Fase 1: vista de agenda por día — grid con columna por dentista y
  regla de horas (posición = hora de la cita, color = estatus), día cerrado
  con aviso y preselección de fecha/hora/dentista al agendar desde un hueco.
- ✅ Fase 1: vista de agenda por semana — 7 columnas (lunes→domingo) con
  tarjetas compactas, hoy resaltado, navegación de semanas y enlace a la
  vista de día por columna (`/dashboard/agenda/semana`).
- ✅ Fase 1: estatus de cita — ficha de la cita (`/dashboard/agenda/citas/{id}`) con
  cambio rápido de estatus (confirmada / en atención / completada /
  cancelada / no asistió + motivo), guarda optimista e historial con
  usuario; las tarjetas de la agenda enlazan a la ficha.
- ✅ Fase 1: historial de cambios por cita — visible en la ficha
  (fecha, usuario, estatus y motivo; "Sin cambios registrados." si está
  vacío).
- ✅ Fase 3: manifest e iconos PWA — assets de la marca copiados de `jb`
  (`/manifest.json` instalable + iconos 192/512/svg, favicon y
  apple-touch-icon enlazados desde el head).
- ✅ Fase 1: reprogramar cita — desde la ficha (`POST
  /dashboard/agenda/citas/{id}/reprogramar`) con revalidación completa (horario,
  bloqueos y empalmes excluyendo la propia cita), estatus `rescheduled` y
  nota de "de … a …" en el historial. Humo E2E 20/20.
- ✅ Fase 1: alta rápida de paciente — checkbox "¿Es un paciente nuevo?"
  en el formulario de cita (Alpine alterna select vs. nombre + teléfono),
  alta dentro del mismo submit solo tras validar la cita, sin pacientes
  huérfanos. Humo E2E 16/16.
- ✅ Fase 1: bloqueo optimista — cambios de estatus y reprogramación se
  aplican solo si el estatus esperado sigue vigente (`WHERE status = ?`,
  si no, "La cita cambió con otro usuario"); 3 tests PHPUnit nuevos
  (suite 47/47, 143 aserciones).
- ✅ Fase 1: agendar siguiente — al completar una cita la ficha muestra
  "Agendar siguiente" con paciente/dentista/sillón/duración precargados
  en el formulario de nueva cita. Humo E2E 15/15.
- ✅ Fase 1: plantilla de mensaje WhatsApp — texto editable en
  `/configuracion` con variables `{paciente} {fecha} {hora} {dentista}
  {reglamento}` (validación de variables, 8 tests PHPUnit). Humo E2E 13/13.
- ✅ Fase 1: botón wa.me — enlace "WhatsApp" en la ficha con el teléfono
  normalizado a 52+dígitos y el mensaje precargado desde la plantilla;
  migración 011 amplía `patients.phone` a 20 caracteres (7 tests PHPUnit).
  Humo E2E 11/11.
- ✅ Fase 1: reglas de recordatorio — `ReminderRules` (cita < corte 12:00 →
  día anterior 17:00; ≥ corte → mismo día 08:00, horas configurables en
  `/configuracion`, guardadas en la llave legada `reminder_rule`); 9 tests
  PHPUnit. Humo E2E 11/11.
- ✅ Fase 1: pantalla "Recordatorios pendientes de hoy" — `/recordatorios`
  lista los pendientes vencidos de citas futuras activas y los marca como
  enviados abriendo wa.me; la fila se crea sola al agendar/reprogramar
  (migración 012 `reminders`). 8 tests PHPUnit (suite 79/79). Humo E2E 32/32.
- ✅ Fase 1: respuestas del paciente — botones Confirmó / Reprogramó /
  No asistirá (cancela la cita) en cada recordatorio, con nota opcional;
  2 tests PHPUnit (suite 81/81). Humo E2E 32/32.
- ✅ Fase 1: interfaz `ReminderSender` — abstracción de proveedor con el
  MVP manual `WhatsAppManualSender` (enlace wa.me, sin envío automático);
  futuro Cloud API implementa la misma interfaz. 4 tests PHPUnit
  (suite 85/85).
- ✅ Fase 1: buscador de disponibilidad — `AvailabilityService` (huecos
  cada 30 min dentro del horario de atención, restando bloqueos y
  empalmes, y proponiendo sillón libre) + `GET /dashboard/agenda/buscador` con
  filtros por fechas, procedimiento (duración automática), dentista
  (o cualquiera) y duración. Botón "Buscar hueco" en la vista día y
  enlace "Buscador" en el nav. 10 tests PHPUnit (suite 95/95).
- ✅ Fase 1: agendar en 1-2 toques — cada hueco del buscador enlaza al
  formulario de nueva cita con fecha, hora, dentista, sillón, duración
  y procedimiento prellenados; solo falta elegir o crear el paciente y
  guardar. Humo E2E 28/28.
- ✅ Fase 1: series de citas mensuales — `/dashboard/agenda/series/nueva` genera
  N visitas mensuales (ortodoncia) del mismo dentista/sillón/procedimiento
  en modo todo-o-nada (si una visita choca, no se crea ninguna y el error
  nombra la visita); el día se ajusta al fin de mes (31 → feb). Cada
  visita es una cita normal editable por su ficha con badge "Serie #N ·
  visita i de N". 8 tests PHPUnit (suite 103/103). Humo E2E 21/21.
- ✅ Fase 2: notas de evolución por cita — textarea + lista en la ficha de
  la cita (tabla `clinical_notes`, autor y fecha). Permisos clínicos
  `view`/`manage medical_history`: el asistente no ve ni escribe notas.
  5 tests PHPUnit (suite 108/108). Humo E2E 21/21.
- ✅ Fase 2: historia clínica — ficha del paciente `/pacientes/{id}` con
  enfermedades, alergias, medicamentos, embarazo y tabaquismo (tabla
  `medical_histories`, upsert 1:1, select sí/no/desconocido). El asistente
  ve solo datos de contacto; la sección clínica requiere `medical_history`.
  6 tests PHPUnit (suite 114/114). Humo E2E 28/28.
- ✅ Fase 2: adjuntos del expediente — fotos/radiografías/PDFs en la ficha
  del paciente, validados por **MIME real** (finfo, no la extensión; un
  PHP renombrado a .png se rechaza). Binario en `storage/attachments/`
  fuera de `/public` con nombre aleatorio; descarga con
  `Content-Disposition`. Sube quien gestiona pacientes o historia clínica.
  4 tests PHPUnit (suite 118/118). Humo E2E 24/24.
- ✅ Fase 3: endurecimiento — service worker cachea iconos/manifest
  (`sw.js`, HTML y CDN siempre a red); rate limiting de login (5 fallos /
  15 min por email+IP) y expiración de sesión a los 60 min de
  inactividad. 8 tests PHPUnit (suite 126/126). Humo E2E 12/12.
- ✅ Fase 3: aviso de privacidad y consentimiento — texto editable en
  `/configuracion`; la ficha del paciente muestra el aviso y checkboxes
  que sellan `privacy_agreed_at` / `consent_agreed_at` (desaparecen al
  estar ambos registrados). 3 tests PHPUnit (suite 129/129). Humo E2E
  27/27.

- ✅ Fase 3: respaldos — `scripts/backup.php` vuelca la BD con
  mysqldump y copia `storage/attachments` a
  `storage/backups/YYYY-MM-DD_HHMMSS/`; rota los últimos N respaldos
  (`BACKUP_KEEP`, por defecto 30). Listo para cron o tarea de Windows.
  5 tests PHPUnit (suite 134/134). Humo E2E 12/12.
- ✅ Fase 3: bitácora de auditoría — tabla `audit_logs` + `Audit::log()`
  estático; registra login/logout/fallos, pacientes, historia clínica,
  consentimiento, citas, adjuntos, configuración y usuarios. Vista
  admin `/bitacora` con filtro y paginación (solo admin).
  5 tests PHPUnit (suite 139/139). Humo E2E 20/20.
- ✅ Fase 3: restauración de respaldos — `scripts/restore.php` importa
  el dump vía mysql, sobrescribe adjuntos, pide confirmación y sugiere
  migrar. 2 tests PHPUnit (suite 141/141).
- ✅ Fase 3: despliegue y capacitación — `DEPLOY.md` con requisitos,
  instalación (Apache/Nginx), cron de respaldos, checklist de seguridad
  y guía de capacitación por rol (admin/dentista/asistente).

### Inmediato
- [ ] Validar con el cliente precios, duraciones y horario real (reunión).
- [ ] UAT de agenda con dueño, esposa y asistente.
- [ ] Corrección de errores con datos reales (operativo del consultorio).
- [ ] Merge de `feature/nucleo-php` a `main` y entrega final.

### Fase 2 — Expediente, presupuestos, pagos y reportes
- [x] Historia clínica y ficha del paciente (hecha, ver arriba).
- [x] Notas de evolución por cita (hecha, ver arriba).
- [x] Adjuntos con MIME real fuera de `public` (hechos, ver arriba).
- [x] Presupuestos/planes de tratamiento; pagos y anticipos 50% (hechos, ver arriba).
- [x] Reportes con exportación CSV (hechos, ver arriba).

### Fase 3 — Cierre
- [x] PWA: manifest + service worker de assets estáticos (hecho, ver arriba).
- [x] Rate limiting de login + expiración de sesión (hecho, ver arriba).
- [x] Aviso de privacidad y consentimiento (hecho, ver arriba).
- [x] Respaldos: script propio (mysqldump + copia de archivos) + cron (hecho, ver arriba).
- [x] Bitácora de auditoría (hecho, ver arriba).
- [x] Capacitación, despliegue y corrección de errores con datos reales —
      `DEPLOY.md` con guía por rol y checklist; corrección con datos
      reales es operativo del consultorio (no de código).

### Pendientes de negocio (ver `docs/DECISIONES_PENDIENTES.md`)
- [ ] Precios reales, horario laboral, firma digital, odontograma, hosting,
      soporte post-entrega.

### Cambios recientes (esta sesión)
- Integración de HTMX por CDN en `views/partials/head.php` (versión 1.9.10),
  junto a Alpine.js ya existente (Tailwind sigue por CDN; sin build).
- `src/Core/Request.php`: nuevo método `header()` para leer cabeceras HTTP
  (detecta `HX-Request` de HTMX).
- `src/Core/Controller.php`: nuevo método `renderFragment()` que devuelve
  solo el partial (sin layout) para respuestas HTMX.
- `src/Controllers/AppointmentController.php`: `day()` y `week()` detectan
  `HX-Request` y devuelven el fragmento correspondiente; HTML completo
  cuando no es HTMX.
- `views/dashboard/agenda/day.php`: contenedor `#agenda-day`; enlaces Ayer/Mañana y
  selector de fecha usan `hx-get`, `hx-target="#agenda-day"` y
  `hx-push-url="true"` (refresco parcial sin recargar página).
- `views/dashboard/agenda/week.php`: contenedor `#agenda-week`; enlaces Anterior/
  Siguiente/Esta semana usan `hx-get`, `hx-target="#agenda-week"` y
  `hx-push-url="true"`.
- `docs/ESTADO_TRELLO.md`: tarjeta "Integrar Alpine.js y HTMX" pasada de
  cancelada a integrada por solicitud del cliente.
- `docs/CORE_INTERNALS.md`: nuevo documento de referencia interna del
  núcleo propio (router, base de datos PDO, migraciones `.sql` y demás
  componentes de `src/Core/`).
