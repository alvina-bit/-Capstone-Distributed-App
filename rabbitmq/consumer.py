# consumer.py
import os, pika

url = os.environ.get("RABBITMQ_URL", "amqp://guest:guest@localhost:5672/%2f")
params = pika.URLParameters(url)
connection = pika.BlockingConnection(params)
channel = connection.channel()
channel.queue_declare(queue="test_queue", durable=True)

print(" [*] Waiting for messages. Ctrl+C to exit.")
def callback(ch, method, properties, body):
    print(f" [x] Received {body.decode()}")
    ch.basic_ack(delivery_tag=method.delivery_tag)

channel.basic_qos(prefetch_count=1)
channel.basic_consume(queue="test_queue", on_message_callback=callback)
channel.start_consuming()

