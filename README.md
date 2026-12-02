# Centro de Control de Proyectos y Tareas

Aplicación personal para organizar proyectos, personas y tareas por organización. Usa Laravel 13, Filament 4, PHP 8.3 o superior y MySQL.

## Instalación local

1. Instala dependencias y prepara el entorno:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

2. Crea una base de datos MySQL y configura en `.env` `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`.

3. Configura el correo y la contraseña inicial del administrador en `ADMIN_EMAIL` y `ADMIN_PASSWORD`. Usa una contraseña robusta; las credenciales se guardan en `.env`, nunca en el repositorio.

4. Crea el esquema y carga los datos de ejemplo:

   ```bash
   php artisan migrate --seed
   ```

   El seeder es repetible: crea el administrador (`ADMIN_EMAIL` / `ADMIN_PASSWORD` del `.env`) y las tres organizaciones, sin proyectos ni tareas.

5. Inicia el servidor:

   ```bash
   php artisan serve
   ```

   Abre `http://localhost:8000`. La página principal conduce al panel, donde podrás entrar con el administrador y elegir una organización.

   En el panel, «Configuración → Organizaciones» permite crear organizaciones y editar su nombre y color. El usuario actual queda asociado automáticamente a las organizaciones que cree.

## Desarrollo y pruebas

```bash
php artisan test
vendor/bin/pint
```

La aplicación usa español y presenta las fechas en `America/Havana`; las fechas con hora se almacenan en UTC. El aislamiento entre organizaciones se valida en los recursos de Filament y en los modelos.

## Configuración

Las variables principales están documentadas en `.env.example`: conexión MySQL y su zona de sesión UTC, idioma, datos iniciales del administrador, días de espera que disparan aviso (`TASK_WAITING_ALERT_AFTER_DAYS`). No subas el archivo `.env` ni sus credenciales al control de versiones.

## Avisos (fase 5)

- **Resumen diario** a las 8:00 (hora de Cuba, `TASK_DIGEST_TIME`): atrasadas, vencen hoy, próximos 3 días (`TASK_DIGEST_UPCOMING_DAYS`) y tareas esperando desde hace tiempo. Es un aviso por organización y por usuario; si no hay nada que mostrar, no se envía.
- **Aviso inmediato** de tareas que pasan a vencidas (se revisa cada 5 minutos, una sola vez por fecha límite).
- **Canales:** correo y notificaciones del panel (campana). Se configuran en `TASK_NOTIFICATION_CHANNELS`; se pueden añadir otros canales de Laravel (Telegram, etc.). Configura `MAIL_*` en `.env` (por defecto `MAIL_MAILER=log` solo escribe el correo en el log).
- **Ejecución manual:** `php artisan tasks:send-digest` (opciones `--organization=ID` y `--dry-run`) y `php artisan tasks:notify-overdue`.
- **Programador y cola:** los avisos se envían por cola. Para desarrollo: `php artisan schedule:work` y `php artisan queue:work` (en producción, como servicios; ver `doc/DESPLIEGUE.md`).

Las copias de seguridad y el despliegue se describen en la sección siguiente.

## Cómo se usa

Una sola idea: **qué tengo pendiente, qué está resuelto y de qué o de quién dependo**. Guía corta en [`doc/FLUJO_DE_USO.md`](doc/FLUJO_DE_USO.md).

- **Crear tareas:** botón «Crear tarea» en Tareas, o `Alt+N` desde cualquier página (título, proyecto, fecha).
- **Estados:** Pendiente, En curso, Esperando y Resuelta. En «Esperando» se escribe a quién o a qué se espera; todo lo demás va en la *Descripción*. Al resolverla se apuntan la *Causa del problema* y la *Solución*.
- **Hoy:** atrasadas, vencen hoy, próximos 7 días y lo que lleva esperando días.
- **Tablero:** arrastra tarjetas entre columnas (en móvil, menú «Mover a…»).
- **Proyectos:** pendientes, atrasadas y resueltas, y el detalle con sus tareas por estado.

## Tareas desde Claude Code

La skill «tareas-pendientes» permite que Claude Code, desde el repositorio de cualquier proyecto, lea sus tareas abiertas, prepare un plan para resolverlas y, tarea a tarea y con tu aprobación, las implemente, haga su commit y las marque como resueltas.

1. Instálala desde esta aplicación (vuelve a ejecutarlo para actualizarla cuando cambie):

   ```bash
   php artisan tasks:install-skill
   ```

   Se copia en `~/.claude/skills/tareas-pendientes`, apuntando a esta copia de la aplicación y a la base de datos de su `.env`. Necesita `bash` y el cliente `mysql`.

2. En cada proyecto, rellena «Carpeta del código» con el nombre de la carpeta de su repositorio (en tu equipo). Si falta, Claude te propone el proyecto y la guarda al confirmarlo.

3. En Claude Code, dentro del repositorio del proyecto: `/tareas-pendientes`.

El original de la skill está en `resources/claude/skills/tareas-pendientes/`; los cambios se hacen allí y se reinstala.

## Despliegue y copias de seguridad (fase 8)

La guía completa está en [`doc/DESPLIEGUE.md`](doc/DESPLIEGUE.md) (Nginx con HTTPS, servicios systemd para la cola y el programador, actualización y base de datos).

- `php artisan backup:run`: copia comprimida de la base de datos (MySQL con `mysqldump`; SQLite en desarrollo), verificada y con borrado de copias antiguas. Se programa a diario a las 2:00 (hora de Cuba).
- `php artisan backup:verify [archivo] [--full]`: comprueba una copia; con `--full` la restaura en una base temporal y cuenta registros (semanal, domingos 3:30).
- `php artisan backup:restore [archivo] [--force]`: restaura una copia sobre la base actual (destructivo; pide confirmación).
- Variables: `BACKUP_PATH`, `BACKUP_KEEP_DAYS`, `BACKUP_TIME`.

## Otros

- **Modelo de datos**: el diagrama entidad-relación y las reglas del esquema están en [`doc/DER.md`](doc/DER.md).
- **Usuarios globales**: no pertenecen a ninguna organización ni tienen roles; todos atienden todas las organizaciones activas.
- Los estilos propios de las vistas personalizadas van en línea: el CSS compilado de Filament no incluye clases de Tailwind que él no use.
- **Organizaciones** («Configuración → Organizaciones»): lista todas las organizaciones (activas e inactivas), no solo la seleccionada. Permite crear, editar (nombre, color, activa) y abrir otra organización. Solo muestra datos de la propia organización, nunca sus tareas.
