# Automatización de Recordatorios WhatsApp con n8n + WAHA + Gemini AI

Este directorio contiene la configuración completa en Docker para automatizar el envío de recordatorios de citas y la recepción/clasificación inteligente de respuestas de pacientes en **Dental FS**.

---

## 1. Levantar los contenedores en Docker

1. Abre **Docker Desktop** en tu computadora y espera a que el motor indique que está en ejecución.
2. Abre una terminal en esta carpeta (`deploy/docker-automation`) y ejecuta:

```powershell
docker-compose up -d
```

Esto iniciará dos servicios:
- **WAHA (WhatsApp HTTP API):** `http://localhost:3000/dashboard`
- **n8n (Orquestador de Flujos):** `http://localhost:5678`

---

## 2. Vincular el WhatsApp del consultorio en WAHA

1. Abre `http://localhost:3000/dashboard` en tu navegador.
2. En la sesión **`default`**, haz clic en **Start** (si no está iniciada).
3. Haz clic en el ícono de **QR** y escanéalo desde el celular con WhatsApp (**Dispositivos vinculados → Vincular un dispositivo**).
4. Una vez vinculado, el estado de la sesión pasará a **`WORKING`**.
   - El contenedor de WAHA ya está preconfigurado en `docker-compose.yml` para enviar todos los mensajes entrantes al webhook de n8n (`http://n8n:5678/webhook/waha-incoming`).

---

## 3. Importar los flujos en n8n

1. Abre `http://localhost:5678` y crea tu cuenta local de administrador de n8n.
2. Crea un nuevo flujo (**Add workflow**) → menú de tres puntos (`...`) arriba a la derecha → **Import from File...**:
   - Importa `n8n-workflows/flujo_1_envio_recordatorios.json` (**Envío Automático de Recordatorios**).
   - Importa `n8n-workflows/flujo_2_respuestas_gemini.json` (**Recepción de Respuestas con Gemini AI**).
3. En el **Flujo 2**, abre el nodo **`Clasificar con Gemini AI`** y reemplaza `TU_GEMINI_API_KEY_AQUI` en la URL por tu API Key de [Google AI Studio](https://aistudio.google.com/).
4. Si cambiaste `INTERNAL_API_KEY` en el archivo `.env` de Dental FS, actualiza el valor de la cabecera `X-Api-Key` en los nodos HTTP que llaman a `host.docker.internal:8000`.
5. Activa ambos flujos con el interruptor **Active** en la esquina superior derecha.

---

## 4. Endpoints disponibles en Dental FS

| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/reminders/due` | Devuelve en JSON la lista de recordatorios pendientes vencidos con `reminder_id`, `phone`, `chat_id` y `message`. |
| `POST` | `/api/reminders/status` | Permite marcar un recordatorio como enviado (`{"reminder_id": 1, "status": "sent"}`) o registrar la respuesta del paciente (`{"phone": "5216441234567@c.us", "response": "cannot_attend", "notes": "..."}`). |

### Autenticación
Todas las peticiones deben incluir la cabecera:
```http
X-Api-Key: dentalfs_secret_token_change_me_12345
```
(O el valor configurado en `INTERNAL_API_KEY` dentro de `.env`).
