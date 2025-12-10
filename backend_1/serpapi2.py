import os
import pika
import json
import time
import requests  # NEW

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
# SerpAPI Config
# ------------------------------------------------------------
SERPAPI_API_KEY = "9175bde6ea9b6ce192f5285d20808ead49cd9878c0b5f029bfd4491e56ad879b"
ENABLE_SERPAPI_EVENTS = os.getenv("ENABLE_SERPAPI_EVENTS", "1") == "1"
SERPAPI_BASE_URL = "https://serpapi.com/search"


def fetch_google_events(query: str, location: str, date: str = "", limit: int = 20):
    """
    Use SerpAPI's Google Events engine to get external events.
    Returns a list of normalized event dicts.
    """
    if not ENABLE_SERPAPI_EVENTS:
        return []

    if not SERPAPI_API_KEY:
        print("[SerpAPI] SERPAPI_API_KEY not set; skipping external events")
        return []

    # Build the search query string for Google Events
    if query.upper() == "ALL" or query.strip() == "":
        base_q = "events"
    else:
        base_q = query.strip()

    # Include location in the natural language query if provided
    if location and location.upper() != "ALL":
        search_q = f"{base_q} in {location}"
    else:
        search_q = base_q

    # (Optional) append date hints ("today", "this weekend", etc.)
    if date:
        search_q = f"{search_q} {date}"

    params = {
        "engine": "google_events",
        "q": search_q,
        "api_key": SERPAPI_API_KEY,
        "hl": "en",
        "gl": "us",
    }

    print(f"[SerpAPI] Querying Google Events with q='{search_q}'")

    try:
        resp = requests.get(SERPAPI_BASE_URL, params=params, timeout=10)
        resp.raise_for_status()
        data = resp.json()

        events_results = data.get("events_results", [])
        print(f"[SerpAPI] Got {len(events_results)} events")

        normalized = []
        for e in events_results[:limit]:
            title_value = e.get("title")

            # Normalize into a structure your frontend/DB can handle.
            # NOTE: event_title + description explicitly included
            normalized.append(
                {
                    "source": "google_events",
                    "title": title_value,                 # keep original key if you use it
                    "event_title": title_value,           # <-- ADDED
                    "description": e.get("description"),  # <-- FIELD YOU ASKED TO INCLUDE
                    "address": e.get("address"),
                    "date": e.get("date"),                # raw, as returned by SerpAPI
                    "start_date": e.get("start_date"),
                    "end_date": e.get("end_date"),
                    "link": e.get("link"),
                    "thumbnail": e.get("thumbnail"),
                    "ticket_info": e.get("ticket_info"),
                }
            )

        return normalized

    except Exception as e:
        print(f"[SerpAPI ⚠] Failed to fetch events: {e}")
        return []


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
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
                )

                channel.queue_declare(
                    queue="Events_backend_to_database_q5",
                    durable=True,
                    arguments={
                        "x-queue-type": "quorum",
                        "x-quorum-initial-group-size": 5,
                    },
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
        # Normalization for SHOW ALL / SEARCH
        # ============================================
        query = payload.get("query", "")
        source = payload.get("source", "")
        address = payload.get("address", "")
        location = payload.get("location", "")
        date = payload.get("date", "")
        created_by = payload.get("created_by", "unknown")

        # If frontend didn't send query/location for search_events, default to ALL
        if action == "search_events":
            if query == "":
                query = "ALL"
            if address == "":
                address = "ALL"

        # Special case: GET ALL EVENTS (no filters at all)
        if action == "get_all_events":
            # Explicitly override filters
            query = "ALL"
            address = ""
            source = ""
            location = "ALL"
            date = ""

        # ------------------------------------------------
        # SEARCH / GET-ALL EVENTS REQUESTS
        # ------------------------------------------------
        if action in ("search_events", "get_all_events"):
            # Fetch external events from Google via SerpAPI
            serpapi_events = fetch_google_events(query, location, date)

            db_request = {
                "action": action,         # "search_events" or "get_all_events"
                "query": query,
                "location": location,
                "address": address,
                "source": source,
                "date": date,
		"created_by": created_by,
                "age_restriction": age_restriction,
                # DB worker will merge these with local DB events
                "external_events": serpapi_events,
            }

        # ------------------------------------------------
        # CREATE EVENT REQUEST
        # ------------------------------------------------
        elif action == "create_event":
            # Accept either 'event_title' or 'title' from frontend
            incoming_title = payload.get("event_title") or payload.get("title")

            db_request = {
                "action": "create_event",
                # Explicit field names for DB
                "title": incoming_title,                 # <-- ADDED / NORMALIZED
                "description": payload.get("description"),     # <-- FIELD YOU ASKED TO INCLUDE
                "location": payload.get("location"),
                "address": payload.get("address"),
                "source": payload.get("source"),
                "event_date": payload.get("event_date"),
		"created_by": created_by,
                "age_restriction": payload.get("age_restriction"),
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
        except Exception:
            pass

        print("[♻] Reconnecting in 2 seconds...\n")
        time.sleep(2)
