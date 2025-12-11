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
# RabbitMQ Cluster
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


# ------------------------------------------------------------
# CONNECT TO RABBITMQ
# ------------------------------------------------------------
def connect_rabbit():
    while True:
        for node in RABBITMQ_NODES:
            try:
                print(f"[🔌] Connecting to {node['host']}:{node['port']}")

                credentials = pika.PlainCredentials(USERNAME, PASSWORD)
                params = pika.ConnectionParameters(
                    host=node['host'],
                    port=node['port'],
                    virtual_host=VHOST,
                    credentials=credentials,
                    heartbeat=30,
                    connection_attempts=3,
                    retry_delay=2,
                    socket_timeout=3
                )

                conn = pika.BlockingConnection(params)
                channel = conn.channel()

                # Declaring queues for backend2
                channel.queue_declare(
                    queue='Events_database_to_backend_q5',
                    durable=True,
                    arguments={'x-queue-type': 'quorum', 'x-quorum-initial-group-size': 5}
                )
                channel.queue_declare(
                    queue='Events_backend_to_frontend_q5',
                    durable=True,
                    arguments={'x-queue-type': 'quorum', 'x-quorum-initial-group-size': 5}
                )

                print(f"[✔] Connected to {node['host']}")
                return conn, channel

            except Exception as e:
                print(f"[❌] Failed to connect to {node['host']}: {e}")

        print("[⏳] Retrying all nodes in 5 seconds...")
        time.sleep(5)


# ------------------------------------------------------------
# PROCESS: DB → BACKEND2 → FRONTEND
# ------------------------------------------------------------
def process_event_message(ch, method, properties, body):
    global channel

    try:
        data = json.loads(body)
        print(f"\n[DB → Backend2] Received: {data}\n")

        ok = data.get("ok", False)

        # =============================================================
        # CASE 1: SEARCHING EVENTS RESULTS FROM DB
        # =============================================================
        if "events" in data:
            events_list = data.get("events", [])
            event_count = data.get("event_count", 0)

            # Normalizing fields including age_requirement
            for ev in events_list:
                ev.setdefault("age_requirement", "All Ages")
                ev.setdefault("title", "Untitled Event")
                ev.setdefault("description", "No description provided.")
                ev.setdefault("address", "No address provided.")
                ev.setdefault("event_date", "Unknown Date")

            print(f"[Backend2] Normalized {len(events_list)} event objects.")

            response = {
                "action": "search_events",
                "status": "success" if ok else "failed",
                "events": events_list,
                "event_count": event_count,
                "original_frontend_request": data.get("original_frontend_request")
            }

            print(f"[Backend2 → Frontend] Sending {event_count} events.\n")

        # =============================================================
        # CASE 2: EVENT CREATED CONFIRMATION
        # =============================================================
        elif "event_id" in data:
            response = {
                "action": "create_event",
                "status": "success" if ok else "failed",
                "message": data.get("message", "Event created"),
                "event_id": data["event_id"]
            }

            print(f"[Backend2 → Frontend] Event created (ID: {data['event_id']}).\n")

        else:
            print("[Backend2] ❌ Unknown DB message format.")
            ch.basic_ack(delivery_tag=method.delivery_tag)
            return

        # ------------------------------------------------------------
        # SENDING RESPONSE TO FRONTEND QUEUE
        # ------------------------------------------------------------
        channel.basic_publish(
            exchange='',
            routing_key='Events_backend_to_frontend_q5',
            body=json.dumps(response),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[⚠️ Backend2 Error]: {e}")


# ------------------------------------------------------------
# MAIN LOOP
# ------------------------------------------------------------
while True:
    connection, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue='Events_database_to_backend_q5',
            on_message_callback=process_event_message,
            auto_ack=False,
            arguments={'x-priority': CONSUMER_PRIORITY}
        )

        print("[🟢] Backend2 listening for DB results...\n")
        channel.start_consuming()

    except Exception as e:
        print(f"[❗] Connection lost: {e}")
        try:
            connection.close()
        except:
            pass

        print("[♻] Reconnecting in 2 seconds...\n")
        time.sleep(2)
