<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/config.php';
require_once "lookup_user_id.php";

use PhpAmqpLib\Wire\AMQPTable;

session_start();

<<<<<<< HEAD
session_start();

=======
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
$queue = $_GET['queue'] ?? '';

$allowed = [
    'Registration_backend_to_frontend_q5',
    'Login_backend_to_frontend_q5',
    'ResetPass_backend_to_frontend_q5',
    'Username_backend_to_frontend_q5',
    'Events_backend_to_frontend_q5',
    'RSVP_backend_to_frontend_q5',
    'Ratings_backend_to_frontend_q5'
];
<<<<<<< HEAD

// Security check
if (!in_array($queue, $allowed)) {
  // Invalid queue request — silently stop
  exit;
}

try {
  $conn = new AMQPStreamConnection(RABBIT_IP, RABBIT_PORT, RABBIT_USER, RABBIT_PASS, RABBIT_VHOST);
  $ch = $conn->channel();
  $ch->queue_declare($queue, false, true, false, false);

  $msg = $ch->basic_get($queue);

  if ($msg) {
    $data = json_decode($msg->body, true);
    $ch->basic_ack($msg->getDeliveryTag());

<<<<<<< HEAD
    //  If login success → set session + redirect immediately
    if ($queue === 'Login_backend_to_frontend' && isset($data['status']) && $data['status'] === 'success') {
      $_SESSION['user_email'] = $data['email'] ?? '';
      $_SESSION['username']   = $data['user']['username'] ?? '';
      $_SESSION['first_name'] = $data['user']['first_name'] ?? '';
      $_SESSION['last_name']  = $data['user']['last_name'] ?? '';
=======
    // If login success → set session + redirect immediately
    if ($queue === 'Login_backend_to_frontend' && isset($data['status']) && $data['status'] === 'success') {
      $_SESSION['user_email']   = $data['email'] ?? '';
      $_SESSION['username']     = $data['user']['username'] ?? '';
      $_SESSION['first_name']   = $data['user']['first_name'] ?? '';
      $_SESSION['last_name']    = $data['user']['last_name'] ?? '';
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
      $_SESSION['login_success'] = true;

      $ch->close();
      $conn->close();

<<<<<<< HEAD
      //  Redirect to dashboard.php
=======
      // Redirect to dashboard.php
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
      header("Location: dashboard.php");
      exit;
    }

<<<<<<< HEAD
    //  Login failed — go back to login page silently
=======
    // Login failed — go back to login page silently
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
    if ($queue === 'Login_backend_to_frontend' && isset($data['status']) && $data['status'] === 'failed') {
      $_SESSION['login_error'] = "Invalid email or password.";
      $ch->close();
      $conn->close();
      header("Location: login.php");
      exit;
    }
  }

  // If no message yet, just end quietly (no output)
  $ch->close();
  $conn->close();
  exit;

} catch (Exception $e) {
  // Log errors silently instead of showing to user
  error_log("RMQ Web Consumer Error: " . $e->getMessage());
  exit;
}
?>
=======

if (!in_array($queue, $allowed)) {
    exit;
}

try {
    $conn = create_rabbit_connection();
    $ch   = $conn->channel();
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

    declare_quorum_queue($ch, $queue);

    $attempts = 0;
    $msg = null;

    while ($attempts < 25) {
        $msg = $ch->basic_get($queue);
        if ($msg) break;
        usleep(200000);
        $attempts++;
    }

    if ($msg) {
        $data = json_decode($msg->body, true);
        $ch->basic_ack($msg->getDeliveryTag());

        switch ($queue) {

            /* ------------------------------- *
             * LOGIN RESPONSE
             * ------------------------------- */
            case 'Login_backend_to_frontend_q5':

                if ($data['status'] === 'success') {

                    // MAIN USER SESSION DATA
                    $_SESSION['user_id']    = $data['user']['id'] ?? null;
                    $_SESSION['user_email'] = $data['email'] ?? '';
                    $_SESSION['username']   = $data['user']['username'] ?? '';
                    $_SESSION['first_name'] = $data['user']['first_name'] ?? '';
                    $_SESSION['last_name']  = $data['user']['last_name'] ?? '';

                    // ⭐ STORE DOB (supports dob OR date_of_birth)
                    $_SESSION['dob'] = $data['user']['dob']
                        ?? $data['user']['date_of_birth']
                        ?? null;

                    // ⭐ CALCULATE AGE FROM DOB FOR RSVP
                    if (!empty($_SESSION['dob'])) {
                        try {
                            $dob_date = new DateTime($_SESSION['dob']);
                            $today = new DateTime();
                            $_SESSION['age'] = $today->diff($dob_date)->y;
                        } catch (Exception $e) {
                            $_SESSION['age'] = null;
                        }
                    } else {
                        $_SESSION['age'] = null;
                    }

                    // fallback if missing ID
                    if ($_SESSION['user_id'] === null && $_SESSION['username']) {
                        $_SESSION['user_id'] = lookup_user_id($_SESSION['username']);
                    }

                    header("Location: dashboard.php");
                } else {
                    $_SESSION['login_error'] = "Invalid username or password.";
                    header("Location: login.php");
                }
                exit;


            /* ------------------------------- *
             * REGISTRATION
             * ------------------------------- */
            case 'Registration_backend_to_frontend_q5':
                header("Location: registration_confirm.php");
                exit;


            /* ------------------------------- *
             * RESET PASSWORD
             * ------------------------------- */
            case 'ResetPass_backend_to_frontend_q5':
                header("Location: reset_password_confirm.php");
                exit;


            /* ------------------------------- *
             * USERNAME RECOVERY
             * ------------------------------- */
            case 'Username_backend_to_frontend_q5':
                header("Location: forget_username_confirm.php");
                exit;


            /* ------------------------------- *
             * EVENTS SEARCH & CREATE
             * ------------------------------- */
            case 'Events_backend_to_frontend_q5':

                // CREATE EVENT SUCCESS REDIRECT
                if (($_GET['origin'] ?? '') === 'create_event') {
                    $_SESSION['event_success'] = $data['message'] ?? "Event created successfully!";
                    header("Location: create_event.php");
                    exit;
                }

                // SEARCH EVENTS
                $internal = $data['events'] ?? [];
                $external = $data['external_events']
                    ?? ($data['original_frontend_request']['external_events'] ?? []);

                $converted = [];
                foreach ($external as $ev) {
                    $converted[] = [
                        "title"       => $ev['title'] ?? "",
                        "event_date"  => $ev['date']['start_date'] ?? "",
                        "address"     => is_array($ev['address'])
                            ? implode(", ", $ev['address'])
                            : ($ev['address'] ?? "No address"),
                        "source"      => $ev['source'] ?? "external",
                        "description" => $ev['description'] ?? ""
                    ];
                }

                $_SESSION['events_results'] = array_merge($internal, $converted);
                $_SESSION['event_count']    = count($_SESSION['events_results']);

                header("Location: events_results.php");
                exit;


            /* ------------------------------- *
             * RSVP RESPONSE  (SUCCESS / FAIL)
             * ------------------------------- */
            case 'RSVP_backend_to_frontend_q5':

                $success = false;

                if (isset($data['ok']) && $data['ok'] === true) $success = true;
                if (isset($data['status']) && $data['status'] === 'success') $success = true;

                if ($success) {
                    $_SESSION['rsvp_response'] = [
                        "ok"       => true,
                        "message"  => $data["message"] ?? "RSVP saved successfully",
                        "event_id" => $data["event_id"] ?? null,
                        "user_id"  => $data["user_id"] ?? null
                    ];

                    header("Location: rsvp_status.php");
                    exit;
                }

                $_SESSION["rsvp_error"] = $data["message"] ?? "Unknown error";
                header("Location: rsvp_status.php");
                exit;

		break; 

	    case "Ratings_backend_to_frontend_q5":

    $action = $data["action"] ?? "";

    // ANY rating-list action
    if (in_array($action, ["get_user_ratings", "get_my_ratings", "ratings_list"])) {

        $_SESSION["ratings_loaded"] = true;

        $_SESSION["ratings"] = [
            "mine"   => $data["mine"] ?? $data["ratings"] ?? [],
            "others" => $data["others"] ?? []
        ];

        header("Location: ratings.php");
        exit;
    }

    // ANY rating submission success
    if (
        $action === "submit_rating" ||
        $action === "rating_saved"  ||
        ($data["status"] ?? "") === "success"
    ) {

        $_SESSION["rating_success"] = $data["message"] ?? "Rating submitted!";
        unset($_SESSION["ratings_loaded"]); // force reload next time

        header("Location: ratings.php");
        exit;
    }

    // ANY error from rating submission
    if (isset($data["error"])) {
        $_SESSION["rating_error"] = $data["error"];
        header("Location: ratings.php");
        exit;
    }

    // EVENT REVIEWS (single event)
    if ($action === "get_reviews") {

        $_SESSION["reviews_list"] = $data["reviews"] ?? [];

        $event_id = $_GET["event_id"] ?? 0;

        header("Location: reviews_display.php?event_id={$event_id}");
        exit;
    }

    break;


        }
    }

    // TIMEOUT
    $_SESSION['login_error'] = "Backend timeout. Try again.";
    header("Location: login.php");
    exit;

} catch (Exception $e) {
    $_SESSION['login_error'] = "Internal RMQ error.";
    header("Location: login.php");
    exit;
}
?>
