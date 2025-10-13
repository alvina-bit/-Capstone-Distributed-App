x<?php
$page = "home"; // Default page
$showNav = false; // Default navigation visibility
if (isset($_GET["page"])) {
    // Check if a page is specified in the URL
    $page = $_GET["page"]; // Assign that page to $page
    if ($page === "rating" || $page === "rsvp" || $page === "about") {
        $showNav = true;
    }
}
?>
<! DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WTF?!(Where The Function)!</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<header>
<a href="index.php?page=home" class="logoLink">
<h1 class="logo">WTF!?(Where The Function)!</h1>
</a>
<div class="rightContainer">
<button class="navIcon" onclick="document.getElementById('navbar').classList.toggle('active');">
&#9776; <!-- Hamburger icon -- >
</button>
<a href="index.php?page=login"><img src="images/profile-icon.png" alt="Profile" class="pfp" /></a>
</div>
</header>
<?php include "navbar.php"; ?>
<div class="main">
<?php // Include the requested page based on the routing
switch ($page) {
    case "about":
        include "pages/about.php";
        break;
    case "rating":
        include "pages/.php";
        break;
    case "rsvp":
        include "pages/rsvp.php";
        break;
    case "login":
        include "pages/login.php";
        break;
    case "registration":
        include "pages/registration.php";
        break;
    case "party-info":
        include "pages/party-info.php";
        break;
    case "forgotpass":
        include "pages/forgotpass.php";
        break;
    case "reset":
        include "pages/resetpass.php";
        break;
    default:
        include "pages/home.php";
        break;
} ?>
</div>
