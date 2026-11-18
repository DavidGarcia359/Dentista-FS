# Guía Paso a Paso: Automatización WhatsApp con Docker, WAHA, n8n y Gemini Pro

Esta guía detalla el proceso completo para configurar la automatización de recordatorios de citas y respuestas inteligentes para **Dental FS** en tu computadora local.

---

## 💡 Aclaración Importante sobre las "Cuentas" y los Errores de Conexión

### 1. ¿Por qué te salió `ERR_CONNECTION_REFUSED` al entrar a `localhost:3000` y `localhost:5678`?
El error **"No se puede acceder a este sitio / rechazó la conexión"** ocurrió porque los contenedores de Docker **aún no se han iniciado**. Docker Desktop está abierto, pero hasta que no ejecutes el comando de arranque (`docker-compose up -d`), los servicios en esos puertos no estarán escuchando.

### 2. ¿Necesitas crear cuentas en páginas externas de WAHA o n8n?
**NO.** Ninguno de los dos requiere que pagues ni que te registres en sitios web externos:
- **WAHA (WhatsApp HTTP API):** Es un software de código abierto que corre 100% dentro de tu Docker. Para usarlo, no hay cuentas: solo se abre en tu navegador y se escanea un código QR desde la app de WhatsApp de tu celular (exactamente igual que abrir WhatsApp Web en la computadora).
- **n8n:** Al correrlo en Docker en tu máquina ("Self-Hosted"), tú eres el dueño absoluto. La primera vez que abras `http://localhost:5678`, la pantalla de bienvenida te pedirá inventar un usuario y una contraseña local de administrador. No requiere tarjeta ni cuenta en la nube de n8n.
- **Gemini Pro:** Solo necesitas tu **API Key gratuita** de [Google AI Studio](https://aistudio.google.com/app/apikey).

---

## Requisitos Previos

1. **Docker Desktop** abierto y corriendo (el ícono de la ballena en la barra de tareas de Windows debe estar activo).
2. **Dental FS y MySQL** corriendo en tu máquina (en el puerto 8000 y 3306 respectivamente).
3. Tu **celular** con la app de WhatsApp lista para escanear un código QR.
4. Tu **API Key de Gemini** de Google AI Studio.

---

## Paso 1: Iniciar los Contenedores en Docker

Abre una ventana de **PowerShell** en tu computadora y ejecuta los siguientes comandos:

```powershell
# 1. Navegar a la carpeta donde está configurado docker-compose
cd "c:\Users\DELL\Documents\SEMESTRE 7MO\Porgramacion Web\DentistaFS\deploy\docker-automation"

# 2. Levantar los contenedores en segundo plano
docker-compose up -d
```

> **¿Qué pasará ahora?**
> Docker comenzará a descargar automáticamente las imágenes oficiales de **WAHA** y **n8n** y creará los contenedores. Esto toma entre 1 y 3 minutos la primera vez según tu velocidad de internet.
>
> **Para verificar:**
> Abre tu ventana de **Docker Desktop**. En la pestaña **Containers** verás un grupo llamado `docker-automation` con dos elementos en verde (**Running**):
> - `dentalfs_waha` (Puerto 3000)
> - `dentalfs_n8n` (Puerto 5678)

---

## Paso 2: Conectar tu WhatsApp en WAHA (Escanear QR)

Ahora que el contenedor está corriendo, ya podrás abrir el panel:

1. Abre tu navegador web e ingresa a:
   👉 **`http://localhost:3000/dashboard`**
2. Si te aparece una ventana emergente pidiendo **Nombre de usuario** y **Contraseña**:
   - **Usuario:** `admin`
   - **Contraseña:** `admin`
3. En la tabla **Workers** (si ves una cruz roja en `http://localhost:3000`):
   - En esa fila, haz clic en el ícono del **Lápiz Verde** (o en la **Llave**).
   - En el campo **API Key**, pega tu clave: `dentalfs_waha_key_12345` (o la temporal actual `c934b9d4ff764930af1bd10b1e16ff01`).
   - Guarda los cambios. Verás que el Worker se conecta en verde.
4. En la sección **Sessions**:
   - Si no hay sesiones, haz clic en el botón verde **`> Start New`**.
   - Nombre de la sesión: escribe `default` y haz clic en Iniciar.
   - Haz clic en el botón **Scan QR** o **Show QR**.
4. Toma tu teléfono móvil:
   - Abre **WhatsApp**.
   - Ve a **Ajustes** (en iPhone) o a los **tres puntos verticales** arriba a la derecha (en Android).
   - Toca en **Dispositivos vinculados**.
   - Toca en **Vincular un dispositivo**.
   - Apunta la cámara de tu celular al código QR que aparece en la pantalla de tu computadora.
5. Una vez escaneado, el estado en WAHA cambiará a **WORKING** (con un punto verde).

¡Listo! Tu número de WhatsApp ya está conectado localmente mediante una API segura.

---

## Paso 3: Configurar tu Cuenta Local de n8n

1. Abre en tu navegador web:
   👉 **`http://localhost:5678`**
2. Verás la pantalla de bienvenida inicial de n8n (**"Set up your account"**).
3. Llena el formulario con tus datos:
   - **Email:** Ingresa tu correo (por ejemplo tu correo personal o de desarrollo).
   - **First name / Last name:** Tu nombre.
   - **Password:** Crea una contraseña segura y recuérdala (la usarás para entrar a n8n).
4. Haz clic en **Next** / **Get Started**.
5. Si te muestra una encuesta opcional sobre tu rol o empresa, puedes hacer clic en **Skip** (saltar).
6. Llegarás al panel principal de n8n.

---

## Paso 4: Obtener tu API Key de Gemini Pro

Para que la inteligencia artificial clasifique las respuestas de los pacientes:

1. Entra a: 👉 **[https://aistudio.google.com/app/apikey](https://aistudio.google.com/app/apikey)** con tu cuenta de Google.
2. Haz clic en el botón azul **"Create API key"** (Crear clave de API).
3. Selecciona cualquier proyecto de Google Cloud o crea uno nuevo con un clic.
4. Se generará una clave parecida a `AIzaSyB123456789...`. Copia esa clave.

---

## Paso 5: Importar los Flujos en n8n

Ya tenemos los dos flujos listos en tu repositorio para que no tengas que diseñar nada desde cero.

### Flujo 1: Envío Automático de Recordatorios
Este flujo consulta a Dental FS cada hora, busca citas próximas y envía los mensajes de WhatsApp por WAHA.

1. En el menú lateral izquierdo de n8n, haz clic en **Workflows**.
2. Haz clic en el botón **Add Workflow** (o el botón `+` arriba a la derecha).
3. En la esquina superior derecha del editor, haz clic en los **tres puntos (`...`)** y selecciona **Import from File**.
4. Busca y selecciona el archivo:
   `c:\Users\DELL\Documents\SEMESTRE 7MO\Porgramacion Web\DentistaFS\deploy\docker-automation\n8n-workflows\flujo_1_envio_recordatorios.json`
5. Verás el flujo en pantalla con los nodos: *Cron Cada Hora*, *Consultar Recordatorios Pendientes*, *Separar Citas*, *Enviar WhatsApp por WAHA* y *Actualizar en Dental FS*.
6. En la parte superior derecha, cambia el interruptor de **Inactive** a **Active**.
7. Haz clic en **Save** (Guardar).

---

### Flujo 2: Recepción de Respuestas con Gemini Pro
Este flujo recibe el mensaje del paciente en tiempo real, se lo envía a Gemini Pro para entender si confirma o cancela, y actualiza la cita en Dental FS.

1. Crea otro flujo en n8n (**Workflows** -> **Add Workflow**).
2. Haz clic en los tres puntos `...` -> **Import from File**.
3. Selecciona el archivo:
   `c:\Users\DELL\Documents\SEMESTRE 7MO\Porgramacion Web\DentistaFS\deploy\docker-automation\n8n-workflows\flujo_2_respuestas_gemini.json`
4. Haz **doble clic** sobre el nodo llamado **"Clasificar con Gemini AI"**.
5. En el campo **URL**, verás:
   ```text
   https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-pro:generateContent?key=TU_GEMINI_API_KEY_AQUI
   ```
6. Reemplaza `TU_GEMINI_API_KEY_AQUI` por la **API Key real** que copiaste de Google AI Studio en el Paso 4.
7. Haz clic en la **X** de la ventana del nodo para cerrarla.
8. En la parte superior derecha, cambia el interruptor de **Inactive** a **Active**.
9. Haz clic en **Save** (Guardar).

---

## Paso 6: Conectar los Mensajes Entrantes de WAHA a n8n

Para que cuando un paciente conteste en WhatsApp, WAHA le mande el mensaje inmediatamente a n8n:

1. Regresa a la pestaña de WAHA: **`http://localhost:3000/dashboard`**.
2. En la sesión `default`, ve a la sección de **Webhooks** (o haz clic en los ajustes/configuración de la sesión).
3. Añade un nuevo Webhook con los siguientes datos:
   - **URL:** `http://dentalfs_n8n:5678/webhook/waha-incoming`
   - **Events:** Selecciona `message` (o `all`).
4. Guarda los cambios.

*(Nota: Usamos `dentalfs_n8n` porque ambos contenedores están en la misma red interna de Docker).*

---

## Paso 7: ¡Prueba de Fuego en Vivo!

1. Asegúrate de tener Dental FS corriendo en tu navegador:
   👉 **`http://localhost:8000`**
2. Entra a **Agenda** -> **Nueva Cita**:
   - Paciente: Registra o selecciona un paciente con **tu propio número de celular**.
   - Horario: Selecciona una fecha/hora próxima (por ejemplo, mañana).
   - Haz clic en Guardar Cita.
3. En la lista de citas o en el panel de recordatorios:
   - Puedes esperar a la hora programada o hacer clic en **"Probar / Test"** en el nodo de n8n para forzar la ejecución.
4. Recibirás un mensaje de WhatsApp en tu teléfono con los datos de tu cita.
5. **Responde desde tu celular:**
   > *"Hola, muchas gracias! Sí confirmo que asistiré a mi cita."*
6. Observa la magia:
   - WAHA recibe tu mensaje y lo manda a n8n.
   - n8n invoca a **Gemini 1.5 Pro**.
   - Gemini analiza el lenguaje natural y determina: `confirmed`.
   - n8n notifica a Dental FS en `http://host.docker.internal:8000/api/reminders/status`.
   - En Dental FS, la cita pasa automáticamente a estado **Confirmada** con una insignia verde y queda registrada la respuesta en el historial de la cita.

---

## Resumen de Direcciones Útiles

| Servicio | URL Local | Descripción |
| :--- | :--- | :--- |
| **Dental FS** | `http://localhost:8000` | Sistema clínico y administrativo dental |
| **WAHA Dashboard** | `http://localhost:3000/dashboard` | Estado de conexión de WhatsApp y escaneo de QR |
| **WAHA Swagger API** | `http://localhost:3000` | Documentación interactiva de la API de WhatsApp |
| **n8n Editor** | `http://localhost:5678` | Panel de automatización de flujos |
| **Google AI Studio** | `https://aistudio.google.com/app/apikey` | Panel para obtener tu API Key de Gemini Pro |
