# DECISIONES PENDIENTES — Dental FS

Registro de ambigüedades resueltas (elección simple + avance) y de pendientes por confirmar con el cliente.

## Decisiones tomadas (Fase 1 y 2 — agenda, expediente, presupuestos, pagos y reportes)

- **Recordatorios WhatsApp: MVP manual sin API de pago**. Se implementó la interfaz `App\Contracts\ReminderSender`
  con `WhatsAppManualSender` que genera enlaces `https://wa.me/5264XXXXXXXX?text=...`. La columna "pendientes de hoy"
  se libra a toque y se registra la respuesta (confirmó / reprogramar / cancelar). Migrar a WhatsApp Cloud API queda como backlog.
- **Regla de recordatorio confirmada**: cita antes de las 12:00 → recordatorio el día anterior a las 17:00;
  cita a las 12:00 o después → mismo día a las 08:00. Horas configurables en Configuración.
- **Horario laboral**: se guarda en el setting `business_hours` como JSON semanal (lunes→domingo, con `open`/`close` por día,
  `null` = cerrado). Pendiente the horario real del cliente.
- **Ocupación de sillones**: máximo 2 citas simultáneas (constante `AppointmentService::CHAIR_COUNT`). El mensaje
  "el sillón seleccionado estará ocupado" tiene prioridad sobre "ambos sillones ocupados" (2 sillones ⇒ ambos quedan ocupados).
- **Adjuntos**: se guardan en el disco `local` (`storage/app/private`), FUERA de `public/`. Se sirven con autorización
  (`AttachmentController::stream`) y control de MIME (images, pdf) y tamaño máximo (10 MB). Miniaturas no implementadas (revisar si se necesitan).
- **Blast/empalmes**: la validación vive en `AppointmentService::validate` y se aplica al crear y al editar una cita (backend),
  con sugerencias de alternativas (`AvailabilityService::nextSlots`, huecos de 30 min).
- **Teléfonos normalizados a 52 + 10 dígitos** (`App\Support\Phones`); sin extensión ni "Número 52-1" duplicado (se elimina el 1 extra).
- **`chairs` no tiene `number`**: solo `name`, `is_active`, `sort`. El orden en agenda es por `sort`.
- **Reglas de validación**: en Laravel el pipe `|` parte las reglas (aun dentro de regex); se usa `date_format:H:i` para horas.
- **Demo data**: `DemoDataSeeder` (idempotente) crea 5 pacientes con historia clínica, 10 citas (pasadas y futuras),
  recordatorios, 1 plan con partidas y 1 anticipo. No se ejecuta en `DatabaseSeeder` (sigue opcional por CLI).
- **Fase 3 (usuarios) implementada**: CRUD solo admin (`UserController`), listado con búsqueda, formulario crear/editar
  (contraseña opcional al editar), y activar/desactivar desde el listado. No se eliminan usuarios (se desactivan) para
  conservar auditoría. Un usuario desactivado no puede iniciar sesión (`LoginRequest` verifica `is_active`). No se permite
  desactivarse a sí mismo ni dejar de ser administrador desde el propio perfil. Al desactivar un dentista con `Provider`
  vinculado, la ficha de doctor también se inactiva. Se marcó `email_verified_at` al crear (no hay verificación pública).
- **Odontograma digital**: NO implementado; se dejó el campo texto `dental_observations` en la historia clínica como placeholder.

## Decisiones tomadas en la sesión de Fase 0

- **Rama de trabajo**: el usuario pidió explícitamente crear la rama `jb` y trabajar ahí. Se crearon
  `main` (commit inicial), `dev` y `jb`; el trabajo de la Fase 0 va en **`jb`**.
  `main` y `dev` quedan iguales al esqueleto base.
- **PHP 8.2.12 en lugar de 8.3+**: la máquina local solo tiene XAMPP con PHP 8.2.12, compatible con Laravel 12
  (requiere ^8.2). Se recomienda PHP 8.3+ en el servidor de producción.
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

- `php` NO está en el PATH: usar `C:\xampp\php\php.exe` (Composer: `C:\Tools\composer\composer.phar`).
- Para dejar MariaDB levantada: `Start-Process C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini`.
- Backups (requerido en seguridad): crear comando artisan `php artisan backup:run` (dump de BD + archivos con rotación)
  y documentar restauración. No implementado aún.
- Fase 1 y 2 implementadas: validación de empalmes en `AppointmentService`, disponibilidad en `AvailabilityService`,
  recordatorios con `ReminderService` + `WhatsAppManualSender`, migraciones de `provider_blocks` y de Fase 2 (`medical_histories`,
  `clinical_notes`, `attachments`, `treatment_plans`, `treatment_plan_items`, `payments`). Tests: `php artisan test` (verde).
- Fase 3 (usuarios) implementada: `UserController` + migración `is_active`, protección de auto-desactivación,
  login bloqueado para inactivos y sync con `Provider.is_active`.