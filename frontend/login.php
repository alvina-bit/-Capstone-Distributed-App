<?php 
session_start();

<<<<<<< HEAD
# 🚨 PREVENT INFINITE LOOP: If already logged in, go to dashboard
=======
# If already logged in, go to landing/dashboard
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
if (isset($_SESSION["username"])) {
    header("Location: landing.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - WTF</title>
    <link rel="stylesheet" href="style.css">

    <style>
        /* FIX: No extra push down */
        body {
            padding-top: 0 !important;
        }

        /* Clean neon login card, aligned like registration page */
        .login-container {
            max-width: 420px;
            margin: 2.5rem auto; /* Same spacing style as registration */
            background: #151515;
            padding: 2.5rem;
            border-radius: 14px;
            border: 1px solid #ff0066;
            box-shadow: 0 0 22px rgba(255,0,102,0.35);
            text-align: center;
        }

        .login-container h1 {
            color: #ff66cc;
            margin-bottom: 1rem;
            font-size: 1.9rem;
        }

        .login-container p {
            color: #bbb;
            margin-bottom: 1.4rem;
        }

        input {
            width: 92%;
            padding: 12px;
            margin: 8px 0;
            border-radius: 6px;
            border: 1px solid #ff4da0;
            background: #0f0f0f;
            color: white;
            font-size: 1rem;
        }

        input::placeholder {
            color: #999;
        }

        button {
            width: 95%;
            padding: 12px;
            margin-top: 1rem;
            border: none;
            border-radius: 6px;
            background: #ff0066;
            color: white;
            font-size: 1.05rem;
            cursor: pointer;
            font-weight: bold;
            transition: 0.3s;
        }

        button:hover {
            background: #ff3385;
        }

        .forgot-link {
            display: block;
            margin-top: 1.2rem;
            color: #ff66cc;
            text-decoration: none;
        }

        .forgot-link:hover {
            text-decoration: underline;
        }

        .error {
            background: #440000;
            border: 1px solid #ff4d4d;
            color: #ffb3b3;
            margin-bottom: 12px;
            padding: 0.6rem;
            border-radius: 6px;
        }
    </style>
</head>

<body>

<?php include 'nav.php'; ?>

<div class="login-container">

<<<<<<< HEAD
  <?php
=======
    <h1>Welcome Back</h1>
    <p>Log in to access your nightlife dashboard.</p>

    <!-- Backend error message -->
    <?php
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
    if (isset($_SESSION['login_error'])) {
        echo "<div class='error'>" . htmlspecialchars($_SESSION['login_error']) . "</div>";
        unset($_SESSION['login_error']);
    }
    ?>

<<<<<<< HEAD
  <

=======
    <!-- Working login form -->
    <form action="login_action.php" method="POST">

        <input type="text" name="username" placeholder="Username" required>

        <input type="password" name="password" placeholder="Password" required>

        <button type="submit">Log In</button>

        <a class="forgot-link" href="forget_password.php">Forgot Password?</a>

    </form>

</div>

</body>
</html>
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
