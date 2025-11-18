#!/usr/bin/env bash
cd /home/fm362/Capstone-Group-05/backend_2 || exit

# Start each backend process in background mode and log output
nohup /usr/bin/python3 login_backend2.py > login_backend2.log 2>&1 &
nohup /usr/bin/python3 registration_backend2.py > registration_backend2.log 2>&1 &
nohup /usr/bin/python3 resetpassword2.py > resetpasswordbackend2.log 2>&1 &

echo "[+] All backend services started!"
