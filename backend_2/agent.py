#!/usr/bin/env python3
import subprocess, os, signal, sys
from flask import Flask, request, jsonify
from datetime import datetime

app = Flask(__name__)
SERVICE_PID = os.path.expanduser("~/agent/service.pid")
LOG_FILE = "/tmp/agent_startup.log"

def log(msg):
    timestamp = datetime.now().strftime("%H:%M:%S")
    print(f"[{timestamp}] {msg}")
    with open(LOG_FILE, "a") as f:
        f.write(f"[{timestamp}] {msg}\n")

def _is_running(pidfile):
    if not os.path.exists(pidfile): return False
    try:
        with open(pidfile) as f:
            pid = int(f.read().strip())
        os.kill(pid, 0)
        return True
    except:
        return False

@app.route("/start", methods=["POST"])
def start():
    if _is_running(SERVICE_PID):
        log("Service already running — skipping new start.")
        return jsonify({"ok": True, "msg": "already running"}), 200

    cmd = request.json.get("cmd")
    workdir = request.json.get("cwd", None)
    if not cmd:
        log("ERROR: /start called without 'cmd'.")
        return jsonify({"ok": False, "error": "cmd required"}), 400

    try:
        proc = subprocess.Popen(cmd, cwd=workdir,
                                stdout=subprocess.DEVNULL,
                                stderr=subprocess.DEVNULL)
        with open(SERVICE_PID, "w") as f:
            f.write(str(proc.pid))
        log(f"Started process {proc.pid} in {workdir or os.getcwd()} → {cmd}")
        return jsonify({"ok": True, "pid": proc.pid})
    except Exception as e:
        log(f"ERROR starting process: {e}")
        return jsonify({"ok": False, "error": str(e)}), 500

@app.route("/stop", methods=["POST"])
def stop():
    if not _is_running(SERVICE_PID):
        log("Stop requested, but service not running.")
        return jsonify({"ok": True, "msg": "not running"})
    try:
        with open(SERVICE_PID) as f:
            pid = int(f.read().strip())
        os.kill(pid, signal.SIGTERM)
        os.remove(SERVICE_PID)
        log(f"Stopped process {pid}.")
        return jsonify({"ok": True, "msg": "stopped"})
    except Exception as e:
        log(f"ERROR stopping process: {e}")
        return jsonify({"ok": False, "error": str(e)}), 500

@app.route("/status")
def status():
    running = _is_running(SERVICE_PID)
    log(f"Status check: {'running' if running else 'not running'}.")
    return jsonify({"running": running})

@app.route("/health")
def health():
    return "OK", 200

if __name__ == "__main__":
    try:
        log("Starting agent on port 8000 ...")
        app.run(host="0.0.0.0", port=8000)
    except Exception as e:
        log(f"FATAL ERROR: {e}")
        sys.exit(1)@app.route("/status")
def statusx
