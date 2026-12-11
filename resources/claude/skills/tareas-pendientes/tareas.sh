#!/usr/bin/env bash
# Consulta las tareas de la BD del Gestor de tareas (claude-task-manager). Todo es solo lectura salvo «resolver», «crear» y «asignar-carpeta».
#
# Las tareas se identifican por su código: prefijo del proyecto + número (GES-12). También valen los ids numéricos.
#
# Uso:
#   tareas.sh proyectos               Proyectos (con su carpeta) y número de tareas abiertas
#   tareas.sh carpeta [nombre]        Tareas abiertas de los proyectos con esa carpeta (por defecto, la del repo actual)
#   tareas.sh listar [proyecto]       Tareas abiertas (todas, o de un proyecto por código, nombre exacto o id)
#   tareas.sh todas <proyecto>        TODAS las tareas de un proyecto (código, nombre exacto o id), también resueltas e implementadas
#   tareas.sh buscar "<texto>"        Tareas (de cualquier estado) cuyo título o descripción contiene el texto
#   tareas.sh ver <código>            Detalle completo de una tarea (descripción y rutas de capturas)
#   tareas.sh resolver <código> "<solución>" ["<causa>"]    ESCRIBE: estado «resuelta» + causa y solución
#   tareas.sh crear <proyecto> "<título>" [opciones]    ESCRIBE: crea una tarea (opciones de tasks:create; --dry-run solo simula)
#   tareas.sh asignar-carpeta <código_proyecto> <carpeta>   ESCRIBE en la BD: solo con permiso del usuario
#
# Credenciales: se leen del .env del Gestor de tareas (no se duplican aquí).
# Fechas: se guardan en UTC y se muestran en la hora local de este equipo.

set -euo pipefail

APP_DIR="${TASK_MANAGER_DIR:-{{APP_DIR}}}"
ENV_FILE="$APP_DIR/.env"
IMG_DIR="$APP_DIR/storage/app/public"

[[ -f "$ENV_FILE" ]] || { echo "No encuentro $ENV_FILE" >&2; exit 1; }

env_get() { grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/; s/^'\''(.*)'\''$/\1/'; }

DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"
DB_DATABASE="$(env_get DB_DATABASE)"; DB_USERNAME="$(env_get DB_USERNAME)"
export MYSQL_PWD="$(env_get DB_PASSWORD)"
TZ_OFFSET="$(date +%:z)"

q() { mysql -h"${DB_HOST:-127.0.0.1}" -P"${DB_PORT:-3306}" -u"$DB_USERNAME" "$DB_DATABASE" --default-character-set=utf8mb4 "$@"; }
esc() { printf '%s' "$1" | sed "s/'/''/g; s/\\\\/\\\\\\\\/g"; }
local_dt() { echo "DATE_FORMAT(CONVERT_TZ($1,'+00:00','$TZ_OFFSET'),'%Y-%m-%d %H:%i')"; }

# Referencias: una tarea es «GES-12» (código del proyecto + número) o su id; un proyecto es su código, su id o su nombre.
task_where() {
  if [[ "$1" =~ ^([A-Za-z][A-Za-z0-9]*)-([0-9]+)$ ]]; then
    echo "t.numero = ${BASH_REMATCH[2]} AND p.codigo = '$(esc "$(printf '%s' "${BASH_REMATCH[1]}" | tr a-z A-Z)")'"
  elif [[ "$1" =~ ^[0-9]+$ ]]; then
    echo "t.id = $1"
  else
    echo "Referencia de tarea no válida: '$1' (usa p. ej. GES-12)" >&2; return 1
  fi
}
project_where() {
  if [[ "$1" =~ ^[0-9]+$ ]]; then echo "p.id = $1"
  else echo "(p.codigo = '$(esc "$(printf '%s' "$1" | tr a-z A-Z)")' OR p.nombre = '$(esc "$1")')"; fi
}
CODIGO="CONCAT(p.codigo, '-', t.numero)"

ABIERTAS="t.deleted_at IS NULL AND t.estado NOT IN ('resuelta','implementada')"

case "${1:-}" in
  proyectos)
    q -t -e "
      SELECT p.codigo, p.id, p.nombre, p.carpeta, p.estado, o.nombre AS organizacion,
             COUNT(t.id) AS abiertas
      FROM projects p
      JOIN organizations o ON o.id = p.organization_id
      LEFT JOIN tasks t ON t.project_id = p.id AND $ABIERTAS
      WHERE p.deleted_at IS NULL
      GROUP BY p.codigo, p.id, p.nombre, p.carpeta, p.estado, o.nombre
      ORDER BY abiertas DESC, p.nombre;"
    ;;

  listar|carpeta)
    filtro=""
    if [[ "$1" == carpeta ]]; then
      dir="${2:-$(basename "$(git rev-parse --show-toplevel 2>/dev/null || pwd)")}"
      n="$(q -N -e "SELECT COUNT(*) FROM projects WHERE deleted_at IS NULL AND carpeta = '$(esc "$dir")';")"
      if [[ "$n" == 0 ]]; then
        echo "SIN_PROYECTO: ningún proyecto tiene la carpeta '$dir'." >&2
        exit 3
      fi
      filtro="AND p.carpeta = '$(esc "$dir")'"
    elif [[ -n "${2:-}" ]]; then
      filtro="AND $(project_where "$2")"
    fi
    q -t -e "
      SELECT $CODIGO AS codigo, p.nombre AS proyecto, t.titulo, t.tipo, t.prioridad, t.estado,
             t.fecha_inicio AS inicio,
             DATEDIFF(CURDATE(), t.fecha_inicio) AS dias,
             $(local_dt t.fecha_limite) AS limite,
             IF(t.fecha_limite IS NOT NULL AND t.fecha_limite < UTC_TIMESTAMP(), 'SI', '') AS vencida,
             t.esperando_a,
             IF(t.descripcion IS NULL OR t.descripcion = '', '', 'si') AS descripcion,
             IF(t.imagenes IS NULL OR JSON_LENGTH(t.imagenes) = 0, 0, JSON_LENGTH(t.imagenes)) AS capturas
      FROM tasks t
      JOIN projects p ON p.id = t.project_id
      WHERE $ABIERTAS AND p.deleted_at IS NULL $filtro
      ORDER BY p.nombre,
               (t.fecha_limite IS NOT NULL AND t.fecha_limite < UTC_TIMESTAMP()) DESC,
               FIELD(t.prioridad,'alta','normal','baja'),
               t.fecha_limite IS NULL, t.fecha_limite,
               t.fecha_inicio;"
    ;;

  todas)
    [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh todas <proyecto>" >&2; exit 1; }
    filtro="$(project_where "$2")"
    q -t -e "
      SELECT $CODIGO AS codigo, t.titulo, t.tipo, t.prioridad, t.estado,
             $(local_dt t.fecha_limite) AS limite,
             $(local_dt t.resuelta_en) AS resuelta_en,
             t.solucion
      FROM tasks t
      JOIN projects p ON p.id = t.project_id
      WHERE t.deleted_at IS NULL AND p.deleted_at IS NULL AND $filtro
      ORDER BY t.numero;"
    ;;

  buscar)
    [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh buscar \"<texto>\"" >&2; exit 1; }
    q -t -e "
      SELECT $CODIGO AS codigo, p.nombre AS proyecto, t.estado, t.titulo
      FROM tasks t
      JOIN projects p ON p.id = t.project_id
      WHERE t.deleted_at IS NULL
        AND (INSTR(t.titulo, '$(esc "$2")') > 0 OR INSTR(COALESCE(t.descripcion, ''), '$(esc "$2")') > 0)
      ORDER BY p.codigo, t.numero;"
    ;;

  ver)
    [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh ver <código>   (p. ej. GES-12)" >&2; exit 1; }
    cond="$(task_where "$2")" || exit 1
    q -E -e "
      SELECT $CODIGO AS codigo, p.nombre AS proyecto, o.nombre AS organizacion, t.titulo, t.tipo,
             t.prioridad, t.estado, t.fecha_inicio,
             $(local_dt t.fecha_limite) AS fecha_limite,
             t.esperando_a, $(local_dt t.esperando_desde) AS esperando_desde,
             $(local_dt t.created_at) AS creada, $(local_dt t.updated_at) AS actualizada,
             t.descripcion, t.causa, t.solucion, t.imagenes
      FROM tasks t
      JOIN projects p ON p.id = t.project_id
      JOIN organizations o ON o.id = t.organization_id
      WHERE $cond AND t.deleted_at IS NULL;"
    # Rutas absolutas de las capturas, para poder abrirlas con Read.
    q -N -e "SELECT t.imagenes FROM tasks t JOIN projects p ON p.id = t.project_id WHERE $cond AND t.imagenes IS NOT NULL;" \
      | { grep -oE '"[^"]+"' || true; } | tr -d '"' | sed 's#\\/#/#g' | while read -r f; do
          echo "captura: $IMG_DIR/$f"
        done
    ;;

  resolver)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh resolver <código> \"<solución>\" [\"<causa>\"]" >&2; exit 1; }
    # Pasa por Laravel para que TaskObserver aplique sus reglas (resuelta_en, campos de «esperando»).
    php "$APP_DIR/artisan" tasks:resolve "$2" "$3" --causa="${4:-}" --no-interaction
    ;;

  crear)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh crear <proyecto> \"<título>\" [--tipo= --prioridad= --estado= --limite= --esperando-a= --descripcion= --dry-run]" >&2; exit 1; }
    # Pasa por Laravel para que TaskObserver aplique sus reglas (fecha de inicio, campos de «esperando»).
    shift
    php "$APP_DIR/artisan" tasks:create "$@" --no-interaction
    ;;

  asignar-carpeta)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh asignar-carpeta <código_proyecto> <carpeta>" >&2; exit 1; }
    dir="$(basename "${3%/}")"
    cond="$(project_where "$2")"
    q -e "UPDATE projects p SET p.carpeta = '$(esc "$dir")', p.updated_at = UTC_TIMESTAMP() WHERE $cond AND p.deleted_at IS NULL;"
    q -t -e "SELECT p.codigo, p.nombre, p.carpeta FROM projects p WHERE $cond;"
    ;;

  *)
    sed -n '2,15p' "$0" | sed 's/^# \{0,1\}//'
    exit 1
    ;;
esac
