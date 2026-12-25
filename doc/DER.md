# Modelo de datos (DER)

![Diagrama entidad-relación](der.png)

La fuente del diagrama está en [`der.mmd`](der.mmd) (Mermaid). Si cambia el esquema, actualiza ese archivo y vuelve a generar `der.png`.

## Tablas

| Dominio | Tablas |
|---|---|
| Negocio | `organizations`, `projects`, `tasks` |
| Usuarios | `users`, `sessions`, `api_tokens` |
| Infraestructura | `notifications`, `jobs`, `failed_jobs`, `cache`, `cache_locks` |

## Reglas del esquema

- **Usuarios globales.** Un usuario no pertenece a ninguna organización y no tiene roles: atiende todas las organizaciones **activas**. Por eso no hay tabla pivote entre usuarios y organizaciones.
- **Organización como tenant.** Filament separa los datos por organización. `projects` y `tasks` tienen `organization_id`.
- **`tasks.organization_id` es una desnormalización intencionada.** Se podría deducir del proyecto, pero se mantiene por dos motivos:
  - Filament filtra y asigna el tenant a través de esa columna (relación `BelongsTo`).
  - Las consultas del tablero, los widgets y los avisos filtran por organización sin pasar por `projects`, usando índices compuestos.
- **Coherencia tarea-proyecto.** La FK compuesta `tasks(project_id, organization_id)` → `projects(id, organization_id)` impide en la base de datos que una tarea apunte a un proyecto de otra organización. Por eso `projects` tiene el índice único `(id, organization_id)`.
- **Nombre de usuario único.** El inicio de sesión acepta el correo o el nombre de usuario, por eso `users.name` tiene índice único, igual que `users.email`.
- **Notificaciones de un usuario.** `notifications` es polimórfica (`notifiable_type`, `notifiable_id`) y no tiene FK hacia `users`: al eliminar un usuario, el modelo `User` borra sus notificaciones.
- **Borrado lógico.** `organizations`, `projects` y `tasks` usan `deleted_at`. El borrado físico se propaga en cascada: organización → proyectos → tareas.

## Campos con valores fijos (enums de PHP)

| Campo | Valores | Por defecto |
|---|---|---|
| `projects.estado` | `activo`, `en pausa`, `cerrado` | `activo` |
| `tasks.tipo` | `funcionalidad`, `correccion`, `refactorizacion`, `rendimiento`, `estilo`, `pruebas`, `documentacion`, `mantenimiento` (tipos de commit de git: feat, fix, refactor, perf, style, test, docs, chore) | `funcionalidad` (las tareas anteriores al campo quedan en `null`) |
| `tasks.prioridad` | `baja`, `normal`, `alta` | `normal` |
| `tasks.estado` | `pendiente`, `en curso`, `esperando`, `resuelta` (hecha, sin aplicar en producción), `implementada` (ya en producción) | `pendiente` |

## Identificador de sincronización (`uuid`)

`organizations`, `projects` y `tasks` tienen una columna `uuid` única, que identifica el registro entre instalaciones (los `id` autoincrementales no coinciden entre equipos). Se genera al crear el registro; la migración rellena los existentes y la exportación completa los que falten (p. ej. los creados por el seeder, que no dispara eventos). La clave primaria sigue siendo `id`.

La página «Sincronizar tareas» (`TaskSync`) exporta e importa proyectos, con sus tareas, de la organización activa en un archivo JSON:

- Se exporta por proyectos (los que se elijan) y, opcionalmente, solo lo modificado desde una fecha. Se importa siempre en la organización activa.
- Un proyecto se busca primero en la organización activa, por `uuid` y si no por nombre (sin distinguir mayúsculas), y en ese caso adopta el `uuid` del archivo. Si solo existe en otra organización activa, no se importa y se avisa de en cuál está. Si no existe en ninguna, se crea en la activa. Las tareas se reconocen solo por `uuid`.
- Si no existe, se crea. Si existe, se actualiza solo cuando el `updated_at` del archivo es posterior al local. Nunca se borra ni se restaura nada eliminado en la instalación que importa.
- Al importar se conservan `created_at` y `updated_at` del archivo, y no se ejecuta `TaskObserver`: los campos automáticos vienen ya calculados del origen. `vencida_avisada_en` y `imagenes` no viajan en el archivo.

## Código de proyecto y número de tarea

Cada proyecto tiene un `codigo` obligatorio y único (2 a 6 letras o números en mayúsculas, empezando por letra; p. ej. `GES`). Cada tarea recibe un `numero` consecutivo dentro de su proyecto, único por `(project_id, numero)`. Juntos forman el identificador legible de la tarea: `GES-12`, que es el que se muestra y se usa al pedirle a Claude que la resuelva.

- El número lo reserva `projects.contador_tareas`, que solo sube: aunque se borre una tarea, su número no se reutiliza. Lo asigna `TaskObserver` al crear la tarea.
- Si no se indica código al crear un proyecto, se propone uno a partir de su nombre (`Gestor de tareas` → `GES`; si está tomado, `GES2`). Cambiar el código de un proyecto cambia el identificador de todas sus tareas.
- En la sincronización, el `uuid` sigue siendo la clave. Un proyecto nuevo adopta el código del archivo si está libre (si no, se propone otro) y las tareas nuevas reciben el siguiente número local, porque otra instalación pudo dar el mismo número a otra tarea.
- La migración dio código a los proyectos existentes y numeró sus tareas por orden de creación.

## Carpeta del código de `projects`

`carpeta` (opcional, con índice) es el nombre de la carpeta del repositorio del proyecto en el equipo, sin la ruta: el formulario se queda solo con el último segmento si se pega una ruta completa. La skill `tareas-pendientes` la usa para saber de qué proyecto son las tareas del repositorio donde se trabaja. Varios proyectos pueden compartir carpeta.

## Cambio obligatorio de contraseña en `users`

`must_change_password` (por defecto `false`) obliga al usuario a cambiar su contraseña antes de usar el panel: el middleware `EnsurePasswordIsChanged` lo lleva a la página de cambio hasta que lo haga, y al guardar la nueva contraseña se pone a `false`. El seeder crea el administrador inicial con la contraseña provisional y esta marca a `true`.

## Accesos de Claude Code (`api_tokens`)

Con la aplicación en un servidor, el Claude Code de cada persona usa la API con un token personal. Cada fila es un acceso de un usuario, normalmente uno por equipo (`nombre`).

- Solo se guarda `token_hash` (SHA-256, único): el token se muestra una vez, al crearlo, y no se puede recuperar.
- `ultimo_uso_en` se actualiza como mucho una vez por minuto.
- Revocar un acceso borra su fila. Al eliminar un usuario se borran los suyos en cascada, y al restablecerle la contraseña desde «Usuarios», también.
- Da acceso a lo mismo que el panel: los proyectos y tareas de las organizaciones activas. Con `must_change_password` a `true`, la API responde 403.

## Fecha de inicio de `tasks`

`fecha_inicio` (solo fecha, hora local) es el día en que se pidió o se decidió hacer la tarea. Se elige en el formulario, por defecto hoy y nunca en el futuro; si no llega, `TaskObserver` pone hoy. De ella sale la antigüedad (`Task::ageDays()`): días hasta hoy, o hasta `resuelta_en` si ya está resuelta. Las tareas anteriores a este campo tomaron la fecha local de su `created_at`.

## Fecha límite de `tasks`

`fecha_limite` es solo un día, sin hora: se guarda tal cual y no depende de la zona horaria (`App\Casts\LocalDate`). La tarea vence al terminar ese día, así que la que vence hoy todavía no está vencida.

## Campos automáticos de `tasks`

`TaskObserver` rellena estos campos; no se editan a mano:

- `esperando_desde` (solo fecha): se fija al pasar a «esperando» y se borra, junto con `esperando_a`, al salir de ese estado. Si el estado es «esperando», `esperando_a` es obligatorio. `esperando_a` es texto largo y admite saltos de línea, para cuando se espera una lista de cosas (una por línea); donde se muestra en una sola línea, `Task::waitingForSummary()` la une con comas.
- `resuelta_en`: se fija al resolver la tarea (pasar a «resuelta» o directamente a «implementada») y se borra si se reabre. Pasar de «resuelta» a «implementada» lo conserva.
- `implementada_en`: se fija al pasar a «implementada» y se borra al salir de ese estado.
- `vencida_avisada_en`: la marca `tasks:notify-overdue` para avisar una sola vez de cada tarea vencida. Se borra si cambia `fecha_limite`.

## Índices de `tasks`

| Índice | Uso |
|---|---|
| `(organization_id, estado, fecha_limite)` | Vencidas, hoy, próximas y tablero |
| `(organization_id, estado, esperando_desde)` | Tareas que llevan demasiado tiempo esperando |
| `(organization_id, estado, resuelta_en)` | Columna «Resueltas» del tablero (últimos días) |
| `(organization_id, estado, implementada_en)` | Columna «Implementadas» del tablero (últimos días) |
| `(project_id, organization_id)` | FK compuesta y tareas por proyecto |
