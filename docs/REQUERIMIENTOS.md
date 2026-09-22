# REQUERIMIENTOS — Sistema Dental FS

Consultorio dental de un solo local con 2 sillones, Navojoa, Sonora, México.
Código del proyecto: **Dental FS**. Entrega objetivo: **noviembre 2026**.

## Contexto del cliente

- Atienden el dueño (dentista) y su esposa (dentista). Un tercer dentista, especialista en endodoncia,
  viene por cita programada y NO usa el sistema: solo se le agenda. Hay una asistente recién contratada.
- Volumen: 6 a 8 pacientes al día (~50 por semana). Usuarios del sistema: 3 (dueño, esposa, asistente).
- Hoy trabajan con dos agendas de papel (una por dentista) y agenda al especialista donde haya espacio.
  Las citas se piden por WhatsApp: la asistente ofrece días/horarios, el paciente elige y se anota.
  Recordatorios manuales por WhatsApp: cita en la mañana → aviso la tarde anterior; tarde → mañana del mismo día.
- Expedientes, historias clínicas y presupuestos en papel; también hay fotos clínicas.
- **Dolor principal: AGENDAR** (cruzar disponibilidad paciente-doctor tarda; a veces se empalman citas).
- Seguimientos: ortodoncia mensual ~2 años; limpieza cada 6-12 meses. Se agenda la siguiente cita antes de irse el paciente.
- Reglamento de cancelación/reprogramación en la sala de espera que debe quedar en el sistema.
- Dispositivos: PC lenta fija con rayos X (NO se integra), una tablet (objetivo principal: diseño tablet-first y táctil),
  no hay impresora. Debe verse bien en celular y PC.
- Los pacientes llegan por recomendación. NO hay sitio web público, portal de pacientes ni publicidad en redes.
- "referido por" es un dato estratégico (el negocio vive de recomendaciones).

## Fases y alcance

### Fase 0 (base — implementada)
- Layout responsivo con la marca (azul marino + dorado), autenticación, roles y permisos,
  migraciones/seeders del modelo inicial y dashboard con navegación. PWA ligera (manifest + iconos).

### Fase 1: Agenda (PRIORIDAD MÁXIMA — implementada)
- Recursos: dentistas (interno/invitado) y 2 sillones. Cita = paciente + dentista + sillón + procedimiento(s) + inicio/fin + estatus + notas.
- Validación de empalmes en BACKEND: un dentista no puede tener dos citas simultáneas; nunca más de 2 citas simultáneas (sillones).
  Mensaje claro y sugerencias de alternativas.
- Duración por defecto por procedimiento (editable al agendar). Horario laboral configurable (incluye sábados),
  con bloqueos por vacaciones/festivos/ausencias.
- Buscador de disponibilidad: procedimiento (o duración) + dentista (o cualquiera) + rango de fechas → huecos libres → agendar en 1-2 toques.
- Vistas día (columnas por dentista) y semana; reprogramar en pocos toques o drag & drop; historial de cambios por cita.
- Estatus: programada, confirmada, en atención, completada, cancelada, no asistió, reprogramada.
- Seguimientos: "agendar siguiente" al cerrar una cita (15 días, 1 mes, 6 meses…) y series mensuales de ortodoncia, editables.
- Alta rápida de paciente desde la cita (mínimo nombre y teléfono).
- Recordatorios:
  - Regla por defecto: cita < 12:00 → tarde anterior (~17:00); cita ≥ 12:00 → mañana del mismo día (~08:00). Configurable.
  - Plantillas editables con variables `{nombre} {fecha} {hora} {dentista} {reglamento}`; reglamento editable en configuración.
  - WhatsApp (casilla "Recordatorios pendientes de hoy") con botón por paciente que abre `https://wa.me/52XXXXXXXXXX?text=...`,
    marca como enviado y registra respuesta (confirmó / reprogramar / cancelar). Teléfonos normalizados a 10 dígitos con lada 52.
  - Envío detrás de una interfaz `ReminderSender` (para migrar después a WhatsApp Cloud API). Sin proveedor de pago en el MVP.

### Fase 2: Expediente, presupuestos, pagos y reportes (implementada)
- Pacientes: datos personales, "referido por", historia clínica (enfermedades, alergias, medicamentos, embarazo…), notas de evolución por cita.
- Adjuntos: validación real de MIME, fuera de `public` (disco `local`), servidos con autorización, tamaño máximo configurable (10 MB inicial).
- Presupuestos/planes: partidas (procedimiento, pieza opcional, precio SIEMPRE editable por paciente), estatus y fecha de aceptación. Firma digital pendiente.
- Tratamientos de varias citas (ej. ortodoncia visita N de M) — gestión básica de planes por paciente.
- Pagos: efectivo/transferencia/tarjeta; anticipo 50% en trabajos grandes (`requires_deposit`: placa, puente…; limpieza, extracción, resina, radiografía y consulta NO requieren anticipo); saldo por tratamiento y recibo simple.
- Reportes (solo admin): ingresos por periodo/método/dentista; pacientes nuevos (por fuente); tratamientos más solicitados;
  precio cobrado vs base; asistencia/no-shows. Exportar CSV.

### Fase 3: Usuarios (implementada)
- CRUD de usuarios solo para el rol Admin: crear, editar (nombre, correo, rol, contraseña opcional) y activar/desactivar.
- No se eliminan usuarios (se desactivan) para conservar la bitácora; el usuario desactivado no puede iniciar sesión.
- Protecciones: nadie puede desactivar su propio usuario ni cambiar su rol de administrador desde sí mismo.
- Al desactivar un dentista con ficha de doctor vinculada, su `Provider` también se inactiva.
- Registros en `audit_logs`: `user.created`, `user.updated`, `user.activated`, `user.deactivated`.

### Fuera de alcance a la fecha
- Recetas digitales; sitio web público/portal/auto-agenda; contabilidad/facturación CFDI; integración rayos X; SMS/correo; chatbot; publicación automática en redes.

### Backlog (solo anotado)
- WhatsApp Cloud API automático (tiene costo). Programador Instagram/Facebook con carrete de promociones.
  Odontograma interactivo (por confirmar). Firma digital de presupuestos.

## Roles y permisos (matriz por defecto, pendiente de confirmar)

- **Admin** (dueño): todo, incluido configuración, usuarios y reportes.
- **Dentista** (esposa): su agenda, agenda general, expedientes completos y presupuestos.
- **Asistente**: agenda completa, recordatorios y datos de contacto. SIN historia clínica, pagos ni reportes financieros.
- El especialista invitado no tiene usuario.
- Implementación: Gates/Policies configuradas en `config/permissions.php`, verificación SIEMPRE en backend.

## Stack técnico

- PHP 8.3+ (local 8.2.12 — compatible con Laravel 12), Laravel 12, Blade + Alpine.js + Tailwind CSS, Vite (assets compilados).
- MySQL/MariaDB utf8mb4. `America/Hermosillo`, `es-MX`, MXN, fechas dd/mm/aaaa. Colas `database`, scheduler cron. Sin Redis.
- PWA ligera (manifest + iconos), sin modo offline. Agenda por columnas con CSS grid + Alpine (sin librerías de calendario comerciales).
- Debe correr sin Docker (Laragon/XAMPP/`php artisan serve`) y poder desplegarse en hosting/VPS/mini-PC de red local.

## Seguridad y privacidad (datos de salud = sensibles)

- Contexto legal MX: LFPDPPP y NOM-004-SSA3-2012. Cumplimiento validado por el cliente; el sistema deja listo técnicamente:
  aviso de privacidad y consentimiento con fecha por paciente, borrado lógico (soft delete) en registros clínicos,
  bitácora de auditoría de accesos/modificaciones.
- Contraseñas con hash, rate limiting en login (5/min), expiración de sesión por inactividad (60 min).
- Consultas parametrizadas, CSRF, escape de salida, validaciones con Form Requests, cabeceras seguras.
- Comando artisan para dump diario (BD + archivos) con rotación y documentación de restauración.
- NUNCA subir `.env` ni datos reales; seeders solo de ejemplo; no escribir datos de pacientes en logs.

## Marca y UI

- Nombre "Dental FS", azul marino + dorado (valores provisionales: `#0B2447` / `#D4AF37`), texto navy sobre dorado para contraste.
- Botones táctiles ≥ 44 px, poco texto, pocos toques. UI en español (es-MX).

## Modo oscuro y cuidado de la vista

- **Modo oscuro** desde el menú (escritorio y móvil), con persistencia en `localStorage` (`dentalfs-theme`) y respeto al
  `prefers-color-scheme` del sistema. Sin parpadeo al cargar (script antes del CSS).
- **Lectura sin deslumbramiento**: en modo oscuro el blanco puro se reemplaza por un blanco suave
  (`night.text #E2E9F3`), los fondos navy se desaturan (menos azul eléctrico) y `color-scheme: dark`
  oscurece los controles nativos (selects, fechas, hora, scrollbars).
- En modo claro se atenúa la luz "fría" con texto azul-pizarra (`#2C3A52`) en vez de negro puro y
  selección de texto con tinte dorado suave. Igual criterio paleta clara/oscura en `tailwind.config.js` + `app.css`.

## Modelo de datos

### Fase 1 (migrado)
`users` (con rol), `patients`, `providers` (dentistas; tipo interno/invitado), `chairs`,
`procedures` (nombre, categoría, duración por defecto, precio base, requires_deposit, deposit_percent=50),
`appointments`, `appointment_procedure`, `appointment_status_history`, `provider_blocks` (vacaciones/festivos/ausencias),
`reminders`, `settings`, `audit_logs`.

### Fase 2 (migrado)
`medical_histories`, `clinical_notes`, `attachments`, `treatment_plans`, `treatment_plan_items`, `payments`.