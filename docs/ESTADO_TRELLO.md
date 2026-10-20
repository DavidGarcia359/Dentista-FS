# Estado de tarjetas — Trello "Proyecto Dental-FS"

Mapeo de las tarjetas del tablero (https://trello.com/b/eh0BuKJ5/proyecto-dental-fs)
contra el avance real del repo, al cierre de la **Fase 2** (commit pendiente).

## ✅ Hechas (mover a la columna Terminado)

### De "🎯 Por Hacer (Semana Actual)" — 7 de 9
- [x] Configurar estructura del proyecto y Composer (autoload PSR-4)
- [x] Construir enrutador propio (front controller)
- [x] Capa de acceso a datos con PDO + clase Repository base
- [x] Sistema de migraciones propio (.sql numerados + tabla de control)
- [x] Autenticación por sesión (login/logout, password_hash)
- [x] Control de acceso por roles (funciones de verificación)
- [x] Layout base + tokens de color (azul/dorado) con Tailwind

### De "🗄 Backlog General" — 8
- [x] Tokens CSRF y protecciones básicas
- [x] CRUD Pacientes (alta rápida: nombre y teléfono) — con búsqueda y borrado lógico
- [x] CRUD Dentistas (interno/invitado) — activar/desactivar, no se eliminan
- [x] CRUD Sillones
- [x] CRUD Procedimientos (duración, precio, requires_deposit)
- [x] Seeders de datos de ejemplo (sillones, dentistas, usuarios, catálogo)
- [x] Campo "referido por" en pacientes
- [x] README interno del núcleo propio (router, datos, migraciones)

### Actualización 11-oct (ronda "modelo de citas")
- [x] Modelo de datos: appointments + historial de estatus — **hecha** (el tablero
      la tenía en 🎯 Por Hacer). Entregada con su pivot `appointment_procedure`:
      migraciones 006, 007 y 008 (espejo del esquema existente, índices de
      empalmes incluidos; 7 estatus con etiquetas en español).
- [x] Configurar horario laboral y bloqueos (vacaciones, festivos, ausencias) —
      migraciones 009 (`settings`, horario semanal JSON por defecto) y 010
      (`provider_blocks`, global o por dentista). Página `/configuracion`
      (solo admin): editar horario por día, crear/eliminar bloqueos con
      validación de fechas. Humo E2E 15/15.
- [x] Crear cita (paciente, dentista, sillón, procedimiento, horario) —
      `AppointmentRepository` (cita + pivot + historial inicial en transacción),
      `AppointmentService` (horario de atención, bloqueos, empalmes),
      `/agenda/citas/nueva` + lista del día en `/agenda`, enlace "Agenda" en el
      nav. Humo E2E 18/18.
- [x] Reglamento del consultorio como texto editable — settings
      `appointment_policy` (máx. 2000) con textarea en `/configuracion`;
      será la variable `{reglamento}` de los recordatorios. Sin migración
      nueva. Humo E2E 10/10.
- [x] Vista de agenda por día (columnas por dentista) — grid tipo jb:
      regla de horas del horario de atención, columna por dentista activo,
      citas posicionadas por inicio/duración con color por estatus,
      día cerrado con aviso, preselección fecha/hora/dentista en el alta.
      Humo E2E 16/16.
- [x] Vista de agenda por semana — `GET /agenda/semana`, 7 columnas
      lunes→domingo con hoy resaltado, tarjetas compactas (paciente, hora,
      dentista, estatus, sillón), enlace a la vista de día por columna y
      navegación Anterior/Esta semana/Siguiente; `?fecha=` normaliza al
      lunes de esa semana. Humo E2E 17/17.

### Entregadas sin tarjeta (agregarlas como nuevas en Terminado)
- CRUD Usuarios con protecciones (nadie se desactiva a sí mismo ni cambia su rol)
- Modo oscuro con persistencia `dentalfs-theme` y confort visual (night mode)
- Dashboard con enlaces por permiso (el dentista/asistente ya no recibe 403)
- Botones de pacientes (Nuevo/Editar/Eliminar) condicionales a `manage.patients`
- Nav agrupada: links primarios inline + dropdown "Más" (catálogo + admin),
  hamburger hasta 1024px — sin overflow en tablet/PC
- Responsive completo: agenda con columna de horas sticky y ancho dinámico
  por dentista, targets táctiles 44px, tablas con overflow, forms con wrap
- Refresco parcial de agenda con HTMX (commit del cliente `6b2aafd`):
  CDN en head, `renderFragment()` para respuestas `HX-Request`, navegación
  día/semana sin full reload

## ❌ Pendientes

### "🎯 Por Hacer (Semana Actual)" — pendientes
- [x] Manifest e iconos (Fase 3 — PWA) — assets reales copiados de `jb`
      (`manifest.json` con `start_url: /dashboard`, iconos 192/512/svg,
      favicon.svg, apple-touch-icon; se omitió `favicon.ico` porque venía
      vacío) + links en `partials/head.php`. Instalable en Chrome; sin
      service worker. Humo E2E 14/14.
- [x] Historia clínica (enfermedades, alergias, medicamentos, embarazo) —
      **hecha en Fase 2** (ficha `/pacientes/{id}`, migración 016).
- [x] Integrar Alpine.js y HTMX — Alpine ya está por CDN (Fase 0); HTMX
      se agrega por CDN en `views/partials/head.php` por solicitud del
      cliente (revisa decisión previa en esta misma tarjeta).
- [ ] Validar con el cliente precios, duraciones y horario real (reunión, no código)

### Fase 1 — Agenda (prioridad máxima)
- [x] Validación de empalmes en backend + pruebas PHPUnit (1) — la
      validación ya vivía en `AppointmentService`; se cerró con 13 tests en
      `tests/AppointmentValidationTest.php` (BD propia `dentista_fs_phpunit`
      migrada por clase, fixtures de citas/bloqueos, auto-skip sin MySQL):
      hueco libre, tope exacto, cita cancelada, fin≤inicio, domingo cerrado,
      fuera de horario (madrugada y noche), bloqueo de dentista y global,
      empalme de dentista y de sillón, solapes por izquierda y derecha.
      Suite: 71/71 (181 aserciones).
- [x] Estatus de cita (programada / confirmada / atendida / cancelada / no
      asistió) — ficha de la cita en `GET /agenda/citas/{id}` con cambio
      `POST /agenda/citas/{id}/estatus` (5 estatus alcanzables + motivo
      opcional ≤200, guarda optimista, historial from/to/usuario/motivo en
      `appointment_status_history`); las tarjetas de día y semana ahora
      enlazan a la ficha; permiso `manage.appointments`. Humo E2E 26/26.
      (Mostrar el historial en pantalla es la tarjeta aparte.)
- [x] Bloqueo optimista contra choques de edición simultánea — ambas
      escrituras de cita (`changeStatus` y `reschedule`) actualizan con
      `WHERE id = ? AND status = ?` (estatus esperado leído por el usuario);
      si otra sesión ya cambió el estatus, `rowCount() === 0` → rollback y
      "La cita cambió con otro usuario; recarga la página.". Cubierto con 3
      tests en `AppointmentValidationTest` (escritura obsoleta rechazada en
      cambio y reprogramación, escritura vigente aplicada).
- [x] Reprogramar cita — form en la ficha (`POST
      /agenda/citas/{id}/reprogramar`, permiso `manage.appointments`),
      revalida horario/bloqueos/empalmes excluyéndose a sí misma
      (`overlapping(…, $exceptId)`), guarda optimista por estatus esperado,
      estatus → `rescheduled` con nota "Reprogramada: de … a …" en el
      historial, éxito → día nuevo en la agenda. Humo E2E 20/20.
- [x] Historial de cambios por cita (1) — lista en la ficha de la cita
      (fecha + usuario + `→ estatus` + motivo), `LEFT JOIN users`; vacío →
      "Sin cambios registrados.". La escritura ya venía de la tarjeta de
      estatus. Humo E2E: 4 checks nuevos (30/30 en total).
- [x] Alta rápida de paciente desde la pantalla de cita — checkbox "¿Es un
      paciente nuevo?" en `agenda/form.php` (Alpine `x-if` alterna el
      select por nombre + teléfono de 10 dígitos); el paciente se crea
      solo cuando la cita ya superó todas las validaciones (sin huérfanos),
      nombre partido en first/last con `preg_split`, flash "Paciente X
      creado. …". Humo E2E 16/16.
- [x] Acción "Agendar siguiente" tras cerrar una cita — al marcar
      "Completada" la ficha redirige a sí misma y muestra el botón
      "Agendar siguiente" que abre `/agenda/citas/nueva` con paciente,
      dentista, sillón y duración precargados (GET acepta `paciente`,
      `dentista`, `sillon`, `duracion`; duración fuera de 15-600 se
      ignora). Humo E2E 15/15.
- [x] Series de citas mensuales (ortodoncia, N visitas editables) — ver línea 190.
- [x] Buscador de disponibilidad (huecos libres por procedimiento/dentista/fecha) (2)
      — `AvailabilityService` (grid cada 30 min desde apertura hasta cierre,
      duración del procedimiento o manual, bloqueos global/dentista, empalme
      de dentista y sillones ocupados ⇒ propone sillón libre concreto;
      dentista 0 = cualquiera activo; rango máx. 31 días / 100 huecos).
      `GET /agenda/buscador` (nav "Buscador" + botón "Buscar hueco" en la
      vista día), filtros desde/hasta/procedimiento/duración/dentista.
      Nuevos `AppointmentRepository::busyInRange` y
      `ProviderBlockRepository::inRange`. 10 tests
      (`AvailabilityServiceTest`) + humo E2E 28/28.
- [x] Agendar en 1-2 toques desde el buscador de disponibilidad — cada
      hueco enlaza a `/agenda/citas/nueva` con `fecha/hora/dentista/sillon/
      duracion/procedimiento` en la URL; `create()` prellena esos campos
      (el procedimiento se marca en el checklist); el usuario elige o
      crea el paciente y guarda. Cubierto en el mismo humo 28/28.
- [x] Reglas de recordatorio (antes de las 12:00 / desde las 12:00) —
      servicio puro `ReminderRules` (dueAt/isDue): cita antes del corte →
      día anterior a la hora "tarde"; desde el corte (frontera incluida) →
      mismo día a la hora "mañana". Horas configurables en
      `/configuracion` (tarjeta "Reglas de recordatorio"), guardadas en la
      llave legada `reminder_rule` (JSON `cutoff_time` /
      `previous_day_send_at` / `same_day_send_at` — la que ya traía el
      seeder histórico). 9 tests + humo E2E 11/11.
- [x] Plantillas de mensajes editables con variables — textarea en
      `/configuracion` (`POST /configuracion/plantilla`) con validación de
      variables desconocidas, vacío y límite (1000); servicio puro
      `MessageTemplate` (validate/render) con 8 tests. Soporte: las
      plantillas cambian el mensaje del botón wa.me. Humo E2E 13/13.
      (Bug hallado: `View::partial` usa `extract(EXTR_SKIP)` con `$template`
      en scope — la variable de vista se renombró a `waTemplate`.)
- [x] Pantalla "Recordatorios pendientes de hoy" — `/recordatorios`
      (nav por permiso `view.reminders`): lista los pendientes VENCIDOS de
      citas futuras activas (la cita cancelada/pasada no se recuerda) y
      botón "Abrir WhatsApp y marcar enviado" (302 a wa.me con el mensaje
      de la plantilla; fila pasa a sent con sent_at + usuario; reenvío
      rechazado). Fila creada automáticamente al agendar y al reprogramar
      (`AppointmentController` → `ReminderService::schedule`, teléfono
      normalizado, regla de `reminder_rule`); los enviados se conservan.
      Migración 012 `reminders` (espejo del esquema legado). 6 tests +
      humo E2E 22/22 (permisos de asistente incluidos).
- [x] Botón wa.me con mensaje precargado + normalización de teléfono —
      enlace "WhatsApp" en la ficha (solo con teléfono utilizable),
      `WhatsApp::normalize` (10 dígitos → `52…`, conserva `52…`/`521…`,
      resto → null) y `WhatsApp::link` con `rawurlencode`; mensaje =
      plantilla renderizada con paciente/fecha/hora/dentista/reglamento.
      Migración 011: `patients.phone` VARCHAR(15) → 20 (el formato
      internacional se trucaba). 7 tests + humo E2E 11/11.
- [x] Registrar respuesta del paciente (confirmó / canceló / reprogramó) —
      botones en cada recordatorio (`POST /recordatorios/{id}/responder`)
      con validación de valor y notas (≤500, se recortan); "no asistirá"
      cancela la cita con la guarda optimista (estatus obsoleto → la
      respuesta queda registrada y la cita no se toca). La respuesta se
      muestra en la tarjeta con etiqueta en español. Bug hallado y
      corregido en la tarjeta anterior: `due()` excluía las citas en
      estatus `rescheduled` (siguen activas y necesitan recordatorio).
      2 tests + humo E2E 32/32.
- [x] Interfaz ReminderSender (abstracción para proveedor futuro) —
      `Contracts\ReminderSender` (channel/link/send) con el MVP manual
      `WhatsAppManualSender`: canal "whatsapp", link que normaliza el
      teléfono y arma wa.me, send() siempre false (lo abre la persona).
      `ReminderService` ya no llama WhatsApp::link directo; el canal se
      guarda en `reminders.channel` desde el proveedor. Un futuro Cloud
      API implementa la misma interfaz. 4 tests + humo E2E 32/32.
- [x] Pruebas PHPUnit de reglas críticas (empalmes, buscador, series, recordatorios) —
      empalmes en `AppointmentValidationTest` (47), buscador en
      `AvailabilityServiceTest` (10), series en `AppointmentSeriesTest` (8),
      recordatorios en `ReminderRulesTest` + `ReminderScheduleTest` +
      `WhatsAppSenderTest` (11+8+4). Suite 103/103 (539 aserciones).
- [x] Series de citas mensuales (ortodoncia, N visitas editables) —
      migración 013 `appointment_series` + `appointments.series_id`
      (ON DELETE SET NULL). `AppointmentSeriesService` genera N visitas
      mensuales (máx. 36) con el mismo dentista/sillón/procedimiento,
      **todo-o-nada**: valida horario, bloqueos y empalmes de TODAS las
      visitas antes de crear CUALQUIERA (error nombrando la visita
      conflictiva); el día se ajusta al fin de mes (31 → 29-feb bisiesto).
      Cada visita es una cita normal (reprogramable/cancelable por su
      ficha sin tocar el resto); la ficha muestra el badge "Serie #N ·
      visita i de N". Formulario `/agenda/series/nueva` (botón "Nueva
      serie" en la vista día), recordatorio automático por visita.
      8 tests (`AppointmentSeriesTest`) + humo E2E 21/21.
- [ ] UAT de agenda con dueño, esposa y asistente (operativo, no código)

### Fase 2 — Expediente, presupuestos, pagos y reportes
- [x] Historia clínica (enfermedades, alergias, medicamentos, embarazo) —
      tabla `medical_histories` (migración 016, 1:1 con paciente, upsert);
      ficha nueva `/pacientes/{id}` con datos de contacto y sección clínica
      (select sí/no/desconocido para embarazo y tabaquismo). Permisos
      `view`/`manage medical_history`: el asistente ve la ficha de contacto
      pero no la sección clínica. 6 tests (`MedicalHistoryTest`) + humo
      E2E 28/28.
- [x] Notas de evolución por cita — tabla `clinical_notes` (migración 014 +
      015 alinea el esquema vivo de producción, que venía de la era Laravel);
      textarea + lista en la ficha de la cita con autor y fecha. Permisos
      `view`/`manage medical_history` (el asistente no ve ni escribe). 5 tests
      (`ClinicalNoteTest`) + humo E2E 21/21.
- [x] Adjuntos: subir fotos/radiografías/PDFs con validación real de MIME —
      `AttachmentService` valida con **finfo** el contenido real (no la
      extensión): JPG/PNG/GIF/WEBP/PDF, máx. 10 MB y 10 archivos; un PHP
      renombrado a .png se rechaza. Binario en `storage/attachments/{id}/`
      con nombre aleatorio (128 hex), fuera de `/public`, con path
      traversal bloqueado. Descarga con `Content-Disposition` + `nosniff`.
      Sección en la ficha del paciente; sube/borra `manage.patients` o
      `manage.medical_history` (asistente incluida), descarga también con
      `view.patients.contact`. 4 tests (`AttachmentServiceTest`) + humo
      E2E 24/24.
- [x] Miniaturas de imágenes (GD/Imagick) — **no necesaria**: la lista de
      adjuntos muestra nombre, tipo, tamaño, autor y fecha; la descarga
      sirve el binario original. Se reconsidera si el cliente pide
      previsualización en línea.
- [x] Almacenamiento de adjuntos fuera de /public con autorización —
      cubierto por el punto de adjuntos (`storage/`, guard por permisos,
      nombre aleatorio, path traversal bloqueado).
- [x] Presupuestos: partidas con procedimiento, pieza y precio editable —
      `treatment_plans` + `treatment_plan_items` (migración 021),
      `TreatmentPlanController` (CRUD `/pacientes/{id}/presupuestos*`),
      partidas con procedimiento, pieza y precio editable. 7 tests
      (`PaymentPlanTest`) + humo E2E.
- [x] Estatus y fecha de aceptación del presupuesto —
      `TreatmentPlanRepository::STATUSES` (borrador/aceptado/en_progreso/
      completado/cancelado), `status()` con fecha de aceptación.
- [x] Tratamientos multi-cita: seguimiento cita por cita (2) —
      `appointments.treatment_plan_id` (migración 022, FK nullable),
      select "Presupuesto" en el alta de cita, fila en la ficha de la cita.
- [x] Registro de pagos (efectivo/transferencia/tarjeta) (2) —
      `PaymentController` (store/destroy), `PaymentRepository::METHODS`,
      tabla de pagos en la ficha del paciente.
- [x] Anticipos del 50% en trabajos grandes (requires_deposit) (1) —
      `depositInfo()` (MAX deposit_percent de partidas con requires_deposit),
      badge "Anticipo requerido" + botón "Cobrar anticipo" en presupuestos.
- [x] Saldo pendiente por tratamiento + recibo simple (1) —
      `sumForPlan`/`balance`, recibo imprimible `GET /pagos/{id}/recibo`
      (vista print-friendly con auto window.print).
- [x] Reporte de ingresos por periodo, método de pago y dentista —
      `ReportController::income` con tabla por dentista; CSV incluye
      sección "Por dentista".
- [x] Reporte de pacientes nuevos por fuente —
      `ReportController::patients` con tabla "Por fuente" (referred_by
      agrupado); CSV incluye la sección.
- [x] Reporte de tratamientos más solicitados —
      `ReportController::treatments`.
- [x] Reporte de asistencia y no-shows —
      `ReportController::attendance`.
- [x] Exportar reportes a CSV — `?format=csv` en los 4 reportes.

### Fase 3 — Cierre
- [x] Aviso de privacidad y consentimiento registrado por paciente —
      setting `privacy_notice` (textarea en `/configuracion`, texto por
      defecto editable como el reglamento) + sección en la ficha del
      paciente con checkboxes de aceptación. `stampConsent` marca
      `privacy_agreed_at` y `consent_agreed_at` en `medical_histories`
      (migración 019 idempotente: en producción ya existían de la era
      Laravel). El formulario desaparece al tener ambos sellos. Dentista
      y asistente (`manage.patients`) registran; 3 tests (`ConsentTest`)
      + humo E2E 27/27.
- [x] Bitácora de auditoría (accesos y cambios a expedientes, pagos, citas) —
      tabla `audit_logs` (migración 020, recrea la de la era Laravel con
      esquema propio), `Audit::log()` estático invocable desde cualquier
      controller sin inyectar (incluye AuthController). Hooks en login
      (éxito/fallo/bloqueo/logout), pacientes (alta/edición/borrado),
      historia clínica, consentimiento, citas (alta/estatus/reprogramación/notas),
      adjuntos (subida/borrado), configuración (reglamento/aviso/plantilla/
      recordatorio/horario/bloqueos) y usuarios (alta/edición/activación).
      Vista admin `/bitacora` con filtro por acción y paginación (solo
      admin: 403 para dentista/asistente). 5 tests (`AuditLogTest`) +
      humo E2E 20/20.
- [x] Service Worker: cache de assets estáticos (manifest e iconos) —
      `public/sw.js` (cache `dentalfs-v1`, precache de iconos/manifest,
      cache-first solo same-origin estáticos; HTML y CDN siempre a red) +
      registro en `partials/head.php`. Humo E2E 12/12.
- [x] Rate limiting de login + expiración de sesión por inactividad —
      `login_attempts` (migración 018): 5 fallos / 15 min por email+IP
      bloquean con mensaje; login correcto limpia el contador.
      `Session::enforceIdle()` expira la sesión a los 60 min sin actividad
      y deja flash "Tu sesión expiró por inactividad". 8 tests
      (`SecurityHardeningTest`) + humo E2E 12/12.
- [x] Respaldos automáticos (mysqldump + archivos) + cron (2) —
      `scripts/backup.php` (dump BD + `storage/attachments` a
      `storage/backups/YYYY-MM-DD_HHMMSS/`, rotación `BACKUP_KEEP`,
      autodetecta mysqldump en XAMPP/Linux). Listo para cron o tarea de
      Windows. 5 tests (`BackupTest`) + humo E2E 12/12.
- [x] Comando de restauración de respaldo, documentado (2) —
      `scripts/restore.php <carpeta> [--yes]`: importa el .sql vía
      binario mysql, sobrescribe `storage/attachments`, pide
      confirmación ("RESTAURAR") salvo `--yes`, y sugiere migrar tras
      restaurar. 2 tests (`RestoreTest`). Documentado en `DEPLOY.md`.
- [x] Capacitación: dueño, esposa y asistente —
      `DEPLOY.md` con guía por rol (admin 5 temas, dentista 7, asistente 5),
      checklist de seguridad de producción, pasos de instalación
      (Apache/Nginx/PHP server), cron de respaldos y protocolo de
      corrección de errores las primeras 2 semanas.
- [x] Despliegue a producción (hosting o mini-PC) — ver `DEPLOY.md`
      secciones 1–4 (requisitos, instalación, cron, restauración).
- [ ] Corrección de errores con datos reales (buffer) — operativo del
      consultorio, no de código.
- [ ] Entrega final y cierre de proyecto.

## ⚠️ Tarjetas a revisar / cancelar

- **"HTMX: refresco parcial de agenda sin recargar"** — se integra por CDN
  en `views/partials/head.php` a solicitud del cliente. El plan de acción
  define CSS Grid + Alpine como base; HTMX se usa solo para refrescos
  parciales puntuales (agenda, recordatorios).
- **"Compilar y purgar Tailwind para producción"** — contradice la decisión de
  "sin build complejo" (Tailwind CDN). Recomendación: cancelar.

## Conteo

| Columna Trello | Tarjetas | Estado real |
|---|---|---|
| 🎯 Por Hacer (Semana Actual) | 9 | 8 hechas, 1 pendiente (validar precios/horario con cliente) |
| 🗄 Backlog General | 51 | ~18 hechas todavía ahí, resto pendiente |
| ✅ Terminado (en Trello) | 12 | mover las tarjetas de Fase 1 y 2 que ya están hechas |
| 📋 Pendientes reales | — | UAT, corrección post-despliegue, entrega final, merge a main |
