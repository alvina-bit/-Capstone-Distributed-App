import os
import pika
import json
import time
import requests

# ------------------------------------------------------------
# Node Establishment
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# RabbitMQ Failover Cluster List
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
# SerpAPI / Google Events Config
# ------------------------------------------------------------
SERPAPI_API_KEY = "9175bde6ea9b6ce192f5285d20808ead49cd9878c0b5f029bfd4491e56ad879b"   # <-- fill this in or use env var
SERPAPI_BASE_URL = "https://serpapi.com/search"


def connect_rabbit():
    """Try connecting to Rabbit cluster until successful."""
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

                # Queue from FRONTEND → BACKEND1
                channel.queue_declare(
                    queue='Events_frontend_to_backend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )

                # Queue from BACKEND1 → DATABASE
                channel.queue_declare(
                    queue='Events_backend_to_database_q5',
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
# SerpAPI Helper
# ------------------------------------------------------------
def fetch_events_from_serpapi(request_payload: dict):
    """
    Call SerpAPI Google Events with info coming from the frontend POST.
    You can adjust mappings based on what your frontend actually sends.
    """
    # Pull params from frontend payload (adjust field names to match your PHP)
    query = request_payload.get("query") or request_payload.get("keyword") or "events near me"
    location = request_payload.get("location") or "Newark, New Jersey, United States"
    hl = request_payload.get("hl", "en")
    gl = request_payload.get("gl", "us")

    # Optional date range fields if you’re sending them
    # e.g. request_payload["start_date"], ["end_date"]
    # SerpAPI supports things like "time_period": "today", "this weekend", etc.
    time_period = request_payload.get("time_period")  # optional

    params = {
        "engine": "google_events",
        "q": query,
        "location": location,
        "hl": hl,
        "gl": gl,
        "api_key": SERPAPI_API_KEY,
    }

    if time_period:
        params["time_period"] = time_period

    print(f"[🌐] Calling SerpAPI google_events with params: {params}")

    resp = requests.get(SERPAPI_BASE_URL, params=params, timeout=10)
    resp.raise_for_status()
    data = resp.json()

    # SerpAPI returns event list under 'events_results'
    events = data.get("events_results", [])

    # You can normalize this if you want; for now pass through
    return events, data


# ------------------------------------------------------------
# Message Handler: Frontend → Backend1 → Database
# ------------------------------------------------------------
def process_frontend_event_message(ch, method, properties, body):
    """
    Consumes POST data from frontend,
    calls SerpAPI / google_events,
    and forwards results to the database queue.
    """
    try:
        payload = json.loads(body)
        print(f"[Frontend → Backend1:EVENTS] Received from frontend: {payload}")

        try:
            events, raw_serp_response = fetch_events_from_serpapi(payload)
            ok = True
            message = f"Retrieved {len(events)} events from SerpAPI."
        except Exception as e:
            ok = False
            events = []
            raw_serp_response = None
            message = f"SerpAPI error: {e}"
            print(f"[⚠️] SerpAPI error: {e}")

        # Build message to send to DB worker
        db_request = {
            "ok": ok,
            "message": message,
            "source": "serpapi_google_events",
            "original_frontend_request": payload,
            "events": events,
            # Optional: if DB needs raw for troubleshooting/extra fields:
            "serpapi_raw": raw_serp_response,
            # You can also add an explicit action if your DB worker routes on it:
            # "action": "store_events"
        }

        # Publish to DB queue
        ch.basic_publish(
            exchange='',
            routing_key='Events_backend_to_database_q5',
            body=json.dumps(db_request),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend1 → Database:EVENTS] Sent payload to DB: {db_request}\n")

        # Ack original message from frontend
        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[⚠️] Error processing frontend event message: {e}")
        # Option 1: ack to avoid poison messages
        ch.basic_ack(delivery_tag=method.delivery_tag)
        # Option 2 (if you want retry): ch.basic_nack(delivery_tag=method.delivery_tag, requeue=True)


# ------------------------------------------------------------
# Main consume loop with automatic reconnect
# ------------------------------------------------------------
while True:
    connection, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue='Events_frontend_to_backend_q5',
            on_message_callback=process_frontend_event_message,
            auto_ack=False,
            arguments={'x-priority': CONSUMER_PRIORITY}
        )

        print("[🟢] Backend1 (EVENTS) is listening for frontend POST messages...\n")
        channel.start_consuming()

    except Exception as e:
        print(f"[❗] Lost connection. Reason: {e}")
        print("[♻] Reconnecting...")
        try:
            connection.close()
        except:
            pass

        time.sleep(2)
        continue
