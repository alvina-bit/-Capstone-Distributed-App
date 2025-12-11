#!/usr/bin/env python3
import subprocess
import sys
import time
import os
from pathlib import Path

# Directory
BASE_DIR = Path("/home/jma88/IT490/Capstone-Group-05/backend_1")

# Backend services
SERVICES = [
    "login_backend1.py",
    "registration_backend1.py",
    "reset_password_backend1.py",
    "api_backend1.py",
    "rsvp_backend1.py",
    "ratings_backend1.py",
    "events_backend1.py",
]

# Logging
LOG_DIR = Path("/var/log/wtf_backends")
ENABLE_LOGGING = True   

# NODE SETUP
NODE_ROLE = "PRIMARY"     # SECONDARY on backend1-2

def ensure_logs():
    if ENABLE_LOGGING:
        LOG_DIR.mkdir(parents=True, exist_ok=True)

def start_service(script_name):
    script_path = BASE_DIR / script_name
    if not script_path.exists():
        print(f"[runner] ERROR: {script_path} not found!")
        return None

    # Build environment with NODE_ROLE
    env = os.environ.copy()
    env["NODE_ROLE"] = NODE_ROLE

    # Logging
    stdout = stderr = None
    if ENABLE_LOGGING:
        log_file = LOG_DIR / f"{script_name}.log"
        stdout = open(log_file, "a")
        stderr = stdout

    print(f"[runner] Starting {script_name} as {NODE_ROLE}")
    return subprocess.Popen(
        [sys.executable, str(script_path)],
        cwd=str(BASE_DIR),
        env=env,
        stdout=stdout,
        stderr=stderr
    )

def main():
    os.chdir(BASE_DIR)
    ensure_logs()

    processes = []
    try:
        # Start all services
        for svc in SERVICES:
            p = start_service(svc)
            processes.append(p)

        # Monitor and restart crashed processes
        while True:
            for i, p in enumerate(processes):
                if p is None:
                    continue
                ret = p.poll()
                if ret is not None:
                    svc = SERVICES[i]
                    print(f"[runner] {svc} crashed (exit {ret}), restarting...")
                    processes[i] = start_service(svc)
            time.sleep(2)

    except KeyboardInterrupt:
        print("[runner] stopping...")

    finally:
        for p in processes:
            if p:
                p.terminate()


if __name__ == "__main__":
    main()

