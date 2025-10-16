#!/usr/bin/env bash
# Fault-tolerant composer: tries every step; failures don't stop the script.
set -u -o pipefail

# Load env
if [ -f ips.env ]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo "Missing ips.env with VM IPs"; exit 1
fi

# Defaults (in case AGENT_PORT wasn't set)
AGENT_PORT="${AGENT_PORT:-8000}"

# Helper: POST JSON to an Agent /start with timeouts
call_agent () {
  local IP="$1"; shift
  local JSON="$1"
  curl -sS -m 12 --connect-timeout 6 \
       -X POST -H 'Content-Type: application/json' \
       "http://${IP}:${AGENT_PORT}/start" -d "${JSON}"
}

# Run a step but DO NOT exit on failure; print status and continue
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

echo "[START] Orchestration begins"

# 1/5 RabbitMQ
run_step "Start RABBITMQ" "$RABBIT_IP" \
'{"cmd":["bash","-lc","sudo systemctl start rabbitmq-server"]}'

# 2/5 Database
run_step "Start DATABASE (PostgreSQL)" "$DB_IP" \
'{"cmd":["bash","-lc","sudo systemctl start postgresql"]}'

# 3/5 Frontend
run_step "Start FRONTEND (PHP on 7012)" "$FRONTEND_IP" \
'{"cmd":["bash","-lc","./run.sh"],"cwd":"/home/aa3375/IT490/reactapp/Capstone-Group-05/frontend"}'

# 4/5 Backend 1
run_step "Start BACKEND_1" "$BACKEND1_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 send.py"],"cwd":"/home/jma88/IT490/Capstone-Group-05/backend_1"}'

# 5/5 Backend 2
run_step "Start BACKEND_2" "$BACKEND2_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 app.py"],"cwd":"/home/fm362/Capstone-Group-05/backend_2"}'

echo
echo "Health checks (Agents):"
for TAG in "RabbitMQ $RABBIT_IP" "DB $DB_IP" "Frontend $FRONTEND_IP" "Backend1 $BACKEND1_IP" "Backend2 $BACKEND2_IP"; do
  NAME=$(echo "$TAG" | awk '{print $1}')
  IP=$(echo "$TAG"   | awk '{print $2}')
  printf "  %-9s: " "$NAME"
  # per-call timeout so a dead agent doesn't hang the loop
  if curl -s -m 5 "http://${IP}:${AGENT_PORT}/status" >/dev/null; then
    echo "reachable"
  else
    echo "unreachable"
  fi
done

echo
echo "App checks:"
printf "  Frontend (7012): "
curl -s -m 5 "http://${FRONTEND_IP}:7012/" || echo "unreachable"

echo
echo "[DONE] Orchestration finished (with per-step status above)"

