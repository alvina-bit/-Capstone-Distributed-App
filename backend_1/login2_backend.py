# login_db_worker.py

import os
import json
import pika
import bcrypt

from connection import create_rabbit_connection, declare_quorum_queue

# Queue names
LOGIN_B2DB_QUEUE = "Login_frontend_to_backend_q5"
LOGIN_DB2B_QUEUE = "Login_backend_to_database_q5"  # response queue (you can rename)

NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[DB WORKER] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# =========================
# DB Connection (pseudo)
# =========================
# Replace this with your real DB connection logic (psycopg2, mysql-connector, etc.)
def get_db_connection():
    # Example for PostgreSQL using psycopg2:
    import psycopg2
    return psycopg2.connect(
         host=os.getenv("DB_HOST", "35.236.236.76 "),
         dbname=os.getenv("DB_NAME", "wtf_app"),
         user=os.getenv("DB_USER", "wtf_user"),
         password=os.getenv("DB_PASS", "wtf_pass"),
     )
    raise NotImplementedError("Implement get_db_connection() with your DB details")

# Helper: verify password using bcrypt
def verify_password(plain_password: str, stored_hash: str) -> bool:
    return bcrypt.checkpw(
        plain_password.encode("utf-8"),
        stored_hash.encode("utf-8")
    )

# =========================
# RabbitMQ Setup
# =========================

try:
    connection = create_rabbit_connection()
    channel = connection.channel()

    declare_quorum_queue(channel, LOGIN_B2DB_QUEUE)
    declare_quorum_queue(channel, LOGIN_DB2B_QUEUE)

    print("[✔] DB worker connected to RabbitMQ and declared login queues.")
except Exception as e:
    print(f"[✖] DB worker: Could not connect to RabbitMQ → {e}")
    raise SystemExit(1)

# =========================
# Login Processing
# =========================

def process_login_request(ch, method, properties, body):
    """
    Consumes login requests from LOGIN_B2DB_QUEUE, checks DB,
    verifies bcrypt hash, and publishes result.
    """
    try:
        data = json.loads(body)
    except json.JSONDecodeError:
        print("[!] Invalid JSON in login message")
        return

    username_or_email = data.get("username")
    plain_password = data.get("password")

    print(f"[DB] Received login request for user/email: {username_or_email}")

    if not username_or_email or not plain_password:
        print("[!] Missing username/email or password in login payload")
        return

    # 1) Connect to DB
    try:
        db_conn = get_db_connection()
        cursor = db_conn.cursor()
    except Exception as e:
        print(f"[✖] DB connection error: {e}")
        return

    user_row = None
    try:
        # Example SQL (Postgres-style). Adjust table/column names as needed:
        # Assuming the registration worker stored the bcrypt hash in `password` column.
        query = """
            SELECT id, username, email, password
            FROM users
            WHERE username = %s OR email = %s
            LIMIT 1
        """
        cursor.execute(query, (username_or_email, username_or_email))
        user_row = cursor.fetchone()
    except Exception as e:
        print(f"[✖] DB query error: {e}")
    finally:
        db_conn.close()

    if not user_row:
        print("[DB] No user found with that username/email")
        response = {
            "status": "fail",
            "reason": "invalid_credentials"
        }
    else:
        # Adjust indices based on your actual SELECT:
        user_id = user_row[0]
        db_username = user_row[1]
        db_email = user_row[2]
        stored_hash = user_row[3]   # bcrypt hash we stored at registration

        if verify_password(plain_password, stored_hash):
            print(f"[DB] Login success for user_id={user_id}")
            response = {
                "status": "success",
                "user_id": user_id,
                "username": db_username,
                "email": db_email,
            }
        else:
            print(f"[DB] Login failed (bad password) for {username_or_email}")
            response = {
                "status": "fail",
                "reason": "invalid_credentials"
            }

    # 3) Publish result back to backend (or directly to frontend, depending on your design)
    try:
        channel.basic_publish(
            exchange="",
            routing_key=LOGIN_DB2B_QUEUE,
            body=json.dumps(response),
            properties=pika.BasicProperties(delivery_mode=2),
        )
        print(f"[DB → Backend] Sent login result: {response}\n")
    except Exception as e:
        print(f"[✖] Failed to publish login result: {e}")

# =========================
# Start Consuming
# =========================

channel.basic_consume(
    queue=LOGIN_B2DB_QUEUE,
    on_message_callback=process_login_request,
    auto_ack=True,
    arguments={"x-priority": CONSUMER_PRIORITY},
)

print("[🟢] Login DB worker is listening for login requests...")
print("[ℹ] Press CTRL + C to stop.\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠] DB worker interrupted. Closing connection...")
    try:
        connection.close()
    except Exception:
        pass
    print("[✔] DB worker RabbitMQ connection closed. Exiting.")
