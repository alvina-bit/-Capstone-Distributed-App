import pika
import json

# ------------------------------------------------------------
# RabbitMQ Connection Setup
# ------------------------------------------------------------
RABBITMQ_HOST = '34.130.27.222'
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

    # Declare queues (idempotent)
    channel.queue_declare(queue='Registration_database_to_backend', durable=True)
    channel.queue_declare(queue='Registration_backend_to_frontend', durable=True)

    print("[✔] Connected to RabbitMQ and declared registration queues.")
except Exception as e:
    print(f"[❌] Error connecting to RabbitMQ: {e}")
    exit(1)

# ------------------------------------------------------------
# Handle messages from Database
# ------------------------------------------------------------
def process_database_message(ch, method, properties, body):
    """Consumes messages from the database and sends them to frontend."""
    try:
        data = json.loads(body)
        print(f"[Database → Backend2] Received DB response: {data}")

        email = None
        if "user" in data and isinstance(data["user"], dict):
            email = data["user"].get("email")

        status = "success" if data.get("ok") else "failed"
        message = data.get("message", "Registration completed." if data.get("ok") else "Registration failed.")

        response = {
            "email": email,
            "status": status,
            "info": message
        }

        # Send to frontend queue
        channel.basic_publish(
            exchange='',
            routing_key='Registration_backend_to_frontend',
            body=json.dumps(response),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend2 → Frontend] Sent response: {response}\n")

    except Exception as e:
        print(f"[⚠️] Error processing database message: {e}\n")

# ------------------------------------------------------------
# Start consuming
# ------------------------------------------------------------
channel.basic_consume(
    queue='Registration_database_to_backend',
    on_message_callback=process_database_message,
    auto_ack=True
)

print("[🟢] Backend2 is now listening for database responses...")
print("[ℹ️] Waiting for messages from Registration_database_to_backend\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠️] Interrupted manually. Closing connection...")
    connection.close()
    print("[✔] Connection closed.")
