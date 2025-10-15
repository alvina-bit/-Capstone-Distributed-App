#!/usr/bin/env python3
import subprocess, os, signal
from flask import Flask, request, jsonify

app = Flask(__name__)
# Where we keep pidfiles for the local service this agent manages
SERVICE_PID = os.path.expanduser("~/agent/service.pid")

def _is_running(pidfile):
    if not os.path.exists(pidfile): return False
    try:
        with open(pidfile) as f: pid = int(f.read().strip())
        os.kill(pid, 0)
        return True
    except: return False

@app.route("/start", methods=["POST"])
def start():
    if _is_running(SERVICE_PID):
        return jsonify({"ok": True, "msg": "already running"}), 200
    cmd = request.json.get("cmd")
    workdir = request.json.get("cwd", None)
    if not cmd: return jsonify({"ok": False, "error": "cmd required"}), 400
    proc = subprocess.Popen(cmd, cwd=workdir, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    with open(SERVICE_PID, "w") as f: f.write(str(proc.pid))
    return jsonify({"ok": True, "pid": proc.pid})

@app.route("/stop", methods=["POST"])
def stop():
    if not _is_running(SERVICE_PID):
        return jsonify({"ok": True, "msg": "not running"})
    with open(SERVICE_PID) as f: pid = int(f.read().strip())
    try:
        os.kill(pid, signal.SIGTERM)
    except: pass
    try: os.remove(SERVICE_PID)
    except: pass
    return jsonify({"ok": True, "msg": "stopped"})

@app.route("/status")
def status():
    return jsonify({"running": _is_running(SERVICE_PID)})

@app.route("/health")
def health():
    return "OK", 200

if __name__ == "__main__":
    app.run(host="0.0.0.0", port=8000)

