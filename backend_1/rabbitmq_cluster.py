# rabbitmq_cluster.py
import os
import pika
import time

# =========================
# Node / Role Settings
# =========================

NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# Priority-ordered list of RabbitMQ nodes
RABBITMQ_NODES = [
    ("rmq1", "34.130.143.24"),
    ("rmq2", "34.130.44.170"),
    ("rmq3", "34.130.153.106"),
]

RABBITMQ_USER = os.getenv("RABBITMQ_USER", "hayk")
RABBITMQ_PASS = os.getenv("RABBITMQ_PASS", "it490")
RABBITMQ_PORT = int(os.getenv("RABBITMQ_PORT", "5672"))
RABBITMQ_VHOST = os.getenv("RABBITMQ_VHOST", "/")

# =========================
# Core connection + channel
# =========================

def get_rabbitmq_connection():
    """Try each node in order and return the first successful connection."""
    credentials = pika.PlainCredentials(RABBITMQ_USER, RABBITMQ_PASS)
    last_error = None

    for name, host in RABBITMQ_NODES:
        try:
            print(f"[RMQ] Trying node {name} ({host}) ...")
            params = pika.ConnectionParameters(
                host=host,
                port=RABBITMQ_PORT,
                virtual_host=RABBITMQ_VHOST,
                credentials=credentials,
                heartbeat=60,
                blocked_connection_timeout=30,
            )
            conn = pika.BlockingConnection(params)
            print(f"[✔] Connected to RabbitMQ node {name} ({host})")
            return conn
        except Exception as e:
            last_error = e
            print(f"[!] Failed to connect to {name} ({host}): {e}")

    raise RuntimeError(f"Could not connect to any RabbitMQ node. Last error: {last_error}")


def get_channel(prefetch_count: int = 1):
    """Return (connection, channel) with QoS already set."""
    conn = get_rabbitmq_connection()
    ch = conn.channel()
    ch.basic_qos(prefetch_count=prefetch_count)
    return conn, ch

# =========================
# Queue declaration helpers
# =========================

def declare_quorum_queues(channel, queue_names, quorum_size: int = 3):
    """
    Declare a set of quorum queues with consistent arguments across all nodes.
    IMPORTANT: Queues must not already exist as classic queues.
    """
    args = {
        "x-queue-type": "quorum",
        "x-quorum-initial-group-size": quorum_size,
    }

    for q in queue_names:
        print(f"[RMQ] Declaring quorum queue: {q}")
        channel.queue_declare(queue=q, durable=True, arguments=args)


def declare_classic_queues(channel, queue_names):
    """If you still need any classic queues, use this."""
    for q in queue_names:
        print(f"[RMQ] Declaring classic queue: {q}")
        channel.queue_declare(queue=q, durable=True)
