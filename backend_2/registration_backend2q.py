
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
# RabbitMQ Failover Cluster List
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
    """Try connecting to Rabbit cluster until successful."""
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

                # IMPORTANT — MATCH EXACT SETTINGS OF EXISTING QUEUE
                channel.queue_declare(
                    queue='Registration_database_to_backend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )
                channel.queue_declare(
                    queue='Registration_backend_to_frontend_q5',
                    durable=True,
                    arguments={
                        'x-queue-type': 'quorum',
                        'x-quorum-initial-group-size': 5
                    }
                )

                print(f"[✔] Connected to {node['host']}")
                return connection, channel

            except Exception as e:
                print(f"[❌] RabbitMQ node {node['host']} FAILED: {e}")

        print("[⏳] All nodes failed — retrying in 5s...")
        time.sleep(5)


# ------------------------------------------------------------
# Message Handler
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

        channel.basic_publish(
            exchange='',
            routing_key='Registration_backend_to_frontend_q5',
            body=json.dumps(response),
            properties=pika.BasicProperties(delivery_mode=2)
        )
        print(f"[Backend2 → Frontend] Sent response: {response}\n")

        ch.basic_ack(delivery_tag=method.delivery_tag)

    except Exception as e:
        print(f"[⚠️] Error processing database message: {e}\n")


# ------------------------------------------------------------
# Main consume loop with automatic reconnect
# ------------------------------------------------------------
while True:
    connection, channel = connect_rabbit()

    try:
        channel.basic_consume(
            queue='Registration_database_to_backend_q5',
            on_message_callback=process_database_message,
            auto_ack=False,
            arguments={'x-priority': CONSUMER_PRIORITY} 
        )

        print("[🟢] Backend2 is listening for database responses...\n")
        channel.start_consuming()

    except Exception as e:
        print(f"[❗] Lost connection. Reason: {e}")
        print("[♻] Reconnecting...")
        try:
            connection.close()
        except:
            pass

        time.sleep(2)
        continue
