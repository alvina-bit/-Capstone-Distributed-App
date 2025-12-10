import os
import json
import smtplib

import pika
import requests
from flask import Flask, request, jsonify
from email.mime.text import MIMEText

from connection import create_rabbit_connection, declare_quorum_queue

# Node Establishment

NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# Queue Names (quorum, group size 5)

RESET_F2B_QUEUE = "ResetPass_frontend_to_backend_q5"
RESET_B2DB_QUEUE = "ResetPass_backend_to_database_q5"

# Email Configuration

SMTP_SERVER = "smtp.gmail.com"
SMTP_PORT = 587
EMAIL_USER = "fadimeleika23@gmail.com"
EMAIL_PASS = "zldh igum eglf bfnt"  # move to env var in real prod

# Establish RabbitMQ connection (cluster)

try:
    connection = create_rabbit_connection()
    channel = connection.channel()

    # Declare quorum queues
    declare_quorum_queue(channel, RESET_F2B_QUEUE)
    declare_quorum_queue(channel, RESET_B2DB_QUEUE)

    print("[✔] Connected to RabbitMQ cluster.")
    print("[+] Reset password quorum queues have been declared and are ready.\n")
except Exception as e:
    print(f"[✖] Error: Could not connect to RabbitMQ → {e}")
    raise SystemExit(1)

# Flask app setup

app = Flask(__name__)

# Utility Functions

def get_public_ip():
    """Retrieve the current public IP for dynamic link generation."""
    try:
        return requests.get("https://checkip.amazonaws.com", timeout=5).text.strip()
    except requests.RequestException as e:
        print(f"[!] Could not fetch public IP: {e}")
        return None


def send_password_reset_email(email, reset_link):
    """Send password reset link via Gmail SMTP."""
    subject = "Password Reset - WTF Project"
    body = f"""
    <html>
        <body>
            <p>Hey there,</p>
            <p>To reset your password, click the link below:</p>
            <a href="{reset_link}">Reset Password</a>
            <p>If you didn’t request this, please ignore this email.</p>
        </body>
    </html>
    """
    msg = MIMEText(body, "html")
    msg["Subject"] = subject
    msg["From"] = EMAIL_USER
    msg["To"] = email

    try:
        with smtplib.SMTP(SMTP_SERVER, SMTP_PORT) as server:
            server.starttls()
            server.login(EMAIL_USER, EMAIL_PASS)
            server.sendmail(EMAIL_USER, email, msg.as_string())
            print(f"[📧] Password reset email sent to {email}")
    except Exception as e:
        print(f"[!] Error sending email: {e}")


def check_email_exists(email):
    """Simulate a database lookup to confirm email existence."""
    # TODO: implement real check via DB or another queue if desired
    return True


# Message Handlers

def process_frontend_request(ch, method, properties, body):
    """Handle incoming password reset requests from the frontend."""
    try:
        data = json.loads(body)
        print(f"[Frontend → Backend] Received reset request: {data}")

        payload = data.get("payload", {})
        payload = {k.lower(): v for k, v in payload.items()}
        email = payload.get("email")

        if not email:
            print("[!] Missing email in request")
            return

        if check_email_exists(email):
            public_ip = get_public_ip()
            if not public_ip:
                print("[!] Public IP not available. Aborting email send.")
                return

            reset_link = f"http://{public_ip}:5001/reset_password?email={email}"
            send_password_reset_email(email, reset_link)

    except Exception as e:
        print(f"[⚠] Error processing reset request: {e}")


# Flask Endpoint

@app.route("/reset_password", methods=["GET", "POST"])
def reset_password():
    """Endpoint for handling password reset (GET = form, POST = submit)."""
    if request.method == "GET":
        # When the user clicks the link in the email
        email = request.args.get("email")
        if not email:
            return "<h3>❌ Invalid or missing email in reset link.</h3>", 400

        return f"""
        <html>
            <head><title>Reset Password</title></head>
            <body style="font-family: Arial; background-color: #f4f4f4; text-align: center; margin-top: 50px;">
                <h2>Password Reset for {email}</h2>
                <form action="/reset_password" method="post" style="display: inline-block; padding: 20px; background: white; border-radius: 10px;">
                    <input type="hidden" name="email" value="{email}">
                    <input type="password" name="new_password" placeholder="Enter new password" required style="padding: 8px; width: 200px; margin: 10px;"><br>
                    <button type="submit" style="padding: 8px 20px; background: #007bff; color: white; border: none; border-radius: 5px;">Submit</button>
                </form>
            </body>
        </html>
        """

    # POST
    email = request.form.get("email") or (request.json.get("email") if request.is_json else None)
    new_password = request.form.get("new_password") or (
        request.json.get("new_password") if request.is_json else None
    )

    if email and new_password:
        try:
            # Use clustered connection and quorum queue here too
            temp_conn = create_rabbit_connection()
            temp_channel = temp_conn.channel()

            # Ensure the DB queue exists as quorum (idempotent)
            declare_quorum_queue(temp_channel, RESET_B2DB_QUEUE)

            temp_channel.basic_publish(
                exchange="",
                routing_key=RESET_B2DB_QUEUE,
                body=json.dumps({"email": email, "new_password": new_password}),
                properties=pika.BasicProperties(delivery_mode=2),
            )
            temp_conn.close()

            print(f"[→ DB] Sent new password for {email}")
        except Exception as e:
            print(f"[!] RabbitMQ error while publishing: {e}")
            return "<h3>❌ Failed to send reset message to database.</h3>", 500

        return "<h3>✅ Password reset request sent successfully!</h3>", 200
    else:
        return "<h3>❌ Missing email or new password.</h3>", 400


# Start Consuming Messages
channel.basic_consume(
    queue=RESET_F2B_QUEUE,
    on_message_callback=process_frontend_request,
    auto_ack=True,
    arguments={"x-priority": CONSUMER_PRIORITY},
)


def start_rabbitmq():
    """Start consuming messages from RabbitMQ in the background."""
    print("[📡] RabbitMQ consumer running...")
    channel.start_consuming()


if __name__ == "__main__":
    import threading

    # Starting the RabbitMQ consumer thread
    threading.Thread(target=start_rabbitmq, daemon=True).start()

    # Starting the Flask app (accessible externally)
    print("[🌐] Starting Flask web server on port 5001...")
    app.run(host="0.0.0.0", port=5001, debug=True)
