#!/usr/bin/env python3
import os
import json
import pika
import time

# ------------------------------------------------------------
# Node Establishment
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# RabbitMQ Cluster Nodes
# ------------------------------------------------------------
RABBITMQ_NODES = [
    {"host": "rmq1", "port": 5672},
    {"host": "rmq2", "port": 5672},
    {"host": "rmq3", "port": 5672},
    {"host": "rmq4", "port": 5672},
    {"host": "rmq5", "port": 5672},
]

USERNAME = "hayk"
PASSWORD = "it490"
VHOST = "/"


# ------------------------------------------------------------
# RabbitMQ Connection
# ------------------------------------------------------------
def connect_rabbit():
    """
    Try each RabbitMQ node (rmq1..rmq5) until one works.
    Declares only the queues needed for:
      Frontend -> Backend -> Database
    """
    while True:
        for node in RABBITMQ_NODES:
            try:
                print(f"[🔌] Trying {node['host']}:{node['port']}")

                creds = pika.PlainCredentials(USERNAME, PASSWORD)
                params = pika.ConnectionParameters(
                    host=node["host"],
                    port=node["port"],
                    virtual_host=VHOST,
                    credentials=creds,
                    heartbeat=30,
                    connection_attempts=3,
                    retry_delay=2,
                    socket_timeout=3,
                )

                conn = pika.BlockingConnection(params)
                ch = conn.channel()

                # Frontend -> Backend
                ch.queue_declare(
                    queue="RSVP_frontend_to_backend_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                # Backend -> DB
                ch.queue_declare(
                    queue="RSVP_backend_to_database_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                print(f"[✔] Connected to {node['host']}")
                return conn, ch

            except Exception as e:
                print(f"[❌] Failed to connect to {node['host']}: {e}")

        print("[⏳] Retrying all RabbitMQ nodes in 5 seconds...")
        time.sleep(5)


# ------------------------------------------------------------
# Forward RSVP to DB (one-way, no response)
# ------------------------------------------------------------
def send_rsvp_to_db(channel, event_id: int, user_id: int):
    queue_in = "RSVP_backend_to_database_q5"

    payload = {
        "action": "rsvp_event",
        "event_id": event_id,
        "user_id": user_id,
    }

    channel.basic_publish(
        exchange="",
        routing_key=queue_in,
        body=json.dumps(payload),
        properties=pika.BasicProperties(delivery_mode=2),
    )

    print(f"[PY-RSVP] Forwarded RSVP to DB: {payload}")


# ------------------------------------------------------------
# FRONTEND -> BACKEND CALLBACK
# ------------------------------------------------------------
def process_frontend_rsvp_message(ch, method, properties, body):
    try:
        payload = json.loads(body)
        print(f"[Frontend → Backend RSVP] Received: {payload}")

        event_id = int(payload.get("event_id", 0))
        user_id = int(payload.get("user_id", 0))

        if event_id <= 0 or user_id <= 0:
            print("[Backend RSVP ❌] Invalid event_id or user_id in payload")
            ch.basic_ack(delivery_tag=method.delivery_tag)
            return

        # Just forward to DB (no waiting for any response)
        send_rsvp_to_db(ch, event_id, user_id)

        # Done with this message
        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[Backend RSVP ⚠] Error processing frontend message: {e}")
        # Ack anyway to avoid infinite requeue loop
        ch.basic_ack(delivery_tag=method.delivery_tag)


# ------------------------------------------------------------
# MAIN LOOP
# ------------------------------------------------------------
if __name__ == "__main__":
    while True:
        conn, channel = connect_rabbit()

        try:
            channel.basic_consume(
                queue="RSVP_frontend_to_backend_q5",
                on_message_callback=process_frontend_rsvp_message,
                auto_ack=False,
                arguments={"x-priority": CONSUMER_PRIORITY},
            )

            print("[🟢] Backend (RSVP) listening on RSVP_frontend_to_backend_q5...\n")
            channel.start_consuming()

        except Exception as e:
            print(f"[❗] Connection lost in RSVP worker: {e}")
            try:
                conn.close()
            except Exception:
                pass

            print("[♻] Reconnecting in 2 seconds...\n")
            time.sleep(2)
