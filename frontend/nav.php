<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$logged_in = isset($_SESSION['user_email']);
$username = $logged_in
    ? (isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : htmlspecialchars($_SESSION['user_email']))
    : null;
?>
<nav class="navbar">
    <div class="logo">
        <a href="landing.php" style="color: #ff0066; text-decoration: none;">
            WTF: Where’s The Function
        </a>
    </div>

    <ul class="nav-links">
        <?php if ($logged_in): ?>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="rsvp.php">RSVP</a></li>
            <li><a href="ratings.php">Ratings</a></li>
	  
           <!-- ⭐ Create Event -->
           <li><a href="create_event.php">Create Event</a></li>

            <!-- ⭐ MAPS PAGE -->
            <li><a href="maps_test.php" style="color:#ff0066;">Find Events</a></li>

            <li><a href="logout.php">Logout</a></li>

        <?php else: ?>
            <li><a href="index.php">Home</a></li>
            <li><a href="registration.php">Register</a></li>
            <li><a href="login.php">Login</a></li>

            <!-- ⭐ MAPS PAGE -->
            <li><a href="maps_test.php" style="color:#ff0066;">Maps</a></li>
        <?php endif; ?>
    </ul>
</nav>
