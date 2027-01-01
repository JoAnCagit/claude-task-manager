<p align="center">
  <img src="public/logo.svg" alt="" width="96" height="96">
</p>

<h1 align="center">Claude Task Manager</h1>

<p align="center">
  Gestor de tareas por proyecto, resueltas con Claude Code.<br>
  <sub>Manage project tasks and let Claude Code resolve them.</sub>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Filament-4-FDAE4B" alt="Filament 4">
  <img src="https://img.shields.io/badge/licencia-MIT-green" alt="Licencia MIT">
</p>

---

Apunta las tareas de todos tus proyectos en un solo panel y deja que **Claude Code** las resuelva desde el repositorio de cada proyecto: lee las tareas abiertas, prepara un plan y, tarea a tarea y con tu aprobación, implementa el cambio, hace el commit y la marca como resuelta guardando la causa y la solución.

La idea de fondo es sencilla: **qué tengo pendiente, qué está resuelto y de qué o de quién dependo**.

## Características

- **Organizaciones** separadas (cada una con su nombre y color), con un selector en la barra superior para cambiar entre ellas.
- **Proyectos** con sus tareas pendientes, atrasadas, resueltas e implementadas.
- **Tareas** con prioridad, tipo, fecha de inicio y fecha límite, descripción y capturas de pantalla.
- **Estados:** Pendiente → En curso → Esperando → Resuelta → Implementada. En «Esperando» se indica de quién o de qué depende y se cuentan los días de espera. Al resolver se registran quién la resolvió, la *causa del problema* y la *solución*. Las que no se van a hacer (duplicadas, fusionadas o descartadas) pasan a **Cancelada** con su *motivo*, sin borrarlas.
- **Resumen:** atrasadas, vencen hoy, próximos días y lo que lleva tiempo esperando.
- **Tablero kanban:** arrastra las tarjetas entre columnas (en móvil, con el menú «Mover a…»).
- **Captura rápida** con `Alt+N` desde cualquier página.
- **Avisos** por correo y en la campana del panel: resumen diario y aviso inmediato de tareas vencidas.
- **Uso local o en equipo:** en tu propio equipo, o en un servidor al que entra todo el equipo y con el que se conecta el Claude Code de cada persona.
- **Copias de seguridad** diarias de la base de datos, verificadas y con restauración. Se gestionan desde la sección **Base de datos** del panel o desde la terminal.

La interfaz está en español.

## Cómo funciona con Claude Code

El proyecto incluye la skill `tareas-pendientes` para [Claude Code](https://claude.com/claude-code). Conecta el panel donde apuntas las tareas con el repositorio donde se resuelven: no hace falta copiar descripciones ni capturas a la conversación, porque Claude las lee directamente del gestor y, al terminar, deja anotado en él qué se hizo.

### Cómo pedírselo

Abre Claude Code en el repositorio del proyecto y escribe el comando:

```text
/tareas-pendientes
```

O pídeselo con tus palabras. La skill se activa con frases como:

```text
Revisa mis tareas pendientes
¿Qué tareas tengo?
Prepara el plan de las tareas
Revisa las tareas pendientes de Tienda online
Enséñame todas las tareas del gestor
Resuelve la tarea #12
```

Por defecto trabaja con las tareas del proyecto del repositorio en el que estás. Si nombras otro proyecto, lista las suyas, y si pides «todas», las agrupa por proyecto (aunque solo puede investigar el código del repositorio actual). Claude solo la usa cuando se lo pides: nunca consulta el gestor por iniciativa propia.

### Qué hace

1. **Identifica el proyecto** por el nombre de la carpeta del repositorio y lista sus tareas abiertas (pendientes, en curso y esperando). Si ningún proyecto tiene esa carpeta, te propone el que mejor encaja y, cuando lo confirmas, la guarda para no volver a preguntar.
2. **Lee cada tarea completa:** la descripción y las capturas de pantalla adjuntas.
3. **Investiga el código** para localizar lo afectado y, si es un error, su causa probable.
4. **Te presenta un plan** ordenado (vencidas, prioridad alta, fecha límite, antigüedad; las que esperan a algo o a alguien, al final), con los archivos implicados, los pasos, cómo comprobarlo y las dudas si alguna tarea es ambigua.
5. **Resuelve las tareas de una en una**, cuando apruebas el plan. Al terminar cada una se detiene y te explica qué ha cambiado y cómo probarlo, y te propone el mensaje del commit.
6. **Cuando la apruebas,** hace un commit solo con los archivos de esa tarea (con el tipo convencional según el tipo de la tarea: `fix`, `feat`, `perf`…) y la marca como **Resuelta** en el gestor, con la *causa del problema* y la *solución*, que verás en la sección «Resolución» de la tarea. Después sigue con la siguiente.

### Qué no hace sin tu permiso

- No hace commit ni marca nada como resuelto hasta que revisas el cambio y lo apruebas.
- No hace push, y si estás en `main` o `master` te pregunta en qué rama hacer el commit.
- No pasa tareas a **Implementada**: eso lo decides tú al desplegar.
- En la base de datos solo escribe tres cosas: la resolución de las tareas que apruebas, la cancelación de las que le pides cancelar y la carpeta de un proyecto cuando se la confirmas.

### Instalación de la skill

Hay dos formas, según dónde esté la aplicación. La skill se usa igual en las dos, y en cada equipo vale la última que se instaló.

#### En un servidor, para todo el equipo

Cada persona entra en el panel, crea su acceso en **Configuración → Claude Code** y ejecuta en su equipo el comando que aparece allí:

```bash
curl -fsSL https://TU-DOMINIO.com/claude/instalar | bash
```

Solo necesita `bash` y `curl`: la skill lee y escribe las tareas a través de la API de la aplicación, por HTTPS y con un token personal que se puede revocar. La base de datos no se expone. Los detalles están en la [guía de despliegue](doc/DESPLIEGUE.md#8-conectar-el-claude-code-de-cada-persona).

#### En tu propio equipo

La skill usa los comandos de artisan de esta aplicación, así que solo necesita `bash` y el PHP con el que la instalas.

1. **Instálala** desde la carpeta de esta aplicación (vuelve a ejecutarlo para actualizarla o si cambias de versión de PHP):

   ```bash
   php artisan tasks:install-skill
   ```

   Se copia en `~/.claude/skills/tareas-pendientes` y apunta a esta instalación y a la base de datos de su `.env`.

2. **Asocia cada proyecto a su repositorio:** en *Proyectos → Editar*, rellena «Carpeta del código» con el nombre de la carpeta del repositorio. Si falta, Claude te propone el proyecto y la guarda cuando lo confirmas.

3. **Úsala** dentro del repositorio del proyecto, con `/tareas-pendientes` o con una frase como «Revisa mis tareas pendientes».

También puedes marcar una tarea como resuelta desde la terminal:

```bash
php artisan tasks:resolve <id> "Qué se hizo" --causa="Qué lo provocaba"
```

El original de la skill está en [`resources/claude/skills/tareas-pendientes/`](resources/claude/skills/tareas-pendientes/): los cambios se hacen allí y se reinstala (en un servidor, cada persona repite el comando de instalación).

### Tareas de una reunión

La skill `importar-tareas-reunion` convierte en tareas el Doc con el checklist de una reunión, cuando ya lo has revisado. Se instala junto a la otra, tanto en un servidor como en tu propio equipo, y necesita el conector Claude Docs en Claude Code. Pídeselo así:

```text
/importar-tareas-reunion
```

Claude lee el Doc, lo compara con todas las tareas del proyecto y te enseña cuáles crearía, cuáles ya existen y cuáles parecen resueltas. No guarda nada hasta que lo confirmas, y nunca modifica el Doc.

## Requisitos

- PHP 8.3 o superior y Composer. Es obligatorio: Laravel 13 y otras dependencias no se instalan con versiones anteriores (8.0, 8.1 u 8.2)
- MySQL 8 o MariaDB
- Los clientes `mysql` y `mysqldump`, para las copias de seguridad
- `bash`, para la skill de Claude Code en local (en Windows, lo pone Git Bash). Con la aplicación en un servidor, a cada persona le bastan `bash` y `curl`

Funciona en Linux, macOS y Windows. Los pasos de Windows que cambian están en [Instalación en Windows](#instalación-en-windows).

## Instalación

```bash
git clone https://github.com/JoAnCagit/claude-task-manager.git
cd claude-task-manager
composer install
cp .env.example .env
php artisan key:generate
```

Crea una base de datos MySQL y completa en `.env` los datos de conexión: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`.

Crea el esquema, el administrador y unas organizaciones de ejemplo, y enlaza el almacenamiento público (para las capturas de las tareas):

```bash
php artisan migrate --seed
php artisan storage:link

php artisan serve
```

Abre `http://localhost:8000` y entra con el administrador inicial:

| Usuario | Correo | Contraseña |
| --- | --- | --- |
| `admin` | `admin@example.com` | `Cambiar123` |

`Cambiar123` es una contraseña provisional. **Al entrar por primera vez, la aplicación te pide una nueva y no te deja hacer nada más hasta cambiarla** (solo cerrar sesión). La nueva debe tener al menos 8 caracteres y ser distinta de la provisional. Después puedes cambiar el nombre y el correo en tu perfil.

El seeder solo crea el administrador si la base de datos no tiene ningún usuario, así que repetirlo nunca restablece la contraseña provisional. Tampoco duplica las organizaciones ni crea proyectos o tareas.

Para los avisos y las copias programadas, deja en marcha también el programador y la cola:

```bash
php artisan schedule:work
php artisan queue:work
```

### Usar un virtual host en lugar de `php artisan serve`

Con un virtual host, Apache o Nginx sirve la aplicación en un dominio local, como `http://tareas.test`, sin tener que dejar `php artisan serve` abierto. Haz primero la instalación de tu sistema, salvo ese comando, y sigue el apartado que te corresponda: [Linux](#virtual-host-en-linux) o [Windows](#virtual-host-en-windows). En macOS, usa Laravel Herd o Flock con los mismos comandos que en Windows.

El virtual host solo sustituye a `php artisan serve`: los avisos y las copias siguen necesitando `schedule:work` y `queue:work`. Mantén `APP_ENV=local`: con `production`, la aplicación genera todos sus enlaces con HTTPS.

#### Virtual host en Linux

Estos pasos son para Debian y Ubuntu, con PHP-FPM 8.3; cambia `/ruta/a/claude-task-manager` por la carpeta real y ajusta la versión de PHP si usas otra.

1. **Apunta el dominio a tu equipo** en `/etc/hosts`:

   ```text
   127.0.0.1   tareas.test
   ```

2. **Crea el virtual host.** La raíz tiene que ser la carpeta `public`, no la del proyecto: así no se puede acceder a `.env` desde el navegador.

   **Apache**, en `/etc/apache2/sites-available/tareas.conf`:

   ```apache
   <VirtualHost *:80>
       ServerName tareas.test
       DocumentRoot /ruta/a/claude-task-manager/public

       <Directory /ruta/a/claude-task-manager/public>
           Options FollowSymLinks
           AllowOverride All
           Require all granted
       </Directory>

       <FilesMatch "\.php$">
           SetHandler "proxy:unix:/run/php/php8.3-fpm.sock|fcgi://localhost"
       </FilesMatch>
   </VirtualHost>
   ```

   ```bash
   sudo a2enmod rewrite proxy_fcgi
   sudo a2ensite tareas
   sudo apache2ctl configtest && sudo systemctl restart apache2
   ```

   **Nginx**, en `/etc/nginx/sites-available/tareas`:

   ```nginx
   server {
       listen 80;
       server_name tareas.test;
       root /ruta/a/claude-task-manager/public;
       index index.php;
       client_max_body_size 30M;

       location / {
           try_files $uri $uri/ /index.php?$query_string;
       }

       location ~ \.php$ {
           include fastcgi_params;
           fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
           fastcgi_pass unix:/run/php/php8.3-fpm.sock;
       }

       location ~ /\.(?!well-known).* {
           deny all;
       }
   }
   ```

   ```bash
   sudo ln -s /etc/nginx/sites-available/tareas /etc/nginx/sites-enabled/
   sudo nginx -t && sudo systemctl reload nginx
   ```

3. **Da permiso de escritura al servidor web** (`www-data`) en las dos carpetas donde escribe la aplicación. `setfacl` viene en el paquete `acl`:

   ```bash
   cd /ruta/a/claude-task-manager
   sudo setfacl -R -m u:www-data:rwX,u:$USER:rwX storage bootstrap/cache
   sudo setfacl -R -d -m u:www-data:rwX,u:$USER:rwX storage bootstrap/cache
   ```

   `www-data` también tiene que poder leer el resto del proyecto y entrar en todas las carpetas de la ruta. Si está dentro de tu carpeta personal y aparece un error 403, dale paso con `sudo setfacl -m u:www-data:x /home/tu-usuario`.

4. **Cambia la dirección en `.env`** y limpia la configuración guardada. Si no coincide con el dominio, las capturas de las tareas no se verán:

   ```dotenv
   APP_URL=http://tareas.test
   ```

   ```bash
   php artisan config:clear
   ```

Abre `http://tareas.test`. Deja en marcha el programador y la cola, con tu usuario:

```bash
php artisan schedule:work
php artisan queue:work
```

Para que arranquen solos, conviértelos en [servicios de systemd](doc/DESPLIEGUE.md#5-cola-y-programador-como-servicios).

#### Virtual host en Windows

Lo más sencillo es una herramienta que ya trae el servidor web y crea el dominio `.test` por ti. Usa solo una a la vez, porque todas necesitan los puertos 80 y 443.

| Herramienta | Licencia | MySQL |
| --- | --- | --- |
| [Laravel Herd](https://herd.laravel.com/windows) | Gratuita, con versión Pro de pago | Solo en Pro; con la gratuita, instálalo aparte |
| [Flock](https://flockphp.com) | Gratuita y de código abierto | Incluido, se instala desde Flock |
| [Laragon](https://laragon.org) | De pago desde la versión 7 | Incluido |

**Con Laravel Herd**, desde PowerShell:

```powershell
cd C:\ruta\a\claude-task-manager
herd link tareas
```

Si la versión de PHP activa es anterior a la 8.3, cámbiala con `herd use 8.4`.

**Con Flock**, desde PowerShell:

```powershell
cd C:\ruta\a\claude-task-manager
flock link tareas
flock services install mysql 8.4
flock services create-db mysql claude_task_manager
```

Las dos últimas líneas instalan MySQL y crean la base de datos; sáltalas si ya tienes MySQL. Su usuario es `root`, sin contraseña: `DB_USERNAME=root` y `DB_PASSWORD=` en `.env`. Flock no indica que añada `mysqldump` al `PATH`, así que sigue el paso 3 de [Instalación en Windows](#instalación-en-windows) para que funcionen las copias.

**Con Laragon:**

1. Pon el proyecto en `C:\laragon\www\tareas`: el nombre de la carpeta es el del dominio.
2. En *Menu → PHP → Version*, elige PHP 8.3 o superior. Si no aparece, descomprime esa versión en `C:\laragon\bin\php`.
3. Pulsa *Start All*, o *Reload* si ya estaba en marcha. Laragon crea `http://tareas.test`.
4. Si ves una lista de archivos en vez del panel, el dominio no apunta a `public`. Abre `C:\laragon\etc\apache2\sites-enabled\auto.tareas.test.conf`, añade `/public` a la ruta de `DocumentRoot` y a la de `<Directory>`, quita `auto.` del nombre del archivo para que Laragon no lo sobrescriba y pulsa *Reload*.

**Con un Apache propio** (por ejemplo, el de XAMPP, siempre que su PHP sea 8.3 o superior):

1. Abre el Bloc de notas **como administrador** y añade esta línea a `C:\Windows\System32\drivers\etc\hosts`:

   ```text
   127.0.0.1   tareas.test
   ```

2. Añade el virtual host al final de `C:\xampp\apache\conf\extra\httpd-vhosts.conf`. Las rutas se escriben con `/`:

   ```apache
   <VirtualHost *:80>
       ServerName tareas.test
       DocumentRoot "C:/ruta/a/claude-task-manager/public"

       <Directory "C:/ruta/a/claude-task-manager/public">
           Options FollowSymLinks
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

3. Comprueba que en `C:\xampp\apache\conf\httpd.conf` no tienen `#` delante la línea de `mod_rewrite.so` ni la que incluye `httpd-vhosts.conf`, y reinicia Apache.

**En todos los casos**, para terminar, cambia la dirección en `.env`, ejecuta `php artisan config:clear` y abre `http://tareas.test`:

```dotenv
APP_URL=http://tareas.test
```

En Windows no hacen falta los permisos de `setfacl`. Si activas HTTPS (`herd secure` o `flock secure`), pon `https://` en `APP_URL`.

### Instalación en Windows

Todos los comandos son para PowerShell.

1. **Git:** instala [Git for Windows](https://git-scm.com/downloads/win). Hace falta para descargar el proyecto y trae Git Bash, con el que se ejecuta la skill de Claude Code.

2. **PHP y Composer:** si vas a usar Herd, Flock o Laragon, instala esa herramienta y pasa al punto siguiente, porque ya los incluye. Si no, usa el instalador oficial de Laravel:

   ```powershell
   Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
   ```

   Cierra y vuelve a abrir la terminal, y comprueba la instalación:

   ```powershell
   php -v          # 8.3 o superior
   composer -V
   php -m          # tienen que salir intl, zip, fileinfo, mbstring, openssl y pdo_mysql
   php --ini       # dice qué php.ini se está usando
   ```

   Si falta alguna extensión, quita el `;` de su línea en `php.ini` (por ejemplo `;extension=intl`). En ese mismo archivo, sube `upload_max_filesize` y `post_max_size` a `30M`: el valor habitual de PHP es de 2 MB por archivo y las capturas pueden ocupar hasta 5 MB. Reinicia después el servidor web o `php artisan serve`.

3. **MySQL:** si no lo trae tu herramienta, descarga el MSI de [MySQL Community Server](https://dev.mysql.com/downloads/mysql/) 8.4. Al terminar, ejecuta MySQL Configurator, que crea el servicio de Windows y te pide la contraseña de `root`. Si el servidor no arranca, instala [Visual C++ Redistributable](https://learn.microsoft.com/cpp/windows/latest-supported-vc-redist).

   Las copias de seguridad necesitan `mysql` y `mysqldump` en el `PATH`:

   1. Localiza la carpeta `bin` de MySQL. Con el MSI es `C:\Program Files\MySQL\MySQL Server 8.4\bin`. Si no la encuentras, con MySQL en marcha ejecuta `(Get-Process mysqld).Path` (puede hacer falta una terminal de administrador).
   2. Busca «variables de entorno» en el menú Inicio, edita `Path` y añade esa carpeta.
   3. Abre una terminal nueva, reinicia también Herd, Flock, Laragon o Apache si los usas, y comprueba `mysql --version` y `mysqldump --version`.

4. **Aplicación:** descárgala y prepara el `.env`:

   ```powershell
   git clone https://github.com/JoAnCagit/claude-task-manager.git
   cd claude-task-manager
   composer install
   Copy-Item .env.example .env
   php artisan key:generate
   ```

   Crea la base de datos (salvo que ya lo hayas hecho con Flock). Si `root` no tiene contraseña, pulsa Intro cuando la pida:

   ```powershell
   mysql -u root -p -e "CREATE DATABASE claude_task_manager CHARACTER SET utf8mb4"
   ```

   Abre `.env` con `notepad .env`, rellena `DB_USERNAME` y `DB_PASSWORD`, y termina:

   ```powershell
   php artisan migrate --seed
   php artisan storage:link
   php artisan serve
   ```

   `storage:link` no necesita permisos de administrador: en Windows crea un enlace de tipo *junction*. Abre `http://localhost:8000` y entra con el [administrador inicial](#instalación). Para usar un dominio `.test`, sustituye `php artisan serve` por un [virtual host](#virtual-host-en-windows).

5. **Skill de Claude Code:** instálala con `php artisan tasks:install-skill`. Se copia en `%USERPROFILE%\.claude\skills\tareas-pendientes`. Repítelo si cambias de versión de PHP o mueves la carpeta de la aplicación.

6. **Avisos y copias:** deja abiertas dos terminales, una con `php artisan schedule:work` y otra con `php artisan queue:work`. Para que arranquen solas al iniciar sesión, pulsa `Win+R`, escribe `shell:startup` y crea en esa carpeta el archivo `gestor-de-tareas.bat`:

   ```bat
   @echo off
   cd /d "C:\ruta\a\claude-task-manager"
   start "Programador" /min cmd /k php artisan schedule:work
   start "Cola" /min cmd /k php artisan queue:work
   ```

   La copia diaria solo se hace si el equipo está encendido a esa hora: cambia `BACKUP_TIME` si a las 2:00 suele estar apagado. Comprueba que las copias funcionan con `php artisan backup:run`.

Si prefieres, también puedes usar [WSL](https://learn.microsoft.com/windows/wsl/install) y seguir los pasos de Linux. La [guía de despliegue](doc/DESPLIEGUE.md) es para servidores Linux.

## Configuración

La configuración está en el archivo `.env`, que se crea a partir de [`.env.example`](.env.example). Estas son las variables que puede interesarte cambiar; el resto puede quedarse como está.

Después de cambiar algo, ejecuta `php artisan config:clear` y reinicia `schedule:work` y `queue:work`, que siguen con los valores anteriores hasta que se reinician.

### Aplicación

| Variable | Para qué sirve | En `.env.example` |
| --- | --- | --- |
| `APP_NAME` | Nombre que se ve en el panel y en la pestaña del navegador. También es el remitente de los correos. | `Gestor de tareas` |
| `APP_ENV` | Tipo de instalación: `local` en tu equipo o `production` en un servidor. Con `production`, todos los enlaces usan HTTPS. | `local` |
| `APP_DEBUG` | Muestra el detalle técnico de los errores. En un servidor debe ser `false`, porque ese detalle puede revelar datos internos. | `true` |
| `APP_KEY` | Clave con la que se cifran las sesiones y los datos protegidos. La crea `php artisan key:generate`. No la cambies después y guárdala en un lugar seguro: sin ella no se pueden leer los datos cifrados. | vacía |
| `APP_URL` | Dirección en la que abres la aplicación. Se usa en las capturas de las tareas y en los enlaces de los correos, así que debe coincidir con la del navegador, incluido el puerto. | `http://localhost:8000` |
| `APP_TIMEZONE` | Tu zona horaria, por ejemplo `Europe/Madrid` o `America/Mexico_City`. Decide qué día es «hoy» (y, por tanto, qué está vencido), cómo se muestran las horas y cuándo salen el resumen y las copias. | `UTC` |

La fecha de inicio, la fecha límite y «esperando desde» son solo un día, sin hora, y no cambian con la zona horaria. Las demás fechas se guardan en UTC y se convierten a `APP_TIMEZONE` al mostrarlas. No cambies `DB_TIMEZONE`: debe seguir en UTC para que esa conversión sea correcta.

### Base de datos

| Variable | Para qué sirve | En `.env.example` |
| --- | --- | --- |
| `DB_HOST`, `DB_PORT` | Equipo y puerto en los que escucha MySQL. | `127.0.0.1`, `3306` |
| `DB_DATABASE` | Nombre de la base de datos. Tienes que crearla antes de instalar. | `claude_task_manager` |
| `DB_USERNAME`, `DB_PASSWORD` | Usuario y contraseña de MySQL. Los usan la aplicación y las copias de seguridad. | vacías |

### Avisos y correo

| Variable | Para qué sirve | En `.env.example` |
| --- | --- | --- |
| `TASK_DIGEST_TIME` | Hora a la que se envía el resumen diario, en formato de 24 horas y en la zona de `APP_TIMEZONE`. | `08:00` |
| `TASK_DIGEST_UPCOMING_DAYS` | Cuántos días hacia delante mira el apartado «Próximos días» del resumen. Con `7` verías lo que vence en la semana. | `3` |
| `TASK_WAITING_ALERT_AFTER_DAYS` | Cuántos días puede estar una tarea en «Esperando» antes de incluirla en el resumen diario y destacarla en rojo en el panel. Sirve para acordarte de insistir. | `3` |
| `TASK_NOTIFICATION_CHANNELS` | Por dónde llegan los avisos: `mail` (correo) y `database` (campana del panel), separados por comas. Para no recibir correos, deja solo `database`. | `mail,database` |
| `MAIL_MAILER` | Cómo se envía el correo. Con `log` no se envía nada, solo se escribe en `storage/logs`; es útil para probar. Usa `smtp` para enviarlo de verdad. | `log` |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Datos del servidor SMTP que te da tu proveedor de correo. Solo hacen falta con `MAIL_MAILER=smtp`. | de ejemplo |
| `MAIL_FROM_ADDRESS` | Dirección que aparece como remitente. Muchos proveedores exigen que sea de tu cuenta o de tu dominio. | `hello@example.com` |

### Copias de seguridad

| Variable | Para qué sirve | En `.env.example` |
| --- | --- | --- |
| `BACKUP_PATH` | Carpeta en la que se guardan las copias. Conviene que esté en otro disco, para no perderlas junto con la base de datos. Vacía, se usa `storage/app/private/backups`. | vacía |
| `BACKUP_KEEP_DAYS` | Días que se conserva cada copia antes de borrarla. La más reciente no se borra nunca. | `14` |
| `BACKUP_TIME` | Hora de la copia diaria, en la zona de `APP_TIMEZONE`. Elige una a la que el equipo esté encendido. | `02:00` |

## Avisos

- **Resumen diario:** atrasadas, vencen hoy, próximos días y tareas esperando desde hace tiempo. Uno por organización y por usuario; si no hay nada que contar, no se envía.
- **Tarea vencida:** se revisa cada 5 minutos y se avisa una sola vez por fecha límite.

Ejecución manual: `php artisan tasks:send-digest` (con `--organization=ID` y `--dry-run`) y `php artisan tasks:notify-overdue`.

## Copias de seguridad

Las copias se hacen con `mysqldump`, van comprimidas y se comprueban al crearlas. Los comandos son los mismos en Linux, macOS y Windows (en Windows, `mysql` y `mysqldump` tienen que estar en el `PATH`).

### Desde el panel

En el menú lateral, **Configuración → Base de datos** lista todas las copias, con su fecha, su tipo (automática, manual o «antes de restaurar») y su tamaño. Desde ahí se puede:

- **Crear copia ahora:** hace una copia y la comprueba.
- **Subir copia:** añade a la lista una copia descargada de esta u otra instalación (`.sql.gz` con MySQL, `.sqlite.gz` con SQLite). Se comprueba al subirla y aparece como «Subida», con la fecha de su nombre original. No se restaura sola. El tamaño máximo lo marcan `upload_max_filesize` y `post_max_size` de PHP.
- **Verificar:** carga la copia en una base temporal y muestra cuántas organizaciones, proyectos y tareas tiene, sin tocar los datos actuales.
- **Descargar:** baja el archivo para guardarlo en otro disco o en la nube.
- **Restaurar:** igual que `backup:restore`, comprueba la copia y antes guarda una copia del estado actual para poder deshacerlo.
- **Eliminar:** borra el archivo de la copia.

Por seguridad, solo se aceptan copias tal como las genera `mysqldump`: si un archivo `.sql` trae comandos del cliente `mysql` (`\!`, `system`, `source`, `tee`…), que podrían ejecutar programas o leer archivos del servidor, se rechaza. Además, al restaurar, el cliente `mysql` se lanza con esos comandos desactivados si su versión lo permite.

Las copias incluyen todas las organizaciones, no solo la que esté abierta. Las manuales también se borran pasados los días de `BACKUP_KEEP_DAYS`: descarga las que quieras conservar.

### Dónde se guardan

Por defecto, dentro de la carpeta de la aplicación, en `storage/app/private/backups/`:

| Sistema | Ruta de ejemplo |
| --- | --- |
| Linux | `/home/tu-usuario/claude-task-manager/storage/app/private/backups/` |
| macOS | `/Users/tu-usuario/claude-task-manager/storage/app/private/backups/` |
| Windows | `C:\Users\tu-usuario\claude-task-manager\storage\app\private\backups\` |

- **Nombre de cada copia:** `claude-task-manager-AAAAMMDD-HHMMSS.sql.gz`, con la fecha y la hora en UTC.
- **Otra carpeta:** cámbiala con `BACKUP_PATH` en `.env`, por ejemplo `BACKUP_PATH=/mnt/externo/copias` o `BACKUP_PATH=D:\Copias\tareas`.
- **Guarda una copia fuera del equipo.** Si las copias están en el mismo disco que la base de datos, no te protegen si se estropea el disco. Llévalas de vez en cuando a otro disco o a la nube.
- **Guarda también el archivo `.env`.** No va en las copias, y su `APP_KEY` hace falta para leer los datos cifrados.

**Permisos en Linux y macOS:** las copias las pueden leer su dueño y el grupo de la carpeta, y nadie más. Si el programador y el servidor web usan usuarios distintos, los dos necesitan acceso a la carpeta. Si se creó con una versión anterior y aparece «Permission denied», dáselo así (cambia `www-data` si tu servidor web usa otro usuario):

```bash
sudo setfacl -R -m u:$USER:rwX,u:www-data:rwX,m::rwX storage/app/private/backups
```

### Hacer una copia

**Automática:** cada día a las 2:00 en la zona horaria de `APP_TIMEZONE` (se cambia con `BACKUP_TIME`). Solo se hace si el programador está en marcha (`php artisan schedule:work`, o el servicio en producción). Al terminar borra las copias de más de 14 días (`BACKUP_KEEP_DAYS`), pero conserva siempre la más reciente.

**A mano:**

```bash
php artisan backup:run
```

### Comprobar una copia

```bash
php artisan backup:verify                 # comprueba la más reciente
php artisan backup:verify --full          # además, la restaura en una base temporal y cuenta registros
php artisan backup:verify <archivo>       # comprueba una copia concreta
```

`--full` crea y borra una base temporal llamada `<tu_base>_restore_test`, así que el usuario de MySQL necesita permiso para crearla. Se ejecuta sola cada domingo a las 3:30.

### Restaurar

La restauración **reemplaza todos los datos actuales** con los de la copia.

```bash
php artisan backup:restore                # restaura la copia más reciente
php artisan backup:restore <archivo>      # restaura una copia concreta
php artisan optimize:clear
```

Por ejemplo: `php artisan backup:restore storage/app/private/backups/claude-task-manager-20261201-020000.sql.gz`. En Windows la ruta puede escribirse con `\` o con `/`.

Antes de restaurar, el comando:

1. **Comprueba la copia.** Si no es válida, no toca nada.
2. **Pide confirmación.** Con `--force` no la pide, para usarlo en scripts.
3. **Guarda una copia del estado actual** con el nombre `claude-task-manager-AAAAMMDD-HHMMSS-antes-de-restaurar.sql.gz` y muestra el comando para deshacer la restauración.

Si la base de datos actual está dañada y no se puede copiar, el comando lo avisa y no restaura. En ese caso, repítelo con `--sin-copia`.

En producción, conviene poner antes la aplicación en mantenimiento (`php artisan down`, y `php artisan up` al terminar). La [guía de despliegue](doc/DESPLIEGUE.md#restaurar-una-copia) explica también cómo restaurar en un servidor nuevo.

## Despliegue

La guía de producción (Nginx con HTTPS, servicios systemd para la cola y el programador, actualizaciones, base de datos y conexión del Claude Code de cada persona) está en [`doc/DESPLIEGUE.md`](doc/DESPLIEGUE.md).

## Documentación

- [`doc/FLUJO_DE_USO.md`](doc/FLUJO_DE_USO.md): guía corta de uso.
- [`doc/DER.md`](doc/DER.md): modelo de datos y reglas del esquema.

## Desarrollo

Esta sección es solo para quien quiera modificar el código de la aplicación; para usarla no hace falta. Antes de dar por terminado un cambio, ejecuta:

```bash
php artisan test        # pruebas automáticas: comprueban que nada se ha roto
php vendor/bin/pint     # da al código PHP el formato del proyecto (modifica los archivos)
```

Las pruebas usan una base de datos SQLite temporal en memoria, así que no tocan tus tareas. Necesitan la extensión `pdo_sqlite` de PHP.

**Si cambias el diseño de una vista:** escribe los estilos en el propio HTML (`style="..."`) en lugar de usar clases de Tailwind. El panel carga el CSS ya compilado de Filament, que solo contiene las clases que usa Filament; cualquier otra clase de Tailwind no tendría ningún efecto.

## Cómo contribuir

Las propuestas de cambio se envían con un *pull request*. Nadie puede subir cambios directamente a `main`: el responsable del proyecto revisa cada propuesta y decide si la incorpora.

1. Haz un *fork* del repositorio en GitHub (botón **Fork**) y descarga tu copia:

   ```bash
   git clone https://github.com/TU-USUARIO/claude-task-manager.git
   cd claude-task-manager
   ```

2. Crea una rama para tu cambio:

   ```bash
   git switch -c mi-cambio
   ```

3. Haz el cambio y ejecuta las pruebas y el formato, como se explica en [Desarrollo](#desarrollo).
4. Haz commit, sube la rama a tu *fork* con `git push -u origin mi-cambio` y abre un *pull request* hacia `main`. Explica qué cambia, por qué y cómo probarlo.

Para un cambio grande, abre antes una [incidencia](https://github.com/JoAnCagit/claude-task-manager/issues) y coméntalo, así no trabajas en algo que quizá no encaje. No incluyas contraseñas, tokens ni tu archivo `.env`.

## Licencia

[MIT](LICENSE)
