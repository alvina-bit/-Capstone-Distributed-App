# producer.py
import os, pika, sys

url = os.environ.get("RABBITMQ_URL", "amqp://guest:guest@localhost:5672/%2f")
params = pika.URLParameters(url)
connection = pika.BlockingConnection(params)
channel = connection.channel()
channel.queue_declare(queue="test_queue", durable=True)

msg = " ".join(sys.argv[1:]) or "Hello from Pika"
channel.basic_publish(
    exchange="",
    routing_key="test_queue",
    body=msg,
    properties=pika.BasicProperties(delivery_mode=2),
)
print(f" [x] Sent: {msg}")
connection.close()

