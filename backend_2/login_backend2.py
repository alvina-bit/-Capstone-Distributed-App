import pika
import json
import os

# Node Establishment
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print (f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# RabbitMQ Configuration
# ------------------------------------------------------------
RABBITMQ_HOST = '34.130.143.24'
RABBITMQ_PORT = 5672
USERNAME = 'hayk'
PASSWORD = 'it490'

try:
    credentials = pika.PlainCredentials(USERNAME, PASSWORD)
    parameters = pika.ConnectionParameters(
        host=RABBITMQ_HOST,
        port=RABBITMQ_PORT,
        credentials=credentials
    )
    connection = pika.BlockingConnection(parameters)
    channel = connection.channel()

    # Declare queues (safe even if they already exist)
    channel.queue_declare(queue='Login_database_to_backend', durable=True)
    channel.queue_declare(queue='Login_backend_to_frontend', durable=True)

    print("[✔] Connected to RabbitMQ and declared login queues.")
except Exception as e:
    print(f"[✖] Error: Could not connect to RabbitMQ → {e}")
    exit(1)


# ------------------------------------------------------------
# Process messages from Database → Backend2
# ------------------------------------------------------------
def process_database_message(ch, method, properties, body):
    """
    Handles login verification results received from the database
    and sends a final response to the frontend queue.
    """
    try:
        data = json.loads(body)
        print(f"[Database → Backend2] Received DB response: {data}")

        # Extract fields
        ok = data.get("ok", False)
        user_info = data.get("user", {})
        email = user_info.get("email") if isinstance(user_info, dict) else None

        # Build frontend response
        if ok:
            frontend_message = {
                "status": "success",
                "email": email,
                "user": user_info,
                "info": "Login successful!"
            }
        else:
            frontend_message = {
                "status": "failed",
                "info": data.get("error", "Invalid credentials.")
            }

        # Send to frontend queue
        channel.basic_publish(
            exchange='',
            routing_key='Login_backend_to_frontend',
            body=json.dumps(frontend_message),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend2 → Frontend] Sent: {frontend_message}\n")

    except Exception as e:
        print(f"[⚠️] Error processing message: {e}\n")


# ------------------------------------------------------------
# Start consuming from the database queue
# ------------------------------------------------------------
channel.basic_consume(
    queue='Login_database_to_backend',
    on_message_callback=process_database_message,
    auto_ack=True,
    arguments={'x-priority': CONSUMER_PRIORITY}
)

print("[🟢] Login Backend2 is now listening for messages from Database...")
print("[ℹ️] Waiting for login responses...\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠️] Interrupted manually. Closing connection...")
    connection.close()
    print("[✔] RabbitMQ connection closed.")

