import os
import pika
import json
import time

# -----------------------------------------
# Node Setup
# -----------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# -----------------------------------------
# RabbitMQ Failover Cluster
# -----------------------------------------
RABBITMQ_NODES = [
    "34.130.143.24",   # PRIMARY
    "34.130.44.170",   # SECONDARY
    "34.130.153.106"   # THIRD
]

RABBITMQ_PORT = 5672
USERNAME = "hayk"
PASSWORD = "it490"

connection = None
channel = None

# -----------------------------------------
# Try to connect to RMQ cluster in order
# -----------------------------------------
def connect_with_failover():
    global connection, channel

    credentials = pika.PlainCredentials(USERNAME, PASSWORD)

    for host in RABBITMQ_NODES:
        print(f"[RMQ] Attempting connection to RabbitMQ node: {host}")

        try:
            parameters = pika.ConnectionParameters(
                host=host,
                port=RABBITMQ_PORT,
                credentials=credentials,
                heartbeat=60,
                blocked_connection_timeout=30
            )

            connection = pika.BlockingConnection(parameters)
            channel = connection.channel()

            # Declare queues (idempotent)
            channel.queue_declare(queue="Registration_database_to_backend", durable=True)
            channel.queue_declare(queue="Registration_backend_to_frontend", durable=True)

            print(f"[✔] Connected to RabbitMQ Node: {host}")
            return True

        except Exception as e:
            print(f"[❌] Failed connecting to {host}: {e}")

    # If all 3 nodes failed
    return False


# -----------------------------------------
# Start connection (with retry loop)
# -----------------------------------------
while not connect_with_failover():
    print("[⛔] All RabbitMQ nodes unreachable. Retrying in 5 seconds...")
    time.sleep(5)



# -----------------------------------------
# Process responses from DB
# -----------------------------------------
def process_database_message(ch, method, properties, body):
    global channel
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

        # Publish to frontend
        try:
            channel.basic_publish(
                exchange="",
                routing_key="Registration_backend_to_frontend",
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )
            print(f"[Backend2 → Frontend] Sent response: {response}\n")

        except pika.exceptions.AMQPConnectionError:
            print("[❌] Lost connection to RMQ while publishing. Reconnecting...")
            reconnect_and_resume()
            # try again after reconnect
            channel.basic_publish(
                exchange="",
                routing_key="Registration_backend_to_frontend",
                body=json.dumps(response),
                properties=pika.BasicProperties(delivery_mode=2)
            )

    except Exception as e:
        print(f"[⚠️] Error processing DB message: {e}")


# -----------------------------------------
# Reconnect if RMQ fails mid-runtime
# -----------------------------------------
def reconnect_and_resume():
    global connection, channel

    print("[🔄] Attempting to re-establish RMQ connection...")
    while not connect_with_failover():
        print("[⛔] Reconnect failed. Retrying in 5 seconds...")
        time.sleep(5)

    # Resume consuming
    channel.basic_consume(
        queue="Registration_database_to_backend",
        on_message_callback=process_database_message,
        auto_ack=True,
        arguments={"x-priority": CONSUMER_PRIORITY}
    )


# -----------------------------------------
# Listen for DB messages
# -----------------------------------------
channel.basic_consume(
    queue="Registration_database_to_backend",
    on_message_callback=process_database_message,
    auto_ack=True,
    arguments={"x-priority": CONSUMER_PRIORITY}
)

print("[🟢] Backend2 listening for DB registration responses...")
print("[ℹ️] Queues: Registration_database_to_backend → Registration_backend_to_frontend\n")

try:
    channel.start_consuming()

except pika.exceptions.AMQPConnectionError:
    print("[❌] Lost connection while consuming. Attempting failover...")
    reconnect_and_resume()
    channel.start_consuming()

except KeyboardInterrupt:
    print("\n[⚠️] Interrupted. Closing connection.")
    if connection: connection.close()
    print("[✔] Shutdown cleanly.")
