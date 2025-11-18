import subprocess, sys, time

services = [
    "login_backend2.py",
    "resetpassword2.py",
    "registeration_backend2.py",

]

processes = []
try:
    for s in services:
        print(f"[runner] starting {s}")
        p = subprocess.Popen([sys.executable, s], stdout=None, stderr=None)
        processes.append(p)

    while True:
        for i, p in enumerate(processes):
            ret = p.poll()
            if ret is not None:
                svc = services[i]
                print(f"[runner] {svc} crashed (exit {ret}), restarting...")
                processes[i] = subprocess.Popen([sys.executable, svc])
        time.sleep(2)
except KeyboardInterrupt:
    print("[runner] stopping...")
finally:
    for p in processes:
        p.terminate()
