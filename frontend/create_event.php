<?php
session_start();

if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Create Event</title>
    <link rel="stylesheet" href="style.css">

    <style>
        body {
            background: linear-gradient(135deg, #0a0a0a, #240024);
            color: white;
            font-family: "Segoe UI", Arial;
        }

        .wrap {
            max-width: 600px;
            margin: 6rem auto;
            background: rgba(20,0,30,0.6);
            padding: 2rem;
            border-radius: 16px;
            border: 1px solid #ff0066;
            box-shadow: 0 0 25px rgba(255,0,102,0.4);
        }

        input, textarea, select {
            width: 100%;
            padding: 10px;
            margin: 8px 0;
            border-radius: 6px;
            border: 1px solid #ff4da0;
            background: #2b002b;
            color: white;
        }

        button {
            background: #ff0066;
            border: none;
            padding: 12px 18px;
            color: white;
            border-radius: 8px;
            cursor: pointer;
            width: 100%;
            font-size: 16px;
        }

        button:hover {
            background: #ff3385;
        }

        .success-box {
            background: rgba(255, 0, 102, 0.25);
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 10px;
            text-align: center;
            font-weight: bold;
            color: #ff66cc;
            border: 1px solid #ff0066;
            box-shadow: 0 0 15px rgba(255, 0, 102, 0.7);
            font-size: 18px;
        }
    </style>
</head>

<body>
<?php include 'nav.php'; ?>

<div class="wrap">
    <h2>Create an Event</h2>

    <?php if (isset($_SESSION['event_success'])): ?>
        <div class="success-box">
            <?= htmlspecialchars($_SESSION['event_success']); ?>
        </div>
        <?php unset($_SESSION['event_success']); ?>
    <?php endif; ?>

    <form action="create_event_action.php" method="POST">

        <label>Event Title</label>
        <input type="text" name="title" required>

        <label>Description</label>
        <textarea name="description" required></textarea>

        <label>Address</label>
        <input type="text" name="address" required placeholder="e.g., 123 Main St, Newark, NJ">

        <label>Date</label>
        <input type="date" name="event_date" required>

	<label for="event_time">Event Time:</label>
	<input type="time" id="event_time" name="event_time" required>


        <!-- ⭐ NEW AGE RESTRICTION FIELD -->
        <label>Age Restriction</label>
        <select name="age_restriction" required>
            <option value="All">All Ages</option>
            <option value="18+">18+</option>
            <option value="21+">21+</option>
        </select>

        <button type="submit">Create Event</button>
    </form>
</div>

</body>
</html>
