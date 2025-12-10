#!/usr/bin/env python3
import os
import json
import pika
import uuid
import time

# Node Establishment
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# RabbitMQ Cluster Nodes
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


# RabbitMQ Connection
def connect_rabbit():
    """
    Try each RabbitMQ node (rmq1..rmq5) until one works.
    Also declares all RSVP queues as quorum queues.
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

                # Frontend to Backend
                ch.queue_declare(
                    queue="RSVP_frontend_to_backend_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                # Backend to DB
                ch.queue_declare(
                    queue="RSVP_backend_to_database_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                # DB to Backend
                ch.queue_declare(
                    queue="RSVP_database_to_backend_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                # Backend to Frontend
                ch.queue_declare(
                    queue="RSVP_backend_to_frontend_q5",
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


# Talk to DB from Backend
def send_rsvp_to_db(event_id: int, user_id: int):
    queue_in = "RSVP_backend_to_database_q5"
    queue_out = "RSVP_database_to_backend_q5"

    conn, ch = connect_rabbit()

    payload = {
        "action": "rsvp_event",
        "event_id": event_id,
        "user_id": user_id,
    }

    ch.basic_publish(
        exchange="",
        routing_key=queue_in,
        body=json.dumps(payload),
        properties=pika.BasicProperties(delivery_mode=2),
    )

    print(f"[PY-RSVP] Sent RSVP request to DB: {payload}")

    response = {"received": False}
    consumer_tag = f"rsvp_python_{uuid.uuid4()}"

    def callback(c, method, properties, body):
        print(f"[PY-RSVP] DB Response: {body}")
        response["body"] = json.loads(body)
        response["received"] = True

    ch.basic_consume(
        queue=queue_out,
        on_message_callback=callback,
        auto_ack=True,
        consumer_tag=consumer_tag,
        arguments={"x-priority": CONSUMER_PRIORITY},
    )

    print("[PY-RSVP] Waiting for DB response...")

    while not response["received"]:
        try:
            ch.connection.process_data_events(time_limit=1)
        except Exception as e:
            print("[PY-RSVP] Error while waiting for DB:", e)
            break

    try:
        ch.basic_cancel(consumer_tag)
    except Exception:
        pass

    conn.close()

    return response.get("body")


# FRONTEND TO BACKEND CALLBACK
def process_frontend_rsvp_message(ch, method, properties, body):
    try:
        payload = json.loads(body)
        print(f"[Frontend → Backend RSVP] Received: {payload}")

        event_id = int(payload.get("event_id", 0))
        user_id = int(payload.get("user_id", 0))
        session = payload.get("session")

        if event_id <= 0 or user_id <= 0:
            print("[Backend RSVP ❌] Invalid event_id or user_id in payload")
            ch.basic_ack(delivery_tag=method.delivery_tag)
            return

        # Forward to DB and wait for response
        db_resp = send_rsvp_to_db(event_id, user_id) or {}

        # Build response for frontend
        frontend_resp = {
            "ok": db_resp.get("ok", False),
            "message": db_resp.get("message", db_resp.get("error", "")),
            "event_id": event_id,
            "user_id": user_id,
            "session": session,
        }

        ch.basic_publish(
            exchange="",
            routing_key="RSVP_backend_to_frontend_q5",
            body=json.dumps(frontend_resp),
            properties=pika.BasicProperties(delivery_mode=2),
        )

        print(f"[Backend → Frontend RSVP] Sent: {frontend_resp}")

        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[Backend RSVP ⚠] Error processing frontend message: {e}")
        ch.basic_ack(delivery_tag=method.delivery_tag)


# MAIN LOOP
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
