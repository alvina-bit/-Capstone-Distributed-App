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
# RabbitMQ Cluster Nodes
# ------------------------------------------------------------
RABBITMQ_NODES = [
    {'host': 'rmq1', 'port': 5672},
    {'host': 'rmq2', 'port': 5672},
    {'host': 'rmq3', 'port': 5672},
    {'host': 'rmq4', 'port': 5672},
    {'host': 'rmq5', 'port': 5672},
]

USERNAME = "hayk"
PASSWORD = "it490"
VHOST = "/"


# ------------------------------------------------------------
# CONNECT TO RABBITMQ WITH FAILOVER
# ------------------------------------------------------------
def connect_rabbit():
    while True:
        for node in RABBITMQ_NODES:
            try:
                print(f"[🔌] Connecting to {node['host']}:{node['port']}")

                credentials = pika.PlainCredentials(USERNAME, PASSWORD)
                params = pika.ConnectionParameters(
                    host=node["host"],
                    port=node["port"],
                    virtual_host=VHOST,
                    credentials=credentials,
                    heartbeat=30,
                    connection_attempts=3,
                    retry_delay=2,
                    socket_timeout=3
                )

                conn = pika.BlockingConnection(params)
                channel = conn.channel()

                # Declaring Rating queues
                channel.queue_declare(
                    queue="Ratings_database_to_backend_q5",
                    durable=True,
                    arguments={'x-queue-type': 'quorum', 'x-quorum-initial-group-size': 5}
                )

                channel.queue_declare(
                    queue="Ratings_backend_to_frontend_q5",
                    durable=True,
                    arguments={'x-queue-type': 'quorum', 'x-quorum-initial-group-size': 5}
                )

                print(f"[✔] Connected to {node['host']}")
                return conn, channel

            except Exception as e:
                print(f"[❌] Failed to connect to {node['host']}: {e}")

        print("[⏳] Retrying all RabbitMQ nodes in 5 seconds...\n")
        time.sleep(5)


# ------------------------------------------------------------
# PROCESS DB → BACKEND2 → FRONTEND (RATINGS)
# ------------------------------------------------------------
def process_rating_message(ch, method, properties, body):
    global channel
    print("\n[DB → Backend2] Raw Rating Message Received\n")

    try:
        data = json.loads(body)
        print(f"[DB → Backend2] Decoded JSON: {data}\n")

        ok = data.get("ok", False)

        # ============================================================
        # CASE 1 — DB ERROR
        # ============================================================
        if "error" in data:
            response = {
                "action": "rate_event",
                "status": "failed",
                "message": data["error"]
            }

            print(f"[Backend2 → Frontend] Rating failed: {data['error']}\n")
            channel.basic_publish(
                exchange='',
                routing_key='Ratings_backend_to_frontend_q5',
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )
            ch.basic_ack(method.delivery_tag)
            return

        # ============================================================
        # CASE 2 — SUCCESSFUL RATING SAVE
        # ============================================================
        if ok and "event_id" in data and "user_id" in data:
            response = {
                "action": "rate_event",
                "status": "success",
                "message": "Rating saved successfully",
                "event_id": data["event_id"],
                "user_id": data["user_id"],
                "rating": data.get("rating"),
                "comment": data.get("comment")
            }

            print(f"[Backend2 → Frontend] Rating success for event {data['event_id']}.\n")
            channel.basic_publish(
                exchange='',
                routing_key='Ratings_backend_to_frontend_q5',
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )
            ch.basic_ack(method.delivery_tag)
            return

        # ============================================================
        # CASE 3 — USER RATING LIST
        # ============================================================
        if ok and "ratings" in data:
            response = {
                "action": "get_user_ratings",
                "status": "success",
                "ratings": data.get("ratings", []),
                "message": ""
            }

            print(f"[Backend2 → Frontend] Sending rating list to frontend.\n")
            channel.basic_publish(
                exchange='',
                routing_key='Ratings_backend_to_frontend_q5',
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )
            ch.basic_ack(method.delivery_tag)
            return

        # ============================================================
        # UNKNOWN FORMAT
        # ============================================================
        print("[Backend2] ❌ Unknown DB message format for rating.\n")
        ch.basic_ack(method.delivery_tag)

    except Exception as e:
        print(f"[⚠️ Backend2 Rating Error]: {e}")


# ------------------------------------------------------------
# MAIN LOOP
# ------------------------------------------------------------
while True:
    connection, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue='Ratings_database_to_backend_q5',
            on_message_callback=process_rating_message,
            auto_ack=False,
            arguments={'x-priority': CONSUMER_PRIORITY}
        )

        print("[🟢] Backend2 listening for Rating DB responses...\n")
        channel.start_consuming()

    except Exception as e:
        print(f"[❗] Connection lost: {e}")
        try:
            connection.close()
        except:
            pass

        print("[♻] Reconnecting in 2 seconds...\n")
        time.sleep(2)

