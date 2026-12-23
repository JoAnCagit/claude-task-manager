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
# Dos modos, según cómo se instaló la skill:
#   - Local: «php artisan tasks:install-skill» en la aplicación. Lee la BD con las credenciales de su .env (no se duplican aquí).
#   - Remoto: con el instalador del servidor (panel → Claude Code). Usa su API por HTTPS con el token personal de cada uno.
# Fechas: se guardan en UTC y se muestran en hora local (la de este equipo o, en remoto, la de la aplicación).

set -euo pipefail

API_URL="{{API_URL}}"

# ---------------------------------------------------------------- Modo remoto

# Valor entre comillas para un archivo de configuración de curl (que no admite saltos de línea sin escapar).
curl_quote() {
  printf '"'
  printf '%s' "$1" | tr -d '\r' | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' -e '$!s/$/\\n/' | tr -d '\n'
  printf '"'
}

# Todo va a curl por la entrada estándar: así ni el token ni los textos aparecen en la lista de procesos.
# curl_config MÉTODO ruta [campo valor]...
curl_config() {
  printf 'url = %s\nrequest = %s\n' "$(curl_quote "$API_URL/api/v1/$2")" "$1"
  printf 'header = %s\n' "$(curl_quote "Authorization: Bearer $TOKEN")" '"Accept: application/json"'
  printf 'silent\nshow-error\nconnect-timeout = 10\nmax-time = 60\n'
  if [[ "$1" == GET ]]; then echo get; fi
  shift 2
  while (( $# )); do
    printf 'data-urlencode = %s\n' "$(curl_quote "$1=$2")"
    shift 2
  done
}

# Llama a la API y escribe el JSON. Si falla, lo explica por stderr y devuelve 1 (3 si ningún proyecto tiene la carpeta).
api() {
  local out code body
  out="$(curl_config "$@" | curl --config - --write-out '\n%{http_code}')" \
    || { echo "No puedo conectar con el Gestor de tareas ($API_URL)." >&2; return 1; }
  code="${out##*$'\n'}"; body="${out%$'\n'*}"
  case "$code" in
    2??) printf '%s\n' "$body" ;;
    401) echo "El servidor no reconoce tu acceso (revocado o mal copiado). Crea otro en el panel ($API_URL → Claude Code) y repite allí la instalación." >&2; return 1 ;;
    3??) echo "El servidor redirige a otra dirección: repite la instalación desde el panel con su dirección actual." >&2; return 1 ;;
    *)
      # Con APP_DEBUG=true, Laravel añade la traza completa: no aporta nada aquí.
      printf '%s\n' "$body" | sed '/^ *"exception": /,$d' >&2
      if [[ "$body" == *'"message": "SIN_PROYECTO'* ]]; then return 3; fi
      echo "El Gestor de tareas respondió con el error $code." >&2
      return 1 ;;
  esac
}

# Código de tarea (GES-12) o id: es parte de la dirección, así que no puede llevar otra cosa.
task_ref() {
  if [[ "$1" =~ ^([A-Za-z][A-Za-z0-9]*-)?[0-9]+$ ]]; then printf '%s' "$1"
  else echo "Referencia de tarea no válida: '$1' (usa p. ej. GES-12)" >&2; return 1; fi
}

# Descarga las capturas de una tarea a una carpeta temporal y escribe sus rutas, para poder abrirlas con Read.
download_captures() {
  local ref="$1" total="$2" dir file type i
  dir="$(mktemp -d "${TMPDIR:-/tmp}/gestor-tareas.XXXXXX")"
  for (( i = 1; i <= total; i++ )); do
    file="$dir/$ref-$i"
    if ! type="$(curl_config GET "tareas/$ref/capturas/$i" | curl --config - --fail --output "$file" --write-out '%{content_type}')"; then
      echo "No se pudo descargar la captura $i." >&2
      continue
    fi
    case "$type" in
      image/png*) type=png ;; image/jpeg*) type=jpg ;; image/webp*) type=webp ;; image/gif*) type=gif ;; *) type=img ;;
    esac
    mv "$file" "$file.$type"
    # En Windows (Git Bash), Read necesita la ruta de Windows.
    if command -v cygpath >/dev/null; then echo "captura: $(cygpath -m "$file.$type")"; else echo "captura: $file.$type"; fi
  done
}

remote() {
  local ref json total arg
  case "${1:-}" in
    proyectos) api GET proyectos ;;
    carpeta) api GET tareas carpeta "${2:-$(basename "$(git rev-parse --show-toplevel 2>/dev/null || pwd)")}" ;;
    listar) if [[ -n "${2:-}" ]]; then api GET tareas proyecto "$2"; else api GET tareas; fi ;;
    todas)
      [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh todas <proyecto>" >&2; return 1; }
      api GET tareas proyecto "$2" estado todas ;;
    buscar)
      [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh buscar \"<texto>\"" >&2; return 1; }
      api GET tareas buscar "$2" estado todas ;;
    ver)
      [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh ver <código>   (p. ej. GES-12)" >&2; return 1; }
      ref="$(task_ref "$2")" || return 1
      json="$(api GET "tareas/$ref")" || return 1
      printf '%s\n' "$json"
      total="$(printf '%s\n' "$json" | sed -n 's/^ *"total_capturas": \([0-9][0-9]*\).*$/\1/p')"
      if (( ${total:-0} > 0 )); then download_captures "$ref" "$total"; fi ;;
    resolver)
      [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh resolver <código> \"<solución>\" [\"<causa>\"]" >&2; return 1; }
      ref="$(task_ref "$2")" || return 1
      api PUT "tareas/$ref/resolucion" solucion "$3" causa "${4:-}" ;;
    crear)
      [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh crear <proyecto> \"<título>\" [--tipo= --prioridad= --estado= --limite= --esperando-a= --descripcion= --dry-run]" >&2; return 1; }
      local campos=(proyecto "$2" titulo "$3")
      shift 3
      for arg in "$@"; do
        case "$arg" in
          --dry-run) campos+=(simular 1) ;;
          --esperando-a=*) campos+=(esperando_a "${arg#*=}") ;;
          --tipo=*|--prioridad=*|--estado=*|--limite=*|--descripcion=*)
            arg="${arg#--}"; campos+=("${arg%%=*}" "${arg#*=}") ;;
          *) echo "Opción no válida: $arg (las opciones se escriben --nombre=valor)" >&2; return 1 ;;
        esac
      done
      api POST tareas "${campos[@]}" ;;
    asignar-carpeta)
      [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh asignar-carpeta <código_proyecto> <carpeta>" >&2; return 1; }
      api PUT proyectos/carpeta proyecto "$2" carpeta "$3" ;;
    *)
      usage; return 1 ;;
  esac
}

usage() { sed -n '2,15p' "$0" | sed 's/^# \{0,1\}//'; }

if [[ -n "$API_URL" ]]; then
  TOKEN_FILE="${XDG_CONFIG_HOME:-$HOME/.config}/claude-task-manager/{{TOKEN_NAME}}"
  [[ -r "$TOKEN_FILE" ]] || { echo "Falta tu acceso ($TOKEN_FILE). Repite la instalación desde el panel: $API_URL → Claude Code." >&2; exit 1; }
  TOKEN="$(tr -d '[:space:]' < "$TOKEN_FILE")"
  remote "$@"
  exit
fi

# ----------------------------------------------------------------- Modo local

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
             -- Una lista (una cosa por línea) se une en una línea para no romper la tabla.
             REPLACE(REPLACE(t.esperando_a, '\r', ''), '\n', ' · ') AS esperando_a,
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
    usage
    exit 1
    ;;
esac
