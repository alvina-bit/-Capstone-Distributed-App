import subprocess
import sys
import time
import os

SERVICES = [
    ("login_backend2.py", "login_backend2.log"),
    ("registration_backend2.py", "registration_backend2.log"),
    ("resetpassword2.py", "resetpassword_backend2.log")
]

processes = {}

def start_service(script, logfile_name):
    log_path = os.path.join(os.getcwd(), logfile_name)
    print(f"[supervisor] Starting {script} -> {logfile_name}")

    log_file = open(log_path, "a+")
    proc = subprocess.Popen([sys.executable, script], stdout=log_file, stderr=log_file)

    # Store process + log filename (NOT file object!)
    processes[script] = {
        "process": proc,
        "logfile": logfile_name
    }


def restart_service(script):
    info = processes[script]
    logfile_name = info["logfile"]

    print(f"[supervisor] {script} crashed — RESTARTING")
    start_service(script, logfile_name)


def main():
    print("[supervisor] Backend2 Supervisor Started")

    # Start all backend services
    for script, logfile in SERVICES:
        start_service(script, logfile)

    # Continuous monitor loop
    while True:
        for script, info in processes.items():
            proc = info["process"]
            if proc.poll() is not None:
                print(f"[supervisor] Detected crash in {script}")
                restart_service(script)

        time.sleep(2)


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        print("\n[supervisor] Shutting down...")
        for info in processes.values():
            info["process"].terminate()
