<<<<<<< HEAD
#!/usr/bin/bash
set -u -o pipefail

# =========================
# Load env
# =========================
=======
#!/usr/bin/env bash
set -u -o pipefail

# Load env
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
if [ -f ips.env ]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo "Missing ips.env with VM IPs"
  exit 1
fi

AGENT_PORT="${AGENT_PORT:-8000}"

<<<<<<< HEAD
# =========================
# SSH Settings
# =========================
SSH_KEY_OPT="${SSH_KEY:+-i "$SSH_KEY"}"
=======
# SSH / Agent settings
SSH_KEY_OPT=""
if [ -n "${SSH_KEY:-}" ]; then
  SSH_KEY_OPT="-i ${SSH_KEY}"
fi

>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
SSH_OPTS=(
  -o BatchMode=yes
  -o StrictHostKeyChecking=accept-new
  -o ConnectTimeout=6
  -o ServerAliveInterval=5
  -o ServerAliveCountMax=1
)

SSH_USER="${SSH_USER:-$USER}"
<<<<<<< HEAD

RABBIT_USER="${RABBIT_USER:-$SSH_USER}"
DB_USER="${DB_USER:-$SSH_USER}"
FRONTEND_USER="${FRONTEND_USER:-$SSH_USER}"
BACKEND1_USER="${BACKEND1_USER:-$SSH_USER}"
BACKEND2_USER="${BACKEND2_USER:-$SSH_USER}"

# =========================
# Helper: call agent
# =========================
=======
RABBIT_USER="${RABBIT_USER:-$SSH_USER}"
DB_USER="${DB_USER:-$SSH_USER}"
FRONTEND_USER="${FRONTEND_USER:-$SSH_USER}"

# Helper functions
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
call_agent () {
  local IP="$1"; shift
  local JSON="$1"
  curl -sS -m 12 --connect-timeout 6 \
       -X POST -H 'Content-Type: application/json' \
       "http://${IP}:${AGENT_PORT}/start" -d "${JSON}"
}

<<<<<<< HEAD
# Run a step (Agent) but DO NOT exit on failure; print status and continue
=======
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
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

<<<<<<< HEAD
# SSH command step
=======
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
run_ssh_step () {
  local LABEL="$1"; shift
  local USER="$1"; shift
  local IP="$1"; shift
  local REMOTE_CMD="$1"

  printf "[%s] %s ... " "$(date +%H:%M:%S)" "$LABEL"
<<<<<<< HEAD
  if OUTPUT="$(ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${USER}@${IP}" \
      "sudo -n bash -lc '$REMOTE_CMD'" 2>&1)"; then
=======
  if OUTPUT="$(ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${USER}@${IP}" "sudo -n ${REMOTE_CMD}" 2>&1)"; then
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
    echo "OK"
  else
    echo "FAIL"
    echo "    └─ $OUTPUT"
  fi
}

<<<<<<< HEAD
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
=======
# Service status via SSH (RabbitMQ, PostgreSQL, Apache, LB, etc.)
service_status_ssh () {
  local LABEL="$1"; shift
  local USER="$1"; shift
  local IP="$1"; shift
  local SERVICE="$1"

  if [ -z "$IP" ]; then
    printf "  %-24s: SKIPPED (no IP assigned)\n" "$LABEL"
    return
  fi

  printf "  %-24s (%s): " "$LABEL" "$IP"
  if ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${USER}@${IP}" "sudo -n systemctl is-active --quiet ${SERVICE}"; then
    echo -e "\e[32mACTIVE\e[0m"
  else
    echo -e "\e[31mINACTIVE\e[0m"
  fi
}

# Backend status via Agent (print Flask version)
backend_flask_status () {
  local LABEL="$1"; shift
  local IP="$1"; shift
  local CWD="$1"

  if [ -z "$IP" ]; then
    printf "  %-24s: SKIPPED (no IP assigned)\n" "$LABEL"
    return
  fi

  printf "  %-24s (%s): " "$LABEL" "$IP"

  # JSON payload to show Flask version using pip
  local JSON='{"cmd":["bash","-lc","python3 -m pip show flask 2>/dev/null | awk '\''/Version/{print $2}'\'' || echo '\''Flask NOT INSTALLED'\''"],"cwd":"'"$CWD"'"}'

  if OUTPUT="$(call_agent "$IP" "$JSON" 2>&1)"; then
    echo -e "\e[32mOK\e[0m"
    echo "      Flask: ${OUTPUT}"
  else
    echo -e "\e[31mFAIL\e[0m"
    echo "      -> ${OUTPUT}"
  fi
}

# Node list for checks
ALL_NODES=(
  "Rabbit1:${RABBIT1_IP:-${RABBIT_IP:-}}"
  "Rabbit2:${RABBIT2_IP:-}"
  "Rabbit3:${RABBIT3_IP:-}"
  "DB1:${DB_IP:-}"
  "DB2:${DB2_IP:-}"
  "DB3:${DB3_IP:-}"
  "Frontend1:${FRONTEND_IP:-}"
  "Frontend2:${FRONTEND2_IP:-}"
  "Backend1_1:${BACKEND1_IP:-}"
  "Backend1_2:${BACKEND1_2_IP:-}"
  "Backend2_1:${BACKEND2_IP:-}"
  "Backend2_2:${BACKEND2_2_IP:-}"
)

echo "[START] Orchestration begins"
echo "[CHECK] Probing agents to see if any node is already UP..."

ANY_UP=0

for ENTRY in "${ALL_NODES[@]}"; do
  NAME="${ENTRY%%:*}"
  IP="${ENTRY##*:}"

  [ -z "$IP" ] && continue

  printf "  %-12s (%s): " "$NAME" "$IP"
  if curl -s -m 5 "http://${IP}:${AGENT_PORT}/status" >/dev/null 2>&1; then
    echo "UP"
    ANY_UP=1
  else
    echo "DOWN"
  fi
done

if [ "$ANY_UP" -eq 1 ]; then
  echo
  echo "[INFO] At least one node is already UP."
  echo "       Per policy, NO services will be (re)started because the cluster is not fully down."
  echo
  echo "[STATUS] Service-level summary (existing state)"
  echo "----------------------------------------------"

  # RabbitMQ nodes
  echo "- RabbitMQ nodes:"
  service_status_ssh "RabbitMQ-1" "$RABBIT_USER" "${RABBIT1_IP:-${RABBIT_IP:-}}" "rabbitmq-server"
  service_status_ssh "RabbitMQ-2" "$RABBIT_USER" "${RABBIT2_IP:-}" "rabbitmq-server"
  service_status_ssh "RabbitMQ-3" "$RABBIT_USER" "${RABBIT3_IP:-}" "rabbitmq-server"

  # DB nodes
  echo "- PostgreSQL nodes:"
  service_status_ssh "DB-1" "$DB_USER" "${DB_IP:-}" "postgresql"
  service_status_ssh "DB-2" "$DB_USER" "${DB2_IP:-}" "postgresql"
  service_status_ssh "DB-3" "$DB_USER" "${DB3_IP:-}" "postgresql"

  # Frontend nodes
  echo "- Frontend (Apache) nodes:"
  service_status_ssh "Frontend-1" "$FRONTEND_USER" "${FRONTEND_IP:-}" "apache2"
  service_status_ssh "Frontend-2" "$FRONTEND_USER" "${FRONTEND2_IP:-}" "apache2"

  # Backend nodes
  echo "- Backend nodes (Flask version via Agent):"
  backend_flask_status "Backend1 primary"   "${BACKEND1_IP:-}"    "/home/jma88/IT490/Capstone-Group-05/backend_1" "backend1script_CLUSTER.py"
  backend_flask_status "Backend1 secondary" "${BACKEND1_2_IP:-}"  "/home/aa3375/IT490" "app.py"
  backend_flask_status "Backend2 primary"   "${BACKEND2_IP:-}"    "/home/fm362/Capstone-Group-05/backend_2"      "backend2_supervisor.py"
  backend_flask_status "Backend2 secondary" "${BACKEND2_2_IP:-}"  "/home/fm362/Capstone-Group-05/backend_2"      "backend2_supervisor.py"

  echo
  echo "[DONE] Orchestration finished (no changes made)."
  exit 0
fi

echo
echo "[INFO] All nodes appear DOWN via agent checks."
echo "       Proceeding to start ALL services on ALL nodes..."
echo

# 1) RabbitMQ cluster (all Rabbit nodes)
for RABBIT_NODE_IP in "${RABBIT1_IP:-${RABBIT_IP:-}}" "${RABBIT2_IP:-}" "${RABBIT3_IP:-}"; do
  if [ -n "$RABBIT_NODE_IP" ]; then
    run_ssh_step "Start RabbitMQ on ${RABBIT_NODE_IP}" "$RABBIT_USER" "$RABBIT_NODE_IP" \
      "systemctl start rabbitmq-server && systemctl --no-pager --full status rabbitmq-server | sed -n '1,5p'"
  fi
done

# 2) Database cluster (all DB nodes)
for DB_NODE_IP in "${DB_IP:-}" "${DB2_IP:-}" "${DB3_IP:-}"; do
  if [ -n "$DB_NODE_IP" ]; then
    run_ssh_step "Start PostgreSQL on ${DB_NODE_IP}" "$DB_USER" "$DB_NODE_IP" \
      "systemctl start postgresql && systemctl --no-pager --full status postgresql | sed -n '1,5p'"
  fi
done

# 3) Frontend nodes (all PHP/Apache)
for FE_IP in "${FRONTEND_IP:-}" "${FRONTEND2_IP:-}"; do
  if [ -n "$FE_IP" ]; then
    run_ssh_step "Start FRONTEND (Apache) on ${FE_IP}" "$FRONTEND_USER" "$FE_IP" \
      "systemctl start apache2 && systemctl --no-pager --full status apache2 | sed -n '1,5p'"
  fi
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
done

# 4) Backend 1 nodes
if [ -n "${BACKEND1_IP:-}" ]; then
<<<<<<< HEAD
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

  echo \"[STATUS] Done\"
}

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
  # Backend 1 nodes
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
  # Backend 2 nodes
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

echo
echo "[DONE] Orchestration finished (per-node status above)"
=======
  run_ssh_step "Start BACKEND_1 primary" "$BACKEND1_USER" "$BACKEND1_IP" \
    'bash -lc "cd /home/jma88/IT490/Capstone-Group-05/backend_1 && ([ -x ./run.sh ] && ./run.sh || python3 backend1script_CLUSTER.py)"'
fi

if [ -n "${BACKEND1_2_IP:-}" ]; then
  run_ssh_step "Start BACKEND_1 secondary" "$BACKEND1_USER" "$BACKEND1_2_IP" \
    'bash -lc "cd /home/jma88/IT490/Capstone-Group-05/backend_1 && ([ -x ./run.sh ] && ./run.sh || python3 backend1script_CLUSTER.py)"'
fi


# 5) Backend 2 nodes
if [ -n "${BACKEND2_IP:-}" ]; then
  run_ssh_step "Start BACKEND_2 primary" "$BACKEND2_USER" "$BACKEND2_IP" \
    'bash -lc "cd /home/fm362/Capstone-Group-05/backend_2 && ([ -x ./run.sh ] && ./run.sh || python3 app.py)"'
fi

if [ -n "${BACKEND2_2_IP:-}" ]; then
  run_ssh_step "Start BACKEND_2 secondary" "$BACKEND2_USER" "$BACKEND2_2_IP" \
    'bash -lc "cd /home/fm362/Capstone-Group-05/backend_2 && ([ -x ./run.sh ] && ./run.sh || python3 app.py)"'
fi

# Final Service Status Summary
echo
echo "[STATUS] Service-level summary (post-start)"
echo "-------------------------------------------"

# RabbitMQ nodes
echo "- RabbitMQ nodes:"
service_status_ssh "RabbitMQ-1" "$RABBIT_USER" "${RABBIT1_IP:-${RABBIT_IP:-}}" "rabbitmq-server"
service_status_ssh "RabbitMQ-2" "$RABBIT_USER" "${RABBIT2_IP:-}" "rabbitmq-server"
service_status_ssh "RabbitMQ-3" "$RABBIT_USER" "${RABBIT3_IP:-}" "rabbitmq-server"

# DB nodes
echo "- PostgreSQL nodes:"
service_status_ssh "DB-1" "$DB_USER" "${DB_IP:-}" "postgresql"
service_status_ssh "DB-2" "$DB_USER" "${DB2_IP:-}" "postgresql"
service_status_ssh "DB-3" "$DB_USER" "${DB3_IP:-}" "postgresql"

# Frontend nodes
echo "- Frontend (Apache) nodes:"
service_status_ssh "Frontend-1" "$FRONTEND_USER" "${FRONTEND_IP:-}" "apache2"
service_status_ssh "Frontend-2" "$FRONTEND_USER" "${FRONTEND2_IP:-}" "apache2"

# Backend nodes (Flask versions)
echo "- Backend nodes (Flask version via Agent):"
backend_flask_status "Backend1 primary" "${BACKEND1_IP:-}" "/home/jma88/IT490/Capstone-Group-05/backend_1"
backend_flask_status "Backend1 secondary" "${BACKEND1_2_IP:-}" "/home/jma88/IT490/Capstone-Group-05/backend_1"
backend_flask_status "Backend2 primary" "${BACKEND2_IP:-}" "/home/fm362/Capstone-Group-05/backend_2"
backend_flask_status "Backend2 secondary" "${BACKEND2_2_IP:-}" "/home/fm362/Capstone-Group-05/backend_2"

echo
echo "[DONE] Orchestration finished."
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
