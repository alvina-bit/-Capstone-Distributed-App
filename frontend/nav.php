<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$logged_in = isset($_SESSION['user_email']);
$username  = $logged_in
    ? (isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : htmlspecialchars($_SESSION['user_email']))
    : null;
?>
<nav class="navbar">
  <div class="logo"><a href="landing.php">WTF: Where’s The Function</a></div>
  <ul class="nav-links">
    <?php if ($logged_in): ?>
      <li><a href="dashboard.php">Dashboard</a></li>
      <li><a href="rsvp.php">RSVP</a></li>
      <li><a href="ratings.php">Ratings</a></li>
      <li><a href="logout.php">Logout</a></li>
      <li class="welcome">Hi, <?php echo $username; ?>!</li>
    <?php else: ?>
      <li><a href="landing.php">Home</a></li>
      <li><a href="registration.php">Register</a></li>
      <li><a href="login.php">Login</a></li>
      <li><a href="rsvp.php">RSVP</a></li>
      <li><a href="ratings.php">Ratings</a></li>
    <?php endif; ?>
  </ul>
</nav>

<style>
.navbar {
  background:#0f0f10;
  border-bottom:1px solid #333;
  padding:1rem 2rem;
  box-shadow:0 4px 20px rgba(0,0,0,0.8);
  display:flex;
  justify-content:space-between;
  align-items:center;
  flex-wrap:wrap;
  font-family:"Segoe UI", Arial, sans-serif;
}
.logo a {
  color:#ff0066;
  font-size:1.1rem;
  font-weight:600;
  text-decoration:none;
}
.nav-links {
  display:flex;
  gap:1.25rem;
  list-style:none;
  padding:0;
  margin:0;
}
.nav-links a {
  color:#fff;
  text-decoration:none;
  font-size:0.95rem;
}
.nav-links a:hover {
  color:#ff0066;
}
.welcome {
  color:#aaa;
  font-style:italic;
  font-size:0.9rem;
}
</style>

