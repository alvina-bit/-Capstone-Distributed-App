#!/usr/bin/env bash
# ==========================================
# app_autostart.sh — Launch & verify all Capstone services (no logs)
# ==========================================

set -u -o pipefail

# === Load environment ===
ENV_FILE="/home/aa3375/IT490/reactapp/Capstone-Group-05/ips.env"
if [ -f "$ENV_FILE" ]; then
  source "$ENV_FILE"
else
  echo "Missing ips.env — cannot continue."
  exit 1
fi

SSH_OPTS=(-o BatchMode=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=6)
SSH_KEY_OPT="${SSH_KEY:+-i "$SSH_KEY"}"

echo "[APP AUTOSTART] Launching Capstone applications..."
echo "-----------------------------------------------------"

# === Backend 1 ===
echo "[Backend1] Launching backend1script.py..."
ssh -n -f "${SSH_OPTS[@]}" $SSH_KEY_OPT "aa3375@${BACKEND1_IP}" \
"cd /home/jma88/IT490/Capstone-Group-05/backend_2 && nohup python3 backend1script.py >/dev/null 2>&1 &" \
&& echo "Backend1 start command sent." || echo "Backend1 failed to start."

# === Database ===
echo "[Database] Launching database.sh..."
ssh -n -f "${SSH_OPTS[@]}" $SSH_KEY_OPT "aa3375@${DB_IP}" \
"cd /home/sa2787/Capstone-Group-05/database && nohup bash database.sh >/dev/null 2>&1 &" \
&& echo "Database start command sent." || echo "Database failed to start."

# === Backend 2 ===
echo "[Backend2] Launching run_files.py..."
ssh -n -f "${SSH_OPTS[@]}" $SSH_KEY_OPT "aa3375@${BACKEND2_IP}" \
"cd /home/fm362/Capstone-Group-05/backend_2 && nohup python3 run_files.py >/dev/null 2>&1 &" \
&& echo "Backend2 start command sent." || echo "Backend2 failed to start."

# === Frontend Consumer ===
echo "[Frontend] Launching rmq_listener.php..."
nohup php /home/aa3375/IT490/reactapp/Capstone-Group-05/frontend/rmq_listener.php >/dev/null 2>&1 &
echo "Frontend listener started."

echo "-----------------------------------------------------"
echo "[STATUS] Verifying all services..."
sleep 8

# === Check Backend1 (5001/5002) ===
if ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "aa3375@${BACKEND1_IP}" "sudo lsof -i:5001 -i:5002 >/dev/null 2>&1"; then
  echo "Backend1 is UP (ports 5001/5002 active)"
else
  echo "Backend1 seems DOWN (no ports listening)"
fi

# === Check Backend2 (RabbitMQ connection) ===
if ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "aa3375@${BACKEND2_IP}" \
"sudo lsof -i -P -n | grep -q '5672.*ESTABLISHED'"; then
  echo "Backend2 is UP (connected to RabbitMQ)"
else
  echo "Backend2 seems DOWN (no active RabbitMQ connection)"
fi

# === Check Database (port 5432) ===
if ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "aa3375@${DB_IP}" "sudo lsof -i:5432 >/dev/null 2>&1"; then
  echo "Database is UP (port 5432 listening)"
else
  echo "Database seems DOWN"
fi

# === Check RabbitMQ (port 5672) ===
if nc -z "${RABBIT_IP}" 5672 >/dev/null 2>&1; then
  echo "RabbitMQ is UP (port 5672 open)"
else
  echo "RabbitMQ seems DOWN"
fi

# === Check Frontend Apache (7012) ===
if ss -tulpn | grep -q ":7012"; then
  echo "Frontend Apache is running (port 7012)"
else
  echo "Frontend Apache not running"
fi

echo "-----------------------------------------------------"
echo "[DONE] System startup complete — verify in RabbitMQ UI."

