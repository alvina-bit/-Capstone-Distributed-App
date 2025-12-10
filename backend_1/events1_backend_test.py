import os
import pika
import json
import time

# ------------------------------------------------------------
# Node Establishment
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# RabbitMQ Nodes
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
                channel = conn.channel()

                # Declare queues (quorum)
                channel.queue_declare(
                    queue="Events_frontend_to_backend_q5",
                    durable=True,
                    arguments={"x-queue-type": "quorum", "x-quorum-initial-group-size": 5},
                )

                channel.queue_declare(
                    queue="Events_backend_to_database_q5",
                    durable=True,
                    arguments={"x-queue-type": "quorum", "x-quorum-initial-group-size": 5},
                )

                print(f"[✔] Connected to {node['host']}")
                return conn, channel

            except Exception as e:
                print(f"[❌] Failed to connect to {node['host']}: {e}")

        print("[⏳] Retrying all nodes in 5 seconds...")
        time.sleep(5)


# ------------------------------------------------------------
# PROCESS FRONTEND → BACKEND1 → DATABASE
# ------------------------------------------------------------
def process_frontend_event_message(ch, method, properties, body):
    try:
        payload = json.loads(body)
        print(f"[Frontend → Backend1] Received: {payload}")

        action = payload.get("action", "search_events")

        # ============================================
        # ⭐ Normalization for SHOW ALL
        # If frontend sends "" → treat as ALL
        # If frontend sends "ALL" → pass literally
        # ============================================
        query = payload.get("query", "")
        location = payload.get("location", "")
        date = payload.get("date", "")

        if query == "" and action == "search_events":
            query = "ALL"

        if location == "" and action == "search_events":
            location = "ALL"

        # ------------------------------------------------
        # SEARCH EVENTS REQUEST
        # ------------------------------------------------
        if action == "search_events":
            db_request = {
                "action": "search_events",
                "query": query,
                "location": location,
                "date": date
            }

        # ------------------------------------------------
        # CREATE EVENT REQUEST
        # ------------------------------------------------
        elif action == "create_event":
            db_request = {
                "action": "create_event",
                "title": payload.get("title"),
                "description": payload.get("description"),
                "location": payload.get("location"),
                "latitude": payload.get("latitude"),
                "longitude": payload.get("longitude"),
                "event_date": payload.get("event_date"),
            }

        else:
            print(f"[Backend1 ❌] Unknown action: {action}")
            ch.basic_ack(delivery_tag=method.delivery_tag)
            return

        # Send to DB worker queue
        ch.basic_publish(
            exchange="",
            routing_key="Events_backend_to_database_q5",
            body=json.dumps(db_request),
            properties=pika.BasicProperties(delivery_mode=2),
        )

        print(f"[Backend1 → DB] Forwarded request: {db_request}\n")
        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[⚠️ Backend1 Error]: {e}")
        ch.basic_ack(delivery_tag=method.delivery_tag)


# ------------------------------------------------------------
# MAIN LOOP
# ------------------------------------------------------------
while True:
    conn, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue="Events_frontend_to_backend_q5",
            on_message_callback=process_frontend_event_message,
            auto_ack=False,
            arguments={"x-priority": CONSUMER_PRIORITY},
        )

        print("[🟢] Backend1 (EVENTS) listening...\n")
        channel.start_consuming()

    except Exception as e:
        print(f"[❗] Connection lost: {e}")
        try:
            conn.close()
        except:
            pass

        print("[♻] Reconnecting in 2 seconds...\n")
        time.sleep(2)
