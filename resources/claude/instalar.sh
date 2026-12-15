#!/usr/bin/env bash
# Instala (o actualiza) en Claude Code las skills del Gestor de tareas de {{API_URL}}
#
#   curl -fsSL {{API_URL}}/claude/instalar | bash
#
# Pide tu token personal (panel → Claude Code) y lo guarda solo en este equipo. Para instalar sin preguntas,
# pásalo en la variable TASK_MANAGER_TOKEN.

set -euo pipefail

API_URL="{{API_URL}}"
SKILLS_DIR="$HOME/.claude/skills"
TOKEN_FILE="${XDG_CONFIG_HOME:-$HOME/.config}/claude-task-manager/{{TOKEN_NAME}}"

die() { echo "$1" >&2; exit 1; }

# Código HTTP de una llamada con el token. Va por la entrada estándar para que no aparezca en la lista de procesos.
check_token() {
  printf 'url = "%s/api/v1/yo"\nheader = "Authorization: Bearer %s"\nheader = "Accept: application/json"\n' "$API_URL" "$1" \
    | curl --config - --silent --show-error --connect-timeout 10 --max-time 30 --output /dev/null --write-out '%{http_code}'
}

write_files() {
{{FILES}}
}

main() {
  command -v curl >/dev/null || die "Falta «curl» en este equipo."

  local token="${TASK_MANAGER_TOKEN:-}" code
  # Al actualizar se aprovecha el token guardado, si sigue valiendo.
  if [[ -z "$token" && -r "$TOKEN_FILE" ]]; then
    token="$(tr -d '[:space:]' < "$TOKEN_FILE")"
    [[ "$(check_token "$token")" != 401 ]] || token=""
  fi
  if [[ -z "$token" ]]; then
    printf 'Pega tu token (no se verá al escribir) y pulsa Intro: ' >&2
    # Con «curl | bash» la entrada estándar es este script: el token se lee de la terminal.
    { IFS= read -rs token </dev/tty; } 2>/dev/null || die $'\nNo hay una terminal donde pedir el token: pásalo en la variable TASK_MANAGER_TOKEN.'
    echo >&2
  fi
  token="$(printf '%s' "$token" | tr -d '[:space:]')"
  [[ "$token" =~ ^[A-Za-z0-9_]+$ ]] || die "Eso no parece un token. Cópialo de nuevo desde el panel."

  code="$(check_token "$token")" || die "No puedo conectar con $API_URL."
  case "$code" in
    200) ;;
    401) die "El servidor no reconoce el token. Crea otro en el panel: $API_URL → Claude Code." ;;
    403) die "Tienes una contraseña provisional: entra en $API_URL y cámbiala antes de conectar Claude Code." ;;
    *) die "El servidor respondió con el error $code." ;;
  esac

  mkdir -p "$(dirname "$TOKEN_FILE")"
  ( umask 077; printf '%s\n' "$token" > "$TOKEN_FILE" )
  chmod 600 "$TOKEN_FILE"

  write_files

  echo "Listo: Claude Code ya está conectado con $API_URL"
  echo "Úsalo desde cualquier proyecto: /tareas-pendientes o /importar-tareas-reunion"
}

# Al final, para que una descarga a medias no ejecute nada.
main
