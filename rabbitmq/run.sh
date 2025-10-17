#!/usr/bin/env bash
# Simple script to start RabbitMQ service

set -e

echo "[RabbitMQ] Starting service..."
sudo systemctl daemon-reload || true
sudo systemctl enable rabbitmq-server >/dev/null 2>&1 || true
sudo systemctl start rabbitmq-server

# Optional quick check
if ss -ltn | grep -q ':5672'; then
  echo "[RabbitMQ] Running on port 5672"
else
  echo "[RabbitMQ] WARNING: Service did not open port 5672"
fi
