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
- **Estados:** Pendiente → En curso → Esperando → Resuelta → Implementada. En «Esperando» se indica de quién o de qué depende y se cuentan los días de espera. Al resolver se registran la *causa del problema* y la *solución*.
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
- En la base de datos solo escribe dos cosas: la resolución de las tareas que apruebas y la carpeta de un proyecto cuando se la confirmas.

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

## Requisitos

- PHP 8.3 o superior y Composer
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

### Instalación en Windows

Los comandos de arriba son los mismos en PowerShell. Solo cambia cómo se preparan PHP, MySQL y la skill:

1. **PHP y Composer:** instálalos con el instalador oficial de Laravel, desde PowerShell:

   ```powershell
   Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
   ```

   Cierra y vuelve a abrir la terminal después. También sirven [Laravel Herd](https://herd.laravel.com/windows) o Laragon, si ya los usas.

2. **MySQL:** instala [MySQL Community Server](https://dev.mysql.com/downloads/installer/) y añade su carpeta `bin` al `PATH` de Windows (por ejemplo `C:\Program Files\MySQL\MySQL Server 8.4\bin`). Así `mysql` y `mysqldump` funcionan desde cualquier terminal: los usan las copias de seguridad. Compruébalo con `mysql --version`.

3. **Instalación:** sigue los pasos de arriba en PowerShell. `php artisan storage:link` no necesita permisos de administrador: en Windows crea un enlace de tipo *junction*.

4. **Skill de Claude Code:** Claude Code en Windows necesita [Git for Windows](https://git-scm.com/downloads/win), que trae Git Bash, y la skill se ejecuta con él. Instálala desde PowerShell con `php artisan tasks:install-skill`: se copia en `%USERPROFILE%\.claude\skills\tareas-pendientes`. El resto funciona igual.

5. **Avisos y copias:** deja abiertas dos terminales con `php artisan schedule:work` y `php artisan queue:work`. La [guía de despliegue](doc/DESPLIEGUE.md) es para servidores Linux.

Si prefieres, también puedes usar [WSL](https://learn.microsoft.com/windows/wsl/install) y seguir los pasos de Linux.

## Configuración

Las variables están en [`.env.example`](.env.example). Las más importantes:

| Variable | Para qué | Por defecto |
| --- | --- | --- |
| `APP_NAME` | Nombre que se muestra en el panel y en el navegador | `Gestor de tareas` |
| `APP_TIMEZONE` | Zona horaria en la que se muestran las fechas y se programan los avisos | `UTC` |
| `TASK_DIGEST_TIME` | Hora del resumen diario | `08:00` |
| `TASK_DIGEST_UPCOMING_DAYS` | Días hacia delante que incluye el resumen | `3` |
| `TASK_WAITING_ALERT_AFTER_DAYS` | Días esperando a partir de los que se avisa | `3` |
| `TASK_NOTIFICATION_CHANNELS` | Canales de aviso | `mail,database` |
| `MAIL_*` | Envío de correo (con `log` solo se escribe en el log) | `log` |
| `BACKUP_PATH`, `BACKUP_KEEP_DAYS`, `BACKUP_TIME` | Copias de seguridad | `storage/app/private/backups`, `14`, `02:00` |

La fecha de inicio, la fecha límite y «esperando desde» son solo un día, sin hora, y no cambian con la zona horaria. Las demás fechas se guardan en UTC y se muestran en la zona horaria de `APP_TIMEZONE` (por ejemplo `Europe/Madrid` o `America/Mexico_City`). Las horas del resumen y de las copias se interpretan en esa zona.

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

```bash
php artisan test
php vendor/bin/pint
```

Los estilos de las vistas personalizadas van en línea, porque el CSS compilado de Filament no incluye las clases de Tailwind que él no usa.

## Licencia

[MIT](LICENSE)
