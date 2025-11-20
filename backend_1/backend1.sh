#!/bin/bash
# Script to start all backend1 Python services in the background

# Defining the base directory
APP_DIR="/home/jma88/IT490/Capstone-Group-05/backend_1"

# Create log directory
mkdir -p /var/log/wtf_backends
echo "=== Starting Backend Services ==="
cd "$APP_DIR" || exit 1

# Start registration backend
nohup /usr/bin/python3 registration_backend.py > /var/log/wtf_backends/registration.log 2>&1 &
echo "Started registration_backend.py (PID $!)"

# Start reset password backend
nohup /usr/bin/python3 resetpassword.py > /var/log/wtf_backends/resetpassword.log 2>&1 &
echo "Started resetpassword.py (PID $!)"

# Start login backend
nohup /usr/bin/python3 login_backend.py > /var/log/wtf_backends/login.log 2>&1 &
echo "Started login_backend.py (PID $!)"

echo "=== All services started successfully ==="

