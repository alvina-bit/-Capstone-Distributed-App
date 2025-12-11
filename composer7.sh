#!/usr/bin/bash
set -u -o pipefail

# =========================
# Load env
# =========================
if [ -f ips.env ]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo "Missing ips.env with VM IPs"
  exit 1
fi

AGENT_PORT="${AGENT_PORT:-8000}"

# =========================
# SSH Settings
# =========================
<<<<<<< HEAD
# FIXED QUOTING HERE
SSH_KEY_OPT=${SSH_KEY:+-i "$SSH_KEY"}
=======
SSH_KEY_OPT="${SSH_KEY:+-i "$SSH_KEY"}"
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
SSH_OPTS=(
  -o BatchMode=yes
  -o StrictHostKeyChecking=accept-new
  -o ConnectTimeout=6
  -o ServerAliveInterval=5
  -o ServerAliveCountMax=1
)

SSH_USER="${SSH_USER:-$USER}"

RABBIT_USER="${RABBIT_USER:-$SSH_USER}"
DB_USER="${DB_USER:-$SSH_USER}"
FRONTEND_USER="${FRONTEND_USER:-$SSH_USER}"
BACKEND1_USER="${BACKEND1_USER:-$SSH_USER}"
BACKEND2_USER="${BACKEND2_USER:-$SSH_USER}"

# =========================
# Helper: call agent
# =========================
call_agent () {
  local IP="$1"; shift
  local JSON="$1"
  curl -sS -m 12 --connect-timeout 6 \
       -X POST -H 'Content-Type: application/json' \
       "http://${IP}:${AGENT_PORT}/start" -d "${JSON}"
}

# Run a step (Agent) but DO NOT exit on failure; print status and continue
run_step () {
  local LABEL="$1"; shift
  local IP="$1"; shift
  local JSON="$1"

  printf "[%s] %s ... " "$(date +%H:%M:%S)" "$LABEL"
  if OUTPUT="$(call_agent "$IP" "$JSON" 2>&1)"; then
    echo "OK"
  else
    echo "FAIL"
    echo "    └─ $OUTPUT"
  fi
}

# SSH command step
run_ssh_step () {
  local LABEL="$1"; shift
  local USER="$1"; shift
  local IP="$1"; shift
  local REMOTE_CMD="$1"

  printf "[%s] %s ... " "$(date +%H:%M:%S)" "$LABEL"
  if OUTPUT="$(ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${USER}@${IP}" \
      "sudo -n bash -lc '$REMOTE_CMD'" 2>&1)"; then
    echo "OK"
  else
    echo "FAIL"
    echo "    └─ $OUTPUT"
  fi
}

run_ssh_bg_step () {
  local LABEL="$1"; shift
  local USER="$1"; shift
  local IP="$1"; shift
  local REMOTE_CMD="$1"   # e.g. "cd /path && python3 backend1script_CLUSTER.py"

  printf "[%s] %s ... " "$(date +%H:%M:%S)" "$LABEL"

  # Run REMOTE_CMD in background on the remote host and return immediately
  if OUTPUT="$(
    ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${USER}@${IP}" \
      "sudo -n bash -lc '(${REMOTE_CMD}) >> /var/log/wtf_orchestrator.log 2>&1 & disown'"
    2>&1
  )"; then
    echo "OK"
  else
    echo "FAIL"
    echo "    └─ $OUTPUT"
  fi
}


# =========================
# 1) RabbitMQ: start all nodes
# =========================
for VAR in RABBIT_IP RABBIT2_IP RABBIT3_IP; do
  IP="${!VAR:-}"
  [ -z "$IP" ] && continue
  run_ssh_step "Start RABBITMQ (${VAR} -> ${IP})" "$RABBIT_USER" "$IP" \
    "systemctl start rabbitmq-server && systemctl --no-pager --full status rabbitmq-server | sed -n '1,5p'"
done

# =========================
# 2) Database: start all nodes
# =========================
for VAR in DB_IP DB2_IP DB3_IP; do
  IP="${!VAR:-}"
  [ -z "$IP" ] && continue
  run_ssh_step "Start DATABASE (${VAR} -> ${IP})" "$DB_USER" "$IP" \
    "systemctl start postgresql && systemctl --no-pager --full status postgresql | sed -n '1,5p'"
done

# =========================
# 3) Frontend: start all Apache nodes
# =========================
for VAR in FRONTEND_IP FRONTEND2_IP; do
  IP="${!VAR:-}"
  [ -z "$IP" ] && continue
  run_ssh_step "Start FRONTEND (${VAR} -> ${IP})" "$FRONTEND_USER" "$IP" \
    "systemctl start apache2 && systemctl --no-pager --full status apache2 | sed -n '1,5p'"
done

# 4) Backend 1 nodes
if [ -n "${BACKEND1_IP:-}" ]; then
  run_ssh_bg_step "Start BACKEND_1 Primary" "$BACKEND1_USER" "$BACKEND1_IP" \
    "cd /home/jma88/IT490/Capstone-Group-05/backend_1 && ([ -x ./run.sh ] && ./run.sh || python3 backend1script_CLUSTER.py)"
fi

if [ -n "${BACKEND1_2_IP:-}" ]; then
  run_ssh_bg_step "Start BACKEND_1 Secondary" "$BACKEND1_USER" "$BACKEND1_2_IP" \
    "cd /home/aa3375/IT490/Capstone-Group-05/backend_1 && ([ -x ./run.sh ] && ./run.sh || python3 backend1script_CLUSTER.py)"
fi

# 5) Backend 2 nodes
if [ -n "${BACKEND2_IP:-}" ]; then
  run_ssh_bg_step "Start BACKEND_2 Primary" "$BACKEND2_USER" "$BACKEND2_IP" \
    "cd /home/fm362/Capstone-Group-05/backend_2 && ([ -x ./run.sh ] && ./run.sh || bash start_supervisor.sh)"
fi

if [ -n "${BACKEND2_2_IP:-}" ]; then
  run_ssh_bg_step "Start BACKEND_2 Secondary" "$BACKEND2_USER" "$BACKEND2_2_IP" \
    "cd /home/sa2787/Capstone-Group-05/backend_2 && ([ -x ./run.sh ] && ./run.sh || bash start_supervisor.sh)"
fi


# =========================
<<<<<<< HEAD
# HEALTH CHECKS
# =========================

health_checks() {
  echo
  echo '================================'
  echo ' Health checks - services / SSH '
  echo '================================'

  # ------------------------------
  # RabbitMQ nodes
  # ------------------------------
  for VAR in RABBIT_IP RABBIT2_IP RABBIT3_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "RabbitMQ status ${VAR} -> ${IP}" "$RABBIT_USER" "$IP" '
      if systemctl is-active --quiet rabbitmq-server; then
        echo "rabbitmq-server: ACTIVE"
      else
        echo "rabbitmq-server: INACTIVE"
      fi
    '
  done

  # ------------------------------
  # PostgreSQL nodes
  # ------------------------------
  for VAR in DB_IP DB2_IP DB3_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "PostgreSQL status ${VAR} -> ${IP}" "$DB_USER" "$IP" '
      if systemctl is-active --quiet postgresql; then
        echo "postgresql: ACTIVE"
      else
        echo "postgresql: INACTIVE"
      fi
    '
  done

  # ------------------------------
  # Frontend (Apache) nodes
  # ------------------------------
  for VAR in FRONTEND_IP FRONTEND2_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "Apache status ${VAR} -> ${IP}" "$FRONTEND_USER" "$IP" '
      if systemctl is-active --quiet apache2; then
        echo "apache2: ACTIVE"
      elif systemctl is-active --quiet httpd; then
        echo "httpd: ACTIVE"
      else
        echo "apache/httpd: INACTIVE"
      fi
    '
  done

  # ------------------------------
  # Backend 1 nodes (python3)
  # ------------------------------
  for VAR in BACKEND1_IP BACKEND1_2_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "Backend1 python3 ${VAR} -> ${IP}" "$BACKEND1_USER" "$IP" '
      echo "python3 backend processes:"
      ps aux | grep python3 | grep -E "login_backend|registration_backend|resetpassword" || echo "No backend python3 processes detected"
    '
  done

  # ------------------------------
  # Backend 2 nodes (python3)
  # ------------------------------
  for VAR in BACKEND2_IP BACKEND2_2_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "Backend2 python3 ${VAR} -> ${IP}" "$BACKEND2_USER" "$IP" '
      echo "python3 backend processes:"
      ps aux | grep python3 | grep -E "login_backend|registration_backend|resetpassword" || echo "No backend python3 processes detected"
    '
  done
}

# Simple wrapper that you can reuse elsewhere
status_summary() {
  echo
  echo "[STATUS] Environment summary"
  health_checks
  echo "[STATUS] Done"
}

# =========================
# RUN SUMMARY + DONE
# =========================

status_summary

echo
echo "[DONE] Orchestration finished (per-node status above)"
=======
# STATUS SUMMARY
# =========================
status_summary() {
  echo -e "\n[STATUS] Environment summary"

  # ================
  # RabbitMQ nodes
  # ================
  for VAR in RABBIT_IP RABBIT2_IP RABBIT3_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "RabbitMQ status (${VAR} -> ${IP})" "$RABBIT_USER" "$IP" \
      "if systemctl is-active --quiet rabbitmq-server; then
         echo -e '\e[32mACTIVE\e[0m rabbitmq-server';
       else
         echo -e '\e[31mINACTIVE\e[0m rabbitmq-server';
       fi"
  done

  # =================
  # PostgreSQL nodes
  # =================
  for VAR in DB_IP DB2_IP DB3_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "PostgreSQL status (${VAR} -> ${IP})" "$DB_USER" "$IP" \
      "if systemctl is-active --quiet postgresql; then
         echo -e '\e[32mACTIVE\e[0m postgresql';
       else
         echo -e '\e[31mINACTIVE\e[0m postgresql';
       fi"
  done

  # ===============
  # Frontend nodes
  # ===============
  for VAR in FRONTEND_IP FRONTEND2_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "Apache status (${VAR} -> ${IP})" "$FRONTEND_USER" "$IP" \
      "if systemctl is-active --quiet apache2; then
         echo -e '\e[32mACTIVE\e[0m apache2';
       else
         echo -e '\e[31mINACTIVE\e[0m apache2';
       fi"
  done

  # =====================
  # Backend1 nodes
  # =====================
  for VAR in BACKEND1_1_IP BACKEND1_2_IP; do
    IP="${!VAR:-}"
    [ -z "$IP" ] && continue
    run_ssh_step "Backend1 services (${VAR} -> ${IP})\" \"$SSH_USER\" \"$IP\" "
      check() {
        if pgrep -f \"\$1\" >/dev/null; then
          echo -e \"\e[32mACTIVE\e[0m \$1\";
        else
          echo -e \"\e[31mINACTIVE\e[0m \$1\";
        fi
      }
      check registration_backend.py
      check login_backend.py
      check resetpassword.py
    "
  done

  # =====================
  # Backend2 node(s)
  # =====================
  for VAR in BACKEND2_1_IP; do
    IP=\"${!VAR:-}\"
    [ -z \"\$IP\" ] && continue
    run_ssh_step \"Backend2 services (${VAR} -> ${IP})\" \"$SSH_USER\" \"$IP\" "
      check() {
        if pgrep -f \"\$1\" >/dev/null; then
          echo -e \"\e[32mACTIVE\e[0m \$1\";
        else
          echo -e \"\e[31mINACTIVE\e[0m \$1\";
        fi
      }
      check registration_backend.py
      check login_backend.py
      check resetpassword.py
    "
  done

  # =====================
  # Load Balancer node(s)
  # =====================
  for VAR in LB_IP; do
    IP=\"${!VAR:-}\"
    [ -z \"\$IP\" ] && continue
    run_ssh_step \"Load Balancer status (${VAR} -> ${IP})\" \"$SSH_USER\" \"$IP\" \
      \"if systemctl is-active --quiet haproxy; then
         echo -e '\\e[32mACTIVE\\e[0m haproxy';
       else
         echo -e '\\e[31mINACTIVE\\e[0m haproxy';
       fi

       if systemctl is-active --quiet nginx; then
         echo -e '\\e[32mACTIVE\\e[0m nginx';
       else
         echo -e '\\e[31mINACTIVE\\e[0m nginx';
       fi\"
  done

  echo \"[STATUS] Done\"
}

# =========================
# Agent health checks (if agents deployed)
# =========================
echo
echo "Health checks (Agents):"
for TAG in \
  "Rabbit1 $RABBIT_IP" \
  "Rabbit2 $RABBIT2_IP" \
  "Rabbit3 $RABBIT3_IP" \
  "DB1 $DB_IP" \
  "DB2 $DB2_IP" \
  "DB3 $DB3_IP" \
  "Frontend1 $FRONTEND_IP" \
  "Frontend2 $FRONTEND2_IP" \
  "Backend1_1 $BACKEND1_IP" \
  "Backend1_2 $BACKEND1_2_IP" \
  "Backend2_1 $BACKEND2_IP" \
  "Backend2_2 $BACKEND2_2_IP"
do
  NAME=$(echo "$TAG" | awk '{print $1}')
  IP=$(echo "$TAG"   | awk '{print $2}')
  [ -z "$IP" ] && continue
  printf "  %-11s: " "$NAME"
  if curl -s -m 5 "http://${IP}:${AGENT_PORT}/status" >/dev/null; then
    echo "reachable"
  else
    echo "unreachable"
  fi
done

echo
echo "[DONE] Orchestration finished (per-node status above)"


>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
