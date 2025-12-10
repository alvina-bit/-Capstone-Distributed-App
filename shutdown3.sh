#!/usr/bin/env bash
# shutdown2.sh — Stop WTF?! (Choose 2 functions or shutdown ALL services)

set -u -o pipefail

# -------- Colors --------
GREEN="\e[32m"
RED="\e[31m"
YELLOW="\e[33m"
NO_COLOR="\e[0m"

<<<<<<< HEAD
# Load IPs
=======
# -------- Load IPs / config --------
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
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

<<<<<<< HEAD
# Helpers
=======
# -------- Helpers --------
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
say() { echo -e "${YELLOW}$*${NO_COLOR}"; }
ok()  { echo -e "${GREEN}$*${NO_COLOR}"; }
fail(){ echo -e "${RED}$*${NO_COLOR}"; }

<<<<<<< HEAD
# Run remote command via SSH
=======
# Run remote command via SSH (non-interactive sudo)
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
ssh_do () {
  local USER="$1" HOST="$2" CMD="$3"
  ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${USER}@${HOST}" "sudo -n bash -lc '$CMD'"
}

<<<<<<< HEAD
# Agent Function (still here if you need it elsewhere, but not used for shutdowns now)
=======
# Agent Function to connect to external shells
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
agent_do () {
  local HOST="$1" SHELL="$2"
  curl -sS -m 10 --connect-timeout 5 \
    -X POST -H 'Content-Type: application/json' \
    "http://${HOST}:${AGENT_PORT}/start" \
    -d "{\"cmd\":[\"bash\",\"-lc\",\"${SHELL//\"/\\\"}\"]}" >/dev/null
}

<<<<<<< HEAD
# Check that a systemd service is inactive on remote host
=======
# Check that a systemd service is inactive on remote host (via SSH)
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
check_systemd_inactive () {
  local USER="$1" HOST="$2" UNIT="$3"
  if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${USER}@${HOST}" "systemctl is-active --quiet ${UNIT}"; then
    # still active
    return 1
  else
    return 0
  fi
}

<<<<<<< HEAD
# Check that an HTTP port is down (used for RabbitMQ/DB checks if you want later)
=======
# Check that an HTTP port is DOWN (ex. if curl fails)
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
check_http_down () {
  local HOST="$1" PORT="$2"
  if curl -sS -m 3 --connect-timeout 2 "http://${HOST}:${PORT}/" >/dev/null; then
    # still responding
    return 1
  else
    return 0
  fi
}

<<<<<<< HEAD
# Stop Services

stop_rabbitmq () {
  say "Displaying Current Status of RabbitMQ..."
  ssh_do "${RABBIT_USER}" "${RABBIT_IP}" "systemctl status rabbitmq-server"
=======
# Stop Services (Independent Functions)

stop_rabbitmq () {
  say "Displaying Current Status of RabbitMQ..."
  ssh_do "${RABBIT_USER}" "${RABBIT_IP}" "systemctl status rabbitmq-server";
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
  say "Stopping RabbitMQ on ${RABBIT_IP}..."
  if ssh_do "${RABBIT_USER}" "${RABBIT_IP}" "systemctl stop rabbitmq-server"; then
    sleep 2
    if check_systemd_inactive "${RABBIT_USER}" "${RABBIT_IP}" "rabbitmq-server"; then
      ok "RabbitMQ stopped"
      say "Confirming Shutdown Status of RabbitMQ..."
<<<<<<< HEAD
      ssh_do "${RABBIT_USER}" "${RABBIT_IP}" "systemctl status rabbitmq-server"
=======
      ssh_do "${RABBIT_USER}" "${RABBIT_IP}" "systemctl status rabbitmq-server";
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
    else
      fail "RabbitMQ still running"
    fi
  else
    fail "Failed to issue stop for RabbitMQ"
  fi
}

stop_postgres () {
  say "Displaying Current Status of PostgreSQL..."
<<<<<<< HEAD
  ssh_do "${DB_USER}" "${DB_IP}" "systemctl status postgresql"
=======
  ssh_do "${DB_USER}" "${DB_IP}" "systemctl status postgresql";
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
  say "Stopping PostgreSQL on ${DB_IP}..."
  if ssh_do "${DB_USER}" "${DB_IP}" "systemctl stop postgresql || systemctl stop postgresql@* || true"; then
    sleep 2
    if check_systemd_inactive "${DB_USER}" "${DB_IP}" "postgresql"; then
      ok "PostgreSQL stopped"
      say "Confirming Shutdown Status of PostgreSQL..."
<<<<<<< HEAD
      ssh_do "${DB_USER}" "${DB_IP}" "systemctl status postgresql"
    else
=======
      ssh_do "${DB_USER}" "${DB_IP}" "systemctl status postgresql";
    else
      # Some distros use instance units; try generic check
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
      if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${DB_USER}@${DB_IP}" "pg_isready -q" ; then
        fail "PostgreSQL still accepting connections"
      else
        ok "PostgreSQL appears down"
      fi
    fi
  else
    fail "Failed to issue stop for PostgreSQL"
  fi
}

stop_frontend () {
<<<<<<< HEAD
  say "Stopping PHP Frontend (Apache2) on frontend nodes via SSH..."
  for HOST in "${FRONTEND_IP:-}" "${FRONTEND2_IP:-}"; do
    [ -z "$HOST" ] && continue
    say "  - Target: ${HOST}"

    say "    Displaying current Apache2 status on ${HOST}..."
    ssh_do "${FRONTEND_USER}" "${HOST}" "systemctl status apache2 || true"

    say "    Stopping Apache2 on ${HOST}..."
    if ssh_do "${FRONTEND_USER}" "${HOST}" "systemctl stop apache2 || systemctl stop apache2@* || true"; then
      sleep 2
      if check_systemd_inactive "${FRONTEND_USER}" "${HOST}" "apache2"; then
        ok "Frontend Apache2 stopped on ${HOST}"
        say "    Confirming shutdown status of Apache2 on ${HOST}..."
        ssh_do "${FRONTEND_USER}" "${HOST}" "systemctl status apache2 || true"
      else
        fail "Apache2 still active on ${HOST}"
      fi
    else
      fail "Failed to issue stop for Apache2 on ${HOST}"
    fi
  done
}

stop_backend1 () {
  say "Stopping Python Backend_1 (backend1script_CLUSTER.py) on backend1 nodes via SSH..."
  for HOST in "${BACKEND1_IP:-}" "${BACKEND1_2_IP:-}"; do
    [ -z "$HOST" ] && continue
    say "  - Target: ${HOST}"

    ssh_do "${BACKEND1_USER}" "${HOST}" "
      # Kill by script name
      pkill -f 'backend1script_CLUSTER.py' || pkill -f 'python.*backend1script_CLUSTER.py' || true

      # Extra safety: kill any python processes from backend_1 directory
      PIDS=\$(ps aux | grep '[p]ython' | grep '/home/jma88/IT490/Capstone-Group-05/backend_1' | awk '{print \$2}')
      if [ -n \"\$PIDS\" ]; then
        kill \$PIDS || true
      fi
    "

    # Verify something is still not running
    if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${BACKEND1_USER}@${HOST}" \
        "pgrep -f 'backend1script_CLUSTER.py' >/dev/null"; then
      fail "backend1script_CLUSTER.py still running on ${HOST}"
    else
      ok "Backend_1 processes stopped on ${HOST}"
    fi
  done
}

stop_backend2 () {
  say "Stopping Python Backend_2 (backend2_supervisor.py) on backend2 nodes via SSH..."
  for HOST in "${BACKEND2_IP:-}" "${BACKEND2_2_IP:-}"; do
    [ -z "$HOST" ] && continue
    say "  - Target: ${HOST}"

    ssh_do "${BACKEND2_USER}" "${HOST}" "
      # Kill by script name
      pkill -f 'backend2_supervisor.py' || pkill -f 'python.*backend2_supervisor.py' || true

      # Extra safety: kill any python processes from backend_2 directory
      PIDS=\$(ps aux | grep '[p]ython' | grep '/home/fm362/Capstone-Group-05/backend_2' | awk '{print \$2}')
      if [ -n \"\$PIDS\" ]; then
        kill \$PIDS || true
      fi
    "

    # Verify something is still not running
    if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${BACKEND2_USER}@${HOST}" \
        "pgrep -f 'backend2_supervisor.py' >/dev/null"; then
      fail "backend2_supervisor.py still running on ${HOST}"
    else
      ok "Backend_2 processes stopped on ${HOST}"
    fi
  done
=======
    say "Displaying Current Status of PHP Frontend on Port 7012"
  ssh_do "${FRONTEND_USER}" "${FRONTEND_IP}" "systemctl status apache2";
  say "Stopping Frontend on ${FRONTEND_IP}..."
  if ssh_do "${FRONTEND_USER}" "${FRONTEND_IP}" "systemctl stop apache2 || systemctl stop apache2@* || true"; then
    sleep 2
    if check_systemd_inactive "${FRONTEND_USER}" "${FRONTEND_IP}" "postgresql"; then
      ok "Frontend Stopped"
      say "Confirming Shutdown Status of Frontend..."
      ssh_do "${FRONTEND_USER}" "${FRONTEND_IP}" "systemctl status apache2";
    else
      if ssh -o BatchMode=yes -o StrictHostKeyChecking=no ${SSH_KEY_OPT:-} "${FRONTEND_USER}@${FRONTEND_IP}" "pg_isready -q" ; then
        fail "${GREEN}Frontend stopped successfully"
      else
        ok "Frontend appears down"
      fi
    fi
  else
    fail "Failed to issue stop for Frontend"
  fi
}


stop_backend1 () {
  say "Stopping Python Backend_1 (port 8000) on ${BACKEND1_IP} via Agent..."
  agent_do "${BACKEND1_IP}" "pkill -f 'python.*app.py' || true; PID=\$(lsof -ti tcp:8000 || true); [ -n \"\$PID\" ] && kill \$PID || true"
  sleep 2
  if check_http_down "${BACKEND1_IP}" 8000; then
    ok "Backend_1 stopped"
  else
    fail "Backend_1 still responding on 8000"
  fi
}

stop_backend2 () {
  say "Stopping Python Backend_2 (port 8000) on ${BACKEND2_IP} via Agent..."
  agent_do "${BACKEND2_IP}" "pkill -f 'python.*app.py' || true; PID=\$(lsof -ti tcp:8000 || true); [ -n \"\$PID\" ] && kill \$PID || true"
  sleep 2
  if check_http_down "${BACKEND2_IP}" 8000; then
    ok "Backend_2 stopped"
  else
    fail "Backend_2 still responding on 8000"
  fi
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
}

# Logic for Selection of processes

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

<<<<<<< HEAD
=======
  # normalize input
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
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

# Main Program Usage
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
