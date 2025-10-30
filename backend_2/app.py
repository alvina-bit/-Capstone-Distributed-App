#!/usr/bin/env python3
from flask import Flask, request, jsonify
import pika, threading, os, psycopg2



RABBIT_HOST = os.getenv("RABBIT_HOST","34.130.27.222") 
RABBIT_USER = os.getenv("RABBIT_USER","hayk")
RABBIT_PASS = os.getenv("RABBIT_PASS","it490")
DB_HOST     = os.getenv("DB_HOST")
DB_NAME     = os.getenv("DB_NAME","wtf_app")
DB_USER     = os.getenv("DB_USER","wtf_user")
DB_PASS     = os.getenv("DB_PASS","wtf_pass")

app = Flask(__name__)


def db_insert(msg):
    try:
        conn = psycopg2.connect(host=DB_HOST, dbname=DB_NAME, user=DB_USER, password=DB_PASS)
        cur = conn.cursor()
        cur.execute("INSERT INTO messages (content) VALUES (%s)", (msg,))
        conn.commit()
        cur.close(); conn.close()
    except Exception as e:
        print("DB insert error:", e)

# RabbitMQ setup
def mq_channel():
    creds = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
    params = pika.ConnectionParameters(RABBIT_HOST, 5672, '/', creds)
    conn = pika.BlockingConnection(params)
    ch = conn.channel()
    ch.queue_declare(queue='wtf_queue', durable=True)
    ch.queue_declare(queue='wtf_results', durable=True)
    return conn, ch

@app.route("/health")
def health(): return "OK", 200

@app.route("/send", methods=["POST"])
def send():
    msg = request.json.get("message","")
    conn, ch = mq_channel()
    ch.basic_publish(exchange='', routing_key='wtf_queue', body=msg)
    conn.close()
    db_insert(msg)
    return jsonify({"ok": True, "sent": msg})

def consumer():
    while True:
        try:
            conn, ch = mq_channel()
            for method, props, body in ch.consume('wtf_queue', inactivity_timeout=5, auto_ack=True):
                if body:
                    text = body.decode()
                    # Doing some processing 
                    result = text.upper()
                    ch.basic_publish(exchange='', routing_key='wtf_results', body=result)
            conn.close()
        except Exception as e:
            import traceback
            print("Consumer loop error:", e)
            traceback.print_exc()


if __name__ == "__main__":
    # starting consumer thread
    t = threading.Thread(target=consumer, daemon=True); t.start()
    app.run(host="0.0.0.0", port=5001)

