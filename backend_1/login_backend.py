import os
import pika
import json

# Node Establishment

NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# RabbitMQ Configuration

RABBITMQ_HOST = '34.130.143.24'
RABBITMQ_PORT = 5672
USERNAME = 'hayk'
PASSWORD = 'it490'


# Setting up Connection and Channel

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


# Declaring all necessary queues 

channel.queue_declare(queue='Login_frontend_to_backend', durable=True)
channel.queue_declare(queue='Login_backend_to_database', durable=True)

print("[+] Queues have been declared and are ready.\n")


# Processing Frontend → Backend messages
def process_frontend_message(ch, method, properties, body):
    """
    Handles incoming login requests from the frontend
    and forwards them to the database for verification.
    """
    data = json.loads(body)
    print(f"[Frontend → Backend] Received login request: {data}")

    payload = data.get('payload', {})
    payload = {k.lower(): v for k, v in payload.items()}
    user_input = payload.get('username') or payload.get('email') or payload.get('user')
    password = payload.get('password') or payload.get('pass') or payload.get('pwd')

    if user_input and password:
        # Preparing message to send to the database queue
        login_payload = {
            'username': user_input,
            'password': password
        }

        # Sending data to the database queue
        channel.basic_publish(
            exchange='',
            routing_key='Login_backend_to_database',
            body=json.dumps(login_payload),
            properties=pika.BasicProperties(delivery_mode=2)
        )
        print(f"[Backend → Database] Forwarded login info: {login_payload}\n")
    else:
        print("[!] Invalid data received from frontend (missing username/email or password).")

# Start consuming messages from both queues

channel.basic_consume(
    queue='Login_frontend_to_backend',
    on_message_callback=process_frontend_message,
    auto_ack=True, arguments={'x-priority': CONSUMER_PRIORITY}
)

print("[🟢] Login backend is active and listening for messages...")
print("[ℹ] Press CTRL + C to stop.\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠] Interrupted manually. Closing connection...")
    connection.close()
    print("[✔] RabbitMQ connection closed. Exiting gracefully.")
