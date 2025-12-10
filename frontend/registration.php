<?php
$error = ""; // Store validation errors

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $first_name = trim($_POST["first_name"]);
    $last_name  = trim($_POST["last_name"]);
    $dob        = $_POST["dob"];
    $email      = trim($_POST["email"]);
    $username   = trim($_POST["username"]);
    $password   = $_POST["password"];
    $confirm_password = $_POST["confirm_password"];

    // --- 1. Required fields ---
    if (empty($first_name) || empty($last_name) || empty($dob) || empty($email) || empty($username) || empty($password) || empty($confirm_password)) {
        $error = "All fields are required.";
    }

    // --- 2. Length checks ---
    elseif (strlen($first_name) > 80 || strlen($last_name) > 80) {
        $error = "Names cannot exceed 80 characters.";
    }

    // --- 3. Age check ---
    else {
        $dob_date = new DateTime($dob);
        $today = new DateTime();
        $age = $today->diff($dob_date)->y;
        if ($age < 13) {
            $error = "You must be at least 13 years old to register.";
        }
    }

    // --- 4. Email validation ---
    if (!$error && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    }

    // --- 5. Normalize for CITEXT behavior ---
    $email = strtolower($email);
    $username = strtolower($username);

    // --- 6. Password validation ---
    if (!$error) {
        $password_pattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/';
        if (!preg_match($password_pattern, $password)) {
            $error = "Password must be at least 8 characters long, contain upper & lowercase letters, a number, and a special character.";
        }
    }

    // --- 7. Confirm password check ---
    if (!$error && $password !== $confirm_password) {
        $error = "Passwords do not match.";
    }

    // --- 8. Hash password ---
//    if (!$error) {
<<<<<<< HEAD
  //      $password_hash = password_hash($password, PASSWORD_BCRYPT);
    //    if (!preg_match('/^\$2[aby]\$/', $password_hash)) {
      //      $error = "Password hash generation failed.";
       // }
   // }
=======
  //  	$password_hash = password_hash($password, PASSWORD_BCRYPT);
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

    // --- 9. Send to RabbitMQ ---
    if (!$error) {
        include 'rpc_send.php'; 
        $formData = [
            "first_name" => $first_name,
            "last_name" => $last_name,
            "dob" => $dob,
            "email" => $email,
            "username" => $username,
            "password" => $password

     //       "password_hash" => $password_hash
        ];

<<<<<<< HEAD
        send_to_queue("Registration_frontend_to_backend", $formData);
=======
        send_to_queue("Registration_frontend_to_backend_q5", $formData);
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

        header("Location: registration_confirm.php");
        exit;
    }

}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Register - WTF</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .error-message {
      color: #ff4d4d;
      background-color: #1a0000;
      border: 1px solid #ff4d4d;
      padding: 10px;
      margin: 10px auto;
      width: 60%;
      border-radius: 6px;
      text-align: center;
    }
    form input, button {
      display: block;
      margin: 0.5rem auto;
      padding: 10px;
      width: 60%;
      border-radius: 6px;
      border: none;
      font-size: 1em;
    }
    button {
      background-color: #ff0066;
      color: white;
      font-weight: bold;
      cursor: pointer;
      transition: 0.3s;
    }
    button:hover {
      background-color: #ff3385;
    }
  </style>
</head>
<body>
<?php include 'nav.php'; ?>

<section class="hero">
  <h1>Create Your Account</h1>

  <?php if (!empty($error)) echo "<div class='error-message'>$error</div>"; ?>

  <form method="post">
    <input name="first_name" placeholder="First Name" maxlength="80" required>
    <input name="last_name" placeholder="Last Name" maxlength="80" required>
    <input name="dob" type="date" required>
    <input name="email" type="email" placeholder="Email" required>
    <input name="username" placeholder="Username" maxlength="80" required>
    <input name="password" type="password" placeholder="Password" required>
    <input name="confirm_password" type="password" placeholder="Confirm Password" required>
    <button type="submit">Register</button>
  </form>
</section>
</body>
</html>


