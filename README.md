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
- **Copias de seguridad** diarias de la base de datos, verificadas y con restauración.

La interfaz está en español.

## Cómo funciona con Claude Code

El proyecto incluye la skill `tareas-pendientes` para [Claude Code](https://claude.com/claude-code). Una vez instalada, desde el repositorio de cualquier proyecto:

```text
/tareas-pendientes
```

Claude identifica el proyecto por el nombre de la carpeta del repositorio, lista sus tareas abiertas y prepara el plan. Con tu aprobación, resuelve cada tarea, hace su commit y la marca como resuelta en el gestor, con la causa y la solución.

La skill consulta directamente la base de datos MySQL de esta aplicación, así que necesita `bash` y el cliente `mysql` en el equipo donde trabajas con Claude Code.

1. **Instálala** desde la carpeta de esta aplicación (vuelve a ejecutarlo para actualizarla):

   ```bash
   php artisan tasks:install-skill
   ```

   Se copia en `~/.claude/skills/tareas-pendientes` y apunta a esta instalación y a la base de datos de su `.env`.

2. **Asocia cada proyecto a su repositorio:** en *Proyectos → Editar*, rellena «Carpeta del código» con el nombre de la carpeta del repositorio. Si falta, Claude te propone el proyecto y la guarda cuando lo confirmas.

3. **Úsala** con `/tareas-pendientes` dentro del repositorio del proyecto.

También puedes marcar una tarea como resuelta desde la terminal:

```bash
php artisan tasks:resolve <id> "Qué se hizo" --causa="Qué lo provocaba"
```

El original de la skill está en [`resources/claude/skills/tareas-pendientes/`](resources/claude/skills/tareas-pendientes/): los cambios se hacen allí y se reinstala.

## Requisitos

- PHP 8.3 o superior y Composer
- MySQL 8 o MariaDB
- `bash` y el cliente `mysql`, para la skill de Claude Code

## Instalación

```bash
git clone https://github.com/JoAnCagit/claude-task-manager.git
cd claude-task-manager
composer install
cp .env.example .env
php artisan key:generate
```

Crea una base de datos MySQL y completa en `.env`:

- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `ADMIN_EMAIL` y `ADMIN_PASSWORD`: el usuario administrador inicial. Usa una contraseña robusta.

Crea el esquema, el administrador y unas organizaciones de ejemplo, y enlaza el almacenamiento público (para las capturas de las tareas):

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Abre `http://localhost:8000` y entra con el administrador. El seeder se puede repetir: no duplica datos ni crea proyectos ni tareas.

Para los avisos y las copias programadas, deja en marcha también el programador y la cola:

```bash
php artisan schedule:work
php artisan queue:work
```

## Configuración

Las variables están en [`.env.example`](.env.example). Las más importantes:

| Variable | Para qué | Por defecto |
| --- | --- | --- |
| `APP_NAME` | Nombre que se muestra en el panel y en el navegador | `Gestor de tareas` |
| `APP_TIMEZONE` | Zona horaria en la que se muestran las fechas y se programan los avisos | `UTC` |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Administrador que crea el seeder | — |
| `TASK_DIGEST_TIME` | Hora del resumen diario | `08:00` |
| `TASK_DIGEST_UPCOMING_DAYS` | Días hacia delante que incluye el resumen | `3` |
| `TASK_WAITING_ALERT_AFTER_DAYS` | Días esperando a partir de los que se avisa | `3` |
| `TASK_NOTIFICATION_CHANNELS` | Canales de aviso | `mail,database` |
| `MAIL_*` | Envío de correo (con `log` solo se escribe en el log) | `log` |
| `BACKUP_PATH`, `BACKUP_KEEP_DAYS`, `BACKUP_TIME` | Copias de seguridad | `storage/app/private/backups`, `14`, `02:00` |

Las fechas se guardan en UTC y se muestran en la zona horaria de `APP_TIMEZONE` (por ejemplo `Europe/Madrid` o `America/Mexico_City`). Las horas del resumen y de las copias se interpretan en esa zona.

## Avisos

- **Resumen diario:** atrasadas, vencen hoy, próximos días y tareas esperando desde hace tiempo. Uno por organización y por usuario; si no hay nada que contar, no se envía.
- **Tarea vencida:** se revisa cada 5 minutos y se avisa una sola vez por fecha límite.

Ejecución manual: `php artisan tasks:send-digest` (con `--organization=ID` y `--dry-run`) y `php artisan tasks:notify-overdue`.

## Copias de seguridad

- `php artisan backup:run`: copia comprimida de la base de datos (`mysqldump`), verificada, con borrado de las antiguas. Se programa a diario.
- `php artisan backup:verify [archivo] [--full]`: comprueba una copia; con `--full` la restaura en una base temporal y cuenta registros. Se programa cada semana.
- `php artisan backup:restore [archivo] [--force]`: restaura una copia sobre la base actual. Es destructivo y pide confirmación.

## Despliegue

La guía de producción (Nginx con HTTPS, servicios systemd para la cola y el programador, actualizaciones y base de datos) está en [`doc/DESPLIEGUE.md`](doc/DESPLIEGUE.md).

## Documentación

- [`doc/FLUJO_DE_USO.md`](doc/FLUJO_DE_USO.md): guía corta de uso.
- [`doc/DER.md`](doc/DER.md): modelo de datos y reglas del esquema.

## Desarrollo

```bash
php artisan test
vendor/bin/pint
```

Los estilos de las vistas personalizadas van en línea, porque el CSS compilado de Filament no incluye las clases de Tailwind que él no usa.

## Licencia

[MIT](LICENSE)
