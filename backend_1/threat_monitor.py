#!/usr/bin/env python3
import os
import json
import pika
import psycopg2
from datetime import datetime
from flask import Flask, request, jsonify

app = Flask(__name__)

RABBIT_HOST = os.getenv("RABBIT_HOST", "rmq1")
RABBIT_USER = os.getenv("RABBIT_USER", "hayk")
RABBIT_PASS = os.getenv("RABBIT_PASS", "it490")
RABBIT_QUEUE = os.getenv("RABBIT_QUEUE", "threat_events")

DB_HOST = os.getenv("DB_HOST", "35.236.236.76")   
DB_NAME = os.getenv("DB_NAME", "wtfdb")
DB_USER = os.getenv("DB_USER", "wtfuser")
DB_PASS = os.getenv("DB_PASS", "wtfpass")

def get_rabbit_channel():
    creds = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
    params = pika.ConnectionParameters(host=RABBIT_HOST, credentials=creds)
    conn = pika.BlockingConnection(params)
    ch = conn.channel()
    ch.queue_declare(queue=RABBIT_QUEUE, durable=True)
    return conn, ch

def get_db_conn():
    return psycopg2.connect(
        host=DB_HOST,
        dbname=DB_NAME,
        user=DB_USER,
        password=DB_PASS,
    )

def init_db():
    conn = get_db_conn()
    cur = conn.cursor()
    cur.execute("""
        CREATE TABLE IF NOT EXISTS threat_events (
            id SERIAL PRIMARY KEY,
            source_host VARCHAR(64),
            jail        VARCHAR(64),
            ip          VARCHAR(64),
            event_time  TIMESTAMP,
            action      VARCHAR(16),
            raw_json    JSONB
        );
    """)
    conn.commit()
    cur.close()
    conn.close()


@app.route("/threat/fail2ban-event", methods=["POST"])
def receive_fail2ban_event():
    """
    Called by Fail2Ban 'threat-monitoring' action.
    Example JSON:
    {
      "source_host": "backend1",
      "jail": "backend-ssh",
      "ip": "5.187.97.40",
      "timestamp": "2025-11-28T06:35:37+00:00",
      "action": "ban"
    }
    """
    data = request.get_json(force=True, silent=True)
    if not data:
        return jsonify({"error": "invalid JSON"}), 400

    source_host = data.get("source_host", "unknown")
    jail        = data.get("jail", "unknown")
    ip          = data.get("ip", "unknown")
    action      = data.get("action", "unknown")
    ts_raw      = data.get("timestamp")

    # Normalize timestamp
    try:
        event_time = datetime.fromisoformat(ts_raw.replace("Z", "+00:00")) if ts_raw else datetime.utcnow()
    except Exception:
        event_time = datetime.utcnow()

    # 1) Publish to RabbitMQ
    try:
        conn, ch = get_rabbit_channel()
        message = {
            "source_host": source_host,
            "jail": jail,
            "ip": ip,
            "action": action,
            "event_time": event_time.isoformat()
        }
        ch.basic_publish(
            exchange="",
            routing_key=RABBIT_QUEUE,
            body=json.dumps(message),
            properties=pika.BasicProperties(
                delivery_mode=2  # persistent
            )
        )
        conn.close()
    except Exception as e:
        app.logger.error(f"Failed to publish threat event to RabbitMQ: {e}")

    try:
        conn = get_db_conn()
        cur = conn.cursor()
        cur.execute("""
            INSERT INTO threat_events (source_host, jail, ip, event_time, action, raw_json)
            VALUES (%s, %s, %s, %s, %s, %s)
        """, (source_host, jail, ip, event_time, action, json.dumps(data)))
        conn.commit()
        cur.close()
        conn.close()
    except Exception as e:
        app.logger.error(f"Failed to insert threat event into DB: {e}")

    return jsonify({"status": "ok"}), 200

@app.route("/threat/events", methods=["GET"])
def list_events():
    """
    Simple API your frontend can call to show recent threat events.
    ?limit=50 (optional)
    """
    limit = int(request.args.get("limit", 50))

    try:
        conn = get_db_conn()
        cur = conn.cursor()
        cur.execute("""
            SELECT source_host, jail, ip, event_time, action
            FROM threat_events
            ORDER BY event_time DESC
            LIMIT %s
        """, (limit,))
        rows = cur.fetchall()
        cur.close()
        conn.close()
    except Exception as e:
        app.logger.error(f"Failed to fetch threat events: {e}")
        return jsonify({"error": "db error"}), 500

    events = []
    for r in rows:
        events.append({
            "source_host": r[0],
            "jail": r[1],
            "ip": r[2],
            "event_time": r[3].isoformat(),
            "action": r[4],
        })

    return jsonify({"events": events})

if __name__ == "__main__":
    try:
        init_db()
    except Exception as e:
        print("DB init failed:", e)

    app.run(host="0.0.0.0", port=5000)
