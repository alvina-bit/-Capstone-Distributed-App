import os
import json
import secrets
import threading
import smtplib

import pika
import requests
from flask import Flask, request, jsonify
from email.mime.text import MIMEText
from urllib.parse import urlencode

import bcrypt  ### NEW

from connection import create_rabbit_connection, declare_quorum_queue

# =========================
# Node Establishment
# =========================
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# =========================
# RabbitMQ Connection (cluster + quorum queues)
# =========================

# Create a shared connection/channel for this worker
connection = create_rabbit_connection()
channel = connection.channel()

# Declare quorum queues for registration flow
REG_F2B_QUEUE = "Registration_frontend_to_backend_q5"
REG_B2DB_QUEUE = "Registration_backend_to_database_q5"

declare_quorum_queue(channel, REG_F2B_QUEUE)
declare_quorum_queue(channel, REG_B2DB_QUEUE)

print("[✔] Connected to RabbitMQ cluster and declared all registration quorum queues.")

# =========================
# Flask App Setup
# =========================

app = Flask(__name__)

# Temporary in-memory storage for pending verification
# email -> (username, password_hash, token, first_name, last_name, dob)
pending_registrations = {}

# =========================
# Email Configuration
# =========================

EMAIL_USER = "fadimeleika23@gmail.com"
EMAIL_PASS = "zldh igum eglf bfnt"  # consider moving to env var in production
SMTP_SERVER = "smtp.gmail.com"
SMTP_PORT = 465

# =========================
# Helper Functions
# =========================

def hash_password(plain_password: str) -> str:
    """
    Hash a plain-text password using bcrypt.
    Returns a string (decoded from bytes) suitable for DB storage.
    """
    # bcrypt works with bytes
    salt = bcrypt.gensalt()                       # auto-random salt
    hashed = bcrypt.hashpw(plain_password.encode("utf-8"), salt)
    return hashed.decode("utf-8")                 # store as text in DB


def get_public_ip():
    """Fetch public IP for verification link."""
    try:
        return requests.get("https://checkip.amazonaws.com", timeout=5).text.strip()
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
        msg = MIMEText(
            f"""
        <html>
        <body>
            <p>Hello!</p>
            <p>Thanks for signing up. Please verify your account using the link below:</p>
            <a href="{verification_url}">Verify Your Email</a>
            <p>If you didn’t create this account, you can ignore this message.</p>
        </body>
        </html>
        """,
            "html",
        )

        msg["Subject"] = "Confirm Your Registration"
        msg["From"] = EMAIL_USER
        msg["To"] = email
        msg["Reply-To"] = EMAIL_USER
        msg["Return-Path"] = EMAIL_USER

        print(f"[DEBUG] Connecting to Gmail SMTP as {EMAIL_USER}...")

        with smtplib.SMTP_SSL(SMTP_SERVER, SMTP_PORT, timeout=10) as server:
            server.set_debuglevel(1)
            server.login(EMAIL_USER, EMAIL_PASS)
            server.sendmail(EMAIL_USER, [email], msg.as_string())

        print(f"[📧] Verification email sent successfully to {email}")
        return True
    except Exception as e:
        print(f"[!] Failed to send verification email to {email}: {e}")
        return False


# =========================
# Processing Messages from Frontend → Backend
# =========================

def process_frontend_message(ch, method, properties, body):
    """Handles new registration messages from frontend."""
    data = json.loads(body)
    print(f"[Frontend → Backend] Received registration data: {data}")

    email = data.get("email")
    username = data.get("username")
    password = data.get("password")
    first_name = data.get("first_name")
    last_name = data.get("last_name")
    dob = data.get("dob")

    if email and username and password and first_name and last_name and dob:
        # Hash the password as soon as we receive it (no plaintext stored long-term)
        try:
            password_hash = hash_password(password)   ### NEW
        except Exception as e:
            print(f"[!] Failed to hash password for {email}: {e}")
            return

        # Generating verification link and token
        verification_url, token = generate_verification_link(email)
        if not verification_url:
            print(f"[!] Skipping email for {email}, no verification URL created.")
            return

        # Store registration data temporarily (with hashed password only)
        pending_registrations[email] = (      ### CHANGED
            username,
            password_hash,
            token,
            first_name,
            last_name,
            dob,
        )

        sent = send_verification_email(email, verification_url)

        if sent:
            print(f"[Backend] Stored {email} registration and sent verification email.")
        else:
            print(f"[!] Failed to email {email}.")
    else:
        print("[!] Invalid registration format received from frontend.")


# =========================
# Email Verification Endpoint
# =========================

@app.route("/verify_email", methods=["GET"])
def verify_email():
    """Endpoint triggered when user clicks the email verification link."""
    email = request.args.get("email")
    token = request.args.get("token")

    print(f"[DEBUG] Verifying email={email}, token={token}")
    print(f"[DEBUG] Pending registrations: {pending_registrations}")

    if email in pending_registrations:
        stored_username, stored_password_hash, stored_token, first_name, last_name, dob = pending_registrations[email]  ### CHANGED

        if token == stored_token:
            message = {
                "first_name": first_name,
                "last_name": last_name,
                "dob": dob,
                "email": email,
                "username": stored_username,
                # We send the *hash* to the DB, not the plain password
                "password": stored_password_hash,   ### CHANGED (value is now hash)
            }

            try:
                # Use clustered connection here as well
                temp_connection = create_rabbit_connection()
                temp_channel = temp_connection.channel()

                # Ensure the DB queue exists as quorum (idempotent)
                declare_quorum_queue(temp_channel, REG_B2DB_QUEUE)

                temp_channel.basic_publish(
                    exchange="",
                    routing_key=REG_B2DB_QUEUE,
                    body=json.dumps(message),
                    properties=pika.BasicProperties(delivery_mode=2),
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


# =========================
# Starting Consuming Queues
# =========================

def start_consuming():
    # Ensure the frontend → backend queue is declared as quorum (idempotent)
    declare_quorum_queue(channel, REG_F2B_QUEUE)

    channel.basic_consume(
        queue=REG_F2B_QUEUE,
        on_message_callback=process_frontend_message,
        auto_ack=True,
        arguments={"x-priority": CONSUMER_PRIORITY},
    )
    print("[🟢] Registration backend is listening for messages...")
    channel.start_consuming()


# =========================
# Launching both RabbitMQ consumer + Flask
# =========================

if __name__ == "__main__":
    consumer_thread = threading.Thread(target=start_consuming, daemon=True)
    consumer_thread.start()
    app.run(host="0.0.0.0", port=5002, debug=False)

