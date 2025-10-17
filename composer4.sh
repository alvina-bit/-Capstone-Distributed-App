#!/usr/bin/env bash
# Fault-tolerant composer: tries every step; failures don't stop the script.
set -o pipefail  # keep pipefail
# NOTE: deliberately NOT using `set -e` so we keep going on failures.
# Be careful with -u: we now preflight all vars before use.

# Load env
if [ -f ips.env ]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo "Missing ips.env with VM IPs"; exit 1
fi

# Preflight required vars to avoid surprises with `set -u`
REQ_VARS=(RABBIT_IP DB_IP FRONTEND_IP BACKEND1_IP BACKEND2_IP)
MISSING=0
for v in "${REQ_VARS[@]}"; do
  if [ -z "${!v:-}" ]; then
    echo "Missing required var: $v"
    MISSING=1
  fi
done
[ "$MISSING" -eq 1 ] && { echo "Fix ips.env and re-run."; exit 1; }

# Defaults
AGENT_PORT="${AGENT_PORT:-8000}"

# Helper: POST JSON to an Agent /start with timeouts; fail on HTTP >=400
call_agent () {
  local IP="$1"; shift
  local JSON="$1"
  curl -sS -f -m 20 --connect-timeout 8 \
       -X POST -H 'Content-Type: application/json' \
       "http://${IP}:${AGENT_PORT}/start" -d "${JSON}"
}

# Run a step; print outcome + response body (on error)
run_step () {
  local LABEL="$1"; shift
  local IP="$1"; shift
  local JSON="$1"

  printf "[%s] %s ... " "$(date +%H:%M:%S)" "$LABEL"
  local OUTPUT
  if OUTPUT="$(call_agent "$IP" "$JSON" 2>&1)"; then
    echo "OK"
  else
    echo "FAIL"
    printf "    └─ %s\n" "$OUTPUT"
  fi
}

echo "[START] Orchestration begins"

# 1/5 RabbitMQ (use enable --now, then check active)
run_step "Start RABBITMQ" "$RABBIT_IP" \
'{"cmd":["bash","-lc","sudo systemctl enable --now rabbitmq-server || sudo systemctl start rabbitmq-server && sudo systemctl is-active --quiet rabbitmq-server && echo ACTIVE || (sudo systemctl status rabbitmq-server --no-pager -l; exit 1)"]}'

# 2/5 Database
run_step "Start DATABASE (PostgreSQL)" "$DB_IP" \
'{"cmd":["bash","-lc","sudo systemctl enable --now postgresql || sudo systemctl start postgresql && sudo systemctl is-active --quiet postgresql && echo ACTIVE || (sudo systemctl status postgresql --no-pager -l; exit 1)"]}'

# 3/5 Frontend
run_step "Start FRONTEND (PHP on 7012)" "$FRONTEND_IP" \
'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || ./run.sh"],"cwd":"/home/aa3375/IT490/reactapp/Capstone-Group-05/frontend"}'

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
  if curl -s -m 5 -f "http://${IP}:${AGENT_PORT}/status" >/dev/null; then
    echo "reachable"
  else
    echo "unreachable"
  fi
done

echo
echo "Service checks on RabbitMQ host:"
# Probe AMQP 5672 and Management 15672 (no creds needed just to see a TCP accept)
if curl -s -m 3 "http://${RABBIT_IP}:15672/" >/dev/null; then
  echo "  15672 (Mgmt UI): reachable"
else
  echo "  15672 (Mgmt UI): unreachable"
fi
# AMQP TCP probe using bash + /dev/tcp (works if enabled)
( echo > /dev/tcp/"$RABBIT_IP"/5672 ) >/dev/null 2>&1 && \
  echo "  5672  (AMQP)   : reachable" || echo "  5672  (AMQP)   : unreachable"

echo
echo "App checks:"
printf "  Frontend (7012): "
curl -s -m 5 "http://${FRONTEND_IP}:7012/" || echo "unreachable"

echo
echo "[DONE] Orchestration finished (see statuses above)"
