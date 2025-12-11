import subprocess
import sys
import time
import os

SERVICES = [
    ("login_backend2q.py", "login_backend2q.log"),
    ("registration_backend2q.py", "registration_backend2q.log"),
    ("resetpassword2_q.py", "resetpassword2_q.log"),
    ("login_threatmonitoring.py", "login_threatmonitoring.log"),
    ("events_backend2.py", "events_backend2.log"),
    ("ratings_backend2.py","ratings_backend2.log"),
    ("Rsvp_backend2.py","Rsvp_backend2.log")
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
