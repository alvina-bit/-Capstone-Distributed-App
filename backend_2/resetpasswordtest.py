import os
import pika
import json
import time

# ------------------------------------------------------------
# Node Establishment
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# RabbitMQ Cluster Configuration
# ------------------------------------------------------------
RABBITMQ_NODES = [
    ("rmq1", "34.130.143.24"),
    ("rmq2", "34.130.44.170"),
    ("rmq3", "34.130.153.106")
]

RABBITMQ_PORT = 5672
USERNAME = "hayk"
PASSWORD = "it490"

# Quorum queue arguments
QUORUM_ARGS = {"x-queue-type": "quorum"}


# ------------------------------------------------------------
# Connect to first available RabbitMQ node
# ------------------------------------------------------------
def connect_to_rabbitmq():
    """Attempts rmq1 -> rmq2 -> rmq3, reconnects forever if all fail."""
    credentials = pika.PlainCredentials(USERNAME, PASSWORD)

    while True:
        for node_name, host in RABBITMQ_NODES:
            try:
                print(f"[⏳] Trying to connect to {node_name} ({host})...")
                parameters = pika.ConnectionParameters(
                    host=host,
                    port=RABBITMQ_PORT,
                    credentials=credentials,
                    heartbeat=30,
                    blocked_connection_timeout=300
                )

                connection = pika.BlockingConnection(parameters)
                channel = connection.channel()

                print(f"[✔] Connected to {node_name} ({host}).")
                return connection, channel

            except Exception as e:
                print(f"[❌] Failed to connect to {node_name}: {e}")

        print("[🚫] All RabbitMQ nodes unreachable. Retrying in 5 seconds...\n")
        time.sleep(5)


# ------------------------------------------------------------
# Declare quorum queues
# ------------------------------------------------------------
def declare_queues(channel):
    channel.queue_declare(
        queue="ResetPass_database_to_backend",
        durable=True,
        arguments=QUORUM_ARGS
    )
    channel.queue_declare(
        queue="ResetPass_backend_to_frontend",
        durable=True,
        arguments=QUORUM_ARGS
    )
    print("[✔] Quorum reset-password queues declared/verified.")


# ------------------------------------------------------------
# Message Handler
# ------------------------------------------------------------
def process_database_message(ch, method, properties, body):
    """
    Handles reset password responses and forwards them to frontend.
    Uses callback channel 'ch' for publishing (recommended for cluster failover).
    """
    try:
        data = json.loads(body)
        print(f"[Database → Backend2/ResetPassword] Received: {data}")

        ok = data.get("ok", False)
        email = data.get("email")
        error = data.get("error")

        if ok:
            response = {
                "status": "success",
                "email": email,
                "info": "Password reset successful!"
            }
        else:
            response = {
                "status": "failed",
                "email": email,
                "info": error or "Password reset failed."
            }

        # Send to frontend queue
        ch.basic_publish(
            exchange="",
            routing_key="ResetPass_backend_to_frontend",
            body=json.dumps(response),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend2/ResetPass → Frontend] Sent: {response}\n")

    except Exception as e:
        print(f"[⚠️] Error processing DB message: {e}\n")


# ------------------------------------------------------------
# Main Loop (auto reconnect)
# ------------------------------------------------------------
def main():
    while True:
        connection, channel = connect_to_rabbitmq()

        try:
            declare_queues(channel)

            channel.basic_consume(
                queue="ResetPass_database_to_backend",
                on_message_callback=process_database_message,
                auto_ack=True,
                arguments={"x-priority": CONSUMER_PRIORITY}
            )

            print("[🟢] ResetPassword Backend2 is listening for database responses...")
            print("[ℹ️] Waiting for messages...\n")

            channel.start_consuming()

        except KeyboardInterrupt:
            print("\n[⚠️] Manually stopped. Closing connection...")
            try:
                if not connection.is_closed:
                    connection.close()
            except:
                pass
            print("[✔] Connection closed. Exiting.")
            break

        except Exception as e:
            print(f"[❌] ResetPassword consumer crashed: {e}")
            try:
                if not connection.is_closed:
                    connection.close()
            except:
                pass

            print("[🔁] Attempting to reconnect to RabbitMQ cluster...\n")
            time.sleep(5)


if __name__ == "__main__":
    main()
