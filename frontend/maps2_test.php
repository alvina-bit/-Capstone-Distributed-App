<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>WTF?! Google Maps / Places Test</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 0; padding: 0; }
    .controls {
      padding: 1rem;
      background: #f3f3f3;
      display: flex;
      gap: 0.5rem;
      align-items: center;
      flex-wrap: wrap;
    }
    #map {
      height: 500px;
      width: 100%;
    }
    .places-list {
      max-height: 250px;
      overflow-y: auto;
      padding: 1rem;
      border-top: 1px solid #ddd;
    }
    .place-item {
      margin-bottom: 0.75rem;
    }
  </style>
</head>
<body>
  <div class="controls">
    <label>
      Query:
      <input type="text" id="query" value="clubs" />
    </label>
    <label>
      Location:
      <input type="text" id="location" value="Newark, NJ" />
    </label>
    <button id="search-btn">Search</button>
    <span id="status"></span>
  </div>

  <div id="map"></div>
  <div class="places-list" id="places-list"></div>

  <script>
    let map;
    let markers = [];

    function initMap() {
      const defaultCenter = { lat: 40.7357, lng: -74.1724 }; // Newark, NJ
      map = new google.maps.Map(document.getElementById("map"), {
        center: defaultCenter,
        zoom: 13,
      });
    }

    function clearMarkers() {
      markers.forEach(m => m.setMap(null));
      markers = [];
    }

    function addMarkers(center, places) {
      clearMarkers();

      // Recenter around backend-provided center
      if (center && center.lat && center.lng) {
        map.setCenter(center);
      }

      places.forEach(p => {
        if (p.lat == null || p.lng == null) return;

        const marker = new google.maps.Marker({
          position: { lat: p.lat, lng: p.lng },
          map,
          title: p.name || "Place",
        });

        const info = new google.maps.InfoWindow({
          content: `
            <div>
              <strong>${p.name || "Place"}</strong><br/>
              ${p.address || ""}<br/>
              ${p.rating ? `Rating: ${p.rating} ⭐ (${p.user_ratings_total || 0})` : ""}
            </div>
          `
        });

        marker.addListener("click", () => {
          info.open({ anchor: marker, map });
        });

        markers.push(marker);
      });
    }

    async function searchPlaces() {
      const query = document.getElementById("query").value;
      const location = document.getElementById("location").value;
      const status = document.getElementById("status");
      const listEl = document.getElementById("places-list");

      status.textContent = "Loading...";
      listEl.innerHTML = "";

      try {
        // Adjust URL to wherever your backend1 is reachable from frontend
        const url = `/api/places?query=${encodeURIComponent(query)}&location=${encodeURIComponent(location)}`;

        const resp = await fetch(url);
        if (!resp.ok) {
          throw new Error("HTTP " + resp.status);
        }

        const data = await resp.json();
        if (data.status !== "ok") {
          throw new Error(data.error || "Backend error");
        }

        status.textContent = `Found ${data.places.length} places`;

        // Render list
        data.places.forEach(p => {
          const div = document.createElement("div");
          div.className = "place-item";
          div.innerHTML = `
            <strong>${p.name || "Place"}</strong><br/>
            ${p.address || ""}<br/>
            ${p.rating ? `Rating: ${p.rating} ⭐ (${p.user_ratings_total || 0})` : ""}
          `;
          listEl.appendChild(div);
        });

        // Add markers to map
        addMarkers(data.center, data.places);

      } catch (err) {
        console.error(err);
        status.textContent = "Error: " + err.message;
        listEl.innerHTML = `<span style="color:red;">${err.message}</span>`;
      }
    }

    document.addEventListener("DOMContentLoaded", () => {
      document.getElementById("search-btn").addEventListener("click", searchPlaces);
    });
  </script>

  <!-- IMPORTANT: Replace YOUR_BROWSER_API_KEY with your browser-restricted key -->
  <script async
          src="https://maps.googleapis.com/maps/api/js?key=AIzaSyDutU8isxYfb7dg0HHdZ2j5frUAT7KqZLQ&callback=initMap">
  </script>
</body>
</html>
