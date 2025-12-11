<?php
session_start();

// if you're not logged in, kick back to login
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

<<<<<<< HEAD
$email = htmlspecialchars($_SESSION['user_email']);
$username = isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : $email;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Your Nightlife Dashboard - WTF</title>
  <link rel="stylesheet" href="style.css">
  <style>
    body {
      background: linear-gradient(135deg, #0a0a0a, #240024);
      color: #fff;
      font-family: "Segoe UI", Arial, sans-serif;
    }
    .dash-wrap {
      max-width: 800px;
      margin: 8rem auto 4rem auto;
      text-align: center;
      background: rgba(20, 0, 30, 0.6);
      border: 1px solid #ff0066;
      border-radius: 16px;
      box-shadow: 0 0 25px rgba(255,0,102,0.4);
      padding: 3rem 2rem;
    }
    h1 {
      color: #ff66cc;
      font-size: 2rem;
      margin-bottom: 0.5rem;
    }
    .subtitle {
      color: #aaa;
      margin-bottom: 2rem;
      font-size: 1rem;
      line-height: 1.5rem;
    }
    .row-buttons {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 1rem;
    }
    .dash-btn {
      background: #ff0066;
      color: #fff;
      padding: 0.8rem 1.2rem;
      border-radius: 8px;
      text-decoration: none;
      min-width: 150px;
      font-size: 0.95rem;
      transition: 0.2s;
      text-align: center;
      border: 1px solid #ff4da0;
    }
    .dash-btn:hover {
      background: #ff3385;
    }
    .logout-btn {
      background: #333;
      border: 1px solid #666;
    }
    .logout-btn:hover {
      background: #555;
    }
  </style>
</head>
<body>
<?php include 'nav.php'; ?>

<div class="dash-wrap">
  <h1>Welcome, <?php echo $username; ?> 👋</h1>
  <div class="subtitle">
    You’re logged in to <strong>WTF: Where’s The Function</strong>.<br>
    From here you can:
    <br>- RSVP to events
    <br>- Rate spots / nightlife
    <br>- See who's going
  </div>

  <div class="row-buttons">
    <a class="dash-btn" href="rsvp.php">RSVP / Events</a>
    <a class="dash-btn" href="ratings.php">Ratings</a>
    <a class="dash-btn" href="landing.php">Discover</a>
    <a class="dash-btn logout-btn" href="logout.php">Log Out</a>
  </div>
</div>

</body>
</html>
=======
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
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
