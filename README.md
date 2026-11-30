# Dental FS

Sistema administrativo para un consultorio dental (Navojoa, Sonora, México).
Centraliza la agenda, el expediente clínico, los presupuestos, los pagos y los
recordatorios del consultorio en una sola aplicación web.

Está construido en **PHP puro, sin framework**: estructura MVC propia, enrutador
propio, PDO con sentencias preparadas, migraciones `.sql` numeradas,
autenticación por sesión nativa y control de acceso por matriz de permisos.
El frontend usa **Tailwind CSS, Alpine.js y HTMX servidos localmente**, por lo
que la aplicación funciona sin conexión a internet una vez instalada.

---

## Características

### Agenda y citas

- Vista de agenda por **día** (columnas por dentista), por **semana** y
  **línea de tiempo** en bloques de 30 minutos.
- Validación de empalmes en el backend: un dentista no puede tener dos citas
  simultáneas y nunca hay más citas que sillones disponibles.
- Horario laboral configurable por día, con bloqueos por vacaciones, festivos
  o ausencias.
- Plantilla visual de horarios y liberación de horas muertas.
- Estatus de cita: programada, confirmada, en atención, completada, cancelada,
  no asistió y reprogramada.
- Reprogramación con revalidación completa de horario, bloqueos y empalmes.
- Historial de cambios por cita, con usuario, fecha y motivo.
- Series de citas mensuales (por ejemplo, ortodoncia), editables visita por
  visita y creadas en modo todo-o-nada.
- Alta rápida de paciente desde el formulario de la cita.
- Acción "Agendar siguiente" al completar una cita, con datos precargados.
- Bloqueo optimista para evitar choques entre usuarios que editan a la vez.
- Finalización de cita con pago opcional, nota clínica y adjuntos.

### Pacientes y expediente clínico

- Alta, edición, búsqueda y borrado lógico de pacientes.
- Campo "referido por" para dar seguimiento a la fuente de recomendación.
- Ficha del paciente con historia clínica: enfermedades, alergias,
  medicamentos, embarazo, tabaquismo y notas.
- Notas de evolución asociadas a cada cita.
- Adjuntos del expediente (fotos, radiografías y PDFs) con validación de
  **MIME real**, almacenados fuera de `public/` y servidos con autorización.
- Aviso de privacidad y registro del consentimiento del paciente.

### Presupuestos y pagos

- Presupuestos con partidas por procedimiento, pieza dental y precio editable.
- Estatus del presupuesto: borrador, aceptado, rechazado, completado y
  cancelado, con fecha de aceptación.
- Seguimiento de tratamientos de varias citas.
- Registro de pagos en efectivo, transferencia o tarjeta.
- Anticipos y saldo pendiente por tratamiento.
- Recibo imprimible por pago.

### Recordatorios

- Regla configurable: las citas antes de las 12:00 se recuerdan la tarde
  anterior; las de las 12:00 o después, la mañana del mismo día.
- Plantillas de mensaje editables con variables como `{paciente}`, `{fecha}`,
  `{hora}`, `{dentista}` y `{reglamento}`.
- Pantalla de recordatorios pendientes del día con enlace directo a WhatsApp
  (`wa.me`), teléfonos normalizados a 10 dígitos con lada 52.
- Registro de la respuesta del paciente: confirmó, reprogramó o no asistirá.
- Abstracción `ReminderSender` para migrar en el futuro a WhatsApp Cloud API.

### Reportes

- Ingresos por periodo, método de pago y dentista.
- Pacientes nuevos por fuente de referencia.
- Tratamientos más solicitados.
- Asistencia y ausencias (no-shows).
- Exportación a **CSV** y a **documento imprimible/PDF**.

### Administración y seguridad

- Roles `admin`, `dentist` y `assistant` con matriz de permisos centralizada
  en `config/permissions.php`.
- CRUD de usuarios con protecciones: nadie puede desactivarse a sí mismo ni
  cambiarse el rol.
- Catálogos de dentistas (interno/invitado), sillones, procedimientos y
  categorías de procedimientos, con rango de precios y anticipo configurable.
- Configuración del horario, reglamento, aviso de privacidad, plantillas,
  recordatorios, categorías y límite de memoria de la base de datos.
- Panel de accesibilidad: tonos claros y oscuros independientes, tamaño de
  fuente y zoom.
- Modo oscuro con persistencia en el navegador.
- Bitácora de auditoría con filtros, paginación, exportación CSV y documento
  imprimible.
- Protección CSRF, rate limiting de login, expiración de sesión por
  inactividad y cabeceras de seguridad.
- PWA instalable con service worker para los recursos estáticos.
- Respaldos de base de datos y adjuntos, con rotación y restauración guiada.

---

## Stack técnico

| Capa | Tecnología |
|---|---|
| Lenguaje | PHP 8.2+ (probado en 8.2.35) |
| Arquitectura | MVC propio, sin framework ni ORM |
| Base de datos | MySQL/MariaDB (por defecto) o PostgreSQL/Supabase |
| Acceso a datos | PDO con sentencias preparadas |
| Migraciones | Archivos `.sql` numerados + tabla `schema_migrations` |
| Frontend | Tailwind CSS, Alpine.js y HTMX locales (sin build) |
| Plantillas | PHP nativo con layouts y partials |
| Pruebas | PHPUnit 11 |
| Autenticación | Sesión nativa + `password_hash()` + CSRF propio |
| Autorización | Matriz de permisos (`config/permissions.php` + `Gate`) |
| PWA | `manifest.json` + service worker |

---

## Requisitos

- **PHP 8.2.35 o superior** con las extensiones `pdo_mysql` (o `pdo_pgsql`),
  `fileinfo`, `mbstring` y `openssl`.
- **MySQL 8.0 / MariaDB 10.4** o superior. También se admite PostgreSQL
  (Supabase).
- Servidor web con soporte PHP (Apache, Nginx o el servidor embebido de PHP).
- **Composer es opcional**: solo se usa para el autoload PSR-4 y PHPUnit. El
  proyecto incluye su propio autoload de respaldo en `public/index.php` y
  `tests/bootstrap.php`.

En Windows con XAMPP, PHP no está en el `PATH`; usa la ruta completa
`C:\xampp\php\php.exe`.

---

## Puesta en marcha

### Opción A — Windows (equipo del consultorio)

La forma más simple es el lanzador incluido:

1. Instala **XAMPP** en `C:\xampp`.
2. Copia `.env.example` a `.env` y ajusta las credenciales de la base de datos.
3. Ejecuta una vez las migraciones y los datos de ejemplo:

   ```bat
   C:\xampp\php\php.exe scripts\migrate.php --seed
   ```

4. Haz doble clic en **`INICIAR DENTAL FS.bat`**.

El lanzador arranca MySQL y el servidor web en `http://localhost:8111`, abre el
navegador y detiene ambos servicios al cerrar la ventana. No requiere internet.

Alternativa sin ventana de control: `scripts\iniciar-servicios.bat`.

### Opción B — Manual (Linux, macOS o Windows)

```bash
# 1. Configurar el entorno
cp .env.example .env
# Editar .env con los datos de la base de datos

# 2. Crear la base, aplicar migraciones y sembrar datos de ejemplo
php scripts/migrate.php --seed

# 3. Arrancar el servidor de desarrollo desde la raíz del proyecto
php -S localhost:8000 -t public
```

Abre `http://localhost:8000`. La raíz redirige a `/login`.

> `migrate.php` crea la base de datos automáticamente si no existe y aplica
> todas las migraciones pendientes. Es seguro re-ejecutarlo: solo aplica lo que
> falta.

### Cuentas de ejemplo

Con `migrate.php --seed`, y solo si la tabla `users` está vacía, se crean:

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@demo.test` | `password` |
| Dentista | `dentista@demo.test` | `password` |
| Asistente | `asistente@demo.test` | `password` |

> Cambia estas contraseñas antes de usar el sistema con datos reales.

### Datos de demostración

Los siguientes scripts solo generan información ficticia y son idempotentes:

```bash
php scripts/seed_demo.php         # Datos demo básicos
php scripts/seed_masivo.php       # Volumen: pacientes, citas, pagos, notas, etc.
php scripts/seed_local_heavy.php  # Volumen intensivo para pruebas locales
```

### Problemas comunes

- **No se puede conectar a la base de datos:** verifica que MySQL esté
  iniciado y que `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y
  `DB_PASSWORD` en `.env` sean correctos.
- **"Unknown database":** ejecuta `php scripts/migrate.php`; el script crea la
  base si no existe.
- **No se puede iniciar sesión:** confirma que corriste `migrate.php --seed` en
  esa instalación. Los usuarios no viajan en el repositorio.
- **Error "Directory public does not exist":** arranca el servidor desde la
  raíz del proyecto, no desde otra carpeta.

---

## Configuración (`.env`)

| Variable | Descripción | Valor por defecto |
|---|---|---|
| `APP_NAME` | Nombre visible de la aplicación | `Dental FS` |
| `APP_ENV` | Entorno (`local`, `production`) | `local` |
| `APP_DEBUG` | Muestra detalles de errores | `true` |
| `APP_URL` | URL base de la aplicación | `http://localhost:8000` |
| `APP_TIMEZONE` | Zona horaria | `America/Hermosillo` |
| `DB_CONNECTION` | Motor: `mysql` o `pgsql` | `mysql` |
| `DB_HOST` | Servidor de base de datos | `127.0.0.1` |
| `DB_PORT` | Puerto | `3306` |
| `DB_DATABASE` | Nombre de la base | `dentista_fs` |
| `DB_USERNAME` | Usuario de la base | `root` |
| `DB_PASSWORD` | Contraseña de la base | vacío |
| `DB_STORAGE_INDICATOR` | Indicador de memoria de la BD: `on`, `off` o `auto` | `on` |
| `SEED_ADMIN_EMAIL` | Correo del administrador inicial | `admin@demo.test` |
| `SEED_ADMIN_PASSWORD` | Contraseña del administrador inicial | `password` |
| `MYSQLDUMP_PATH` | Ruta a `mysqldump` para respaldos | `mysqldump` del `PATH` |
| `BACKUP_DIR` | Carpeta de respaldos | `storage/backups` |
| `BACKUP_KEEP` | Respaldos a conservar (`0` = sin límite) | `30` |

> `.env` **no se versiona** en git. En producción usa `APP_DEBUG=false` y un
> usuario de base de datos dedicado con contraseña fuerte.

---

## Base de datos

### MySQL / MariaDB

Es el modo por defecto y el recomendado para el consultorio. Las migraciones
viven en `database/migrations/` (25 archivos numerados del `001` al `025`) y se
aplican con:

```bash
php scripts/migrate.php [--seed]
```

### PostgreSQL / Supabase

La aplicación también puede trabajar contra PostgreSQL. El SQL de los
repositorios es portable entre ambos motores.

1. Cambia el motor en `.env`:

   ```env
   DB_CONNECTION=pgsql
   SUPABASE_HOST=aws-xx-xx.pooler.supabase.com
   SUPABASE_PORT=5432
   SUPABASE_DB=postgres
   SUPABASE_USER=postgres.[PROJECT-REF]
   SUPABASE_PASSWORD=**********
   DB_SSLMODE=require
   ```

2. Aplica el esquema PostgreSQL:

   ```bash
   php scripts/migrate_pgsql.php
   ```

3. Opcionalmente, copia los datos del MySQL local conservando los IDs:

   ```bash
   php scripts/copiar_datos_a_supabase.php
   ```

Notas:

- Supabase requiere TLS (`DB_SSLMODE=require`).
- La conexión directa de Supabase usa IPv6; en redes IPv4 usa el **Session
  pooler** (host terminado en `pooler.supabase.com`).
- Este modo **requiere internet**. Si se corta la red, cambia
  `DB_CONNECTION=mysql` para volver al MySQL local.
- Los respaldos con `scripts/backup.php` y `mysqldump` aplican solo al modo
  MySQL. En Supabase usa los respaldos de la plataforma o `pg_dump`.

---

## Estructura del proyecto

```text
.
├── public/                     Único directorio expuesto por el servidor web
│   ├── index.php               Punto de entrada: rutas → controladores → Response
│   ├── .htaccess               Rewrites para Apache
│   ├── manifest.json           Manifest de la PWA
│   ├── sw.js                   Service worker (recursos estáticos)
│   └── vendor/                 Tailwind, Alpine, HTMX y fuentes locales
├── src/
│   ├── Core/                   Núcleo propio: Env, Database, Router, Request,
│   │                           Response, Session, Csrf, Auth, Gate, View,
│   │                           Migrator, Controller, Nav, Audit, Role,
│   │                           BackupService y excepciones
│   ├── Controllers/            Controladores por módulo (Auth, Dashboard,
│   │                           Patient, Appointment, Payment, Report, etc.)
│   ├── Repositories/           Acceso a datos con PDO, una clase por entidad
│   ├── Services/               Reglas de negocio: citas, horarios, series,
│   │                           recordatorios, adjuntos, WhatsApp
│   ├── Contracts/              Interfaces (ReminderSender)
│   └── Support/                Utilidades de presentación (colores, auditoría)
├── views/                      Plantillas PHP nativas
│   ├── layouts/                Layout principal y layout de invitados
│   ├── partials/               Head, navegación y componentes globales
│   ├── components/             Componentes reutilizables (logo, etc.)
│   ├── agenda/                 Vistas de día, semana, ficha y formularios
│   ├── patients/               Listado, ficha y formulario de paciente
│   ├── plans/                  Presupuestos
│   ├── payments/               Pagos y recibo
│   ├── reports/                Reportes y documento imprimible
│   ├── settings/               Configuración y accesibilidad
│   ├── audit/                  Bitácora
│   └── ...                     auth, chairs, procedures, providers, users,
│                               reminders, errors
├── config/
│   └── permissions.php         Matriz única de roles y permisos
├── database/
│   ├── migrations/             Migraciones MySQL/MariaDB (001–025)
│   └── migrations_pgsql/       Esquema consolidado para PostgreSQL
├── scripts/
│   ├── migrate.php             Aplica migraciones MySQL [--seed]
│   ├── migrate_pgsql.php       Aplica el esquema PostgreSQL
│   ├── copiar_datos_a_supabase.php  Copia datos MySQL → Supabase
│   ├── backup.php              Respaldo de BD + adjuntos con rotación
│   ├── restore.php             Restauración de un respaldo
│   ├── seed_demo.php           Datos de demostración
│   ├── seed_masivo.php         Datos de demostración en volumen
│   └── seed_local_heavy.php    Datos de volumen para pruebas
├── storage/                    Runtime (no versionado)
│   ├── attachments/            Archivos del expediente, fuera de public/
│   ├── backups/                Respaldos generados por backup.php
│   └── logs/                   Logs de la aplicación
├── tests/                      Suite PHPUnit (24 archivos)
├── docs/                       Documentación interna del proyecto
├── tools/                      Herramientas auxiliares
├── INICIAR DENTAL FS.bat       Lanzador de Windows (MySQL + servidor web)
├── phpunit.xml                 Configuración de PHPUnit
├── composer.json               Autoload PSR-4 y PHPUnit
└── DEPLOY.md                   Guía de despliegue y capacitación
```

---

## Rutas principales

| Módulo | Rutas |
|---|---|
| Sesión | `/login`, `/logout`, `/dashboard` |
| Agenda | `/dashboard/agenda`, `/dashboard/agenda/semana`, `/dashboard/agenda/timeline`, `/dashboard/agenda/citas/nueva`, `/dashboard/agenda/citas/{id}`, `/dashboard/agenda/series/nueva` |
| Pacientes | `/pacientes`, `/pacientes/nuevo`, `/pacientes/{id}`, `/pacientes/{id}/historia`, `/pacientes/{id}/consentimiento` |
| Presupuestos | `/pacientes/{id}/presupuestos`, `/pacientes/{id}/presupuestos/nuevo` |
| Pagos y recibo | `/pacientes/{id}/pagos`, `/reportes/ingresos/{id}/recibo` |
| Recordatorios | `/recordatorios` |
| Reportes | `/reportes`, `/reportes/ingresos`, `/reportes/pacientes-nuevos`, `/reportes/tratamientos`, `/reportes/asistencia` |
| Administración | `/usuarios`, `/dentistas`, `/sillones`, `/procedimientos`, `/configuracion`, `/configuracion/accesibilidad`, `/bitacora` |

---

## Pruebas

La suite usa PHPUnit 11 y cubre el núcleo (router, gate, CSRF, migrador,
autenticación), las reglas críticas de agenda (empalmes, disponibilidad,
series, recordatorios), expediente clínico, presupuestos y pagos, reportes,
respaldos y endurecimiento de seguridad.

```bash
# Con PHPUnit instalado
vendor/bin/phpunit

# En Windows con XAMPP
C:\xampp\php\php.exe vendor\bin\phpunit
```

- Hay **24 archivos de prueba** en `tests/`.
- Varias clases crean la base temporal `dentista_fs_phpunit` a partir de las
  migraciones y la eliminan al terminar.
- Si MySQL no está disponible, esas pruebas se omiten automáticamente y el
  resto de la suite continúa.

---

## Respaldos y restauración

```bash
# Respaldo de base de datos + adjuntos (con rotación)
php scripts/backup.php

# Restauración (pide confirmación; --yes para automatizar)
php scripts/restore.php storage/backups/2026-10-17_020000

# Después de restaurar, aplica migraciones pendientes
php scripts/migrate.php
```

Programación recomendada (Linux):

```cron
0 2 * * * cd /var/www/dentista-fs && php scripts/backup.php >> storage/backups/backup.log 2>&1
```

En Windows, programa `scripts\backup.php` con el Programador de tareas.

---

## Documentación

| Documento | Contenido |
|---|---|
| `DEPLOY.md` | Requisitos, instalación, Apache/Nginx, respaldos, seguridad y capacitación por rol |
| `docs/CORE_INTERNALS.md` | Referencia técnica del núcleo propio (router, PDO, migraciones, etc.) |
| `docs/REQUERIMIENTOS.md` | Contexto del consultorio y alcance funcional |
| `docs/DECISIONES_PENDIENTES.md` | Decisiones técnicas y puntos por confirmar con el cliente |
| `docs/ESTADO_TRELLO.md` | Mapeo del tablero de trabajo contra el avance del repositorio |

---

## Seguridad

- Contraseñas con `password_hash()`.
- Tokens CSRF en formularios y acciones sensibles.
- Cookies de sesión `HttpOnly`, `SameSite=Lax` y modo estricto.
- Cabeceras de seguridad: `X-Frame-Options`, `X-Content-Type-Options` y CSP de
  solo origen propio.
- Rate limiting de login y expiración de sesión por inactividad.
- Autorización verificada siempre en el backend mediante `Gate`.
- Bitácora de auditoría de accesos y cambios.
- Adjuntos fuera del directorio público y validados por MIME real.

En producción, revisa el checklist completo de `DEPLOY.md` §5.

---

## Contacto

- **Repositorio:** <https://github.com/DavidGarcia359/Dentista-FS>
- **Despliegue:** consulta `DEPLOY.md` para la rama y el procedimiento vigente.
- **Uso:** sistema privado del consultorio; los datos reales de pacientes no se
  versionan en el repositorio.
