# DECISIONES PENDIENTES — Dental FS

Registro de ambigüedades resueltas (elección simple + avance) y de pendientes por confirmar con el cliente.

## Decisiones tomadas — Reescritura en PHP puro (Plan de Acción, 29 sep 2026)

- **El Plan de Acción (PDF del 24 sep 2026) es la decisión final del cliente**: se descarta
  cualquier framework completo y el sistema se reconstruye en **PHP puro con estructura MVC propia**
  (router, PDO/Repository, migraciones `.sql`, auth por sesión, roles por matriz). Confirmado
  explícitamente por el usuario en esta sesión.
- **Rama de trabajo**: `feature/nucleo-php` creada desde `dev` (como indica el plan:
  "feature branches desde dev"). La raíz se reemplazó por el núcleo PHP puro.
  **El Laravel 12 completo (Fases 0-3, 54 tests) queda preservado en la rama `jb`**
  como referencia de reglas de negocio, esquema y tests mientras dure la reconstrucción.
- **Namespace `Dental\`** (PSR-4 → `src/`); handlers de ruta reciben `(Request, params)` y
  devuelven `Response` (sin `exit` fuera de `Response::send()`).
- **Autoload propio** en `public/index.php` y `tests/bootstrap.php`: la red local no alcanza
  a Packagist (`composer install`/`dump-autoload` cuelgan), así que el sistema no depende de
  Composer para arrancar. `composer.json` ya declara el PSR-4 para cuando haya red.
  (Se editó `vendor/composer/autoload_*.php` para quitar la entrada heredada
  `app/Support/helpers.php` y desbloquear `vendor/bin/phpunit`.)
- **Migraciones `.sql` con `IF NOT EXISTS`**: 001 (users con `is_active` + password_reset_tokens)
  se aplica sobre la BD existente `dentista_fs` sin chocar con las tablas creadas por Laravel.
  Tablas `password_reset_tokens`/`sessions` de Laravel no se recrean (sin uso).
- **Front sin build en Fase 0**: Tailwind y Alpine por CDN (el plan pide "sin build complejo").
  Pendiente decidir si se hostean assets localmente (misma lógica que `public/build` en Laravel)
  por rendimiento/corte de red.
- **Columna `patients.dentist_id` huérfana**: existe en la BD real de XAMPP pero NO está en
  ninguna migración de ninguna rama y NO la referencia una sola línea de código (Patient no tiene
  relación `dentist`; la agenda trabaja con `providers`). No provoca errores; se omite del esquema
  canónico nuevo. **No se elimina de la BD sin confirmación del cliente.**
- **Levantar MySQL**: `Start-Process C:\xampp\mysql\bin\mysqld.exe -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini'`
  (con el parémetro posicionado como arreglo; con comillas simples simples no arranca).
- **Núcleo validado**: 31 tests PHPUnit (router, gate, csrf, migrator, auth) + prueba de humo
  E2E con curl 12/12 (login ok/mal, rotación de token CSRF, 419, flash, logout, 404, 405).

## Decisiones tomadas (Fase 1 y 2 — agenda, expediente, presupuestos, pagos y reportes)

- **Recordatorios WhatsApp: MVP manual sin API de pago**. Se implementó la interfaz `Dental\Contracts\ReminderSender`
  con `WhatsAppManualSender` que genera enlaces `https://wa.me/5264XXXXXXXX?text=...`. La columna "pendientes de hoy"
  se libra a toque y se registra la respuesta (confirmó / reprogramar / cancelar). Migrar a WhatsApp Cloud API queda como backlog.
- **Regla de recordatorio confirmada**: cita antes de las 12:00 → recordatorio el día anterior a las 17:00;
  cita a las 12:00 o después → mismo día a las 08:00. Horas configurables en Configuración.
- **Horario laboral**: se guarda en el setting `business_hours` como JSON semanal (lunes→domingo, con `open`/`close` por día,
  `null` = cerrado). Pendiente the horario real del cliente.
- **Ocupación de sillones**: máximo 2 citas simultáneas (constante `AppointmentService::CHAIR_COUNT`). El mensaje
  "el sillón seleccionado estará ocupado" tiene prioridad sobre "ambos sillones ocupados" (2 sillones ⇒ ambos quedan ocupados).
- **Adjuntos**: se guardan en `storage/attachments/{id}/` FUERA de `public/`, con nombre aleatorio (128 hex).
  Se sirven con autorización (`AttachmentController::download`) y control de MIME real (finfo: images, pdf)
  y tamaño máximo (10 MB). Miniaturas no implementadas (revisar si se necesitan).
- **Blast/empalmes**: la validación vive en `AppointmentService::validate` y se aplica al crear y al editar una cita (backend),
  con sugerencias de alternativas (`AvailabilityService::nextSlots`, huecos de 30 min).
- **Teléfonos normalizados a 52 + 10 dígitos** (`Dental\Services\WhatsApp::normalize`); sin extensión ni "Número 52-1" duplicado (se elimina el 1 extra).
- **`chairs` no tiene `number`**: solo `name`, `is_active`, `sort`. El orden en agenda es por `sort`.
- **Reglas de validación**: en Laravel el pipe `|` parte las reglas (aun dentro de regex); se usa `date_format:H:i` para horas.
- **Demo data**: `migrate.php --seed` (idempotente) crea usuarios, sillones, dentistas y catálogo de
  procedimientos solo si las tablas están vacías. Es seguro re-ejecutarlo.
- **Fase 3 (usuarios) implementada**: CRUD solo admin (`UserController`), listado con búsqueda, formulario crear/editar
  (contraseña opcional al editar), y activar/desactivar desde el listado. No se eliminan usuarios (se desactivan) para
  conservar auditoría. Un usuario desactivado no puede iniciar sesión (`LoginRequest` verifica `is_active`). No se permite
  desactivarse a sí mismo ni dejar de ser administrador desde el propio perfil. Al desactivar un dentista con `Provider`
  vinculado, la ficha de doctor también se inactiva. Se marcó `email_verified_at` al crear (no hay verificación pública).

## Decisiones tomadas en la sesión de Fase 0

- **Rama de trabajo**: el usuario pidió explícitamente crear la rama `jb` y trabajar ahí. Se crearon
  `main` (commit inicial), `dev` y `jb`; el trabajo de la Fase 0 va en **`jb`**.
  `main` y `dev` quedan iguales al esqueleto base.
- **PHP 8.2.12 en lugar de 8.3+**: la máquina local solo tiene XAMPP con PHP 8.2.12, compatible con Laravel 12
  (requiere ^8.2). Se recomienda PHP 8.3+ en el servidor de producción.
- **⚠️ Actualización 22-oct-2026 — vulnerabilidad crítica PHP2Shell**: CVE-2026-109618/109619
  (RCE sin autenticación, CVSS 9.2, disclose 21-oct-2026) afectaba al PHP local 8.2.12.
  **Se actualizó a PHP 8.2.35**: binarios reemplazados en `C:\xampp\php` (anterior en
  `C:\xampp\php-8.2.12.bak`), `php.ini` propio conservado con
  `session.upload_progress.enabled = Off` como defensa extra (respaldo `php.ini.bak-20261022`);
  suite 151/151, Composer y humo E2E verificados sobre 8.2.35.
  **Producción debe usar PHP ≥ 8.2.35** (o 8.3.36 / 8.4.27 / 8.5.12); ver `DEPLOY.md` §1 y §5.
- **Esquema de pruebas**: PHPUnit (el que trae Laravel por defecto), con base SQLite en memoria para los tests.
  Pendiente decidir si se adopta Pest (no hace falta ahora).
- **Registro público deshabilitado**: los usuarios solo los crea el administrador (en Fase 2).
- **Sesión por inactividad**: 60 minutos (la tablet queda en recepción).
- **Rate limiting de login**: 5 intentos por minuto.
- **`public/build` (assets compilados) SÍ se sube al repo** para permitir despliegue sin Node.
- **Colores de marca provisionales**: azul marino `#0B2447` y dorado `#D4AF37`, con contraste texto-navy-sobre-dorado.
- **`appointment_procedure`** (pivote) incluido ya en el modelo para permitir procedimiento(s) por cita.
- **Restricciones de la asistente en Pacientes**: puede acceder al módulo solo a nivel de datos de contacto.
- **Dentista sí ve/registra pagos** pero NO reportes financieros (reportes = solo admin). Pendiente confirmar.
- **Precios y duraciones**: catálogo provisional (ver más abajo). El dueño entregará la lista real.
- **Configuración local**: XAMPP (MariaDB) en `C:\xampp`, PHP en `C:\xampp\php`, Composer en `C:\Tools\composer`.
  Para que funcionara hubo que activar en `php.ini`: `zip`, `intl`, `sodium`, `gd` (y `openssl` vía `php_openssl.dll`).
- **Recordatorio de citas para especialista invitado**: la regla de recordatorios se aplica a todas las citas según el paciente (pendiente confirmar si también se recuerda al paciente del especialista).
- **Registro de register** eliminado de Breeze; perfil sigue disponible.

## Pendientes por confirmar con el cliente

1. Lista real de precios y duraciones por procedimiento (sugirió limpieza entre $500 y $550).
2. Horario laboral real (días/horas; se sabe que trabajan también los sábados).
3. Duración real por procedimiento (la del catálogo es provisional).
4. ¿El paciente firma el presupuesto? (firma digital pendiente).
5. ¿La asistente puede ver o registrar pagos? (preliminar: no).
6. ¿Ortodoncia/odontograma interactivo? (por confirmar).
7. Presupuesto para WhatsApp Cloud API (envío automático, tiene costo).
8. Dónde se hospedará el sistema (hosting compartido / VPS / mini-PC en red local).
9. Quién dará soporte y mantenimiento tras la entrega.
10. Tamaño típico de archivos adjuntos (fotos clínicas, radiografías, PDFs).
11. Texto oficial del reglamento de cancelación/reprogramación.
12. Logo oficial (los colores actuales son provisionales).

## Notas técnicas para próximas sesiones

- **19-nov-2026 — Datos de ejemplo masivos**: se agregó `scripts/seed_masivo.php` (solo ficticios,
  150 pacientes, 8 dentistas/sillones, 34 procedimientos, ~2900 citas con historial de estatus,
  recordatorios, notas, presupuestos, pagos, series, bloqueos, bitácora y adjuntos PNG reales).
  Idempotente por llaves naturales; no sustituye a `migrate.php --seed` (catálogo base).
- `php` NO está en el PATH: usar `C:\xampp\php\php.exe` (Composer: `C:\Tools\composer\composer.phar`).
- Para dejar MariaDB levantada: `Start-Process C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini`.
- Backups: `scripts/backup.php` (dump mysqldump + `storage/attachments` con rotación `BACKUP_KEEP`);
  restauración con `scripts/restore.php <carpeta> [--yes]`. Documentado en `DEPLOY.md`.
- Fase 1 y 2 implementadas: validación de empalmes en `AppointmentService`, disponibilidad en
  `AvailabilityService`, recordatorios con `ReminderService` + `WhatsAppManualSender`, migraciones de
  `provider_blocks` y de Fase 2 (`medical_histories`, `clinical_notes`, `attachments`, `treatment_plans`,
  `treatment_plan_items`, `payments`). Tests: `vendor\bin\phpunit` (verde).
- Fase 3 (usuarios) implementada: `UserController` + migración `is_active`, protección de auto-desactivación,
  login bloqueado para inactivos y sync con `Provider.is_active`.
- **19-nov-2026 — Agenda duplicada**: el usuario pidió quitar la pestaña y la ruta pública `/agenda`
  (el contenido ya está en Inicio). Se eligió mover todas las rutas de agenda al prefijo interno
  `/dashboard/agenda` y actualizar enlaces/JS/redirects; la ruta `/agenda` ya no existe (404) y la
  agenda embebida en Inicio (`hx-get`) sigue funcionando. Se conservan las vistas, servicios y reglas
  de negocio; el acceso rápido de Inicio apunta ahora a `#home-agenda`.
- **19-nov-2026 — Pagos + ingresos en una sola pantalla**: se elimina `GET /pagos` y su vista;
  `/reportes/ingresos` muestra las cuatro tarjetas (Total/Efectivo/Transferencia/Tarjeta), la tabla
  "Por dentista" y el detalle de pagos (Fecha, Paciente, Método, Monto, Registró, Acción) filtrado
  por el mismo rango. El recibo se movió a `/reportes/ingresos/{id}/recibo`. Acceso solo admin
  (`view.reports`), según pidió el usuario. Se retiró la tabla resumen por día por redundante;
  el CSV queda igual. Las altas/bajas desde la ficha del paciente no cambian.