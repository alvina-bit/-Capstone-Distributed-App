#!/usr/bin/env python3
import json, uuid, pika

RABBIT_HOST = "34.130.27.222"
RABBIT_USER = "hayk"
RABBIT_PASS = "it490"

Q_LOGIN_REQ  = "Login_frontend_to_backend"
Q_LOGIN_RESP = "Login_backend_to_frontend"
Q_REG_REQ    = "Registration_frontend_to_backend"
Q_REG_RESP   = "Registration_backend_to_frontend"

def rpc_call(req_queue, resp_queue, payload):
    creds = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
    conn = pika.BlockingConnection(pika.ConnectionParameters(host=RABBIT_HOST, port=5672, credentials=creds))
    ch = conn.channel()
    ch.queue_declare(queue=req_queue, durable=True)
    ch.queue_declare(queue=resp_queue, durable=True)

    corr_id = str(uuid.uuid4())
    result = {"status": "timeout"}

    def on_response(ch2, method, props, body):
        nonlocal result
        if props.correlation_id == corr_id:
            result = json.loads(body)
            ch2.stop_consuming()

    ch.basic_consume(queue=resp_queue, on_message_callback=on_response, auto_ack=True)
    ch.basic_publish(
        exchange="",
        routing_key=req_queue,
        body=json.dumps(payload),
        properties=pika.BasicProperties(
            content_type="application/json",
            correlation_id=corr_id
        )
    )

    ch.start_consuming()
    conn.close()
    return result

if __name__ == "__main__":
    print("Register Test:", rpc_call(Q_REG_REQ, Q_REG_RESP, {
        "username": "testuser",
        "email": "test@example.com",
        "password": "MyPass123!"
    }))

    print("Login Test:", rpc_call(Q_LOGIN_REQ, Q_LOGIN_RESP, {
        "username": "testuser",
        "password": "MyPass123!"
    }))

