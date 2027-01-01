#!/usr/bin/env bash
# Consulta las tareas de la BD del Gestor de tareas (claude-task-manager). Todo es solo lectura salvo «resolver», «cancelar», «crear» y «asignar-carpeta».
#
# Las tareas se identifican por su código: prefijo del proyecto + número (GES-12). También valen los ids numéricos.
#
# Uso:
#   tareas.sh proyectos               Proyectos (con su carpeta) y número de tareas abiertas
#   tareas.sh carpeta [nombre]        Tareas abiertas de los proyectos con esa carpeta (por defecto, la del repo actual)
#   tareas.sh listar [proyecto]       Tareas abiertas (todas, o de un proyecto por código, nombre exacto o id)
#   tareas.sh todas <proyecto>        TODAS las tareas de un proyecto (código, nombre exacto o id), también resueltas, implementadas y canceladas
#   tareas.sh buscar "<texto>"        Tareas (de cualquier estado) cuyo título o descripción contiene el texto
#   tareas.sh ver <código>            Detalle completo de una tarea (descripción y rutas de capturas)
#   tareas.sh resolver <código> "<solución>" ["<causa>"]    ESCRIBE: estado «resuelta» + causa y solución
#   tareas.sh cancelar <código> "<motivo>"    ESCRIBE: estado «cancelada» + motivo (la tarea no se borra)
#   tareas.sh crear <proyecto> "<título>" [opciones]    ESCRIBE: crea una tarea (opciones de tasks:create; --dry-run solo simula)
#   tareas.sh asignar-carpeta <código_proyecto> <carpeta>   ESCRIBE en la BD: solo con permiso del usuario
#
# Dos modos, según cómo se instaló la skill:
#   - Local: «php artisan tasks:install-skill» en la aplicación. Usa sus comandos de artisan, con la conexión de su .env.
#   - Remoto: con el instalador del servidor (panel → Claude Code). Usa su API por HTTPS con el token personal de cada uno.
# Fechas: inicio, límite y «esperando desde» son solo un día; las demás, en hora local (APP_TIMEZONE de la aplicación).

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
    cancelar)
      [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh cancelar <código> \"<motivo>\"" >&2; return 1; }
      ref="$(task_ref "$2")" || return 1
      api PUT "tareas/$ref/cancelacion" motivo "$3" ;;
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

usage() { sed -n '2,16p' "$0" | sed 's/^# \{0,1\}//'; }

if [[ -n "$API_URL" ]]; then
  TOKEN_FILE="${XDG_CONFIG_HOME:-$HOME/.config}/claude-task-manager/{{TOKEN_NAME}}"
  [[ -r "$TOKEN_FILE" ]] || { echo "Falta tu acceso ($TOKEN_FILE). Repite la instalación desde el panel: $API_URL → Claude Code." >&2; exit 1; }
  TOKEN="$(tr -d '[:space:]' < "$TOKEN_FILE")"
  remote "$@"
  exit
fi

# ----------------------------------------------------------------- Modo local

APP_DIR="${TASK_MANAGER_DIR:-{{APP_DIR}}}"
PHP="{{PHP_BINARY}}"
PHP_INI="{{PHP_INI}}"

[[ -f "$APP_DIR/artisan" ]] || { echo "No encuentro el Gestor de tareas en $APP_DIR" >&2; exit 1; }

# Si el PHP de la instalación ya no está (se actualizó), se prueba con el del PATH.
if [[ ! -x "$PHP" ]]; then
  PHP="$(command -v php)" || { echo "No encuentro PHP. Repite «php artisan tasks:install-skill» en $APP_DIR." >&2; exit 1; }
  PHP_INI=""
fi

# Todo pasa por Laravel: usa la conexión de su .env y TaskObserver aplica sus reglas al escribir.
artisan() {
  if [[ -f "$PHP_INI" ]]; then "$PHP" -c "$PHP_INI" "$APP_DIR/artisan" "$@" --no-interaction
  else "$PHP" "$APP_DIR/artisan" "$@" --no-interaction; fi
}

case "${1:-}" in
  proyectos) artisan projects:list ;;
  carpeta) artisan tasks:list --carpeta="${2:-$(basename "$(git rev-parse --show-toplevel 2>/dev/null || pwd)")}" ;;
  listar) artisan tasks:list --proyecto="${2:-}" ;;
  todas)
    [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh todas <proyecto>" >&2; exit 1; }
    artisan tasks:list --proyecto="$2" --todas ;;
  buscar)
    [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh buscar \"<texto>\"" >&2; exit 1; }
    artisan tasks:list --buscar="$2" --todas ;;
  ver)
    [[ -n "${2:-}" ]] || { echo "Uso: tareas.sh ver <código>   (p. ej. GES-12)" >&2; exit 1; }
    artisan tasks:show "$2" ;;
  resolver)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh resolver <código> \"<solución>\" [\"<causa>\"]" >&2; exit 1; }
    artisan tasks:resolve "$2" "$3" --causa="${4:-}" ;;
  cancelar)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh cancelar <código> \"<motivo>\"" >&2; exit 1; }
    artisan tasks:cancel "$2" "$3" ;;
  crear)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh crear <proyecto> \"<título>\" [--tipo= --prioridad= --estado= --limite= --esperando-a= --descripcion= --dry-run]" >&2; exit 1; }
    shift
    artisan tasks:create "$@" ;;
  asignar-carpeta)
    [[ -n "${2:-}" && -n "${3:-}" ]] || { echo "Uso: tareas.sh asignar-carpeta <código_proyecto> <carpeta>" >&2; exit 1; }
    artisan projects:assign-folder "$2" "$3" ;;
  *)
    usage
    exit 1 ;;
esac
