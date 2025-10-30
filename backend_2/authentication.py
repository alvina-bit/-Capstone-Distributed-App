import pika, json, bcrypt, psycopg2, time

# ---------- Database Connection ----------
def get_user_from_db(username):
    try:
        conn = psycopg2.connect(
            host="192.168.194.13",
            database="wtf_app",
            user="postgres",
            password="wtf_pass"
        )
        cur = conn.cursor()
        cur.execute("SELECT username, password_hash FROM users WHERE username = %s;", (username,))
        result = cur.fetchone()
        cur.close()
        conn.close()
        return result
    except Exception as e:
        print("[BE2] Database error:", e)
        return None

# ---------- RabbitMQ Connection ----------
def connect_rmq():
    while True:
        try:
            credentials = pika.PlainCredentials('hayk', 'it490')


            parameters = pika.ConnectionParameters(
                host='34.130.27.222',
                port=5672,
                credentials=credentials
            )

            connection = pika.BlockingConnection(parameters)
            channel = connection.channel()
            print("[BE2] Connected to RabbitMQ successfully.")
            return channel
        except Exception as e:
            print("Waiting for RabbitMQ...")
            time.sleep(5)

channel = connect_rmq()

# Declare queues
channel.queue_declare(queue='login_queue')
channel.queue_declare(queue='response_queue')

print("[BE2] Authentication service is running...")

# ---------- Handle Login Requests ----------
def on_login_request(ch, method, properties, body):
    data = json.loads(body)
    username = data.get('username')
    password = data.get('password')
    print(f"[BE2] Received login request for user: {username}")

    user_data = get_user_from_db(username)

    if user_data:
        db_username, db_password_hash = user_data
        if bcrypt.checkpw(password.encode(), db_password_hash.encode()):
            result = {"status": "success", "message": "Login successful"}
        else:
            result = {"status": "fail", "message": "Invalid password"}
    else:
        result = {"status": "fail", "message": "User not found"}

    channel.basic_publish(exchange='', routing_key='response_queue', body=json.dumps(result))
    print(f"[BE2] Sent response: {result}")

# Start consuming login messages
channel.basic_consume(queue='login_queue', on_message_callback=on_login_request, auto_ack=True)

try:
    channel.start_consuming()
except KeyboardInterrupt:
    print("Shutting down BE2...")
