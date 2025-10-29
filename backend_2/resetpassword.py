# ==============================================================
# Reset Password Backend (WTF Project)
# Handles password reset requests from the frontend and routes
# them to the database via RabbitMQ. Also sends reset emails.
# ==============================================================

import pika
import json
import smtplib
from flask import Flask, request, jsonify
from email.mime.text import MIMEText
import requests

# --------------------------------------------------------------
# RabbitMQ Configuration
# --------------------------------------------------------------
RABBITMQ_HOST = '34.130.27.222'   # Update if your host IP changes
RABBITMQ_PORT = 5672
USERNAME = 'hayk'
PASSWORD = 'it490'

# --------------------------------------------------------------
# Email Configuration (used for reset emails)
# --------------------------------------------------------------
SMTP_SERVER = 'smtp.gmail.com'
SMTP_PORT = 587
EMAIL_USER = "fadizahger23@gmail.com"       # Use your project Gmail
EMAIL_PASS = "zsvi areo nwpb rvpy"           # Use your Gmail App Password

# --------------------------------------------------------------
# Establish RabbitMQ connection
# --------------------------------------------------------------
credentials = pika.PlainCredentials(USERNAME, PASSWORD)
parameters = pika.ConnectionParameters(
    host=RABBITMQ_HOST,
    port=RABBITMQ_PORT,
    credentials=credentials
)
connection = pika.BlockingConnection(parameters)
channel = connection.channel()

# Declare the required queues
channel.queue_declare(queue='ResetPass_frontend_to_backend', durable=True)
channel.queue_declare(queue='ResetPass_backend_to_database', durable=True)
channel.queue_declare(queue='ResetPass_database_to_backend', durable=True)
channel.queue_declare(queue='ResetPass_backend_to_frontend', durable=True)

app = Flask(__name__)

# --------------------------------------------------------------
# Utility Functions
# --------------------------------------------------------------

def get_public_ip():
    """Retrieve the current public IP for dynamic link generation."""
    try:
        return requests.get('https://checkip.amazonaws.com').text.strip()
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
    msg = MIMEText(body, 'html')
    msg['Subject'] = subject
    msg['From'] = EMAIL_USER
    msg['To'] = email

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
    # In a real app, this would query your database.
    return True


# --------------------------------------------------------------
# Message Handlers
# --------------------------------------------------------------

def process_frontend_request(ch, method, properties, body):
    """Handle incoming password reset requests from the frontend."""
    try:
        data = json.loads(body)
        print(f"[Frontend → Backend] Received reset request: {data}")

        payload = data.get('payload', {})
        payload = {k.lower(): v for k, v in payload.items()}  # Normalize case
        email = payload.get('email') 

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

        # Notify frontend that reset email was sent
            response = {'status': 'success', 'message': f'Reset link sent to {email}'}
            channel.basic_publish(
                exchange='',
                routing_key='ResetPass_backend_to_frontend',
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )
            print(f"[✔] Sent confirmation to frontend for {email}")
        else:
            print(f"[❌] Email {email} not found in system.")
            response = {'status': 'failed', 'message': 'Email not found'}
            channel.basic_publish(
                exchange='',
                routing_key='ResetPass_backend_to_frontend',
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )

    except Exception as e:
         print(f"[⚠] Error processing reset request: {e}")


def process_db_confirmation(ch, method, properties, body):
    """Handle database confirmations (password updated, etc)."""
    data = json.loads(body)
    email = data.get('email')
    print(f"[DB → Backend] Password reset confirmed for {email}")


# --------------------------------------------------------------
# Flask Endpoint (used when clicking reset link)
# --------------------------------------------------------------
@app.route('/reset_password', methods=['GET', 'POST'])
def reset_password():
    """Endpoint for handling password reset (GET = form, POST = submit)."""
    if request.method == 'GET':
        # When the user clicks the link in the email
        email = request.args.get('email')
        if not email:
            return "<h3>❌ Invalid or missing email in reset link.</h3>", 400

        # Show a simple password reset form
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

    elif request.method == 'POST':
        # When the user submits the form or a frontend POSTs JSON
        email = request.form.get('email') or (request.json.get('email') if request.is_json else None)
        new_password = request.form.get('new_password') or (request.json.get('new_password') if request.is_json else None)

        if email and new_password:
            try:
                credentials = pika.PlainCredentials(USERNAME, PASSWORD)
                params = pika.ConnectionParameters(host=RABBITMQ_HOST, port=RABBITMQ_PORT, credentials=credentials)
                with pika.BlockingConnection(params) as temp_conn:
                    temp_channel = temp_conn.channel()
                    temp_channel.basic_publish(
                        exchange='',
                        routing_key='ResetPass_backend_to_database',
                        body=json.dumps({'email': email, 'new_password': new_password}),
                        properties=pika.BasicProperties(delivery_mode=2)
                    )
                    print(f"[→ DB] Sent new password for {email}")
            except Exception as e:
                print(f"[!] RabbitMQ error while publishing: {e}")
                return "<h3>❌ Failed to send reset message to database.</h3>", 500

            return "<h3>✅ Password reset request sent successfully!</h3>", 200
        else:
            return "<h3>❌ Missing email or new password.</h3>", 400


# --------------------------------------------------------------
# Start Consuming Messages
# --------------------------------------------------------------
channel.basic_consume(
    queue='ResetPass_frontend_to_backend',
    on_message_callback=process_frontend_request,
    auto_ack=True
)
channel.basic_consume(
    queue='ResetPass_database_to_backend',
    on_message_callback=process_db_confirmation,
    auto_ack=True
)

def start_rabbitmq():
    """Start consuming messages from RabbitMQ in the background."""
    print("[📡] RabbitMQ consumer running...")
    channel.start_consuming()

if __name__ == "__main__":
    import threading

    # Start the RabbitMQ consumer thread
    threading.Thread(target=start_rabbitmq, daemon=True).start()

    # Start the Flask app (accessible externally)
    print("[🌐] Starting Flask web server on port 5001...")
    app.run(host="0.0.0.0", port=5001, debug=True)
