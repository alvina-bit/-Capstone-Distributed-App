#!/usr/bin/env bash
# shutdown2.sh — Stop WTF?! (Choose 2 functions or shutdown ALL services)

set -u -o pipefail

# -------- Colors --------
GREEN="\e[32m"
RED="\e[31m"
YELLOW="\e[33m"
NO_COLOR="\e[0m"

# Load IPs
if [[ -f ips.env ]]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo -e "${RED}Missing ips.env with VM IPs / users${NO_COLOR}"
  exit 1
fi

AGENT_PORT="${AGENT_PORT:-8000}"
FRONTEND_PORT="${FRONTEND_PORT:-7012}"
SSH_KEY_OPT=${SSH_KEY:+-i "$SSH_KEY"}

# Helpers
say()  { echo -e "${YELLOW}$*${NO_COLOR}"; }
ok()   { echo -e "${GREEN}$*${NO_COLOR}"; }
fail() { echo -e "${RED}$*${NO_COLOR}"; }

# Run remote command via SSH
ssh_do () {
  local USER="$1" HOST="$2" CMD="$3"
  ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} \
    "${USER}@${HOST}" "sudo -n bash -lc '$CMD'"
}

# Agent Function to connect to external shells
agent_do () {
  local HOST="$1" SHELL="$2"
  curl -sS -m 10 --connect-timeout 5 \
    -X POST -H 'Content-Type: application/json' \
    "http://${HOST}:${AGENT_PORT}/start" \
    -d "{\"cmd\":[\"bash\",\"-lc\",\"${SHELL//\"/\\\"}\"]}" >/dev/null
}

# Check that a systemd service is inactive on remote host
check_systemd_inactive () {
  local USER="$1" HOST="$2" UNIT="$3"
  if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} \
       "${USER}@${HOST}" "systemctl is-active --quiet ${UNIT}"; then
    # still active
    return 1
  else
    return 0
  fi
}

# Check that an HTTP port is down
check_http_down () {
  local HOST="$1" PORT="$2"
  if curl -sS -m 3 --connect-timeout 2 "http://${HOST}:${PORT}/" >/dev/null; then
    # still responding
    return 1
  else
    return 0
  fi
}

# ------------------------------
# Stop RabbitMQ on ALL rabbit nodes
# ------------------------------
stop_rabbitmq () {
  say "Stopping RabbitMQ on ALL Rabbit nodes..."

  for VAR in RABBIT_IP RABBIT2_IP RABBIT3_IP; do
    local HOST="${!VAR:-}"
    [[ -z "$HOST" ]] && continue

    say "  -> Node ${VAR} (${HOST})"
    say "     Current status:"
    ssh_do "${RABBIT_USER}" "${HOST}" "systemctl status rabbitmq-server || true"

    say "     Stopping RabbitMQ..."
    if ssh_do "${RABBIT_USER}" "${HOST}" "systemctl stop rabbitmq-server || true"; then
      sleep 2
      if check_systemd_inactive "${RABBIT_USER}" "${HOST}" "rabbitmq-server"; then
        ok "     RabbitMQ on ${HOST} stopped"
        say "     Confirming:"
        ssh_do "${RABBIT_USER}" "${HOST}" "systemctl status rabbitmq-server || true"
      else
        fail "     RabbitMQ on ${HOST} still appears active"
      fi
    else
      fail "     Failed to issue stop for RabbitMQ on ${HOST}"
    fi
  done
}

# ------------------------------
# Stop PostgreSQL on ALL DB nodes
# ------------------------------
stop_postgres () {
  say "Stopping PostgreSQL on ALL DB nodes..."

  for VAR in DB_IP DB2_IP DB3_IP; do
    local HOST="${!VAR:-}"
    [[ -z "$HOST" ]] && continue

    say "  -> Node ${VAR} (${HOST})"
    say "     Current status:"
    ssh_do "${DB_USER}" "${HOST}" "systemctl status postgresql || true"

    say "     Stopping PostgreSQL..."
    if ssh_do "${DB_USER}" "${HOST}" \
        "systemctl stop postgresql || systemctl stop 'postgresql@*' || true"; then
      sleep 2
      if check_systemd_inactive "${DB_USER}" "${HOST}" "postgresql"; then
        ok "     PostgreSQL on ${HOST} stopped"
        say "     Confirming:"
        ssh_do "${DB_USER}" "${HOST}" "systemctl status postgresql || true"
      else
        # Fallback: check if still accepting connections
        if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} \
             "${DB_USER}@${HOST}" "pg_isready -q"; then
          fail "     PostgreSQL on ${HOST} still accepting connections"
        else
          ok  "     PostgreSQL on ${HOST} appears down"
        fi
      fi
    else
      fail "     Failed to issue stop for PostgreSQL on ${HOST}"
    fi
  done
}

# ------------------------------
# Stop Apache/PHP on ALL frontend nodes
# ------------------------------
stop_frontend () {
  say "Stopping Frontend (Apache/PHP) on ALL frontend nodes..."

  for VAR in FRONTEND_IP FRONTEND2_IP; do
    local HOST="${!VAR:-}"
    [[ -z "$HOST" ]] && continue

    say "  -> Node ${VAR} (${HOST})"
    say "     Current status:"
    ssh_do "${FRONTEND_USER}" "${HOST}" "systemctl status apache2 || systemctl status httpd || true"

    say "     Stopping Apache..."
    if ssh_do "${FRONTEND_USER}" "${HOST}" \
        "systemctl stop apache2 || systemctl stop httpd || true"; then
      sleep 2
      if check_systemd_inactive "${FRONTEND_USER}" "${HOST}" "apache2" \
         && check_systemd_inactive "${FRONTEND_USER}" "${HOST}" "httpd"; then
        ok "     Frontend Apache on ${HOST} stopped"
        say "     Confirming:"
        ssh_do "${FRONTEND_USER}" "${HOST}" "systemctl status apache2 || systemctl status httpd || true"
      else
        # Fallback: check HTTP port
        if check_http_down "${HOST}" "${FRONTEND_PORT}"; then
          ok "     Frontend on ${HOST} not responding on port ${FRONTEND_PORT}"
        else
          fail "     Frontend on ${HOST} still responding on port ${FRONTEND_PORT}"
        fi
      fi
    else
      fail "     Failed to issue stop for Frontend on ${HOST}"
    fi
  done
}

# ------------------------------
# Stop Backend_1 on ALL backend1 nodes (via agent)
# ------------------------------
stop_backend1 () {
  say "Stopping Python Backend_1 (backend1script_CLUSTER.py, port 8000) on ALL backend1 nodes via Agent..."

  for HOST in "${BACKEND1_IP:-}" "${BACKEND1_2_IP:-}"; do
    [[ -z "$HOST" ]] && continue
    say "  -> Node ${HOST}"

    agent_do "${HOST}" \
      "pkill -f 'backend1script_CLUSTER.py' || pkill -f 'python.*backend1script_CLUSTER.py' || true; \
       PID=\$(lsof -ti tcp:8000 || true); [ -n \"\$PID\" ] && kill \$PID || true"

    sleep 2
    if check_http_down "${HOST}" 8000; then
      ok "     Backend_1 on ${HOST} stopped"
    else
      fail "     Backend_1 on ${HOST} still responding on 8000"
    fi
  done
}

# ------------------------------
# Stop Backend_2 on ALL backend2 nodes (via agent)
# ------------------------------
stop_backend2 () {
  say "Stopping Python Backend_2 (backend2_supervisor.py, port 8000) on ALL backend2 nodes via Agent..."

  for HOST in "${BACKEND2_IP:-}" "${BACKEND2_2_IP:-}"; do
    [[ -z "$HOST" ]] && continue
    say "  -> Node ${HOST}"

    agent_do "${HOST}" \
      "pkill -f 'backend2_supervisor.py' || pkill -f 'python.*backend2_supervisor.py' || true; \
       PID=\$(lsof -ti tcp:8000 || true); [ -n \"\$PID\" ] && kill \$PID || true"

    sleep 2
    if check_http_down "${HOST}" 8000; then
      ok "     Backend_2 on ${HOST} stopped"
    else
      fail "     Backend_2 on ${HOST} still responding on 8000"
    fi
  done
}

# ------------------------------
# CLI / Selection Logic
# ------------------------------

usage () {
  cat <<EOF
Usage:
  $(basename "$0") --all
  $(basename "$0") --pick
  $(basename "$0") [--rabbitmq] [--db] [--frontend] [--backend1] [--backend2]

--pick     : interactive prompt to choose exactly two services
--all      : stop everything (all services on all nodes)
If no flags are given, you'll be prompted with --pick.
EOF
}

do_selected () {
  for item in "$@"; do
    case "$item" in
      rabbitmq) stop_rabbitmq ;;
      db)       stop_postgres ;;
      frontend) stop_frontend ;;
      backend1) stop_backend1 ;;
      backend2) stop_backend2 ;;
      *)        fail "Unknown target: $item" ;;
    esac
  done
}

interactive_pick () {
  echo "Pick exactly TWO services to stop (comma-separated), or type 'all'"
  echo "  1) rabbitmq   2) db   3) frontend   4) backend1   5) backend2"
  read -r -p "Choice: " CHOICE

  if [[ "$CHOICE" == "all" ]]; then
    do_selected rabbitmq db frontend backend1 backend2
    return
  fi

  CHOICE="${CHOICE// /}"
  IFS=',' read -r A B <<<"$CHOICE"

  declare -A map=(
    ["1"]="rabbitmq" ["2"]="db" ["3"]="frontend" ["4"]="backend1" ["5"]="backend2"
    ["rabbitmq"]="rabbitmq" ["db"]="db" ["frontend"]="frontend" ["backend1"]="backend1" ["backend2"]="backend2"
  )

  T1="${map[$A]:-}"
  T2="${map[$B]:-}"

  if [[ -z "$T1" || -z "$T2" || "$T1" == "$T2" ]]; then
    fail "Please choose two distinct valid options."
    exit 2
  fi

  do_selected "$T1" "$T2"
}

# Main Program
if [[ $# -eq 0 ]]; then
  interactive_pick
  exit 0
fi

ARGS=()
while [[ $# -gt 0 ]]; do
  case "$1" in
    --all)       ARGS=(rabbitmq db frontend backend1 backend2); shift ;;
    --pick)      interactive_pick; exit 0 ;;
    --rabbitmq)  ARGS+=("rabbitmq"); shift ;;
    --db)        ARGS+=("db"); shift ;;
    --frontend)  ARGS+=("frontend"); shift ;;
    --backend1)  ARGS+=("backend1"); shift ;;
    --backend2)  ARGS+=("backend2"); shift ;;
    -h|--help)   usage; exit 0 ;;
    *)           fail "Unknown flag: $1"; usage; exit 1 ;;
  esac
done

if [[ ${#ARGS[@]} -eq 0 ]]; then
  interactive_pick
else
  do_selected "${ARGS[@]}"
fi

echo -e "\n${GREEN}Done.${NO_COLOR}"
