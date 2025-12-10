<?php
session_start();

// if you're not logged in, kick back to login
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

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
    <br>- Create your own events  
    <br>- Rate spots / nightlife  
    <br>- Discover events near you  
  </div>

  <div class="row-buttons">
    <!-- UPDATED BUTTONS BELOW -->

    <!-- Create Event instead of RSVP / Events -->
    <a class="dash-btn" href="create_event.php">Create Event</a>

    <!-- Ratings (unchanged) -->
    <a class="dash-btn" href="ratings.php">Ratings</a>

    <!-- Find Events instead of Discover -->
    <a class="dash-btn" href="maps_test.php">Find Events</a>

    <!-- Logout -->
    <a class="dash-btn logout-btn" href="logout.php">Log Out</a>
  </div>
</div>

</body>
</html>
