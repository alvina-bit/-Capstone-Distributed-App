from flask import Flask, request, jsonify
import pika
import psycopg2

app = Flask(__name__)

# RabbitMQ connection creation
rabbit_conn = pika.BlockingConnection(
    pika.ConnectionParameters(
        "localhost", "5672", "/", pika.PlainCredentials("jma88", "admin")
    )
)
channel = rabbit_conn.channel()

# PostgreSQL connection
db = psycopg2.connect(
    host="35.199.19.234",
    database="wtfdatabase1",
    user="jma88",
    password="Jayden64lol$%",
)
cursor = db.cursor()


@app.route("/")
def hello_world():
    return "Hello World!"


@app.route("/send", methods=["POST"])
def send_message():
    data = request.json["message"]
    # Publish to RabbitMQ
    channel.basic_publish(
        exchange="", routing_key="backend_to_frontend", body="Hello World"
    )
    return jsonify({"status": "sent", "message": data})


@app.route("/receive", methods=["GET"])
def receieve_message():
    method_frame, header_frame, body = channel.basic_get(
        queue="backend_to_frontend"
    )
    if method_frame:
        channel.basic_ack(method_frame.delivery_tag)
        return jsonify({"message": body.decode()})
    return jsonify({"message": None})


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=5000)
