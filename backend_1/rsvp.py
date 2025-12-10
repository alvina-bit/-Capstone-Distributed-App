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
    Also declares the RSVP queues as quorum queues, like your other workers.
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

                # Declare RSVP queues as quorum
                ch.queue_declare(
                    queue="RSVP_backend_to_database_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )
                ch.queue_declare(
                    queue="RSVP_database_to_backend_q5",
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


# Send RSVP to DB
def send_rsvp_to_db(event_id: int, user_id: int):
    queue_in = "RSVP_backend_to_database_q5"
    queue_out = "RSVP_database_to_backend_q5"

    connection, channel = connect_rabbit()

    # Payload to send to DB consumer
    payload = {
        "action": "rsvp_event",
        "event_id": event_id,
        "user_id": user_id,
    }

    # Publish to database queue
    channel.basic_publish(
        exchange="",
        routing_key=queue_in,
        body=json.dumps(payload),
        properties=pika.BasicProperties(delivery_mode=2),
    )

    print(f"[PY-RSVP] Sent RSVP request: {payload}")

    # Wait for the response
    response = {"received": False}
    consumer_tag = f"rsvp_python_{uuid.uuid4()}"

    def callback(ch, method, properties, body):
        print(f"[PY-RSVP] Received response: {body}")
        response["body"] = json.loads(body)
        response["received"] = True

    # Start response consumer
    channel.basic_consume(
        queue=queue_out,
        on_message_callback=callback,
        auto_ack=True,
        consumer_tag=consumer_tag,
        arguments={"x-priority": CONSUMER_PRIORITY},
    )

    print("[PY-RSVP] Waiting for DB response...")

    # Loop until a message arrives
    while not response["received"]:
        try:
            channel.connection.process_data_events(time_limit=1)
        except Exception as e:
            print("Error while waiting for RSVP response:", e)
            break

    try:
        channel.basic_cancel(consumer_tag)
    except Exception:
        pass

    connection.close()

    return response.get("body")


if __name__ == "__main__":
    import sys

    if len(sys.argv) != 3:
        print("Usage: python rsvp.py <event_id> <user_id>")
        sys.exit(1)

    event_id = int(sys.argv[1])
    user_id = int(sys.argv[2])

    resp = send_rsvp_to_db(event_id, user_id)
    print("Final Response:", resp)
