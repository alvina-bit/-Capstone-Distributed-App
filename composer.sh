#!/bin/bash

# composer.sh - To Start All Project Services for WTF?!

# Color Coded Output
GREEN = "\e[32m"
RED = "\e[31m"
NO_COLOR = "\e[0m"
SCRIPT_DIR = "$(cd "$(dirname "$0")" & & pwd)"

# Function to check if a process is running
check_process() {
local name = "$1"
local pid = "$2"
if ps -p "$pid" > /dev/null 2 > & 1 ; then
    echo -e "${GREEN}$name is running (PID: $pid)${NO_COLOR}"
    else
    echo -e "${RED}Failed to start $name${NO_COLOR}"
fi
}

# Start PostgreSQL
echo "Starting PostgreSQL..."
sudo systemctl start postgresql
sleep 3
if systemctl is-active --quiet postgresql ; then
    echo -e "${GREEN}PostgreSQL is running${NO_COLOR}"
    else
    echo -e "${RED}Failed to start PostgreSQL${NO_COLOR}"
fi

# Start RabbitMQ
echo "Starting RabbitMQ..."
sudo systemctl start rabbitmq-server
sleep 5
# Confirm that RabbitMQ is running
if systemctl is-active --quiet rabbitmq-server ; then
    echo -e "${GREEN}RabbitMQ is running${NO_COLOR}"
    else
    echo -e "${RED}Failed to start RabbitMQ${NO_COLOR}"
fi

# Start PHP frontend (replace port 7012 and path to your frontend)
FRONTEND_DIR = "$SCRIPT_DIR/frontend"
FRONTEND_PORT = 7012
echo "Starting PHP Frontend..."
if [ -d "$FRONTEND_DIR" ] ; then
    cd "$FRONTEND_DIR" | | exit 1
    php -S 0.0.0.0:$FRONTEND_PORT > frontend.log 2 > & 1 & 
    PHP_PID = $!
    sleep 3
    check_process "PHP Frontend" "$PHP_PID"
    else
    echo -e "${RED}Frontend directory not found: $FRONTEND_DIR${NO_COLOR}"
fi

# Start Python backend
BACKEND_DIR = "$SCRIPT_DIR/backend_1"
echo "Starting Python Backend..."
if [ -d "$BACKEND_DIR" ] ; then
    cd "$BACKEND_DIR" | | { echo "Backend directory not found" ; exit 1 ; }
    python3 app.py > backend.log 2 > & 1 & 
    PY_PID = $!
    sleep 3
    check_process "Python Backend" "$PY_PID"
    else
    echo -e "${RED}Backend directory not found: $BACKEND_DIR${NO_COLOR}"
fi

echo "All services have been started."