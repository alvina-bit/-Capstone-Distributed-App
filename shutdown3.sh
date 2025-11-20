#!/usr/bin/env bash
# shutdown2.sh — Stop WTF?! (Choose 2 functions or shutdown ALL services)

set -u -o pipefail

# -------- Colors --------
GREEN="\e[32m"
RED="\e[31m"
YELLOW="\e[33m"
NO_COLOR="\e[0m"

# -------- Load IPs / config --------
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

# -------- Helpers --------
say() { echo -e "${YELLOW}$*${NO_COLOR}"; }
ok()  { echo -e "${GREEN}$*${NO_COLOR}"; }
fail(){ echo -e "${RED}$*${NO_COLOR}"; }

# Run remote command via SSH (non-interactive sudo)
ssh_do () {
  local USER="$1" HOST="$2" CMD="$3"
  ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${USER}@${HOST}" "sudo -n bash -lc '$CMD'"
}

# Agent Function to connect to external shells
agent_do () {
  local HOST="$1" SHELL="$2"
  curl -sS -m 10 --connect-timeout 5 \
    -X POST -H 'Content-Type: application/json' \
    "http://${HOST}:${AGENT_PORT}/start" \
    -d "{\"cmd\":[\"bash\",\"-lc\",\"${SHELL//\"/\\\"}\"]}" >/dev/null
}

# Check that a systemd service is inactive on remote host (via SSH)
check_systemd_inactive () {
  local USER="$1" HOST="$2" UNIT="$3"
  if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${USER}@${HOST}" "systemctl is-active --quiet ${UNIT}"; then
    # still active
    return 1
  else
    return 0
  fi
}

# Check that an HTTP port is DOWN (ex. if curl fails)
check_http_down () {
  local HOST="$1" PORT="$2"
  if curl -sS -m 3 --connect-timeout 2 "http://${HOST}:${PORT}/" >/dev/null; then
    # still responding
    return 1
  else
    return 0
  fi
}

# -------- Stop Services (multi-node) --------

stop_rabbitmq () {
  # Support RABBIT1_IP / 2 / 3 (plus legacy RABBIT_IP)
  local nodes=(
    "${RABBIT1_IP:-${RABBIT_IP:-}}"
    "${RABBIT2_IP:-}"
    "${RABBIT3_IP:-}"
  )

  say "Stopping RabbitMQ cluster..."
  for ip in "${nodes[@]}"; do
    [[ -z "$ip" ]] && continue
    say "Displaying current status of RabbitMQ on ${ip}..."
    ssh_do "${RABBIT_USER}" "${ip}" "systemctl status rabbitmq-server"
    say "Stopping RabbitMQ on ${ip}..."
    if ssh_do "${RABBIT_USER}" "${ip}" "systemctl stop rabbitmq-server"; then
      sleep 2
      if check_systemd_inactive "${RABBIT_USER}" "${ip}" "rabbitmq-server"; then
        ok "RabbitMQ stopped on ${ip}"
        say "Confirming shutdown status of RabbitMQ on ${ip}..."
        ssh_do "${RABBIT_USER}" "${ip}" "systemctl status rabbitmq-server"
      else
        fail "RabbitMQ still running on ${ip}"
      fi
    else
      fail "Failed to issue stop for RabbitMQ on ${ip}"
    fi
  done
}

stop_postgres () {
  local nodes=(
    "${DB_IP:-}"
    "${DB2_IP:-}"
    "${DB3_IP:-}"
  )

  say "Stopping PostgreSQL cluster..."
  for ip in "${nodes[@]}"; do
    [[ -z "$ip" ]] && continue
    say "Displaying current status of PostgreSQL on ${ip}..."
    ssh_do "${DB_USER}" "${ip}" "systemctl status postgresql"
    say "Stopping PostgreSQL on ${ip}..."
    if ssh_do "${DB_USER}" "${ip}" "systemctl stop postgresql || systemctl stop postgresql@* || true"; then
      sleep 2
      if check_systemd_inactive "${DB_USER}" "${ip}" "postgresql"; then
        ok "PostgreSQL stopped on ${ip}"
        say "Confirming shutdown status of PostgreSQL on ${ip}..."
        ssh_do "${DB_USER}" "${ip}" "systemctl status postgresql"
      else
        # Fallback: check if server is still accepting connections
        if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${DB_USER}@${ip}" "pg_isready -q" ; then
          fail "PostgreSQL still accepting connections on ${ip}"
        else
          ok "PostgreSQL appears down on ${ip}"
        fi
      fi
    else
      fail "Failed to issue stop for PostgreSQL on ${ip}"
    fi
  done
}

stop_frontend () {
  local nodes=(
    "${FRONTEND_IP:-}"
    "${FRONTEND2_IP:-}"
  )

  say "Stopping PHP frontends (Apache on port ${FRONTEND_PORT})..."
  for ip in "${nodes[@]}"; do
    [[ -z "$ip" ]] && continue
    say "Displaying current status of PHP Frontend on port ${FRONTEND_PORT} at ${ip}..."
    ssh_do "${FRONTEND_USER}" "${ip}" "systemctl status apache2"
    say "Stopping Frontend on ${ip}..."
    if ssh_do "${FRONTEND_USER}" "${ip}" "systemctl stop apache2 || systemctl stop apache2@* || true"; then
      sleep 2
      if check_systemd_inactive "${FRONTEND_USER}" "${ip}" "apache2"; then
        ok "Frontend stopped on ${ip}"
        say "Confirming shutdown status of Frontend on ${ip}..."
        ssh_do "${FRONTEND_USER}" "${ip}" "systemctl status apache2"
      else
        # Fallback: check HTTP port
        if check_http_down "${ip}" "${FRONTEND_PORT}"; then
          ok "Frontend appears down on ${ip}"
        else
          fail "Frontend still responding on ${ip}:${FRONTEND_PORT}"
        fi
      fi
    else
      fail "Failed to issue stop for Frontend on ${ip}"
    fi
  done
}

stop_backend1 () {
  local nodes=(
    "${BACKEND1_IP:-}"
    "${BACKEND1_2_IP:-}"
  )

  for ip in "${nodes[@]}"; do
    [[ -z "$ip" ]] && continue
    say "Stopping Python Backend_1 (port 8000) on ${ip} via Agent..."
    agent_do "${ip}" "pkill -f 'python.*app.py' || true; PID=\$(lsof -ti tcp:8000 || true); [ -n \"\$PID\" ] && kill \$PID || true"
    sleep 2
    if check_http_down "${ip}" 8000; then
      ok "Backend_1 stopped on ${ip}"
    else
      fail "Backend_1 still responding on ${ip}:8000"
    fi
  done
}

stop_backend2 () {
  local nodes=(
    "${BACKEND2_IP:-}"
    "${BACKEND2_2_IP:-}"
  )

  for ip in "${nodes[@]}"; do
    [[ -z "$ip" ]] && continue
    say "Stopping Python Backend_2 (port 8000) on ${ip} via Agent..."
    agent_do "${ip}" "pkill -f 'python.*app.py' || true; PID=\$(lsof -ti tcp:8000 || true); [ -n \"\$PID\" ] && kill \$PID || true"
    sleep 2
    if check_http_down "${ip}" 8000; then
      ok "Backend_2 stopped on ${ip}"
    else
      fail "Backend_2 still responding on ${ip}:8000"
    fi
  done
}

# -------- Logic for Selection of processes --------

usage () {
  cat <<EOF
Usage:
  $(basename "$0") --all
  $(basename "$0") --pick
  $(basename "$0") [--rabbitmq] [--db] [--frontend] [--backend1] [--backend2]

--pick     : interactive prompt to choose exactly two platforms
--all      : stop everything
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
  echo "Pick exactly TWO to stop (comma-separated), or type 'all'"
  echo "  1) rabbitmq   2) db   3) frontend   4) backend1   5) backend2"
  read -r -p "Choice: " CHOICE

  if [[ "$CHOICE" == "all" ]]; then
    do_selected rabbitmq db frontend backend1 backend2
    return
  fi

  # normalize input
  CHOICE="${CHOICE// /}"
  IFS=',' read -r A B <<<"$CHOICE"

  declare -A map=( ["1"]="rabbitmq" ["2"]="db" ["3"]="frontend" ["4"]="backend1" ["5"]="backend2"
                   ["rabbitmq"]="rabbitmq" ["db"]="db" ["frontend"]="frontend" ["backend1"]="backend1" ["backend2"]="backend2" )

  T1="${map[$A]:-}"
  T2="${map[$B]:-}"

  if [[ -z "$T1" || -z "$T2" || "$T1" == "$T2" ]]; then
    fail "Please choose two distinct valid options."
    exit 2
  fi
  do_selected "$T1" "$T2"
}

# -------- Main Program --------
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
