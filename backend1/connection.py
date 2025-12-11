import pika
import time

def create_rabbit_connection():
    hosts = [
        "rmq1",
        "rmq2",
        "rmq3",
        "rmq4",
        "rmq5"
    ]

    username = "hayk"
    password = "it490"

    credentials = pika.PlainCredentials(username, password)

    # Try each host until one works
    for host in hosts:
        try:
            print(f"Trying RabbitMQ node: {host}...")

            params = pika.ConnectionParameters(
                host=host,
                port=5672,
                virtual_host="/",
                credentials=credentials,

                heartbeat=20,
                blocked_connection_timeout=1,    # quick fail if stuck
                socket_timeout=1,                # fast TCP timeout
                retry_delay=0.2,                 # fast fallback
                connection_attempts=1,           # do NOT retry same host

                stack_timeout=1
            )

            connection = pika.BlockingConnection(params)
            print(f"Connected to {host}")
            return connection

        except Exception as e:
            print(f"Failed to connect to {host}: {e}")

    raise Exception("Could not connect to ANY RabbitMQ node!") 

def declare_quorum_queue(channel, queue_name: str, group_size: int = 5):
    channel.queue_declare(
        queue=queue_name,
        durable=True,
        arguments={
            "x-queue-type": "quorum",
            "x-quorum-initial-group-size": group_size,
        },
    )