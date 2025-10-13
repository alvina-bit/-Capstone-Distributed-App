import pika
import json
import time

# RabbitMQ connection
RABBITMQ_NODES = [" ", " ", " "]
QUENE_FE_TO_BE = "review_fe_to_be"
QUENE_BE_TO_DB = "review_be_to_db"
QUENE_DB_TO_BE = "review_db_to_be"
QUENE_FE_RESPONSE = "review_fe_to_be"

# RabbitMQ Credentials
RABBITMQ_USERNAME = "admin"
RABBITMQ_PASSWORD = "admin"


# Establishment of RabbitMQ connection
def rabbitmq_connect():
    for node in RABBITMQ_NODES:
        try:
            credentials = pika.PlainCredentials(
                RABBITMQ_USERNAME, RABBITMQ_PASSWORD
            )
            connection = pika.BlockingConnection(
                pika.ConnectionParameters(host=node, credentials=credentials)
            )
            print(
                f"Connected to RabbitMQ node: {node}. Looking for messages from FE or DB."
            )
            return connection
        except Exception as e:
            print(
                f"Failure to connect to RabbitMQ node: {node}. Error: {e}. Attempting next node..."
            )
            time.sleep(2)
    raise Exception("Unable to establish connection to any RabbitMQ node.")
