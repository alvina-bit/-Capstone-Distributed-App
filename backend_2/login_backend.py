import pika
import json

# ------------------------------------------------------------
# RabbitMQ Configuration Parameters
# ------------------------------------------------------------
RABBITMQ_HOST = '34.130.27.222'   # 🔹 Replace with your RabbitMQ VM IP
RABBITMQ_PORT = 5672
USERNAME = 'hayk'                 # 🔹 Replace with your actual username
PASSWORD = 'it490'          # 🔹 Replace with your actual password

# ------------------------------------------------------------
# Set up Connection and Channel
# ------------------------------------------------------------
try:
    credentials = pika.PlainCredentials(USERNAME, PASSWORD)
    parameters = pika.ConnectionParameters(
        host=RABBITMQ_HOST,
        port=RABBITMQ_PORT,
        credentials=credentials
    )
    connection = pika.BlockingConnection(parameters)
    channel = connection.channel()
    print("[✔] Connection to RabbitMQ established successfully.")
except Exception as e:
    print(f"[✖] Error: Could not connect to RabbitMQ → {e}")
    exit(1)

# ------------------------------------------------------------
# Declare all necessary queues (durable = survives restarts)
# ------------------------------------------------------------
channel.queue_declare(queue='Login_frontend_to_backend', durable=True)
channel.queue_declare(queue='Login_backend_to_database', durable=True)
channel.queue_declare(queue='Login_database_to_backend', durable=True)
channel.queue_declare(queue='Login_backend_to_frontend', durable=True)

print("[+] Queues have been declared and are ready.\n")

# ------------------------------------------------------------
# Process Frontend → Backend messages
# ------------------------------------------------------------
def process_frontend_message(ch, method, properties, body):
    """
    Handles incoming login requests from the frontend
    and forwards them to the database for verification.
    """
    data = json.loads(body)
    print(f"[Frontend → Backend] Received login request: {data}")

    payload = data.get('payload', {})
    payload = {k.lower(): v for k, v in payload.items()}  # normalize key case
    user_input = payload.get('username') or payload.get('email') or payload.get('user')
    password = payload.get('password') or payload.get('pass') or payload.get('pwd')

    if user_input and password:
        # Prepare message to send to the database queue
        login_payload = {
            'username': user_input,
            'password': password
        }

        # Send data to the database queue
        channel.basic_publish(
            exchange='',
            routing_key='Login_backend_to_database',
            body=json.dumps(login_payload),
            properties=pika.BasicProperties(delivery_mode=2)  # persistent
        )
        print(f"[Backend → Database] Forwarded login info: {login_payload}\n")
    else:
        print("[!] Invalid data received from frontend (missing username/email or password).")

# ------------------------------------------------------------
# Process Database → Backend messages
# ---------------------------------------------------------
def process_database_message(ch, method, properties, body):
    """
    Handles messages returned from the database and 
    forwards them to the frontend with the verification status.
    """
    data = json.loads(body)
    print(f"[Database → Backend] Received DB response: {data}")

    # ✅ Check if the DB sent a success message with user info
    if data.get('ok') and 'user' in data:
        user_info = data['user']
        verified_email = user_info.get('email')

        # Prepare frontend message
        frontend_message = {
            'status': 'success',
            'email': verified_email,
            'user': user_info,
            'info': 'Login successful!'
        }

        # Send to frontend queue
        channel.basic_publish(
            exchange='',
            routing_key='Login_backend_to_frontend',
            body=json.dumps(frontend_message),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend → Frontend] ✅ Sent login success for {verified_email}\n")

    else:
        # Handle invalid or failed login responses
        frontend_message = {
            'status': 'failed',
            'info': data.get('error', 'Invalid credentials or malformed response.')
        }

        channel.basic_publish(
            exchange='',
            routing_key='Login_backend_to_frontend',
            body=json.dumps(frontend_message),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend → Frontend] ❌ Sent login failure: {frontend_message}\n")


# ------------------------------------------------------------
# Start consuming messages from both queues
# ------------------------------------------------------------
channel.basic_consume(
    queue='Login_frontend_to_backend',
    on_message_callback=process_frontend_message,
    auto_ack=True
)

channel.basic_consume(
    queue='Login_database_to_backend',
    on_message_callback=process_database_message,
    auto_ack=True
)

print("[🟢] Login backend is active and listening for messages...")
print("[ℹ] Press CTRL + C to stop.\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠] Interrupted manually. Closing connection...")
    connection.close()
    print("[✔] RabbitMQ connection closed. Exiting gracefully.")
