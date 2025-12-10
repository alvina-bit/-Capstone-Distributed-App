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
    channel.queue_declare(queue='ResetPass_database_to_backend', durable=True)
    channel.queue_declare(queue='ResetPass_backend_to_frontend', durable=True)

    print("[✔] Connected to RabbitMQ and declared reset password queues.")
except Exception as e:
    print(f"[✖] Error: Could not connect to RabbitMQ → {e}")
    exit(1)


# ------------------------------------------------------------
# Process messages from Database → Backend2
# ------------------------------------------------------------
def process_database_message(ch, method, properties, body):
    """
    Handles reset password confirmations from the database
    and forwards them to the frontend queue.
    """
    try:
        data = json.loads(body)
        print(f"[Database → Backend2] Received DB response: {data}")

        ok = data.get("ok", False)
        email = data.get("email")
        error = data.get("error")

        if ok:
            frontend_response = {
                "status": "success",
                "email": email,
                "info": "Password reset successful!"
            }
        else:
            frontend_response = {
                "status": "failed",
                "email": email,
                "info": error or "Password reset failed."
            }

        # Send message to frontend
        channel.basic_publish(
            exchange='',
            routing_key='ResetPass_backend_to_frontend',
            body=json.dumps(frontend_response),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend2 → Frontend] Sent: {frontend_response}\n")

    except Exception as e:
        print(f"[⚠️] Error processing DB message: {e}\n")


# ------------------------------------------------------------
# Start consuming
# ------------------------------------------------------------
channel.basic_consume(
    queue='ResetPass_database_to_backend',
    on_message_callback=process_database_message,
    auto_ack=True,
    arguments={'x-priority': CONSUMER_PRIORITY}
)

print("[🟢] Reset Password Backend2 is now listening for database responses...")
print("[ℹ️] Waiting for messages from ResetPass_database_to_backend\n")

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("\n[⚠️] Interrupted manually. Closing connection...")
    connection.close()
    print("[✔] RabbitMQ connection closed.")
