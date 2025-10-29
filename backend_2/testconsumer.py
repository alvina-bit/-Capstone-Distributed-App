import json
import bcrypt
import psycopg2
import pika
from datetime import datetime

connection = pika.BlockingConnection(pika.ConnectionParameters(host='localhost'))
channel = connection.channel()
channel.queue_declare(queue='task_queue', durable=True)


db = psycopg2.connect(
    dbname="wtf_app",
    user="wtf_user",
    password="wtf_pass",
    host="192.168.194.13"
)

def process_registration(data):
    cursor = db.cursor()
    hashed_pw = bcrypt.hashpw(data['password'].encode(), bcrypt.gensalt()).decode()
    query = """
        INSERT INTO "login info" (first_name, last_name, dob, email, username, password_hash)
        VALUES (%s, %s, %s, %s, %s, %s)
        RETURNING id;
    """
    cursor.execute(query, (
        data['first_name'], data['last_name'], data['dob'],
        data['email'], data['username'], hashed_pw
    ))
    db.commit()
    cursor.close()
    print(f"[✔] Registered user {data['username']}") 
def process_login(data):
    cursor = db.cursor()
    cursor.execute('SELECT password_hash FROM "login info" WHERE username = %s', (data['username'],))
    row = cursor.fetchone()
    if row and bcrypt.checkpw(data['password'].encode(), row[0].encode()):
        print(f"[✔] Login success for {data['username']}")
    else:
        print(f"[❌] Login failed for {data['username']}")
    cursor.close()

def process_forgot_password(data):
    cursor = db.cursor()
    cursor.execute('SELECT id FROM "login info" WHERE email = %s', (data['email'],))
    if cursor.fetchone():
        print(f"[ℹ] Password reset link would be sent to {data['email']}")
    else:
        print(f"[❌] Email not found: {data['email']}")
    cursor.close()

def process_reset_password(data):
    cursor = db.cursor()
    hashed_pw = bcrypt.hashpw(data['new_password'].encode(), bcrypt.gensalt()).decode()
    cursor.execute('UPDATE "login info" SET password_hash = %s WHERE email = %s',
                   (hashed_pw, data['email']))
    db.commit()
    cursor.close()
    print(f"[✔] Password updated for {data['email']}")

def process_forgot_username(data):
    cursor = db.cursor()
    cursor.execute('SELECT username FROM "login info" WHERE email = %s', (data['email'],))
    row = cursor.fetchone()
    if row:
        print(f"[ℹ] Username reminder: {row[0]}")
    else:
        print(f"[❌] No username found for {data['email']}")
    cursor.close()
def callback(ch, method, properties, body):
    try:
        msg = json.loads(body)
        action = msg.get('action')
        data = msg.get('data')

        if action == 'register':
            process_registration(data)
        elif action == 'login':
            process_login(data)
        elif action == 'forgot_password':
            process_forgot_password(data)
        elif action == 'reset_password':
            process_reset_password(data)
        elif action == 'forgot_username':
            process_forgot_username(data)
        else:
            print("[⚠️] Unknown action:", action)
    except Exception as e:
        print("[❌] Error:", e)
    ch.basic_ack(delivery_tag=method.delivery_tag)

channel.basic_qos(prefetch_count=1)
channel.basic_consume(queue='task_queue', on_message_callback=callback)
print("[🐍] Python backend listening for messages...")
channel.start_consuming()
