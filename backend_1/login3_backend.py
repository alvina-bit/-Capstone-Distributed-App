import os
import json
import pika

from connection import create_rabbit_connection, declare_quorum_queue


NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")


LOGIN_F2B_QUEUE = "Login_frontend_to_backend_q5"
LOGIN_B2DB_QUEUE = "Login_backend_to_database_q5"


try:
    connection = create_rabbit_connection()
    channel = connection.channel()

    # Declare quorum queues
    declare_quorum_queue(channel, LOGIN_F2B_QUEUE)
    declare_quorum_queue(channel, LOGIN_B2DB_QUEUE)

    print("[✔] Connection to RabbitMQ cluster established successfully.")
    print("[+] Login quorum queues have been declared and are ready.\n")

except Exception as e:
    print(f"[✖] Error: Could not connect to RabbitMQ → {e}")
    raise SystemExit(1)

# Processing Frontend > Backend messages

def process_frontend_message(ch, method, properties, body):
    """
    Handles incoming login requests from the frontend
    and forwards them to the database for verification.
    """
    data = json.loads(body)
    print(f"[Frontend → Backend] Received raw message: {data}")

    payload = data.get("payload", {}) or {}
    # normalize keys to lowercase for flexibility
    payload = {k.lower(): v for k, v in payload.items()}

    # Extract username/email & password
    user_input = (
        payload.get("username")
        or payload.get("email")
        or payload.get("user")
    )
    password = (
        payload.get("password")
        or payload.get("pass")
        or payload.get("pwd")
    )

    # Extract client IP (prefer payload, fall back to top-level just in case)
    client_ip = (
        payload.get("client_ip")
        or payload.get("ip")
        or data.get("client_ip")
        or data.get("ip")
    )

    if user_input and password:
        login_payload = {
            "username": user_input,
            "password": password,
	    "client_ip": client_ip or "UNKNOWN_IP"
        }

        channel.basic_publish(
            exchange="",
            routing_key=LOGIN_B2DB_QUEUE,
            body=json.dumps(login_payload),
            properties=pika.BasicProperties(delivery_mode=2),
        )

        print(f"[Backend → Database] Forwarded login info: {login_payload}\n")
    else:
        print("[!] Invalid data received from frontend (missing username/email or password).")

# Start consuming messages from frontend > backend queue

channel.basic_consume(
    queue=LOGIN_F2B_QUEUE,
    on_message_callback=process_frontend_message,
    auto_ack=True,
    arguments={"x-priority": CONSUMER_PRIORITY},
)

print("[🟢] Login backend is active and listening for messages...")
print("[ℹ] Press CTRL + C to stop.\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠] Interrupted manually. Closing connection...")
    try:
        connection.close()
    except Exception:
        pass
    print("[✔] RabbitMQ connection closed. Exiting gracefully.")
