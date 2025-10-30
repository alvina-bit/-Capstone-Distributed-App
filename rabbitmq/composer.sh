#!/usr/bin/env bash
set -euo pipefail

# Load env
if [ -f .env ]; then
  source .env
else
  echo "Missing .env with VM IPs"; exit 1
fi

# Helper to POST JSON to an Agent
call_agent () {
  local IP="$1"; shift
  local JSON="$1"
  curl -sS -X POST -H 'Content-Type: application/json' "http://${IP}:${AGENT_PORT}/start" -d "${JSON}"
}

echo "[1/5] Start RabbitMQ"
call_agent "$RABBIT_IP" '{"cmd":["bash","-lc","sudo systemctl start rabbitmq-server"]}'

echo "[2/5] Start PostgreSQL"
call_agent "$DB_IP" '{"cmd":["bash","-lc","sudo systemctl start postgresql"]}'

echo "[3/5] Start FRONTEND (port 7012)"
call_agent "$FRONTEND_IP" '{"cmd":["bash","-lc","./run.sh"],"cwd":"/home/USER/frontend"}'

echo "[4/5] Start BACKEND_1"
call_agent "$BACKEND1_IP" '{"cmd":["bash","-lc","./run.sh"],"cwd":"/home/USER/backend"}'

echo "[5/5] Start BACKEND_2"
call_agent "$BACKEND2_IP" '{"cmd":["bash","-lc","./run.sh"],"cwd":"/home/USER/backend"}'

echo ""
echo "Health checks:"
for TAG in "RabbitMQ $RABBIT_IP" "DB $DB_IP" "Frontend $FRONTEND_IP" "Backend1 $BACKEND1_IP" "Backend2 $BACKEND2_IP"; do
  NAME=$(echo $TAG | awk '{print $1}'); IP=$(echo $TAG | awk '{print $2}')
  printf "%-9s: " "$NAME"
  curl -s "http://${IP}:${AGENT_PORT}/status"
  echo
done

echo ""
echo "Try:"
echo "  curl -s http://${FRONTEND_IP}:7012/"
echo "  curl -s -X POST http://${BACKEND1_IP}:5000/send -H 'Content-Type: application/json' -d '{\"message\":\"hello rabbit\"}'"

