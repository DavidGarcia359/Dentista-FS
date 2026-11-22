# Despliegue y capacitación — Dental FS

Guía para llevar Dental FS de desarrollo a producción y capacitar al
consultorio. Cada paso es verificable; no avanzar si uno falla.

---

## 1. Requisitos del servidor

| Componente | Mínimo | Recomendado |
|---|---|---|
| PHP | **8.2.35+** (o 8.3.36 / 8.4.27 / 8.5.12) con pdo_mysql, fileinfo, mbstring, openssl | 8.4+ |
| MySQL/MariaDB | 8.0 / 10.4 | La versión de XAMPP |
| Disco | 1 GB | 10 GB (adjuntos crecen) |
| RAM | 512 MB | 1 GB |
| SO | Windows 10/11 o Linux | Mini-PC o VPS |

**Hosting compartido:** solo sirve si permite PHP CLI y MySQL propio
(No shared sin shell). Si no, usar mini-PC en el consultorio.

---

## 2. Instalación en producción

```bash
# 1. Clona la rama de producción (o copia el proyecto)
git clone -b feature/nucleo-php https://github.com/DavidGarcia359/Dentista-FS.git dentista-fs
cd dentista-fs

# 2. Copia y edita .env
cp .env.example .env
#   - DB_DATABASE=dentista_fs_prod
#   - DB_USERNAME y DB_PASSWORD de MySQL de producción
#   - APP_DEBUG=false
#   - APP_URL=https://tu-dominio.com

# 3. Crea la BD y aplica migraciones
php scripts/migrate.php --seed

# 4. Crea storage/ y permisos (Linux)
mkdir -p storage/attachments storage/backups
chmod -R 775 storage

# 5. Sirve con el PHP embebido (desarrollo/uso interno)
php -S 0.0.0.0:8080 -t public

# 6. O despliega detrás de Apache/Nginx apuntando a public/
```

### Apache (`.htaccess` ya incluido en `public/`)
```apache
DocumentRoot /var/www/dentista-fs/public
<Directory /var/www/dentista-fs/public>
    AllowOverride All
    Require all granted
</Directory>
```

### Nginx
```nginx
server {
    listen 80;
    server_name tu-dominio.com;
    root /var/www/dentista-fs/public;
    index index.php;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
    location ~ ^/(storage|database|src|tests|vendor|scripts|config) {
        deny all;
    }
}
```

---

## 3. Tareas automáticas (cron / tarea de Windows)

### Servicios locales y funcionamiento sin internet

La aplicación es **100% local**: Tailwind, Alpine, HTMX y las fuentes se sirven
desde `public/vendor/` (sin CDNs), así que **funciona sin internet**. Solo
necesita los dos servicios locales:

- **MySQL** (siempre con su configuración: `mysqld --defaults-file=C:\xampp\mysql\bin\my.ini --standalone`)
- **Servidor web** (`php -S localhost:8111 -t public` en la carpeta del proyecto)

**Forma recomendada (cliente):** doble clic en **`INICIAR DENTAL FS.bat`**
(carpeta principal del proyecto). Arranca MySQL + el servidor web, abre el
navegador en `localhost:8111` y, **al cerrar esa ventana, todo se detiene solo**.
No requiere teclear comandos ni internet.

Alternativas: `scripts\iniciar-servicios.bat` (servicios sin ventana de control)
o registrar una tarea que arranque al entrar a Windows:

```powershell
schtasks /create /tn "DentalFS-Servicios" /sc onlogon ^
  /tr "C:\ruta\dentista-fs\INICIAR DENTAL FS.bat"
```

Si MySQL no está iniciado, la aplicación muestra una página con instrucciones
(en vez de un error genérico) y registra el detalle en `storage/logs/app.log`.

### Respaldo diario (Linux cron)
```cron
# Cada día a las 2:00 AM
0 2 * * *  cd /var/www/dentista-fs && php scripts/backup.php >> storage/backups/backup.log 2>&1
```

### Respaldo diario (Windows Task Scheduler)
```powershell
schtasks /create /tn "DentalFS-Backup" /sc daily /st 02:00 ^
  /tr "C:\xampp\php\php.exe C:\ruta\dentista-fs\scripts\backup.php"
```

### Variables `.env` de respaldo
```
MYSQLDUMP_PATH=C:/xampp/mysql/bin/mysqldump.exe   # o la ruta en Linux
BACKUP_DIR=C:/ruta/dentista-fs/storage/backups    # por defecto: storage/backups
BACKUP_KEEP=30                                     # respaldos a conservar
```

---

## 4. Restauración desde respaldo

```bash
# Lista los respaldos disponibles
ls storage/backups/

# Restaura (pide confirmación; --yes para automatizar)
php scripts/restore.php storage/backups/2026-10-17_020000

# Después de restaurar, aplica migraciones por si el respaldo es viejo
php scripts/migrate.php
```

**Verificación post-restauración:**
1. Inicia sesión con un usuario existente.
2. Abre la agenda del día: deben verse las citas.
3. Abre un paciente: historia clínica y adjuntos presentes.
4. Revisa `/bitacora`: debe tener eventos anteriores.

---

## 5. Checklist de seguridad producción

- [ ] `APP_DEBUG=false` en `.env`
- [ ] PHP **≥ 8.2.35** (parche de PHP2Shell: CVE-2026-109618/109619, RCE sin auth, CVSS 9.2)
- [ ] `session.upload_progress.enabled = Off` en `php.ini` (mitigación de respaldo si no se puede actualizar)
- [ ] **Usuario de MySQL dedicado** (no `root`): ejecutar
      `mysql -u root -p < scripts\crear-usuario-app.sql` con una contraseña fuerte
      y poner esas credenciales en `.env` (`DB_USERNAME` / `DB_PASSWORD`)
- [ ] `public/` es el único directorio expuesto por el web server
- [ ] HTTPS activo (certificado Let's Encrypt o del hosting) — con HTTPS la
      cookie de sesión activa sola su flag `Secure`
- [ ] `storage/`, `database/`, `src/`, `tests/`, `vendor/`, `scripts/`, `config/` fuera del web root o denegados
- [ ] `php scripts/backup.php` programado y probado al menos una vez
- [ ] Usuarios semilla cambiados de contraseña (`admin@`, `dentista@`, `asistente@`)
- [ ] `.env` no versionado en git (ya está en `.gitignore`)

> Ya incluidos en el código (no requieren configuración): cabeceras de
> seguridad (X-Frame-Options, nosniff, CSP de solo origen propio) y cookies
> de sesión endurecidas (HttpOnly, SameSite=Lax, strict mode).

---

## 10. Despliegue en InfinityFree (hosting gratis)

InfinityFree corre **PHP 8.4** con Apache y **MySQL propio** (no alcanza
PostgreSQL externo: el firewall bloquea puertos salientes). Nuestro SQL es
portable, así que la app funciona igual. **Sin terminal, sin cron y sin mail()**.

### 10.1 Crear la cuenta y la base de datos

1. Crea el sitio en **infinityfree.com** (subdominio, ej. `dentalfs.rf.gd`).
2. En su panel (VistaPanel) crea una **Base de datos MySQL** y anota:
   `DB_HOST` (ej. `sqlXXX.infinityfree.com`), `DB_DATABASE`, `DB_USERNAME`,
   `DB_PASSWORD`.

### 10.2 Generar la copia de la BD (desde tu PC)

```powershell
C:\xampp\php\php.exe scripts\generar_dump_mysql.php
```

Produce `storage/backups/dentista_fs_infinityfree.sql` (esquema + datos +
control de migraciones). Regenerarlo justo antes de subir para llevar los
datos más frescos.

### 10.3 Subir archivos (FTP: FileZilla o el gestor de archivos)

En InfinityFree **todo va dentro de `htdocs/`** (es la única carpeta
accesible). Sube el proyecto completo ahí:

```
htdocs/
├── .htaccess              ← ya incluido (todo pasa por public/index.php)
├── .env                   ← configurar (ver 10.4)
├── public/                ← index.php + assets (.htaccess y .user.ini incluidos)
├── src/  views/  config/  database/  vendor/  storage/  scripts/  tests/  docs/
```

La seguridad no depende de ocultar carpetas: el `.htaccess` de la raíz solo
sirve archivos de `public/` y enruta todo lo demás por el front controller
(`src/`, `scripts/`, `.env`, `storage/`, etc. nunca se exponen).

### 10.4 Configurar `.env`

```
APP_DEBUG=false
APP_URL=https://tu-dominio.com
DB_CONNECTION=mysql
DB_HOST=sqlXXX.infinityfree.com
DB_PORT=3306
DB_DATABASE=if0_XXXXX_nombre
DB_USERNAME=if0_XXXXX_usuario
DB_PASSWORD=(la del panel)
INSTALADOR_CLAVE=una-clave-larga-y-secreta
```

### 10.5 Importar la base de datos

En el panel abre **phpMyAdmin** → selecciona tu BD → **Importar** →
`dentista_fs_infinityfree.sql`. Listo: incluye esquema, datos y las 25
migraciones ya registradas.

### 10.6 Probar y afinar

1. Abre el sitio: debe mostrar el login con el mismo usuario/contraseña de siempre.
2. **SSL**: en el panel activa el certificado gratuito (Settings → SSL) para
   que la cookie segura se active sola.
3. PHP 8.4 ya viene activo; los ajustes de PHP van en `public/.user.ini`
   (subidas de archivos, zona horaria, mitigación PHP2Shell).

### 10.7 Actualizaciones futuras (sin terminal)

- **Datos**: vuelve a correr `generar_dump_mysql.php` e importa con phpMyAdmin.
- **Esquema (migraciones nuevas)**: agrega `INSTALADOR_CLAVE` al `.env` y abre
  `https://tu-dominio.com/migrar.php?clave=...` (aplica solo lo pendiente).
  **Borra `public/migrar.php` después de usarlo.**

### 10.8 Limitaciones del plan gratis

- **Sin cron**: `scripts/backup.php` no corre automáticamente; usa el botón
  de respaldos de la app o exporta con phpMyAdmin periódicamente.
- **Sin `mail()`**: los avisos por correo no aplican (la app usa WhatsApp
  manual, que sí funciona).
- **MySQL de InfinityFree**: Supabase no es alcanzable desde allí; si se
  quiere volver a Supabase, la app funciona con `DB_CONNECTION=pgsql` desde
  una máquina que sí llegue (p. ej. el PC del consultorio).

---

## 6. Capacitación — Guía por rol

### Administrador (dueño/a)
| Tema | Dónde | Tiempo |
|---|---|---|
| Crear/editar usuarios y roles | `/usuarios` | 10 min |
| Configurar horario y bloqueos | `/configuracion` | 15 min |
| Editar reglamento y aviso de privacidad | `/configuracion` | 10 min |
| Revisar bitácora de auditoría | `/bitacora` | 5 min |
| Ejecutar/programar respaldos | `scripts/backup.php` + cron | 15 min |

### Dentista
| Tema | Dónde | Tiempo |
|---|---|---|
| Ver agenda del día y semana | `/dashboard/agenda`, `/dashboard/agenda/semana` | 10 min |
| Crear cita y cambiar estatus | `/dashboard/agenda/citas/nueva` | 10 min |
| Buscar huecos disponibles | `/dashboard/agenda/buscador` | 10 min |
| Ver ficha, historia clínica y adjuntos | `/pacientes/{id}` | 15 min |
| Registrar nota de evolución | Ficha de la cita | 5 min |
| Marcar consentimiento del paciente | Ficha del paciente | 5 min |
| Enviar recordatorio por WhatsApp | `/recordatorios` | 5 min |

### Asistente
| Tema | Dónde | Tiempo |
|---|---|---|
| Ver agenda y cambiar estatus | `/dashboard/agenda` | 10 min |
| Registrar paciente nuevo | `/pacientes/nuevo` | 5 min |
| Subir fotos/radiografías | Ficha del paciente | 5 min |
| Enviar recordatorios | `/recordatorios` | 5 min |
| Marcar consentimiento | Ficha del paciente | 5 min |

**No incluido para asistente:** historia clínica, presupuestos, pagos,
configuración, usuarios, bitácora (el sistema lo bloquea solo).

---

## 7. Corrección de errores con datos reales (primeras 2 semanas)

Durante los primeros 14 días de uso real:

1. **Diario:** revisar `/bitacora` para detectar errores repetidos.
2. **Diario:** verificar que el respaldo del día anterior se creó.
3. **Semana 1:** validar con el dentista que la agenda refleja la realidad.
4. **Semana 2:** ajustar textos de reglamento/aviso según comentarios.
5. **Al final:** archivar incidencias y decidir si hay ajustes mayores.

---

## 8. Contacto y soporte

- **Código fuente:** https://github.com/DavidGarcia359/Dentista-FS
- **Rama estable:** `feature/nucleo-php`
- **Estado del proyecto:** `docs/ESTADO_TRELLO.md`
- **Decisiones pendientes de negocio:** `docs/DECISIONES_PENDIENTES.md`

---

## 9. Base de datos en Supabase (PostgreSQL)

La app puede trabajar con **Supabase** en lugar de MySQL local. El SQL de los
repositorios es portable (funciona en ambos motores), así que basta cambiar
`.env`:

```
DB_CONNECTION=pgsql          # o mysql para volver al MySQL local
SUPABASE_HOST=aws-xx-xx.pooler.supabase.com   # usar el "Session pooler" (IPv4)
SUPABASE_PORT=5432
SUPABASE_DB=postgres
SUPABASE_USER=postgres.[PROJECT-REF]
SUPABASE_PASSWORD=**********
```

Pasos de migración (ya ejecutados para este proyecto):

1. **Esquema:** `php scripts/migrate_pgsql.php` aplica
   `database/migrations_pgsql/*.sql` (equivalente PostgreSQL de las
   migraciones MySQL 001-025).
2. **Datos:** `php scripts/copiar_datos_a_supabase.php` copia todas las
   tablas del MySQL local a Supabase conservando los IDs.

Notas:

- **Requiere internet.** Si se corta la red, cambiar `DB_CONNECTION=mysql`
  en `.env` para volver al MySQL local (los datos quedan en ambos lados;
  sincronizar con `copiar_datos_a_supabase.php` cuando vuelva la red).
- Conexión directa de Supabase = IPv6; en redes IPv4 usar el **Session
  pooler** (el host termina en `pooler.supabase.com`).
- **Respaldos:** los de la plataforma Supabase (dashboard → Database →
  Backups) o `pg_dump`. El `scripts/backup.php` con `mysqldump` aplica solo
  al modo MySQL.
