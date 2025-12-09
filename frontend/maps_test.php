<?php
$prev_query    = $_GET['query']    ?? '';
$prev_location = $_GET['location'] ?? '';
?>
<!DOCTYPE html>
<html>
<head>
<title>WTF - Search Events</title>
<link rel="stylesheet" href="style.css">

<style>
body {
    background: linear-gradient(135deg, #0a0a0a, #240024);
    color: #fff;
    font-family: "Segoe UI", Arial, sans-serif;
    margin: 0;
    padding: 0;
}

.container {
    max-width: 1100px;
    margin: 6rem auto;
    padding: 2rem;
    background: rgba(20,0,30,0.6);
    border: 1px solid #ff0066;
    border-radius: 16px;
    box-shadow: 0 0 25px rgba(255,0,102,0.4);
}

h1 {
    text-align: center;
    color: #ff66cc;
    margin-bottom: 2rem;
    text-shadow: 0 0 15px #ff0099;
}

.search-row {
    display: flex;
    gap: 1rem;
    justify-content: center;
    flex-wrap: wrap;
    margin-bottom: 1rem;
    align-items: center;
}

label {
    font-size: 1rem;
    margin-right: 5px;
    color: #ff66cc;
}

input {
    padding: 0.6rem;
    width: 200px;
    border-radius: 6px;
    border: 1px solid #ff4da0;
    background: #2b002b;
    color: white;
}

.btn {
    background: #ff0066;
    color: #fff;
    padding: 0.6rem 1.2rem;
    border-radius: 8px;
    border: 1px solid #ff4da0;
    cursor: pointer;
    transition: 0.2s;
}

.btn:hover {
    background: #ff3385;
}

#map {
    width: 100%;
    height: 550px;
    border-radius: 12px;
    margin-top: 20px;
    box-shadow: 0 0 25px rgba(255,0,102,0.5);
}
</style>
</head>

<body>

<?php include "nav.php"; ?>

<div class="container">
    <h1>Search Events</h1>

    <form method="GET" action="events_api.php">
        <div class="search-row">
            <label>Event:</label>
            <input name="query" value="<?= htmlspecialchars($prev_query) ?>" placeholder="Party, club, meetup">

            <label>Location:</label>
            <input name="location" value="<?= htmlspecialchars($prev_location) ?>" placeholder="Newark, NJ">

            <button class="btn">Search</button>

            <button type="submit" name="query" value="ALL" class="btn" style="background:#ff3399;">
                Show All Events
            </button>
        </div>
    </form>

    <div id="map"></div>
</div>

<script>

const neonStyle = [
    { elementType: "geometry", stylers: [{ color: "#1d0029" }] },
    { elementType: "labels.text.fill", stylers: [{ color: "#ffffff" }] },
    { elementType: "labels.text.stroke", stylers: [{ color: "#000000" }] },
    { featureType: "road", elementType: "geometry", stylers: [{ color: "#ff0066" }] },
    { featureType: "water", elementType: "geometry", stylers: [{ color: "#240035" }] }
];

function initMap() {
    const map = new google.maps.Map(document.getElementById("map"), {
        center: { lat: 40.7357, lng: -74.1724 },
        zoom: 12,
        styles: neonStyle
    });
}

</script>

<script async src="https://maps.googleapis.com/maps/api/js?key=AIzaSyDutU8isxYfb7dg0HHdZ2j5frUAT7KqZLQ&callback=initMap"></script>

</body>
</html>
