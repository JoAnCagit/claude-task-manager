# Flujo de uso

Centro de control de proyectos y tareas: **qué tengo pendiente, qué está resuelto y de qué o de quién dependo.** Sin IA, sin responsables, sin integraciones.

## Menú

| Sección | Para qué |
|---|---|
| **Hoy** | Atrasadas, vencen hoy, próximos 7 días y tareas esperando (con días de espera). Abrir cada mañana |
| **Tablero** | Pendiente → En curso → Esperando → Resuelta (hecha, en prueba) → Implementada (ya en producción). Arrastra tarjetas para cambiar el estado |
| **Tareas** | Lista con filtros (proyecto, estado, prioridad, vencidas, esperando demasiado). Por defecto oculta las resueltas e implementadas. Una tarea resuelta se marca como implementada con el botón del cohete. **Exportar** (junto a la búsqueda y los filtros) descarga al momento, en Excel o PDF y con las columnas que se marquen, las tareas que se están viendo (pestaña, proyecto, filtros y búsqueda); con tareas seleccionadas, sus acciones permiten exportar solo esas |
| **Proyectos** | Cuántas tareas pendientes, atrasadas, resueltas e implementadas tiene cada uno; al abrirlo, sus tareas por estado |
| **Claude Code** | Con la aplicación en un servidor, conecta tu Claude Code: crea tu acceso personal y copia el comando de instalación |
| **Organizaciones** | Espacios separados (nombre y color). Un selector arriba cambia entre ellas |

## Crear una tarea

Botón **Crear tarea**, o `Alt+N` desde cualquier página: título, proyecto y fecha límite. Prioridad, estado y descripción se pueden añadir en el formulario completo.

## Dependencias

Si la tarea depende de alguien o de algo, ponla en **Esperando** y escribe de qué depende (por ejemplo «Respuesta del cliente»). El sistema cuenta los días de espera. Cualquier otro detalle va en la **Descripción**.

## Avisos

| Aviso | Cuándo | Contenido |
|---|---|---|
| Resumen diario | 8:00 (zona horaria de la aplicación) | Atrasadas, vencen hoy, próximos 3 días y tareas esperando 3 días o más (`TASK_WAITING_ALERT_AFTER_DAYS`). Si no hay nada, no se envía |
| Vencida | Cada 5 minutos | Una sola vez por fecha límite |

Un aviso por organización, por correo y en la campana del panel.
