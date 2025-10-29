#!/usr/bin/env python3
import json, os, traceback
import pika
import psycopg2
import psycopg2.extras
import bcrypt

# ---------- CONFIGURATION ----------
RABBIT_HOST = "34.130.27.222"
RABBIT_USER = "hayk"
RABBIT_PASS = "it490"

PG_USER = "jma88"
PG_PASS = "Jayden64lol$%"
PG_DB   = "wtfdatabase1"
PG_HOST = "35.221.3.64"
PG_PORT = 5432

# Queues
Q_LOGIN_REQ  = "Login_frontend_to_backend"
Q_LOGIN_RESP = "Login_backend_to_frontend"
Q_REG_REQ    = "Registration_frontend_to_backend"
Q_REG_RESP   = "Registration_backend_to_frontend"

# ---------- POSTGRESQL ----------
# def get_db():
#    conn = psycopg2.connect(
#        dbname=PG_DB,
#        user=PG_USER,
#        password=PG_PASS,
#        host=PG_HOST,
#        port=PG_PORT
#    )
#    conn.autocommit = True
#    return conn
#
# def ensure_schema(conn):
#    with conn.cursor() as cur:
#        cur.execute("""
#        CREATE TABLE IF NOT EXISTS users (
#            id SERIAL PRIMARY KEY,
#            username TEXT UNIQUE NOT NULL,
#            email TEXT UNIQUE,
#            password_hash BYTEA NOT NULL,
#            created_at TIMESTAMPTZ DEFAULT NOW()
#        );
#        """)

# def find_user(conn, username):
#    with conn.cursor(cursor_factory=psycopg2.extras.DictCursor) as cur:
#        cur.execute("SELECT * FROM users WHERE username=%s", (username,))
#        return cur.fetchone()
#
# def create_user(conn, username, email, password):
#    pw_hash = bcrypt.hashpw(password.encode(), bcrypt.gensalt())
#    with conn.cursor(cursor_factory=psycopg2.extras.DictCursor) as cur:
#        cur.execute("""
#            INSERT INTO users (username, email, password_hash)
#            VALUES (%s, %s, %s)
#            ON CONFLICT (username) DO NOTHING
#            RETURNING id, username, email;
#        """, (username, email, psycopg2.Binary(pw_hash)))
#        return cur.fetchone()

# def validate_login(conn, username, password):
#    row = find_user(conn, username)
#    if not row:
#        return False, None
#    ok = bcrypt.checkpw(password.encode(), bytes(row["password_hash"]))
#    return ok, row

# ---------- RABBITMQ ----------
def get_channel():
    credentials = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
    params = pika.ConnectionParameters(host=RABBIT_HOST, port=5672, credentials=credentials)
    connection = pika.BlockingConnection(params)
    channel = connection.channel()
    for q in [Q_LOGIN_REQ, Q_LOGIN_RESP, Q_REG_REQ, Q_REG_RESP]:
        channel.queue_declare(queue=q, durable=True)
    return connection, channel

def publish(ch, queue, payload, corr_id=None):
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

# ---------- HANDLERS ----------
def handle_login(ch, method, props, body, conn):
    try:
        msg = json.loads(body)
        username = msg.get("username")
        password = msg.get("password")

        ok, row = validate_login(conn, username, password)
        if ok:
            resp = {
                "status": "ok",
                "message": "login_success",
                "user": {"id": row["id"], "username": row["username"], "email": row["email"]}
            }
        else:
            resp = {"status": "error", "message": "invalid_credentials"}

        publish(ch, Q_LOGIN_RESP, resp, props.correlation_id)
        ch.basic_ack(method.delivery_tag)

    except Exception as e:
        traceback.print_exc()
        ch.basic_nack(method.delivery_tag, requeue=False)

def handle_registration(ch, method, props, body, conn):
    try:
        msg = json.loads(body)
        username = msg.get("username")
        email = msg.get("email")
        password = msg.get("password")

        row = create_user(conn, username, email, password)
        if row:
            resp = {"status": "ok", "message": "user_registered", "user": dict(row)}
        else:
            resp = {"status": "error", "message": "username_taken"}

        publish(ch, Q_REG_RESP, resp, props.correlation_id)
        ch.basic_ack(method.delivery_tag)

    except Exception:
        traceback.print_exc()
        ch.basic_nack(method.delivery_tag, requeue=False)

# ---------- MAIN ----------
def main():
#    conn = get_db()
#    ensure_schema(conn)
    connection, channel = get_channel()
    channel.basic_qos(prefetch_count=5)

    channel.basic_consume(Q_LOGIN_REQ, lambda ch, m, p, b: handle_login(ch, m, p, b, conn))
    channel.basic_consume(Q_REG_REQ, lambda ch, m, p, b: handle_registration(ch, m, p, b, conn))

    print("[*] Backend worker connected to RabbitMQ (34.130.27.222) and PostgreSQL (35.221.3.64).")
    print("[*] Waiting for login/registration messages...")

    try:
        channel.start_consuming()
    except KeyboardInterrupt:
        print("Stopping consumer...")
        channel.stop_consuming()
    finally:
        connection.close()
        conn.close()

 if __name__ == "__main__":
    main()

