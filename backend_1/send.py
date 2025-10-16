#!/usr/bin/env python3
import pika

RABBIT_HOST = "34.130.27.222"   # change if needed
RABBIT_USER = "admin"           # use "guest" only for localhost
RABBIT_PASS = "admin"
QUEUE_NAME = "wtf_queue"

credentials = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
params = pika.ConnectionParameters(host=RABBIT_HOST, port=5672, virtual_host="/",
                                   credentials=credentials)

connection = pika.BlockingConnection(params)
channel = connection.channel()
channel.queue_declare(queue=QUEUE_NAME, durable=True)

msg = input("Input your message: ")
channel.basic_publish(exchange="", routing_key=QUEUE_NAME, body=msg.encode("utf-8"))
print(f"[x] Sent: {msg}")

connection.close()

