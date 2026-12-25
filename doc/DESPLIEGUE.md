# Despliegue en un servidor propio

Guía para publicar el Centro de Control en un servidor Linux (Ubuntu 24.04 o similar) con HTTPS, copias de seguridad automáticas y servicios para la cola y el programador.

## 1. Requisitos del servidor

- Un dominio (o subdominio) apuntando a la IP del servidor.
- Nginx, PHP 8.3 con PHP-FPM, MySQL 8 (o MariaDB), Composer, Git y Certbot.
- Extensiones de PHP: `mbstring`, `xml`, `curl`, `zip`, `intl`, `mysql`, `bcmath`, `gd`.
- Comandos `mysqldump` y `mysql` (vienen con el cliente de MySQL), usados por las copias de seguridad.

```bash
sudo apt update
sudo apt install nginx mysql-server git unzip certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip \
  php8.3-intl php8.3-mysql php8.3-bcmath php8.3-gd
# Composer: https://getcomposer.org/download/
```

## 2. Base de datos

Ejecuta esto como root de MySQL (`sudo mysql`), cambiando la contraseña:

```sql
CREATE DATABASE claude_task_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'claude_task_manager'@'localhost' IDENTIFIED BY 'CAMBIA-ESTA-CONTRASENA-LARGA';
GRANT ALL PRIVILEGES ON claude_task_manager.* TO 'claude_task_manager'@'localhost';
-- Necesario solo para `php artisan backup:verify --full` (prueba de restauración en una base temporal).
GRANT ALL PRIVILEGES ON claude_task_manager_restore_test.* TO 'claude_task_manager'@'localhost';
FLUSH PRIVILEGES;
```

## 3. Código y entorno

```bash
sudo git clone TU-REPOSITORIO /var/www/claude-task-manager
sudo chown -R www-data:www-data /var/www/claude-task-manager
cd /var/www/claude-task-manager
sudo -u www-data composer install --no-dev --optimize-autoloader
sudo -u www-data cp .env.example .env
sudo -u www-data php artisan key:generate
```

Edita `.env` (nunca lo subas al repositorio) con al menos:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://TU-DOMINIO.com
APP_TIMEZONE=America/Havana   # la de tu equipo: en ella se muestran las fechas
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_DATABASE=claude_task_manager
DB_USERNAME=claude_task_manager
DB_PASSWORD=la-contraseña-del-paso-2

SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true

MAIL_MAILER=smtp        # y MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS
```

En producción la aplicación fuerza HTTPS en todos sus enlaces. Después prepara el esquema y los datos iniciales:

```bash
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --force   # solo la primera vez: crea el administrador y las organizaciones
sudo -u www-data php artisan storage:link      # capturas de las tareas
sudo -u www-data php artisan filament:upgrade
sudo -u www-data php artisan optimize
sudo -u www-data php artisan filament:optimize
```

> El seeder crea el administrador `admin` (`admin@example.com`) con la contraseña provisional `Cambiar123`, solo si no hay ningún usuario. **Entra justo después de desplegar y cámbiala**: la aplicación obliga a hacerlo en el primer inicio de sesión, pero hasta entonces cualquiera que conozca la contraseña provisional podría entrar. El seeder no crea proyectos ni tareas, y repetirlo no restablece la contraseña ni duplica nada.

Permisos: `storage/` y `bootstrap/cache/` deben ser escribibles por `www-data`.

## 4. Nginx y HTTPS

Crea `/etc/nginx/sites-available/claude-task-manager` (cambia `TU-DOMINIO.com` y la versión de PHP si hace falta):

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name TU-DOMINIO.com;
    # Certbot añadirá aquí la redirección a HTTPS.
    root /var/www/claude-task-manager/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;
    charset utf-8;
    client_max_body_size 30M;   # subida de grabaciones (ver TRANSCRIPTION_MAX_UPLOAD_KB)

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    # Nunca servir archivos ocultos (.env, .git…) salvo el reto de Let's Encrypt.
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Actívalo:

```bash
sudo ln -s /etc/nginx/sites-available/claude-task-manager /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx

# Certificado gratuito de Let's Encrypt (también configura la redirección a HTTPS y la renovación automática)
sudo certbot --nginx -d tu-dominio.com
sudo systemctl status certbot.timer   # debe estar activo
```


## 5. Cola y programador como servicios

Crea `/etc/systemd/system/claude-task-manager-queue.service`:

```ini
[Unit]
Description=Gestor de tareas - procesador de la cola
After=network.target mysql.service
Wants=mysql.service

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/claude-task-manager
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=5
# La cola se reinicia sola cada hora (--max-time) para liberar memoria y recoger código nuevo.

[Install]
WantedBy=multi-user.target
```

y `/etc/systemd/system/claude-task-manager-scheduler.service`:

```ini
[Unit]
Description=Gestor de tareas - programador de tareas
After=network.target mysql.service
Wants=mysql.service

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/claude-task-manager
ExecStart=/usr/bin/php artisan schedule:work
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

Después:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now claude-task-manager-queue claude-task-manager-scheduler
sudo systemctl status claude-task-manager-queue claude-task-manager-scheduler
```

- **Cola** (`queue:work`): envía los avisos por correo.
- **Programador** (`schedule:work`): lanza el resumen diario (8:00 en la zona horaria de la aplicación, `APP_TIMEZONE`), el aviso de vencidas (cada 5 min) y las copias de seguridad.

Comprueba los trabajos programados con `php artisan schedule:list`. Los registros están en `storage/logs/` y en `journalctl -u claude-task-manager-queue`.

Para que el script de actualización (paso 7) pueda reiniciar los servicios sin contraseña, permite ese comando al usuario que despliega (`sudo visudo -f /etc/sudoers.d/claude-task-manager`):

```
TU-USUARIO ALL=(root) NOPASSWD: /bin/systemctl restart claude-task-manager-queue claude-task-manager-scheduler
```

## 6. Copias de seguridad

| Qué | Cuándo | Comando |
|---|---|---|
| Copia comprimida de la base de datos (con verificación) | Cada día a las 2:00 (zona horaria de la aplicación, `BACKUP_TIME`) | `php artisan backup:run` |
| Prueba de restauración completa en una base temporal | Cada domingo a las 3:30 | `php artisan backup:verify --full` |

- Las copias están en `storage/app/private/backups/` (cambia la carpeta con `BACKUP_PATH`), con permisos `640` en una carpeta `770`: las leen su dueño y su grupo, y nadie más. Se conservan `BACKUP_KEEP_DAYS` días (14 por defecto); la más reciente nunca se borra.
- **Copia fuera del servidor (imprescindible):** una copia en el mismo disco no protege de un fallo del servidor. Sincroniza la carpeta con otro lugar, por ejemplo a diario desde otra máquina:

  ```bash
  rsync -az --delete-after usuario@servidor:/var/www/claude-task-manager/storage/app/private/backups/ ~/copias-claude-task-manager/
  ```

  o con `rclone` hacia un almacenamiento en la nube (cífralo si contiene datos de clientes).
- **Guarda aparte el archivo `.env`** (contiene `APP_KEY` y las credenciales). No está en las copias de la base de datos.

### Restaurar una copia

```bash
# 1. Mira las copias disponibles y comprueba la que quieres usar (sin tocar nada)
ls -1 storage/app/private/backups/
php artisan backup:verify --full storage/app/private/backups/claude-task-manager-AAAAMMDD-HHMMSS.sql.gz

# 2. Restaura (pide confirmación, guarda antes una copia del estado actual y reemplaza TODOS los datos)
php artisan down
php artisan backup:restore storage/app/private/backups/claude-task-manager-AAAAMMDD-HHMMSS.sql.gz
php artisan optimize:clear && php artisan up
```

Sin argumento, `backup:restore` usa la copia más reciente. Antes de restaurar guarda el estado actual como `…-antes-de-restaurar.sql.gz` y muestra el comando para deshacerlo; si la base está dañada y no se puede copiar, usa `--sin-copia`. Ante un servidor nuevo: instala todo (pasos 1-5), copia el `.env` y la carpeta de copias, y ejecuta `php artisan migrate --force` seguido de `backup:restore`.

**Prueba la restauración** al desplegar y después de cada cambio importante del sistema: `php artisan backup:run && php artisan backup:verify --full` debe mostrar los conteos de organizaciones, proyectos y tareas.

## 7. Actualizar la aplicación

Ejecuta como el usuario dueño de `/var/www/claude-task-manager`:

```bash
cd /var/www/claude-task-manager
php artisan down --retry=60
git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
php artisan backup:run            # copia de seguridad antes de tocar el esquema
php artisan migrate --force
php artisan filament:upgrade
php artisan optimize
php artisan filament:optimize
sudo systemctl restart claude-task-manager-queue claude-task-manager-scheduler
php artisan up
```

Pone la app en mantenimiento, actualiza el código, hace una copia de seguridad, migra, optimiza, reinicia cola y programador, y vuelve a ponerla en línea.

Si la actualización cambia las skills de Claude Code (`resources/claude/`), cada persona repite en su equipo el comando de instalación (ver el paso siguiente). No le volverá a pedir el token.

## 8. Conectar el Claude Code de cada persona

El Claude Code de cada miembro del equipo lee y escribe las tareas a través de la API de la aplicación, por HTTPS y con un token personal. **La base de datos no se expone**: MySQL sigue escuchando solo en el servidor.

1. **Crea un usuario por persona** en el panel: *Configuración → Usuarios*. Entrará con una contraseña provisional y tendrá que cambiarla; hasta entonces la API tampoco le deja trabajar.
2. **Cada persona crea su acceso** en *Configuración → Claude Code* (uno por cada equipo que use) y copia el token, que solo se muestra una vez.
3. **Instala las skills** en su equipo con el comando que aparece en esa misma página, y pega el token cuando lo pida:

   ```bash
   curl -fsSL https://TU-DOMINIO.com/claude/instalar | bash
   ```

   Solo hacen falta `bash` y `curl` (en Windows, Git Bash trae los dos). No hay que clonar esta aplicación ni instalar PHP o MySQL.
4. **Asocia cada proyecto a su repositorio** con «Carpeta del código» (*Proyectos → Editar*). Todo el equipo tiene que llamar igual a la carpeta del repositorio.

Después, dentro del repositorio de un proyecto: `/tareas-pendientes`.

- El token se guarda en `~/.config/claude-task-manager/`, legible solo por su dueño. En la base de datos solo queda su hash.
- Para instalar sin preguntas (p. ej. en una máquina remota), pasa el token en la variable `TASK_MANAGER_TOKEN`.
- Si se pierde un equipo, revoca su acceso en la misma página. Eliminar un usuario o restablecer su contraseña revoca todos los suyos.
- Si dos personas resuelven la misma tarea, cuenta la primera: a la segunda se le avisa y no se pisa lo que escribió la otra.
- Todos los usuarios ven todas las organizaciones activas, igual que en el panel: no hay roles.

### Pasar al servidor lo que ya tienes en tu equipo

1. En tu equipo, actualiza la aplicación a la misma versión que el servidor, ejecuta `php artisan migrate` y haz una copia con `php artisan backup:run`.
2. En el panel del servidor, *Configuración → Base de datos → Subir copia*, y restáurala. **Reemplaza todos los datos del servidor, también los usuarios**: hazlo antes de dar de alta al equipo, y entra después con tu usuario de siempre.
3. Las capturas no van en la copia. Cópialas aparte y deja como dueño a `www-data`:

   ```bash
   rsync -az storage/app/public/tareas/ usuario@servidor:/tmp/tareas/
   # En el servidor:
   sudo mkdir -p /var/www/claude-task-manager/storage/app/public/tareas
   sudo cp -r /tmp/tareas/. /var/www/claude-task-manager/storage/app/public/tareas/
   sudo chown -R www-data:www-data /var/www/claude-task-manager/storage/app/public/tareas
   ```
4. Conecta tu propio Claude Code con el servidor (pasos 2 y 3 de arriba): sustituye a la instalación local de las skills. Para volver a la local, ejecuta `php artisan tasks:install-skill`.

## 9. Lista de comprobación de seguridad

- `APP_DEBUG=false` y `APP_ENV=production`.
- HTTPS activo y `SESSION_SECURE_COOKIE=true`.
- Contraseña provisional del administrador cambiada nada más desplegar, por una larga y única; `.env` con permisos `600` y fuera del repositorio.
- Firewall solo con los puertos 22, 80 y 443 (`sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable`).
- MySQL escuchando solo en `127.0.0.1`: el equipo entra por la API, nunca directamente a la base de datos.
- Un usuario y un acceso de Claude Code por persona; nada de tokens compartidos. Revoca los que no se usen (la página muestra el último uso).
- Las capturas de las tareas se sirven desde `/storage` sin iniciar sesión, con nombres aleatorios: quien tenga el enlace puede verlas. No subas capturas con contraseñas o datos sensibles.
- Copias fuera del servidor y restauración probada.
