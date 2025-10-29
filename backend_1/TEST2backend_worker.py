#!/usr/bin/env python3
import json, uuid, pika, traceback, datetime

# ---------- RABBITMQ CONFIG ----------
RABBIT_HOST = "34.130.27.222"
RABBIT_USER = "hayk"
RABBIT_PASS = "it490"
RABBIT_PORT = 5672

# ---------- QUEUES ----------
Q_LOGIN_REQ_F2B  = "Login_frontend_to_backend"
Q_LOGIN_RESP_B2F = "Login_backend_to_frontend"
Q_REG_REQ_F2B    = "Registration_frontend_to_backend"
Q_REG_RESP_B2F   = "Registration_backend_to_frontend"

Q_LOGIN_REQ_B2D  = "Login_backend_to_database"
Q_LOGIN_RESP_D2B = "Login_database_to_backend"
Q_REG_REQ_B2D    = "Registration_backend_to_database"
Q_REG_RESP_D2B   = "Registration_database_to_backend"

# ---------- CONNECTION HELPERS ----------
def mk_conn():
    creds = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
    return pika.BlockingConnection(
        pika.ConnectionParameters(host=RABBIT_HOST, port=RABBIT_PORT, credentials=creds, heartbeat=30)
    )

def declare_all(ch):
    for q in [
        Q_LOGIN_REQ_F2B, Q_LOGIN_RESP_B2F, Q_REG_REQ_F2B, Q_REG_RESP_B2F,
        Q_LOGIN_REQ_B2D, Q_LOGIN_RESP_D2B, Q_REG_REQ_B2D, Q_REG_RESP_D2B,
    ]:
        ch.queue_declare(queue=q, durable=True)

def publish_json(ch, queue, payload, corr_id=None):
    ch.basic_publish(
        exchange="",
        routing_key=queue,
        body=json.dumps(payload),
        properties=pika.BasicProperties(
            content_type="application/json",
            correlation_id=corr_id,
            delivery_mode=2
        )
    )
    print(f"[{datetime.datetime.now()}] → Published message to '{queue}': {json.dumps(payload)}")

# ---------- DATABASE RPC ----------
def db_rpc_call(req_queue, resp_queue, payload):
    corr = str(uuid.uuid4())
    conn = mk_conn()
    ch = conn.channel()
    declare_all(ch)

    result_holder = {"resp": None}

    def on_resp(ch2, method, props, body):
        if props.correlation_id == corr:
            result_holder["resp"] = json.loads(body)
            print(f"[{datetime.datetime.now()}] ← Received DB response from '{resp_queue}': {json.dumps(result_holder['resp'])}")
            ch2.stop_consuming()

    ch.basic_consume(queue=resp_queue, on_message_callback=on_resp, auto_ack=True)

    print(f"[{datetime.datetime.now()}] → Sending data to DB queue '{req_queue}': {json.dumps(payload)}")
    publish_json(ch, req_queue, payload, corr_id=corr)

    ch.start_consuming()  # wait for DB response
    conn.close()
    return result_holder["resp"]

# ---------- HANDLERS ----------
def handle_login(ch, method, props, body):
    try:
        msg = json.loads(body)
        print(f"\n[{datetime.datetime.now()}] 📩 Received LOGIN request from frontend: {json.dumps(msg)}")

        # Forward to DB and wait for validation
        db_resp = db_rpc_call(Q_LOGIN_REQ_B2D, Q_LOGIN_RESP_D2B, {
            "op": "login",
            "username": msg.get("username"),
            "password": msg.get("password"),
        })

        # Send result back to frontend
        print(f"[{datetime.datetime.now()}] 🔁 Sending processed LOGIN result back to frontend: {json.dumps(db_resp)}")
        publish_json(ch, Q_LOGIN_RESP_B2F, db_resp, corr_id=props.correlation_id)

        ch.basic_ack(method.delivery_tag)
        print(f"[{datetime.datetime.now()}] ✅ LOGIN processing complete for user: {msg.get('username')}\n")

    except Exception:
        traceback.print_exc()
        ch.basic_nack(method.delivery_tag, requeue=False)

def handle_registration(ch, method, props, body):
    try:
        msg = json.loads(body)
        print(f"\n[{datetime.datetime.now()}] 📩 Received REGISTRATION request from frontend: {json.dumps(msg)}")

        # Forward to DB and wait for response
        db_resp = db_rpc_call(Q_REG_REQ_B2D, Q_REG_RESP_D2B, {
            "op": "registration",
            "username": msg.get("username"),
            "email": msg.get("email"),
            "password": msg.get("password"),
        })

        # Send response to frontend
        print(f"[{datetime.datetime.now()}] 🔁 Sending processed REGISTRATION result back to frontend: {json.dumps(db_resp)}")
        publish_json(ch, Q_REG_RESP_B2F, db_resp, corr_id=props.correlation_id)

        ch.basic_ack(method.delivery_tag)
        print(f"[{datetime.datetime.now()}] ✅ REGISTRATION processing complete for user: {msg.get('username')}\n")

    except Exception:
        traceback.print_exc()
        ch.basic_nack(method.delivery_tag, requeue=False)

# ---------- MAIN ----------
def main():
    conn = mk_conn()
    ch = conn.channel()
    declare_all(ch)
    ch.basic_qos(prefetch_count=10)

    ch.basic_consume(queue=Q_LOGIN_REQ_F2B, on_message_callback=handle_login)
    ch.basic_consume(queue=Q_REG_REQ_F2B,  on_message_callback=handle_registration)

    print("[*] BACKEND WORKER ONLINE")
    print("[*] Connected to RabbitMQ broker at 34.130.27.222")
    print("[*] Waiting for frontend messages... (Press CTRL+C to stop)\n")

    try:
        ch.start_consuming()
    except KeyboardInterrupt:
        print("\n[!] Stopping consumer...")
        ch.stop_consuming()
    finally:
        conn.close()

if __name__ == "__main__":
    main()

