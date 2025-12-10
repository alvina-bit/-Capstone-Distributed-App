#!/usr/bin/env bash.
set -u -o pipefail

# Load env
if [ -f ips.env ]; then
  # shellcheck disable=SC1091
  source ips.env
else
  echo "Missing ips.env with VM IPs"; exit 1
fi

AGENT_PORT="${AGENT_PORT:-8000}"

# SSH Settings
SSH_KEY_OPT="${SSH_KEY:+-i "$SSH_KEY"}"
SSH_OPTS=(-o BatchMode=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=6 -o ServerAliveInterval=5 -o ServerAliveCountMax=1)
SSH_USER="${SSH_USER:-$USER}"
RABBIT_USER="${RABBIT_USER:-$SSH_USER}"
DB_USER="${DB_USER:-$SSH_USER}"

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

echo "[START] Orchestration begins"

# 1/5 RabbitMQ via SSH
run_ssh_step "Start RABBITMQ (systemd)" "$RABBIT_USER" "$RABBIT_IP" "systemctl start rabbitmq-server && systemctl --no-pager --full status rabbitmq-server | sed -n '1,5p'"

# 2/5 Database via SSH
run_ssh_step "Start DATABASE (PostgreSQL)" "$DB_USER" "$DB_IP" "systemctl start postgresql && systemctl --no-pager --full status postgresql | sed -n '1,5p'"

# 3/5 Frontend
run_ssh_step "Start FRONTEND (PHP on 7012)" "$FRONTEND_USER" "$FRONTEND_IP" "systemctl start apache2 && systemctl status apache2 | sed -n '1,5p'" 

# 4/5 Backend 1
run_step "Start BACKEND_1" "$BACKEND1_IP" \
'{"cmd":["bash","-lc","echo -e \"\e[36m[BACKEND_1]\e[0m\"; \
python3 -m pip show pika flask | awk \"BEGIN{FS=\":\"}/Name|Version/{print \$2}\""], \
"cwd":"/home/jma88/IT490/Capstone-Group-05/backend_1"}'
# '{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 send.py"],"cwd":"/home/jma88/IT490/Capstone-Group-05/backend_1"}'

# 5/5 Backend 2
run_step "Start BACKEND_2" "$BACKEND2_IP" \
'{"cmd":["bash","-lc","echo -e \"\e[36m[BACKEND_2]\e[0m\"; \
python3 -m pip show pika flask | awk \"BEGIN{FS=\":\"}/Name|Version/{print \$2}\""], \
"cwd":"/home/fm362/Capstone-Group-05/backend_2"}'
#'{"cmd":["bash","-lc","[ -x ./run.sh ] && ./run.sh || python3 app.py"],"cwd":"/home/fm362/Capstone-Group-05/backend_2"}'

status_summary() {
  echo -e "\n[STATUS] Environment summary"
        # 1) RabbitMQ status (SSH)
        run_ssh_step "RabbitMQ status" "$RABBIT_USER" "$RABBIT_IP" \
  "sudo -n bash -c 'if systemctl is-active --quiet rabbitmq-server; then echo -e \"\e[32mACTIVE\e[0m rabbitmq-server\"; systemctl --no-pager --full status rabbitmq-server | sed -n \"1,5p\"; else echo -e \"\e[31mINACTIVE\e[0m rabbitmq-server\"; fi'"

# 2) PostgreSQL status (SSH)
run_ssh_step "PostgreSQL status" "$DB_USER" "$DB_IP" \
  "sudo -n bash -c 'if systemctl is-active --quiet postgresql; then echo -e \"\e[32mACTIVE\e[0m postgresql\"; systemctl --no-pager --full status postgresql | sed -n \"1,5p\"; else echo -e \"\e[31mINACTIVE\e[0m postgresql\"; fi'"

  # 3) Frontend (PHP on 7012) status via Agent
  # run_step "Frontend (PHP on 7012) status" "$FRONTEND_IP" \
    '{ "cmd": ["bash","-lc",
      "if ss -tulpn | grep -q \":7012\"; then echo -e \"\e[32mPORT 7012 LISTENING\e[0m\"; else echo -e \"\e[31mPORT 7012 NOT LISTENING\e[0m\"; fi;
       curl -fsS --max-time 2 http://127.0.0.1:7012 >/dev/null \
         && echo -e \"HTTP probe: \e[32mUP\e[0m\" \
         || echo -e \"HTTP probe: \e[31mDOWN\e[0m\""
     ],
     "cwd":"'/home/aa3375/IT490/reactapp/Capstone-Group-05/frontend'"}'

  # 4) Backend_1: show Flask/Pika versions via Agent
  run_step "Backend_1 (flask/pika)" "$BACKEND1_IP" \
    '{ "cmd": ["bash","-lc",
      "python3 - <<\\\"PY\\\nimport importlib.metadata as m\nfor pkg in (\"flask\",\"pika\"):\n  try:\n    print(f\"{pkg}==\"+m.version(pkg))\n  except Exception:\n    print(f\"{pkg} NOT INSTALLED\")\nPY\n\""
     ],
     "cwd":"'/home/jma88/IT490/Capstone-Group-05/backend_1'"}'

  # 5) Backend_2: show Flask/Pika versions via Agent
  run_step "Backend_2 (flask/pika)" "$BACKEND2_IP" \
    '{ "cmd": ["bash","-lc",
      "python3 - <<\\\"PY\\\nimport importlib.metadata as m\nfor pkg in (\"flask\",\"pika\"):\n  try:\n    print(f\"{pkg}==\"+m.version(pkg))\n  except Exception:\n    print(f\"{pkg} NOT INSTALLED\")\nPY\n\""
     ],
     "cwd":"'/home/fm362/Capstone-Group-05/backend_2'"}'

  echo -e "[STATUS] Done"
}

status_summary

echo
echo "Health checks (Agents):"
for TAG in "RabbitMQ $RABBIT_IP" "DB $DB_IP" "Frontend $FRONTEND_IP" "Backend1 $BACKEND1_IP" "Backend2 $BACKEND2_IP"; do
  NAME=$(echo "$TAG" | awk '{print $1}')
  IP=$(echo "$TAG"   | awk '{print $2}')
  printf "  %-9s: " "$NAME"
  if curl -s -m 5 "http://${IP}:${AGENT_PORT}/status" >/dev/null; then
    echo "reachable"
  else
    echo "unreachable"
  fi
done

echo
echo "Service checks:"
printf "  RabbitMQ service: "
ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${RABBIT_USER}@${RABBIT_IP}" "sudo -n systemctl is-active rabbitmq-server" 2>/dev/null || echo "unknown"
printf "  PostgreSQL service: "
ssh "${SSH_OPTS[@]}" $SSH_KEY_OPT "${DB_USER}@${DB_IP}" "sudo -n systemctl is-active postgresql" 2>/dev/null || echo "unknown"

echo
echo "App checks:"
printf "  Frontend (7012): "
curl -s -m 5 "http://${FRONTEND_IP}:7012/" || echo "unreachable"

echo
echo "[DONE] Orchestration finished (with per-step status above)"
