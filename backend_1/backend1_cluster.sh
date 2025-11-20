#!/bin/bash
# Script to start all backend1 Python services in the background

# ===== CONFIG =====
APP_DIR="/home/jma88/IT490/Capstone-Group-05/backend_1"
LOG_DIR="/var/log/wtf_backends"

# Node role for clustering: PRIMARY on backend1, SECONDARY on backend1-2
# You can override this by exporting NODE_ROLE before calling the script.
NODE_ROLE="${NODE_ROLE:-PRIMARY}"
# ==================

echo "=== Starting Backend Services (NODE_ROLE=$NODE_ROLE) ==="

# Create log directory
mkdir -p "$LOG_DIR"

# Go to app directory
cd "$APP_DIR" || exit 1

start_service() {
    local script_name="$1"
    local log_name="$2"

    echo "Starting $script_name as $NODE_ROLE ..."
    NODE_ROLE="$NODE_ROLE" nohup /usr/bin/python3 "$script_name" > "$LOG_DIR/$log_name" 2>&1 &
    echo "Started $script_name (PID $!)"
}

# Start registration backend
start_service "registration_backend.py" "registration.log"

# Start reset password backend
start_service "resetpassword.py" "resetpassword.log"

# Start login backend
start_service "login_backend.py" "login.log"

echo "=== All services started successfully (NODE_ROLE=$NODE_ROLE) ==="
