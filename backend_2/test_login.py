import pika, json

credentials = pika.PlainCredentials('hayk', 'it490')
parameters = pika.ConnectionParameters(
    host='34.130.27.222',
    port=5672,
    credentials=credentials
)
connection = pika.BlockingConnection(parameters)
channel = connection.channel()


channel.queue_declare(queue='login_queue')


message = {
    "username": "fadi",
    "password": "test123"
}

channel.basic_publish(exchange='', routing_key='login_queue', body=json.dumps(message))
print(f"[Test] Sent login request: {message}")

connection.close()
