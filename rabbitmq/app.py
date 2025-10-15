from flask import Flask
import pika, os

app = Flask(__name__)

rabbitmq_host = "IP"
queue_name = 'name'

@app.route('/')
def hello_world():
    connection = pika.BlockingConnection(pika.ConnectionParameters(host=rabbitmq_host))
    channel = connection.channel()
    channel.queue_declare(queue=queue_name)

    method_frame, header_frame, body = channel.basic_get(queue_name)
    message = body.decode() if body else "No messages"

    connection.close()

    return f"Hello World!!! <br> Latest Message: {message}"

if __name__ == '__main__':
    app.run(host='0.0.:0.0', port=7012)
    
