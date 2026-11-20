# Estado de tarjetas — Trello "Proyecto Dental-FS"

Mapeo de las tarjetas del tablero (https://trello.com/b/eh0BuKJ5/proyecto-dental-fs)
contra el avance real del repo.

- **Snapshot del tablero:** PDF impreso el **25-oct-2026**.
- **Última actualización de este documento:** 25-oct-2026 (tras los commits
  `302f7c0` del cliente — `docs/CORE_INTERNALS.md` — y `bc9e145` — rango de
  precios en procedimientos, migración 023, `scripts/seed_demo.php`).
- **Estado del código:** Fases 0-3 completas, suite PHPUnit **151/151 (704
  aserciones)**, humo E2E al día, local en PHP 8.2.35.

Columnas actuales del tablero: 🗄️ Backlog General (37) · 🎯 Por Hacer
(Semana Actual) · ⚠️ Bloqueado (0) · 💻 Haciendo (1) · 🧪 Para Testear
manualmente (31) · ✅ Terminado (**0** — el tablero está desfasado; todo lo
implementado sigue en otras columnas).

**Resumen: 61 tarjetas listas para mover a ✅ Terminado · 1 cancelar ·
1 duplicado a cerrar · 6 pendientes reales.**

---

## 📦 Mover a ✅ Terminado

### De 🧪 "Para Testear manualmente" — 29 de 31

Todas están implementadas y cubiertas por PHPUnit + humo E2E (evidencia en la
sección por fase más abajo):

- Reglamento del consultorio como texto editable
- Configurar horario laboral y bloqueos (vacaciones, festivos, ausencias)
- Manifest e iconos (PWA)
- CRUD Procedimientos (duración, precio, requires_deposit)
- Tokens CSRF y protecciones básicas
- Crear cita (paciente, dentista, sillón, procedimiento, horario)
- Configurar estructura del proyecto y Composer (autoload PSR-4)
- README interno del núcleo propio → **entregado como `docs/CORE_INTERNALS.md`**
  (commit `302f7c0` del cliente)
- Construir enrutador propio (front controller)
- Capa de acceso a datos con PDO + clase Repository base
- Vista de agenda por día (columnas por dentista)
- HTMX: refresco parcial de agenda sin recargar
- Vista de agenda por semana
- Seeders de datos de ejemplo (sillones, dentistas, usuarios, catálogo)
- Sistema de migraciones propio (.sql numerados + tabla de control)
- Pantalla "Recordatorios pendientes de hoy"
- Autenticación por sesión (login/logout, password_hash)
- Control de acceso por roles (funciones de verificación)
- Layout base + tokens de color (azul/dorado) con Tailwind
- CRUD Pacientes (alta rápida: nombre y teléfono)
- CRUD Dentistas (interno/invitado)
- CRUD Sillones
- Modelo de datos: appointments + historial de estatus
- Validación de empalmes en backend + pruebas PHPUnit
- Estatus de cita (programada / confirmada / atendida / cancelada / no asistió)
- Buscador de disponibilidad (huecos libres por procedimiento/dentista/fecha)
- Registrar respuesta del paciente (confirmó/canceló/reprogramó)
- Notas de evolución por cita
- Historia clínica (enfermedades, alergias, medicamentos, embarazo)

Cierres en esta columna:

- **"estoy pidiendo al open code el integrar Alpine y htmx"** → cerrar como
  **duplicado** de "Integrar Alpine.js y HTMX al layout base" (hecha: Alpine +
  HTMX + Tailwind por CDN con fallback local en `public/vendor/`).
- **"Pruebas PHPUnit de reglas críticas (empalmes, buscador, series,
  recordatorios)"** → mover a Terminado (suite completa 151/151).
- **"Integrar Alpine.js y HTMX al layout base"** → mover a Terminado.
- **"Compilar y purgar Tailwind para producción"** → **cancelar** (ver
  ⚠️ Tarjetas a revisar).

### De 🎯 "Por Hacer (Semana Actual)" — 9 de 14

- Reporte de tratamientos más solicitados
- Reporte de asistencia y no-shows
- Exportar reportes a CSV
- Aviso de privacidad y consentimiento registrado por paciente
- Bitácora de auditoría (accesos y cambios)
- Service Worker: cache de assets estáticos
- Rate limiting de login + expiración de sesión por inactividad
- Respaldos automáticos (mysqldump + archivos) — *el cron se programa al
  desplegar; el script y sus pruebas están listos*
- Comando de restauración de respaldo, documentado (`DEPLOY.md` §4)

### De 🗄️ "Backlog General" — 23 (las visibles en el PDF)

- Bloqueo optimista contra choques de edición simultánea
- Reprogramar cita
- Historial de cambios por cita
- Alta rápida de paciente desde la pantalla de cita
- Acción "Agendar siguiente" tras cerrar una cita
- Series de citas mensuales (ortodoncia, N visitas editables)
- Agendar en 1-2 toques desde el buscador de disponibilidad
- Reglas de recordatorio (antes de las 12:00 / desde las 12:00)
- Plantillas de mensajes editables con variables
- Botón wa.me con mensaje precargado + normalización de teléfono
- Interfaz ReminderSender (abstracción para proveedor futuro)
- Campo "referido por" en pacientes
- Adjuntos: subir fotos/radiografías/PDFs con validación real de MIME
- Miniaturas de imágenes (GD/Imagick) → mover con nota **"no necesaria"**
  (la lista muestra metadatos y la descarga sirve el original; se reconsidera
  si el cliente pide previsualización)
- Almacenamiento de adjuntos fuera de /public con autorización
- Presupuestos: partidas con procedimiento, pieza y precio editable
- Estatus y fecha de aceptación del presupuesto
- Tratamientos multi-cita: seguimiento cita por cita
- Registro de pagos (efectivo/transferencia/tarjeta)
- Anticipos del 50% en trabajos grandes (requires_deposit)
- Saldo pendiente por tratamiento + recibo simple
- Reporte de ingresos por periodo, método de pago y dentista
- Reporte de pacientes nuevos por fuente

> El PDF muestra 37 tarjetas en Backlog pero solo imprime ~24 títulos;
> revisar si hay más hechas ocultas al imprimir.

### Entregadas sin tarjeta (crear en Terminado)

- CRUD Usuarios con protecciones (nadie se desactiva a sí mismo ni cambia su rol)
- Modo oscuro con persistencia `dentalfs-theme` y confort visual (night mode)
- Dashboard con enlaces por permiso (el dentista/asistente ya no recibe 403)
- Botones de pacientes (Nuevo/Editar/Eliminar) condicionales a `manage.patients`
- Nav agrupada: links primarios inline + dropdown "Más" (catálogo + admin),
  hamburger hasta 1024px — sin overflow en tablet/PC
- Responsive completo: agenda con columna de horas sticky y ancho dinámico
  por dentista, targets táctiles 44px, tablas con overflow, forms con wrap
- Refresco parcial de agenda con HTMX (commits `6b2aafd`/`5e7a390` del cliente)
- **Rango de precios en procedimientos** (commit `bc9e145` del cliente:
  migración 023 `base_price` nullable + `base_price_max`, UI mín/máx,
  `scripts/seed_demo.php` de datos demo idempotente)
- **README interno del núcleo** — `docs/CORE_INTERNALS.md` (commit `302f7c0`)
- **Actualización de PHP local 8.2.12 → 8.2.35** por la vulnerabilidad
  PHP2Shell (CVE-2026-109618/109619) + mitigación `session.upload_progress=Off`
  (sin tarjeta; operativo/técnico, ver `DEPLOY.md` §5)

---

## ⏸️ Pendientes reales (dejar donde están)

Ninguna es de código; son operativas o de negocio:

1. **Validar con el cliente precios, duraciones y horario real** (🎯 — reunión)
2. **UAT de agenda con dueño, esposa y asistente** (🗄️ — operativo)
3. **Capacitación: dueño, esposa y asistente** (🎯 — el material ya está en
   `DEPLOY.md` §6; falta darla)
4. **Despliegue a producción (hosting o mini-PC)** (🎯 — guía en `DEPLOY.md` §1-4)
5. **Corrección de errores con datos reales (buffer 2 semanas)** (🎯)
6. **Entrega final y cierre de proyecto** (🎯)

Técnico, fuera de Trello: merge `feature/nucleo-php` → `main` al cierre.

---

## ⚠️ Tarjetas a revisar / cancelar

- **"Compilar y purgar Tailwind para producción"** → **cancelar**. Contradice
  la decisión de "sin build complejo"; resuelto con CDN + copia local en
  `public/vendor/` con fallback `onerror` (funciona offline).
- **"HTMX: refresco parcial de agenda sin recargar"** → ya integrada (commit
  del cliente); mover a Terminado.
- **"Miniaturas de imágenes (GD/Imagick)"** → evaluada "no necesaria";
  mover a Terminado con la nota.

---

## Evidencia detallada por fase

### Fase 0 — base (implementada)

- [x] Configurar estructura del proyecto y Composer (autoload PSR-4)
- [x] Construir enrutador propio (front controller)
- [x] Capa de acceso a datos con PDO + clase Repository base
- [x] Sistema de migraciones propio (.sql numerados + tabla de control) — 23
      migraciones (001-023), `schema_migrations` idempotente
- [x] Autenticación por sesión (login/logout, password_hash)
- [x] Control de acceso por roles (funciones de verificación)
- [x] Layout base + tokens de color (azul/dorado) con Tailwind
- [x] Tokens CSRF y protecciones básicas
- [x] CRUD Pacientes (alta rápida: nombre y teléfono) — con búsqueda y borrado lógico
- [x] CRUD Dentistas (interno/invitado) — activar/desactivar, no se eliminan
- [x] CRUD Sillones
- [x] CRUD Procedimientos (duración, precio, requires_deposit) + **rango de
      precio mín/máx** (migración 023, commit `bc9e145`)
- [x] Seeders de datos de ejemplo (sillones, dentistas, usuarios, catálogo);
      aparte `scripts/seed_demo.php` (datos demo idempotente, no toca precios)
- [x] Campo "referido por" en pacientes
- [x] README interno del núcleo propio → `docs/CORE_INTERNALS.md`

### Fase 1 — Agenda

- [x] Modelo de datos: appointments + historial de estatus — migraciones 006,
      007 (pivot `appointment_procedure`) y 008; 7 estatus en español.
- [x] Configurar horario laboral y bloqueos — migraciones 009 (`settings`,
      horario JSON) y 010 (`provider_blocks`); página `/configuracion`.
      Humo E2E 15/15.
- [x] Crear cita — `AppointmentRepository` (cita + pivot + historial en
      transacción), `AppointmentService` (horario, bloqueos, empalmes).
      Humo E2E 18/18.
- [x] Reglamento del consultorio como texto editable — setting
      `appointment_policy` (máx. 2000). Humo E2E 10/10.
- [x] Vista de agenda por día (columnas por dentista) — Humo E2E 16/16.
- [x] Vista de agenda por semana — Humo E2E 17/17.
- [x] Validación de empalmes en backend + pruebas PHPUnit —
      `AppointmentValidationTest` (13 tests): hueco libre, tope exacto,
      cancelada, fin≤inicio, domingo, fuera de horario, bloqueos, empalmes
      de dentista/sillón.
- [x] Estatus de cita — ficha `GET /dashboard/agenda/citas/{id}` + `POST .../estatus`
      (5 estatus, motivo ≤200, guarda optimista, historial). Humo E2E 26/26.
- [x] Bloqueo optimista contra choques de edición — `WHERE id AND status`,
      `rowCount()===0` → rollback. 3 tests.
- [x] Reprogramar cita — revalida excluyéndose (`overlapping(…, $exceptId)`),
      estatus → `rescheduled`. Humo E2E 20/20.
- [x] Historial de cambios por cita — lista en la ficha (`LEFT JOIN users`).
- [x] Alta rápida de paciente desde la pantalla de cita — checkbox con
      Alpine `x-if`, alta solo tras validar la cita. Humo E2E 16/16.
- [x] Acción "Agendar siguiente" tras cerrar una cita — precarga paciente/
      dentista/sillón/duración. Humo E2E 15/15.
- [x] Series de citas mensuales — migración 013, todo-o-nada, máx 36 visitas,
      ajuste fin de mes. 8 tests + humo E2E 21/21.
- [x] Buscador de disponibilidad — `AvailabilityService` (grid 30 min,
      bloqueos, sillón libre propuesto; rango máx. 31 días/100 huecos).
      10 tests + humo E2E 28/28.
- [x] Agendar en 1-2 toques desde el buscador — hueco enlaza al alta
      prellenada. Mismo humo 28/28.
- [x] Reglas de recordatorio (corte 12:00 configurable) — servicio puro
      `ReminderRules`. 9 tests + humo E2E 11/11.
- [x] Plantillas de mensajes editables con variables — `MessageTemplate`
      (validate/render), 8 tests. Humo E2E 13/13.
- [x] Pantalla "Recordatorios pendientes de hoy" — `/recordatorios`,
      botón wa.me + marcado enviado. Migración 012. 6 tests + humo 22/22.
- [x] Botón wa.me + normalización de teléfono — `WhatsApp::normalize/link`;
      migración 011 (phone → VARCHAR(20)). 7 tests + humo 11/11.
- [x] Registrar respuesta del paciente — `POST /recordatorios/{id}/responder`,
      "no asistirá" cancela con guarda optimista. 2 tests + humo 32/32.
- [x] Interfaz ReminderSender — `Contracts\ReminderSender` +
      `WhatsAppManualSender`. 4 tests + humo 32/32.
- [x] Pruebas PHPUnit de reglas críticas — suite global **151/151 (704)**.
- [x] Refresco parcial de agenda con HTMX — `renderFragment()`, detección
      `HX-Request`, wrappers `#agenda-day`/`#agenda-week`.

### Fase 2 — Expediente, presupuestos, pagos y reportes

- [x] Historia clínica — migración 016, upsert 1:1, permisos por sección.
      6 tests + humo E2E 28/28.
- [x] Notas de evolución por cita — migraciones 014/015. 5 tests + humo 21/21.
- [x] Adjuntos con validación real de MIME (finfo) — JPG/PNG/GIF/WEBP/PDF,
      10 MB/10 archivos, `storage/attachments/` fuera de `/public`, nombre
      aleatorio, path traversal bloqueado. 4 tests + humo 24/24.
- [x] Almacenamiento de adjuntos fuera de /public con autorización — cubierto
      por el punto anterior.
- [x] Miniaturas de imágenes (GD/Imagick) — evaluada **no necesaria**.
- [x] Presupuestos: partidas con procedimiento, pieza y precio editable —
      migración 021. 7 tests + humo E2E.
- [x] Estatus y fecha de aceptación del presupuesto — 5 estatus con `status()`.
- [x] Tratamientos multi-cita — migración 022 (`appointments.treatment_plan_id`).
- [x] Registro de pagos (efectivo/transferencia/tarjeta) — `PaymentController`.
- [x] Anticipos del 50% (requires_deposit) — `depositInfo()`.
- [x] Saldo pendiente + recibo imprimible — `GET /reportes/ingresos/{id}/recibo`.
- [x] Reporte de ingresos por periodo, método de pago y dentista.
- [x] Reporte de pacientes nuevos por fuente.
- [x] Reporte de tratamientos más solicitados.
- [x] Reporte de asistencia y no-shows.
- [x] Exportar reportes a CSV — `?format=csv` en los 4 reportes.

### Fase 3 — Cierre

- [x] Aviso de privacidad y consentimiento registrado — `stampConsent()`,
      migración 019. 3 tests + humo E2E 27/27.
- [x] Bitácora de auditoría — migración 020, `Audit::log()`, hooks en todos
      los módulos, `/bitacora` solo admin. 5 tests + humo 20/20.
- [x] Service Worker: cache de assets estáticos — `public/sw.js`.
      Humo E2E 12/12.
- [x] Rate limiting de login + expiración de sesión — migración 018
      (5 fallos/15 min), `Session::enforceIdle()` 60 min.
      8 tests + humo E2E 12/12.
- [x] Respaldos automáticos (mysqldump + archivos) — `scripts/backup.php` con
      rotación. 5 tests + humo E2E 12/12. *(cron pendiente de programar al desplegar)*
- [x] Comando de restauración, documentado — `scripts/restore.php [--yes]`,
      2 tests, `DEPLOY.md` §4.
- [~] Capacitación: dueño, esposa y asistente — **material listo**
      (`DEPLOY.md` §6, guía por rol); falta impartirla.
- [~] Despliegue a producción — **guía lista** (`DEPLOY.md` §1-4); falta
      ejecutarlo.
- [ ] Corrección de errores con datos reales (buffer) — operativo.
- [ ] Entrega final y cierre de proyecto.
- [ ] Validar precios, duraciones y horario real con el cliente.
- [ ] UAT de agenda con dueño, esposa y asistente.

---

## Conteo (tablero PDF 25-oct-2026)

| Columna Trello | Tarjetas | Acción |
|---|---|---|
| 🗄️ Backlog General | 37 | **23 → Terminado** (visibles en PDF); UAT queda |
| 🎯 Por Hacer (Semana Actual) | 14 | **9 → Terminado**; 5 quedan (precios, capacitación, despliegue, corrección, entrega) |
| ⚠️ Bloqueado | 0 | — |
| 💻 Haciendo | 1 | cerrar duplicado (Alpine+HTMX informal) |
| 🧪 Para Testear manualmente | 31 | **29 → Terminado**; 1 cerrar (duplicado); 1 cancelar (Tailwind) |
| ✅ Terminado | 0 | recibe las ~61 anteriores + ~10 entregadas sin tarjeta |
