import os, pika, psycopg2, random, time
from dotenv import load_dotenv
load_dotenv()

RABBIT_HOSTS = [h.strip() for h in os.getenv("RABBIT_HOSTS","").split(",") if h.strip()]
RABBIT_PORT  = int(os.getenv("RABBIT_PORT", "5672"))
RABBIT_USER  = os.getenv("RABBIT_USER")
RABBIT_PASS  = os.getenv("RABBIT_PASS")

DB_HOST = os.getenv("DB_HOST")
DB_PORT = int(os.getenv("DB_PORT", "5432"))
DB_USER = os.getenv("DB_USER")
DB_PASS = os.getenv("DB_PASS")
DB_NAME = os.getenv("DB_NAME")

def connect_rabbitmq(max_attempts=10, sleep_sec=3):
    creds = pika.PlainCredentials(RABBIT_USER, RABBIT_PASS)
    hosts = RABBIT_HOSTS[:]
    # Shuffle so nodes get spread across your two backends
    random.shuffle(hosts)
    attempts = 0
    while attempts < max_attempts:
        for host in hosts:
            try:
                print(f"[rabbitmq] trying {host}:{RABBIT_PORT}")
                params = pika.ConnectionParameters(
                    host=host, port=RABBIT_PORT, credentials=creds,
                    heartbeat=60, blocked_connection_timeout=300,
                    connection_attempts=3, retry_delay=2
                )
                conn = pika.BlockingConnection(params)
                print(f"[rabbitmq] connected to {host}")
                return conn
            except Exception as e:
                print(f"[rabbitmq] failed {host}: {e}")
        attempts += 1
        time.sleep(sleep_sec)
    raise RuntimeError("Could not connect to any RabbitMQ node")

def connect_postgres():
    # Simple single-primary connect (teammates handle failover)
    dsn = f"host={DB_HOST} port={DB_PORT} dbname={DB_NAME} user={DB_USER} password={DB_PASS}"
    return psycopg2.connect(dsn)
