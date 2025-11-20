#!/usr/bin/env bash
cd ~/Capstone-Group-05/backend_2 || exit

echo "[+] Starting Backend2 Supervisor..."

nohup /usr/bin/python3 backend2_supervisor.py > supervisor.log 2>&1 &
