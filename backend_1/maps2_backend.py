#!/usr/bin/env python3
import os
import json
import requests
import pika
from flask import Flask, request, jsonify

app = Flask(__name__)

GOOGLE_MAPS_API_KEY = "AIzaSyDutU8isxYfb7dg0HHdZ2j5frUAT7KqZLQ"
if not GOOGLE_MAPS_API_KEY:
    raise RuntimeError("GOOGLE_MAPS_API_KEY environment variable not set")

GEOCODE_URL = "https://maps.googleapis.com/maps/api/geocode/json"
PLACES_URL = "https://maps.googleapis.com/maps/api/place/textsearch/json"

def geocode_location(location_str: str):
    params = {
        "address": location_str,
        "key": GOOGLE_MAPS_API_KEY,
    }
    resp = requests.get(GEOCODE_URL, params=params, timeout=10)
    resp.raise_for_status()
    data = resp.json()

    if data.get("status") != "OK" or not data.get("results"):
        raise RuntimeError(f"Geocoding failed: {data.get('status')}")

    loc = data["results"][0]["geometry"]["location"]
    return loc["lat"], loc["lng"]

def search_places(query: str, location_str: str) -> dict:
    """
    Core logic: given query + location_str, hit Google APIs
    and return a dict with center + places.
    """
    lat, lng = geocode_location(location_str)

    params = {
        "query": query,
        "location": f"{lat},{lng}",
        "radius": 5000,
        "key": GOOGLE_MAPS_API_KEY,
    }

    resp = requests.get(PLACES_URL, params=params, timeout=10)
    resp.raise_for_status()
    data = resp.json()

    if data.get("status") not in ("OK", "ZERO_RESULTS"):
        raise RuntimeError(f"Places API error: {data.get('status')}")

    results = data.get("results", [])
    places = []
    for r in results:
        geo = r.get("geometry", {}).get("location", {})
        places.append({
            "name": r.get("name"),
            "address": r.get("formatted_address"),
            "lat": geo.get("lat"),
            "lng": geo.get("lng"),
            "place_id": r.get("place_id"),
            "rating": r.get("rating"),
            "user_ratings_total": r.get("user_ratings_total"),
        })

    return {
        "status": "ok",
        "query": query,
        "location": location_str,
        "center": {"lat": lat, "lng": lng},
        "places": places,
    }

@app.route("/api/places", methods=["GET"])
def api_places():
    """
    Example: /api/places?query=clubs&location=Newark,NJ
    """
    query = request.args.get("query", "events")
    location_str = request.args.get("location", "Newark,NJ")

    try:
        result = search_places(query, location_str)
        return jsonify(result)
    except Exception as e:
        return jsonify({"status": "error", "error": str(e)}), 500


RABBITMQ_HOST = "34.130.143.24"
RABBITMQ_PORT = "5672"
RABBITMQ_USER = "hayk"
RABBITMQ_PASS = "it490"
RABBITMQ_VHOST = "/"

REQUEST_QUEUE = "Events_frontend_to_backend"
RESPONSE_QUEUE = "Events_backend_to_frontend"

def create_rabbit_connection():
    credentials = pika.PlainCredentials(RABBITMQ_USER, RABBITMQ_PASS)
    params = pika.ConnectionParameters(
        host=RABBITMQ_HOST,
        port=RABBITMQ_PORT,
        virtual_host=RABBITMQ_VHOST,
        credentials=credentials,
        heartbeat=60,
        blocked_connection_timeout=30,
    )
    return pika.BlockingConnection(params)

def start_events_worker():
    """
    Consumes messages from Events_frontend_to_backend and
    publishes responses to Events_backend_to_frontend.
    Expected request payload format (JSON):
    {
        "query": "clubs",
        "location": "Newark,NJ"
    }
    """
    connection = create_rabbit_connection()
    channel = connection.channel()

    # Make sure queues exist
    channel.queue_declare(queue=REQUEST_QUEUE, durable=True)
    channel.queue_declare(queue=RESPONSE_QUEUE, durable=True)

    print(f"[EVENTS] Waiting for messages on '{REQUEST_QUEUE}'...")

    def on_message(ch, method, properties, body):
        try:
            print(f"[EVENTS] Received message: {body!r}")
            payload = json.loads(body.decode("utf-8"))

            query = payload.get("query", "events")
            location_str = payload.get("location", "Newark,NJ")

            result = search_places(query, location_str)

            # Build response payload – you can include whatever you want
            response = {
                "status": "ok",
                "request": {
                    "query": query,
                    "location": location_str,
                },
                "data": result,
            }

        except Exception as e:
            # If anything fails, send back an error payload instead of crashing
            print(f"[EVENTS] Error processing message: {e}")
            response = {
                "status": "error",
                "error": str(e),
            }

        # Publish response to Events_backend_to_frontend
        try:
            props = pika.BasicProperties(
                content_type="application/json",
                delivery_mode=2,  # persistent
                correlation_id=getattr(properties, "correlation_id", None),
            )

            ch.basic_publish(
                exchange="",
                routing_key=RESPONSE_QUEUE,
                body=json.dumps(response).encode("utf-8"),
                properties=props,
            )
            print(f"[EVENTS] Published response to '{RESPONSE_QUEUE}'")

        finally:
            ch.basic_ack(delivery_tag=method.delivery_tag)

    channel.basic_qos(prefetch_count=1)
    channel.basic_consume(queue=REQUEST_QUEUE, on_message_callback=on_message)

    try:
        channel.start_consuming()
    except KeyboardInterrupt:
        print("[EVENTS] Stopping worker...")
    finally:
        channel.stop_consuming()
        connection.close()

if __name__ == "__main__":
    import sys

    mode = os.getenv("MODE", "flask")  # or "worker"
    if len(sys.argv) > 1:
        mode = sys.argv[1]

    if mode == "worker":
        # Run RabbitMQ consumer
        start_events_worker()
    else:
        app.run(host="0.0.0.0", port=5003, debug=True)
