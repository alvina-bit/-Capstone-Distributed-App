import pika
import json
import os
import time

# ------------------------------------------------------------
# Node Establishment
# ------------------------------------------------------------
NODE_ROLE = os.getenv("NODE_ROLE", "PRIMARY").upper()
CONSUMER_PRIORITY = 10 if NODE_ROLE == "PRIMARY" else 5
print(f"[NODE] Role={NODE_ROLE}, consumer priority={CONSUMER_PRIORITY}")

# ------------------------------------------------------------
# RabbitMQ Cluster & Credentials
# ------------------------------------------------------------
RABBITMQ_NODES = [
    {'host': 'rmq1', 'port': 5672},
    {'host': 'rmq2', 'port': 5672},
    {'host': 'rmq3', 'port': 5672},
    {'host': 'rmq4', 'port': 5672},
    {'host': 'rmq5', 'port': 5672},
]

USERNAME = 'hayk'
PASSWORD = 'it490'
VHOST = '/'


def connect_rabbit():
    """Attempt connection to RMQ cluster with failover."""
    while True:
        for node in RABBITMQ_NODES:
            try:
                print(f"[🔌] Attempting connection to {node['host']}:{node['port']}")

                credentials = pika.PlainCredentials(USERNAME, PASSWORD)
                parameters = pika.ConnectionParameters(
                    host=node['host'],
                    port=node['port'],
                    virtual_host=VHOST,
                    credentials=credentials,
                    heartbeat=30,
                    connection_attempts=3,
                    retry_delay=2,
                    socket_timeout=3
                )

                connection = pika.BlockingConnection(parameters)
                channel = connection.channel()

                # Ensure quorum queue declarations match existing ones
                channel.queue_declare(
                    queue='ResetPass_database_to_backend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )
                channel.queue_declare(
                    queue='ResetPass_backend_to_frontend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )

                print(f"[✔] Connected to {node['host']}")
                return connection, channel

            except Exception as e:
                print(f"[❌] Node {node['host']} FAILED: {e}")

        print("[⏳] All RabbitMQ nodes failed — retrying in 5 seconds...")
        time.sleep(5)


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

        channel.basic_publish(
            exchange='',
            routing_key='ResetPass_backend_to_frontend_q5',
            body=json.dumps(frontend_response),
            properties=pika.BasicProperties(delivery_mode=2)
        )

        print(f"[Backend2 → Frontend] Sent: {frontend_response}\n")

        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[⚠️] Error processing DB message: {e}\n")


# ------------------------------------------------------------
# Main loop — auto reconnect consumer
# ------------------------------------------------------------
while True:
    connection, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue='ResetPass_database_to_backend_q5',
            on_message_callback=process_database_message,
            auto_ack=False,
            arguments={'x-priority': CONSUMER_PRIORITY}
        )

        print("[🟢] ResetPass Backend2 is listening for DB responses...\n")
        channel.start_consuming()

    except KeyboardInterrupt:
        print("\n[⚠️] Stopping ResetPass Backend2 listener...")
        try:
            connection.close()
        except:
            pass
        print("[✔] Connection closed cleanly.")
        break

    except Exception as e:
        print(f"[❗] Lost connection: {e}")
        print("[♻] Reconnecting in 2s...")
        try:
            connection.close()
        except:
            pass
        time.sleep(2)
        continue
