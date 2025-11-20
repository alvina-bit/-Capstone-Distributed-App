import os
import time
import json
import pika
from pika.exceptions import AMQPConnectionError, ChannelClosedByBroker

# =========================
# Node Role & Priority
# =========================

NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# =========================
# RabbitMQ Cluster Config
# =========================

RABBITMQ_NODES = [
    ("rmq1", "34.130.143.24"),
    ("rmq2", "34.130.44.170"),
    ("rmq3", "34.130.153.106"),
]

RABBITMQ_PORT = 5672
USERNAME = "hayk"
PASSWORD = "it490"

credentials = pika.PlainCredentials(USERNAME, PASSWORD)

connection = None
channel = None
ACTIVE_NODE = None  # ("rmq1", "34.130.143.24")


# =========================
# Cluster-aware connection
# =========================

def connect_to_rabbitmq():
    """
    Try to connect to RabbitMQ nodes in priority order and
    declare quorum queues. If anything fails for a node,
    move on to the next.
    """
    global connection, channel, ACTIVE_NODE

    for name, host in RABBITMQ_NODES:
        conn = None
        try:
            print(f"[RMQ] Trying node {name} ({host}) ...")
            params = pika.ConnectionParameters(
                host=host,
                port=RABBITMQ_PORT,
                credentials=credentials,
                heartbeat=60,
                blocked_connection_timeout=10,
                socket_timeout=10,
                connection_attempts=1,
                retry_delay=0,
            )
            conn = pika.BlockingConnection(params)
            ch = conn.channel()

            # Declare login queues as QUORUM queues.
            # If they already exist as quorum, this is idempotent.
            queue_args = {
                "x-queue-type": "quorum",
            }

            ch.queue_declare(
                queue="Login_frontend_to_backend",
                durable=True,
                arguments=queue_args,
            )
            ch.queue_declare(
                queue="Login_backend_to_database",
                durable=True,
                arguments=queue_args,
            )

            print(f"[✔] Connected and declared quorum queues on {name} ({host})")
            connection = conn
            channel = ch
            ACTIVE_NODE = (name, host)
            return connection, channel, ACTIVE_NODE

        except Exception as e:
            print(f"[!] Node {name} ({host}) failed during connect/declare: {e}")
            try:
                if conn and not conn.is_closed:
                    conn.close()
            except Exception:
                pass
            # try next node

    raise RuntimeError("[❌] Could not connect to ANY RabbitMQ node in the cluster")


def publish_to_queue(queue_name: str, message: dict) -> bool:
    """
    Publish to the given queue using cluster failover.
    Opens a short-lived connection and tries each node in order.
    Returns True on success, False on total failure.
    """
    body = json.dumps(message)

    for name, host in RABBITMQ_NODES:
        temp_connection = None
        try:
            print(f"[RMQ-PUB] Trying to publish to '{queue_name}' via {name} ({host}) ...")
            params = pika.ConnectionParameters(
                host=host,
                port=RABBITMQ_PORT,
                credentials=credentials,
                heartbeat=60,
                blocked_connection_timeout=10,
                socket_timeout=10,
                connection_attempts=1,
                retry_delay=0,
            )
            temp_connection = pika.BlockingConnection(params)
            temp_channel = temp_connection.channel()

            queue_args = {
                "x-queue-type": "quorum",
            }
            temp_channel.queue_declare(
                queue=queue_name,
                durable=True,
                arguments=queue_args,
            )

            temp_channel.basic_publish(
                exchange="",
                routing_key=queue_name,
                body=body,
                properties=pika.BasicProperties(delivery_mode=2),
            )

            temp_connection.close()
            print(f"[✔] Published to '{queue_name}' via {name} ({host})")
            return True

        except Exception as e:
            print(f"[!] Failed to publish via {name} ({host}): {e}")
            try:
                if temp_connection and not temp_connection.is_closed:
                    temp_connection.close()
            except Exception:
                pass
            # try next node

    print(f"[❌] Failed to publish message to '{queue_name}' on ALL nodes")
    return False


# =========================
# Message Processing
# =========================

def process_frontend_message(ch, method, properties, body):
    """
    Handles incoming login requests from the frontend
    and forwards them to the database for verification.
    """
    data = json.loads(body)
    print(f"[Frontend → Backend] Received login request: {data}")

    payload = data.get("payload", {}) or {}
    payload = {k.lower(): v for k, v in payload.items()}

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

    if user_input and password:
        login_payload = {
            "username": user_input,
            "password": password,
        }

        if publish_to_queue("Login_backend_to_database", login_payload):
            print(f"[Backend → Database] Forwarded login info: {login_payload}\n")
        else:
            print("[!] Failed to forward login info to DB queue (all nodes failed).")
    else:
        print("[!] Invalid data from frontend (missing username/email or password).")


# =========================
# Consumer Loop with Auto-Reconnect
# =========================

def start_consuming():
    """
    Start consuming from Login_frontend_to_backend with auto-reconnect.
    If connection dies, it will attempt to reconnect to the next
    available node in the cluster.
    """
    global connection, channel, ACTIVE_NODE

    while True:
        try:
            if connection is None or connection.is_closed:
                print("[RMQ] Connection is closed/None. Reconnecting...")
                connection, channel, ACTIVE_NODE = connect_to_rabbitmq()
                print(f"[RMQ] Reconnected. Active node: {ACTIVE_NODE[0]} ({ACTIVE_NODE[1]})")

            channel.basic_consume(
                queue="Login_frontend_to_backend",
                on_message_callback=process_frontend_message,
                auto_ack=True,
                arguments={"x-priority": CONSUMER_PRIORITY},
            )

            print(f"[🟢] Login backend listening on {ACTIVE_NODE[0]} ({ACTIVE_NODE[1]})...")
            print("[ℹ] Press CTRL + C to stop.\n")
            channel.start_consuming()

        except (AMQPConnectionError, ChannelClosedByBroker) as e:
            print(f"[!] AMQP error on {ACTIVE_NODE}: {e}. Retrying in 5 seconds...")
            try:
                if connection and not connection.is_closed:
                    connection.close()
            except Exception:
                pass
            time.sleep(5)

        except KeyboardInterrupt:
            print("\n[⚠] Interrupted manually. Closing connection...")
            try:
                if connection and not connection.is_closed:
                    connection.close()
            except Exception:
                pass
            print("[✔] RabbitMQ connection closed. Exiting gracefully.")
            break

        except Exception as e:
            print(f"[!] Unexpected error in consumer loop: {e}. Retrying in 5 seconds...")
            time.sleep(5)


# =========================
# Main
# =========================

if __name__ == "__main__":
    # Initial connect (will throw if no node works)
    connection, channel, ACTIVE_NODE = connect_to_rabbitmq()
    print(f"[✔] Initial active node: {ACTIVE_NODE[0]} ({ACTIVE_NODE[1]})")
    start_consuming()
