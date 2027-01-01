# Modelo de datos (DER)

```mermaid
---
title: Gestor de tareas — Diagrama Entidad-Relación
---
erDiagram
    organizations ||--o{ projects : "tiene"
    organizations ||--o{ tasks : "agrupa"
    projects ||--o{ tasks : "contiene"
    users ||--o{ notifications : "recibe"
    users |o--o{ sessions : "inicia"
    users ||--o{ api_tokens : "conecta"
    users |o--o{ tasks : "resuelve"

    organizations {
        bigint id PK
        uuid uuid UK "null, identificador para sincronizar"
        varchar nombre
        varchar color "7, default #6366F1"
        boolean activa "default true"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "soft delete"
    }

    projects {
        bigint id PK
        uuid uuid UK "null, identificador para sincronizar"
        varchar codigo UK "6, prefijo del identificador de sus tareas (GES)"
        bigint organization_id FK "UK(id, organization_id)"
        varchar nombre
        varchar carpeta "null, index: carpeta del repositorio"
        text descripcion "null"
        varchar estado "activo | en pausa | cerrado"
        int contador_tareas "default 0, ultimo numero de tarea entregado"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "soft delete"
    }

    tasks {
        bigint id PK
        uuid uuid UK "null, identificador para sincronizar"
        bigint organization_id FK "tenant"
        bigint project_id FK "FK(project_id, organization_id)"
        int numero "null, consecutivo dentro del proyecto, UK(project_id, numero)"
        varchar titulo
        varchar tipo "null | funcionalidad | correccion | refactorizacion | ..."
        date fecha_inicio "dia en que se indico hacerla"
        varchar prioridad "baja | normal | alta"
        varchar estado "pendiente | en curso | esperando | resuelta | implementada"
        date fecha_limite "null, vence al terminar el dia"
        text esperando_a "null"
        date esperando_desde "null"
        timestamp resuelta_en "null"
        bigint resuelta_por FK "null, usuario que la resolvio"
        varchar resuelta_por_nombre "null, quien la resolvio si no es usuario de aqui"
        timestamp implementada_en "null"
        timestamp vencida_avisada_en "null"
        text descripcion "null"
        text causa "null"
        text solucion "null"
        json imagenes "null, rutas de las capturas"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "soft delete"
    }

    users {
        bigint id PK
        varchar name UK
        varchar email UK
        varchar password
        boolean must_change_password "default false"
        varchar remember_token "null"
        timestamp created_at
        timestamp updated_at
    }

    notifications {
        uuid id PK
        varchar type
        varchar notifiable_type "polimórfica, sin FK"
        bigint notifiable_id
        text data
        timestamp read_at "null"
        timestamp created_at
        timestamp updated_at
    }

    api_tokens {
        bigint id PK
        bigint user_id FK
        varchar nombre "equipo desde el que se usa"
        char token_hash UK "64, SHA-256 del token"
        timestamp ultimo_uso_en "null"
        timestamp created_at
        timestamp updated_at
    }

    sessions {
        varchar id PK
        bigint user_id "null, index, sin FK"
        varchar ip_address "null"
        text user_agent "null"
        longtext payload
        int last_activity "index"
    }
```

El diagrama está escrito en [Mermaid](https://mermaid.js.org) y GitHub lo dibuja al abrir este archivo.

**Cómo leerlo:** `PK` es la clave primaria, `FK` una clave foránea y `UK` un valor único. Entre comillas van el tamaño, el valor por defecto y si admite `null`; lo que no lo indica es obligatorio, salvo `created_at`, `updated_at` y `deleted_at`, que también admiten `null`. `||--o{` significa «uno a ninguno o varios», y `|o--o{`, que el lado del uno es opcional (una sesión puede no tener usuario, y una tarea, no tener quién la resolvió). El diagrama no incluye las tablas internas de Laravel.

## Tablas

| Tabla | Qué guarda |
|---|---|
| `organizations` | Empresas o clientes que separan el trabajo. `color` pinta la barra superior del panel; con `activa` a `false`, la organización y sus datos dejan de estar accesibles en el panel y en la API, sin borrarse |
| `projects` | Proyectos de una organización |
| `tasks` | Tareas de un proyecto |
| `users` | Personas que entran en el panel |
| `api_tokens` | Accesos del Claude Code de cada persona a la API |
| `sessions` | Sesiones abiertas en el navegador |
| `notifications` | Avisos de la campana del panel. `data` es el contenido en JSON y `read_at`, cuándo se leyó |
| `jobs`, `failed_jobs` | Cola de Laravel: envíos pendientes y los que fallaron |
| `cache`, `cache_locks` | Caché de Laravel y sus bloqueos |
| `migrations` | Migraciones ya ejecutadas |

## Reglas del esquema

- **Usuarios globales.** Un usuario no pertenece a ninguna organización y no tiene roles: atiende todas las organizaciones **activas**. Por eso no hay tabla pivote entre usuarios y organizaciones.
- **Organización como tenant.** Filament separa los datos por organización. `projects` y `tasks` tienen `organization_id`.
- **`tasks.organization_id` es una desnormalización intencionada.** Se podría deducir del proyecto, pero se mantiene por dos motivos:
  - Filament filtra y asigna el tenant a través de esa columna (relación `BelongsTo`).
  - Las consultas del tablero, los widgets y los avisos filtran por organización sin pasar por `projects`, usando índices compuestos.
- **Coherencia tarea-proyecto.** La FK compuesta `tasks(project_id, organization_id)` → `projects(id, organization_id)` impide en la base de datos que una tarea apunte a un proyecto de otra organización. Por eso `projects` tiene el índice único `(id, organization_id)`.
- **Nombre de usuario único.** El inicio de sesión acepta el correo o el nombre de usuario, por eso `users.name` tiene índice único, igual que `users.email`.
- **Notificaciones de un usuario.** `notifications` es polimórfica (`notifiable_type`, `notifiable_id`) y no tiene FK hacia `users`: al eliminar un usuario, el modelo `User` borra sus notificaciones.
- **Borrado lógico.** `organizations`, `projects` y `tasks` usan `deleted_at`: el registro se oculta y se puede restaurar. No se propaga: al eliminar un proyecto, sus tareas conservan `deleted_at` a `null`. Un proyecto eliminado sigue ocupando su `codigo`.
- **Borrado definitivo.** Se propaga en cascada por las claves foráneas: organización → proyectos → tareas, y usuario → `api_tokens`. Las tareas que resolvió un usuario eliminado se conservan, con `resuelta_por` a `null` y su nombre en `resuelta_por_nombre`. Los usuarios no tienen borrado lógico.
- **Sesiones sin FK.** `sessions.user_id` es solo un índice, como en la tabla estándar de Laravel.

## Fechas y horas

- **Instantes** (`timestamp`: `created_at`, `updated_at`, `resuelta_en`, `implementada_en`, `vencida_avisada_en`, `ultimo_uso_en`): se guardan en UTC y se convierten a `APP_TIMEZONE` al leerlos (`App\Casts\UtcDateTime`). La conexión también trabaja en UTC (`DB_TIMEZONE`).
- **Días** (`date`: `fecha_inicio`, `fecha_limite`, `esperando_desde`): no tienen hora y no se convierten. «Hoy» es el día en `APP_TIMEZONE`.

## Campos con valores fijos (enums de PHP)

En la base de datos son `varchar`, sin restricción: los valores los controlan los enums de `app/Enums`. Al escribir con SQL directo hay que respetarlos.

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
- Un proyecto o una tarea que esté eliminado aquí se omite y se avisa. `carpeta` solo se toma del archivo al crear el proyecto, porque puede ser distinta en cada equipo.
- Al importar se conservan `created_at` y `updated_at` del archivo, y no se ejecuta `TaskObserver`: los campos automáticos vienen ya calculados del origen. `vencida_avisada_en` y `imagenes` no viajan en el archivo; si la importación cambia `fecha_limite`, `vencida_avisada_en` se borra para poder avisar otra vez.

## Código de proyecto y número de tarea

Cada proyecto tiene un `codigo` obligatorio y único (2 a 6 letras o números en mayúsculas, empezando por letra; p. ej. `GES`). Cada tarea recibe un `numero` consecutivo dentro de su proyecto, único por `(project_id, numero)`. Juntos forman el identificador legible de la tarea: `GES-12`, que es el que se muestra y se usa al pedirle a Claude que la resuelva.

- El número lo reserva `projects.contador_tareas`, que solo sube: aunque se borre una tarea, su número no se reutiliza. Lo asigna `TaskObserver` al crear la tarea.
- Si no se indica código al crear un proyecto, se propone uno a partir de su nombre (`Gestor de tareas` → `GES`; si está tomado, `GES2`). Cambiar el código de un proyecto cambia el identificador de todas sus tareas.
- En la sincronización, el `uuid` sigue siendo la clave. Un proyecto nuevo adopta el código del archivo si está libre (si no, se propone otro) y las tareas nuevas conservan el número del archivo. Si aquí ya lo tiene otra tarea (aunque esté eliminada), reciben el siguiente libre y se avisa. `contador_tareas` sube al menos hasta el número más alto del archivo.
- Las tareas que ya existen no cambian de número al importar, salvo que se active «Usar los códigos del archivo»: entonces el proyecto y sus tareas toman los códigos del archivo, y una tarea que solo existe aquí y ocupaba uno de esos números pasa al siguiente libre. No modifica `updated_at`.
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

## Descripción, causa, solución y capturas de `tasks`

- `descripcion`: lo que se pide. Resolver la tarea no la modifica.
- `causa` y `solucion`: qué provocaba el problema (opcional) y qué se hizo. Se rellenan al resolver y se ven en la sección «Resolución».
- `imagenes`: lista JSON de rutas, por ejemplo `["tareas/abc.png"]`. Los archivos están en `storage/app/public/tareas`, no en la base de datos: hasta 5 por tarea, de 5 MB como máximo cada uno. Las copias de seguridad de la base de datos no los incluyen, y borrar una tarea definitivamente no borra sus archivos.

## Campos automáticos de `tasks`

`TaskObserver` rellena estos campos; no se editan a mano:

- `esperando_desde` (solo fecha): se fija al pasar a «esperando» y se borra, junto con `esperando_a`, al salir de ese estado. Si el estado es «esperando», `esperando_a` es obligatorio. `esperando_a` es texto largo y admite saltos de línea, para cuando se espera una lista de cosas (una por línea); donde se muestra en una sola línea, `Task::waitingForSummary()` la une con comas.
- `resuelta_en`: se fija al resolver la tarea (pasar a «resuelta» o directamente a «implementada») y se borra si se reabre. Pasar de «resuelta» a «implementada» lo conserva.
- `resuelta_por`: usuario que resolvió la tarea. Se fija y se borra a la vez que `resuelta_en`, y pasar a «implementada» lo conserva. Es `null` en las resueltas antes de existir el campo y cuando no se sabe quién fue (por ejemplo, al resolver desde la terminal en una instalación con varios usuarios). Al sincronizar se empareja por el nombre del usuario.
- `resuelta_por_nombre`: nombre de quien la resolvió cuando no es usuario de esta instalación: lo pone la importación si aquí no hay un usuario con ese nombre, y el borrado de un usuario en las tareas que resolvió. Se borra al reabrir la tarea. `Task::resolverName()` devuelve el nombre del usuario o, si no hay, este. Si la tarea ya existe sin quién la resolvió y el archivo trae la misma resolución, la importación completa el dato aunque el archivo no sea más reciente.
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
| `(project_id, numero)`, único | Evita números repetidos en un proyecto y busca por código (`GES-12`) |
| `uuid`, único | Reconocer la tarea al sincronizar |
| `(resuelta_por)` | FK a `users` |

## Índices de otras tablas

| Índice | Uso |
|---|---|
| `projects(codigo)`, único | Buscar un proyecto por su código |
| `projects(id, organization_id)`, único | Lo necesita la FK compuesta de `tasks` |
| `projects(carpeta)` | Encontrar el proyecto del repositorio donde se trabaja |
| `projects(uuid)` y `organizations(uuid)`, únicos | Identificar el registro entre instalaciones |
| `users(name)` y `users(email)`, únicos | Inicio de sesión con nombre o correo |
| `api_tokens(token_hash)`, único | Autenticar cada petición a la API |
| `notifications(notifiable_type, notifiable_id)` | Avisos de un usuario |
| `sessions(user_id)` y `sessions(last_activity)` | Sesiones de un usuario y limpieza de las caducadas |
