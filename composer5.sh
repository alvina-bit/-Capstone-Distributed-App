#!/usr/bin/env bash
set -u -o pipefail

# Load env
if [ -f ips.env ]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo "Missing ips.env with VM IPs"
  exit 1
fi

AGENT_PORT="${AGENT_PORT:-8000}"

# SSH / Agent settings
SSH_KEY_OPT=""
if [ -n "${SSH_KEY:-}" ]; then
  SSH_KEY_OPT="-i ${SSH_KEY}"
fi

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

# Helper functions
call_agent () {
  local IP="$1"; shift
  local JSON="$1"
  curl -sS -m 12 --connect-timeout 6 \
       -X POST -H 'Content-Type: application/json' \
       "http://${IP}:${AGENT_PORT}/start" -d "${JSON}"
}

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

run_ssh_step () {
  local LABEL="$1"; shift
  local USER="$1"; shift
  local IP="$1"; shift
  local REMOTE_CMD="$1"

  printf "[%s] %s ... " "$(date +%H:%M:%S)" "$LABEL"
  if OUTPUT="$(ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${USER}@${IP}" "sudo -n ${REMOTE_CMD}" 2>&1)"; then
    echo "OK"
  else
    echo "FAIL"
    echo "    └─ $OUTPUT"
  fi
}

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
  "LB:${LOAD_BALANCER_IP:-}"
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
  backend_flask_status "Backend1 primary" "${BACKEND1_IP:-}" "/home/jma88/IT490/Capstone-Group-05/backend_1"
  backend_flask_status "Backend1 secondary" "${BACKEND1_2_IP:-}" "/home/jma88/IT490/Capstone-Group-05/backend_1"
  backend_flask_status "Backend2 primary" "${BACKEND2_IP:-}" "/home/fm362/Capstone-Group-05/backend_2"
  backend_flask_status "Backend2 secondary" "${BACKEND2_2_IP:-}" "/home/fm362/Capstone-Group-05/backend_2"

  # Load balancer
  echo "- Load balancer:"
  service_status_ssh "Load balancer" "$SSH_USER" "${LOAD_BALANCER_IP:-}" "haproxy"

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
done

# 4) Backend 1 nodes
if [ -n "${BACKEND1_IP:-}" ]; then
  run_step "Start BACKEND_1 primary" "$BACKEND1_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 backend1script_CLUSTER.py"],"cwd":"/home/jma88/IT490/Capstone-Group-05/backend_1"}'
fi

if [ -n "${BACKEND1_2_IP:-}" ]; then
  run_step "Start BACKEND_1 secondary" "$BACKEND1_2_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 backend1script_CLUSTER.py"],"cwd":"/home/jma88/IT490/Capstone-Group-05/backend_1"}'
fi

# 5) Backend 2 nodes
if [ -n "${BACKEND2_IP:-}" ]; then
  run_step "Start BACKEND_2 primary" "$BACKEND2_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 app.py"],"cwd":"/home/fm362/Capstone-Group-05/backend_2"}'
fi

if [ -n "${BACKEND2_2_IP:-}" ]; then
  run_step "Start BACKEND_2 secondary" "$BACKEND2_2_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 app.py"],"cwd":"/home/fm362/Capstone-Group-05/backend_2"}'
fi

# 6) Load balancer (optional)
if [ -n "${LOAD_BALANCER_IP:-}" ]; then
  # Change 'haproxy' if you use nginx or something else
  run_ssh_step "Start LOAD BALANCER" "$SSH_USER" "$LOAD_BALANCER_IP" \
    "systemctl start haproxy && systemctl --no-pager --full status haproxy | sed -n '1,5p'"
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

# Load balancer
echo "- Load balancer:"
service_status_ssh "Load balancer" "$SSH_USER" "${LOAD_BALANCER_IP:-}" "haproxy"

echo
echo "[DONE] Orchestration finished."
