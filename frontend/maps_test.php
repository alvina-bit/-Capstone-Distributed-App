<?php
// maps_test.php - Google Maps + Events Test Page
?>
<!DOCTYPE html>
<html>
<head>
    <title>WTF - Google Maps API Test</title>
    <style>
        #map {
            height: 500px;
            width: 100%;
            margin-top: 15px;
        }
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
        }
        .box {
            margin-bottom: 15px;
        }
        #results {
            white-space: pre-wrap;
            background: #111;
            color: #0f0;
            padding: 10px;
            margin-top: 20px;
            height: 200px;
            overflow-y: scroll;
        }
    </style>
</head>
<body>

<h1>Google Maps + Events (SerpAPI Test)</h1>

<div class="box">
    <label>Search Query:</label>
    <input id="query" value="events" />
</div>

<div class="box">
    <label>Location:</label>
    <input id="location" value="Newark, NJ" />
</div>

<button onclick="runSearch()">Search Events</button>

<div id="map"></div>

<h2>Raw Event Results</h2>
<div id="results">Results will appear here…</div>

<script>
let map;
let markers = [];

function initMap() {
    // Default center: Newark NJ
    const center = { lat: 40.7357, lng: -74.1724 };

    map = new google.maps.Map(document.getElementById("map"), {
        center: center,
        zoom: 13
    });
}

function clearMarkers() {
    markers.forEach(m => m.setMap(null));
    markers = [];
}

async function runSearch() {
    const query = document.getElementById("query").value;
    const loc   = document.getElementById("location").value;

    const response = await fetch("events_api.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
            query: query,
            location: loc
        })
    });

    const data = await response.json();
    document.getElementById("results").innerText = JSON.stringify(data, null, 2);

    if (data.events) {
        plotMarkers(data.events);
    }
}

function plotMarkers(events) {
    clearMarkers();

    events.forEach(ev => {
        if (!ev.lat || !ev.lng) return;

        let marker = new google.maps.Marker({
            position: { lat: ev.lat, lng: ev.lng },
            map: map,
            title: ev.title
        });

        const info = new google.maps.InfoWindow({
            content: `
                <b>${ev.title}</b><br>
                ${ev.date || ""}<br>
                ${ev.address || ""}<br>
                ${ev.venue || ""}<br>
                <a href="${ev.link}" target="_blank">Open Event</a>
            `
        });

        marker.addListener("click", () => {
            info.open({
                anchor: marker,
                map
            });
        });

        markers.push(marker);
    });
}
</script>

<!-- Google Maps API Key Inserted -->
<script async src="https://maps.googleapis.com/maps/api/js?key=AIzaSyDutU8isxYfb7dg0HHdZ2j5frUAT7KqZLQ&callback=initMap"></script>

</body>
</html>
