import os
import pika
import json
import secrets
import threading
import smtplib
from flask import Flask, request, jsonify
from email.mime.text import MIMEText
from urllib.parse import urlencode
import requests

<<<<<<< HEAD:backend_1/registration_backend.py
# Node Establishment
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print (f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# RabbitMQ Connection

RABBITMQ_HOST = '34.130.143.24'
RABBITMQ_PORT = 5672
USERNAME = 'hayk'
PASSWORD = 'it490'


# Connecting to RabbitMQ

=======

# RabbitMQ Connection

RABBITMQ_HOST = '34.130.27.222'
RABBITMQ_PORT = 5672
USERNAME = 'hayk'
PASSWORD = 'it490'


# Connecting to RabbitMQ

>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c:backend_2/registeration_backend.py
credentials = pika.PlainCredentials(USERNAME, PASSWORD)
parameters = pika.ConnectionParameters(host=RABBITMQ_HOST, port=RABBITMQ_PORT, credentials=credentials)
connection = pika.BlockingConnection(parameters)
channel = connection.channel()


# Declaring Queues
<<<<<<< HEAD:backend_1/registration_backend.py

=======
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c:backend_2/registeration_backend.py
channel.queue_declare(queue='Registration_frontend_to_backend', durable=True)
channel.queue_declare(queue='Registration_backend_to_database', durable=True)

print("[✔] Connected to RabbitMQ and declared all registration queues.")


# Flask App Setup

app = Flask(__name__)


# Temporary in-memory storage for pending verification
pending_registrations = {}


# Email Configuration (used for verification emails)

<<<<<<< HEAD:backend_1/registration_backend.py
EMAIL_USER = "fadimeleika23@gmail.com"
EMAIL_PASS = "zldh igum eglf bfnt"
=======
EMAIL_USER = "wtfit490@gmail.com"
EMAIL_PASS = "ltpn cysp ovuy skna"
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c:backend_2/registeration_backend.py
SMTP_SERVER = "smtp.gmail.com"
SMTP_PORT = 465

# Helper Functions

def get_public_ip():
    """Fetch public IP for verification link."""
    try:
        return requests.get('https://checkip.amazonaws.com').text.strip()
    except Exception as e:
        print(f"[!] Error fetching public IP: {e}")
        return None

def generate_token():
    """Generate a random token for verification links."""
    return secrets.token_urlsafe(16)

def generate_verification_link(email):
    """Create a dynamic verification link with public IP + token."""
    token = generate_token()
    public_ip = get_public_ip()

    if not public_ip:
        print("[!] Could not generate verification link (no IP).")
        return None, None

    verification_url = f"http://{public_ip}:5002/verify_email?{urlencode({'email': email, 'token': token})}"
    print(f"[🔗] Generated verification URL: {verification_url}")
    return verification_url, token

def send_verification_email(email, verification_url):
    """Send verification email with SMTP."""
    try:
        msg = MIMEText(f"""
        <html>
        <body>
            <p>Hello!</p>
            <p>Thanks for signing up. Please verify your account using the link below:</p>
            <a href="{verification_url}">Verify Your Email</a>
            <p>If you didn’t create this account, you can ignore this message.</p>
        </body>
        </html>
        """, "html")

        msg['Subject'] = "Confirm Your Registration"
        msg['From'] = EMAIL_USER
        msg['To'] = email
        msg["Reply-To"] = EMAIL_USER
        msg["Return-Path"] = EMAIL_USER


        print(f"[DEBUG] Connecting to Gmail SMTP as {EMAIL_USER}...")

        with smtplib.SMTP_SSL('smtp.gmail.com', 465, timeout=10) as server:
            server.set_debuglevel(1)
            server.login(EMAIL_USER, EMAIL_PASS)
            server.sendmail(EMAIL_USER, email, msg.as_string())

        print(f"[📧] Verification email sent successfully to {email}")
        return True
    except Exception as e:
        print(f"[!] Failed to send verification email to {email}: {e}")
        return False


# Processing Messages from Frontend → Backend

def process_frontend_message(ch, method, properties, body):
    """Handles new registration messages from frontend."""
    data = json.loads(body)
    print(f"[Frontend → Backend] Received registration data: {data}")

    email = data.get('email')
    username = data.get('username')
    password = data.get('password')
    first_name = data.get('first_name')
    last_name = data.get('last_name')
    dob = data.get('dob')

    if email and username and password and first_name and last_name and dob:
        # Generating verification link and token
        verification_url, token = generate_verification_link(email)
        if not verification_url:
            print(f"[!] Skipping email for {email}, no verification URL created.")
            return

        # Store registration data temporarily
        pending_registrations[email] = (username, password, token, first_name, last_name, dob)
        sent = send_verification_email(email, verification_url)

        if sent:
            print(f"[Backend] Stored {email} registration and sent verification email.")
        else:
            print(f"[!] Failed to email {email}.")
    else:
        print("[!] Invalid registration format received from frontend.")

<<<<<<< HEAD:backend_1/registration_backend.py
=======

# Processing Messages from Database → Backend

def process_database_message(ch, method, properties, body):
    """Handles responses from the database and forwards them to frontend."""
    data = json.loads(body)
    print(f"[Database → Backend] Response received: {data}")

    email = None
    if "user" in data and isinstance(data["user"], dict):
        email = data["user"].get("email")

    # Determining overall status
    status = "success" if data.get("ok") else "failed"

    response = {
        "email": email,
        "status": status
    }

    channel.basic_publish(
        exchange='',
        routing_key='Registration_backend_to_frontend',
        body=json.dumps(response),
        properties=pika.BasicProperties(delivery_mode=2)
    )

    print(f"[Backend → Frontend] Sent database response: {response}")


>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c:backend_2/registeration_backend.py
# Email Verification Endpoint (Frontend calls this after clicking email link)

@app.route('/verify_email', methods=['GET'])
def verify_email():
    """Endpoint triggered when user clicks the email verification link."""
    email = request.args.get('email')
    token = request.args.get('token')

    print(f"[DEBUG] Verifying email={email}, token={token}")
    print(f"[DEBUG] Pending registrations: {pending_registrations}")


    if email in pending_registrations:
        stored_username, stored_password, stored_token, first_name, last_name, dob = pending_registrations[email]

        if token == stored_token:
            message = {
                'first_name': first_name,
                'last_name': last_name,
                'dob': dob,
                'email': email,
                'username': stored_username,
                'password': stored_password
            }

            try:
                temp_credentials = pika.PlainCredentials(USERNAME, PASSWORD)
                temp_params = pika.ConnectionParameters(
                    host=RABBITMQ_HOST,
                    port=RABBITMQ_PORT,
                    credentials=temp_credentials
                )
                temp_connection = pika.BlockingConnection(temp_params)
                temp_channel = temp_connection.channel()

                temp_channel.basic_publish(
                    exchange='',
                    routing_key='Registration_backend_to_database',
                    body=json.dumps(message),
                    properties=pika.BasicProperties(delivery_mode=2)
                )

                temp_connection.close()
                print(f"[✔] {email} verified successfully and sent to database.")
                return jsonify({"message": "Email verified successfully."}), 200

            except Exception as e:
                print(f"[!] Error sending verified user to DB for {email}: {e}")
                return jsonify({"error": "Internal server error while publishing."}), 500

        else:
            print(f"[!] Invalid token for {email}.")
            return jsonify({"error": "Invalid token."}), 400
    else:
        print(f"[!] No registration found for {email}.")
        return jsonify({"error": "Email not found."}), 404


# Starting Consuming Queues

def start_consuming():
    channel.basic_consume(queue='Registration_frontend_to_backend', on_message_callback=process_frontend_message, auto_ack=True, arguments={'x-priority': CONSUMER_PRIORITY})
    print("[🟢] Registration backend is listening for messages...")
    channel.start_consuming()


# Launching both RabbitMQ consumer + Flask

if __name__ == "__main__":
    consumer_thread = threading.Thread(target=start_consuming, daemon=True)
    consumer_thread.start()
    app.run(host='0.0.0.0', port=5002, debug=False)
