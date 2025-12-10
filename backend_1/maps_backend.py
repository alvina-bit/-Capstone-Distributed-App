#!/usr/bin/env python3
import os
import requests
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

@app.route("/api/places", methods=["GET"])
def api_places():
    """
    Example: /api/places?query=clubs&location=Newark,NJ
    """
    query = request.args.get("query", "events")
    location_str = request.args.get("location", "Newark,NJ")

    try:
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

        return jsonify({
            "status": "ok",
            "query": query,
            "location": location_str,
            "center": {"lat": lat, "lng": lng},
            "places": places,
        })

    except Exception as e:
        return jsonify({"status": "error", "error": str(e)}), 500


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=5003, debug=True)
