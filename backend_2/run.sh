#!/usr/bin/env bash
set -e

# Activaing virtual environment
source /home/fm362/Capstone-Group-05/backend_2/venv/bin/activate

# Setting environment variables
export RABBIT_HOST=34.130.27.222      # RabbitMQ ZeroTier IP

export DB_HOST=192.168.194.13

# Running the app inside the virtual environment
exec python3 app.py

