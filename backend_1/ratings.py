#!/usr/bin/env python3
import os
import json
import time
import pika

# ------------------------------------------------------------
# Node Establishment (PRIMARY / SECONDARY)
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[RATINGS-BE1] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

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

FRONTEND_QUEUE = "Ratings_frontend_to_backend_q5"
DB_QUEUE        = "Ratings_backend_to_database_q5"


# ------------------------------------------------------------
# Connect to RabbitMQ (with failover + quorum queues)
# ------------------------------------------------------------
def connect_rabbit():
    """
    Try each RabbitMQ node until one works.
    Also declares the Ratings queues as quorum.
    """
    while True:
        for node in RABBITMQ_NODES:
            try:
                print(f"[RATINGS-BE1 🔌] Trying {node['host']}:{node['port']}")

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

                # Declare quorum queues
                ch.queue_declare(
                    queue=FRONTEND_QUEUE,
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                ch.queue_declare(
                    queue=DB_QUEUE,
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                print(f"[RATINGS-BE1 ✔] Connected and queues declared on {node['host']}")
                return conn, ch

            except Exception as e:
                print(f"[RATINGS-BE1 ❌] Failed to connect to {node['host']}: {e}")

        print("[RATINGS-BE1 ⏳] Retrying all nodes in 5 seconds...\n")
        time.sleep(5)


# ------------------------------------------------------------
# Process messages from FRONTEND → BACKEND1 → DATABASE
# ------------------------------------------------------------
def process_ratings_message(ch, method, properties, body):
    """
    Backend1 is the "router"/normalizer for Ratings.

    Expected frontend payload examples:

    1) Submit rating:
       {
         "action": "submit_rating",
         "event_id": 7,
         "user_id": 8,
         "rating": 5,
         "comment": "Vibes were immaculate"
       }

    2) Get all ratings (reviews) for an event:
       {
         "action": "get_event_ratings",
         "event_id": 7
       }

       or alias:

       {
         "action": "get_reviews",
         "event_id": 7
       }

    3) Get all ratings by a user:
       {
         "action": "get_user_ratings",
         "user_id": 8
       }

       or

       {
         "action": "get_my_ratings",
         "user_id": 8
       }
    """
    try:
        payload = json.loads(body)
        print(f"[Frontend → Ratings-BE1] Received: {payload}")

        action = payload.get("action")
        if not action:
            print("[RATINGS-BE1 ⚠] Missing 'action' in payload, dropping.")
            ch.basic_ack(delivery_tag=method.delivery_tag)
            return

        # Default request to DB
        db_request = {"action": action}

        # --------------------------------------------
        # SUBMIT RATING
        # --------------------------------------------
        if action == "submit_rating":
            db_request.update({
                "event_id":  int(payload.get("event_id", 0)),
                "user_id":   int(payload.get("user_id", 0)),
                "rating":    int(payload.get("rating", 0)),
                "comment":   payload.get("comment", "").strip(),
            })

        # --------------------------------------------
        # GET RATINGS (REVIEWS) FOR ONE EVENT
        #  - "get_event_ratings" from other services
        #  - "get_reviews" from the frontend "View Events" button
        # --------------------------------------------
        elif action in ("get_event_ratings", "get_reviews"):
            db_request.update({
                "action":   "get_event_ratings",  # normalize for DB worker
                "event_id": int(payload.get("event_id", 0)),
            })

        # --------------------------------------------
        # GET RATINGS FOR ONE USER
        #  - "get_user_ratings" or "get_my_ratings"
        # --------------------------------------------
        elif action in ("get_user_ratings", "get_my_ratings"):
            db_request.update({
                "action":  "get_user_ratings",  # normalize for DB worker
                "user_id": int(payload.get("user_id", 0)),
            })

        # --------------------------------------------
        # UNKNOWN ACTION
        # --------------------------------------------
        else:
            print(f"[RATINGS-BE1 ❌] Unknown action: {action}")
            ch.basic_ack(delivery_tag=method.delivery_tag)
            return

        # Publish normalized request to DB worker
        ch.basic_publish(
            exchange="",
            routing_key=DB_QUEUE,
            body=json.dumps(db_request),
            properties=pika.BasicProperties(delivery_mode=2),
        )

        print(f"[Ratings-BE1 → DB] Forwarded: {db_request}\n")
        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[RATINGS-BE1 ⚠] Error in process_ratings_message: {e}")
        # Don't requeue to avoid poison messages loop
        ch.basic_ack(delivery_tag=method.delivery_tag)

# ------------------------------------------------------------
# MAIN LOOP
# ------------------------------------------------------------
if __name__ == "__main__":
    while True:
        conn, channel = connect_rabbit()

        try:
            channel.basic_consume(
                queue=FRONTEND_QUEUE,
                on_message_callback=process_ratings_message,
                auto_ack=False,
                arguments={"x-priority": CONSUMER_PRIORITY},
            )

            print("[🟢 RATINGS-BE1] Listening for frontend ratings messages...\n")
            channel.start_consuming()

        except Exception as e:
            print(f"[RATINGS-BE1 ❗] Connection lost or error: {e}")
            try:
                conn.close()
            except Exception:
                pass

            print("[RATINGS-BE1 ♻] Reconnecting in 2 seconds...\n")
            time.sleep(2)
