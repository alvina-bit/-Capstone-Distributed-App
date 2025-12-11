import pika
import json
import os
import time
import logging

# ------------------------------------------------------------
# Node Establishment
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# Logging for Threat Monitoring (for Fail2Ban)
# ------------------------------------------------------------
LOG_PATH = "/var/log/wtf-app.log"

logging.basicConfig(
    filename=LOG_PATH,
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s"
)

# ------------------------------------------------------------
# RabbitMQ Cluster & Credentials
# ------------------------------------------------------------
RABBITMQ_NODES = [
    {'host': 'rmq1', 'port': 5672},
    {'host': 'rmq2', 'port': 5672},
    {'host': 'rmq3', 'port': 5672},
    {'host': 'rmq4', 'port': 5672},
    {'host': 'rmq5', 'port': 5672},
]

USERNAME = 'hayk'
PASSWORD = 'it490'
VHOST = '/'


def connect_rabbit():
    """Loop through RMQ nodes until successful connection."""
    while True:
        for node in RABBITMQ_NODES:
            try:
                print(f"[🔌] Attempting connection to {node['host']}:{node['port']}")

                credentials = pika.PlainCredentials(USERNAME, PASSWORD)
                parameters = pika.ConnectionParameters(
                    host=node['host'],
                    port=node['port'],
                    virtual_host=VHOST,
                    credentials=credentials,
                    heartbeat=30,
                    connection_attempts=3,
                    retry_delay=2,
                    socket_timeout=3
                )

                connection = pika.BlockingConnection(parameters)
                channel = connection.channel()

                # Declare quorum queues
                channel.queue_declare(
                    queue='Login_database_to_backend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )
                channel.queue_declare(
                    queue='Login_backend_to_frontend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )

                print(f"[✔] Connected to {node['host']}")
                return connection, channel

            except Exception as e:
                print(f"[❌] RabbitMQ node {node['host']} FAILED: {e}")

        print("[⏳] All nodes failed — retrying in 5s...")
        time.sleep(5)


# ------------------------------------------------------------
# Message Handler
# ------------------------------------------------------------
def process_database_message(ch, method, properties, body):
    """
    Handles login verification results received from database
    and sends the response to the frontend.
    Also logs failed logins for Fail2Ban-based threat monitoring.
    """
    try:
        data = json.loads(body)
        print(f"[Database → Backend2] Received DB response: {data}")

        ok = data.get("ok", False)
        user_info = data.get("user", {})

        # Try to resolve email from user_info first, fall back to top-level
        email = None
        if isinstance(user_info, dict):
            email = user_info.get("email")
        if email is None:
            email = data.get("email", "UNKNOWN_EMAIL")

        # Client IP should be passed through from frontend/backend1 in the message
        client_ip = data.get("client_ip", "UNKNOWN_IP")

        if ok:
            frontend_message = {
                "status": "success",
                "email": email,
                "user": user_info,
                "info": "Login successful!"
            }

            # Optional: log successful login (good for auditing)
            logging.info(f"[SUCCESS_LOGIN] IP={client_ip} email={email}")

        else:
            frontend_message = {
                "status": "failed",
                "info": data.get("error", "Invalid credentials.")
            }

            # 🔥 This is what Fail2Ban will match on
            reason = data.get("error", "Invalid credentials.")
            logging.info(f"[FAILED_LOGIN] IP={client_ip} email={email} reason=\"{reason}\"")

        channel.basic_publish(
            exchange='',
            routing_key='Login_backend_to_frontend_q5',
            body=json.dumps(frontend_message),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend2 → Frontend] Sent: {frontend_message}\n")

        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[⚠️] Error processing message: {e}\n")


# ------------------------------------------------------------
# Main loop — safe reconnecting consumer
# ------------------------------------------------------------
while True:
    connection, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue='Login_database_to_backend_q5',
            on_message_callback=process_database_message,
            auto_ack=False,
            arguments={'x-priority': CONSUMER_PRIORITY}
        )

        print("[🟢] Login Backend2 is listening for DB messages...\n")
        channel.start_consuming()

    except KeyboardInterrupt:
        print("\n[⚠️] Stopping Login Backend2 listener...")
        try:
            connection.close()
        except:
            pass
        print("[✔] Connection closed cleanly.")
        break

    except Exception as e:
        print(f"[❗] Lost connection. Reason: {e}")
        print("[♻] Reconnecting...")
        try:
            connection.close()
        except:
            pass

        time.sleep(2)
        continue
