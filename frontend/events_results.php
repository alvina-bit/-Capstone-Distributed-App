<?php 
session_start();
$events = $_SESSION['events_results'] ?? [];
?>
<!DOCTYPE html>
<html>
<head>
<title>Events Found</title>
<link rel="stylesheet" href="style.css">

<style>
body {
    background: linear-gradient(135deg, #0a0a0a, #240024);
    color: white;
    font-family: "Segoe UI", Arial, sans-serif;
}

.container {
    max-width: 900px;
    margin: 4rem auto;
}

h1 {
    text-align: center;
    color: #ff66cc;
    margin-bottom: 2rem;
    font-size: 2rem;
    text-shadow: 0 0 10px rgba(255,0,102,0.4);
}

.event-card {
    background: rgba(20,0,30,0.6);
    border: 1px solid #ff0066;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 15px;
    box-shadow: 0 0 15px rgba(255,0,102,0.3);
    transition: 0.2s;
    cursor: pointer;
}

.event-card:hover {
    box-shadow: 0 0 25px rgba(255,0,102,0.6);
    transform: scale(1.02);
}

.event-title { font-size: 1.4rem; font-weight: bold; color: #ff66cc; }
.event-meta { margin-top: 4px; color: #ddd; }

/* MODAL */
.modal-bg {
    display: none;
    position: fixed;
    top: 0; left: 0;
    width: 100%; height: 100%;
    background: rgba(0,0,0,0.75);
    backdrop-filter: blur(5px);
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.modal-box {
    background: rgba(20,0,30,0.95);
    padding: 25px;
    width: 500px;
    border-radius: 12px;
    border: 2px solid #ff0066;
    box-shadow: 0 0 35px rgba(255,0,102,0.5);
}

.modal-close {
    background: #ff0066;
    border: none;
    padding: 8px 15px;
    border-radius: 6px;
    color: white;
    cursor: pointer;
    float: right;
}

.modal-title { font-size: 1.6rem; color: #ff66cc; }
.modal-text { color: #ddd; margin: 8px 0; }

/* FIXED BUTTONS (ALL MATCH RSVP STYLE) */
.modal-buttons {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.rsvp-button {
    display: block;
    width: 100%;
    background: #ff0084;
    color: white !important;
    padding: 14px 0;
    border-radius: 12px;
    font-size: 18px;
    text-align: center;
    text-decoration: none !important;
    border: none;
    cursor: pointer;
    white-space: nowrap;
}

#map { 
    height: 500px; 
    width: 100%; 
    margin-top: 25px;
    border-radius: 12px;
    overflow: hidden;
}
</style>
</head>

<body>

<?php include 'nav.php'; ?>

<div class="container">

    <h1>Events Found</h1>

    <?php if (empty($events)): ?>
        <p style="text-align:center; color:#aaa;">No events found.</p>
    <?php endif; ?>

    <?php foreach ($events as $e): 
        $title = htmlspecialchars($e["title"]);
        $date  = htmlspecialchars($e["event_date"]);
        $addr  = htmlspecialchars($e["address"]);
        $src   = htmlspecialchars(!empty($e["created_by"]) ? $e["created_by"] : ($e["source"] ?? "user"));
        $desc  = htmlspecialchars($e["description"]);
        $age   = htmlspecialchars($e["age_restriction"] ?? "All");
        $id    = $e["id"];
    ?>
    <div class="event-card"
         onclick='openModal(<?= json_encode([
             "id" => $id,
             "title" => $title,
             "date" => $date,
             "address" => $addr,
             "description" => $desc,
             "age_restriction" => $age
         ]) ?>)'>
        <div class="event-title"><?= $title ?></div>
        <div class="event-meta">📅 <?= $date ?></div>
        <div class="event-meta">📍 <?= $addr ?></div>
        <div class="event-meta">🔞 Age: <?= $age ?></div>
        <div class="event-meta">🗂 Source: <?= $src ?></div>
    </div>
    <?php endforeach; ?>

    <h1>Map</h1>
    <div id="map"></div>

</div>

<!-- MODAL -->
<div class="modal-bg" id="modal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeModal()">Close</button>
        <div id="modal-content"></div>
    </div>
</div>

<script>
function openModal(data) {
    const mapsLink = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(data.address)}`;

    document.getElementById("modal-content").innerHTML = `
        <div class="modal-title">${data.title}</div>
        <div class="modal-text"><strong>Date:</strong> ${
            new Date(data.date).toLocaleString('en-US', {
                month: 'long',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: 'numeric',
                hour12: true
            })
        }</div>
        <div class="modal-text"><strong>Address:</strong> ${data.address}</div>
        <div class="modal-text"><strong>Age Restriction:</strong> ${data.age_restriction}</div>
        <div class="modal-text"><strong>Description:</strong><br>${data.description}</div>
        <br>
        <a href="${mapsLink}" target="_blank" style="color:#66aaff; text-decoration:underline;">
            View on Google Maps
        </a>
        <br><br>

        <div class="modal-buttons">
            <a href="event_rate.php?event_id=${data.id}" class="rsvp-button">Leave a Rating</a>
            <a href="view_reviews.php?event_id=${data.id}" class="rsvp-button">View Reviews</a>

            <form action="rsvp_action.php" method="POST">
                <input type="hidden" name="event_id" value="${data.id}">
                <input type="hidden" name="required_age" value="${data.age_restriction}">
                <button type="submit" class="rsvp-button">RSVP</button>
            </form>
        </div>
    `;

    document.getElementById("modal").style.display = "flex";
}

function closeModal() {
    document.getElementById("modal").style.display = "none";
}
</script>

<script>
const events = <?= json_encode($events) ?>;

const neonStyle = [
    { elementType: "geometry", stylers: [{ color: "#1d0029" }] },
    { featureType: "road", elementType: "geometry", stylers: [{ color: "#ff0066" }] }
];

function initMap() {
    const geocoder = new google.maps.Geocoder();
    const map = new google.maps.Map(document.getElementById("map"), {
        zoom: 11,
        center: { lat: 40.7357, lng: -74.1724 },
        styles: neonStyle
    });

    const infoWindow = new google.maps.InfoWindow();

    events.forEach(ev => {
        if (!ev.address) return;

        geocoder.geocode({ address: ev.address }, (results, status) => {
            if (status !== "OK" || !results[0]) return;

            const marker = new google.maps.Marker({
                map,
                position: results[0].geometry.location,
                icon: "http://maps.google.com/mapfiles/ms/icons/yellow-dot.png",
                title: ev.title
            });

            const mapsLink = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(ev.address)}`;

            marker.addListener("click", () => {
                infoWindow.setContent(`
                    <div style="color:black;">
                        <strong>${ev.title}</strong><br>
                        📅 ${ev.event_date}<br>
                        📍 ${ev.address}<br>
                        🔞 ${ev.age_restriction}<br><br>
                        <strong>Description:</strong><br>
                        ${ev.description || "No description available."}<br><br>
                        <a href="${mapsLink}" target="_blank">View on Google Maps</a>
                    </div>
                `);
                infoWindow.open(map, marker);
            });
        });
    });
}
</script>

<script async src="https://maps.googleapis.com/maps/api/js?key=AIzaSyDutU8isxYfb7dg0HHdZ2j5frUAT7KqZLQ&callback=initMap"></script>

</body>
</html>

