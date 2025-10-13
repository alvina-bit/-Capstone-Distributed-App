#!/bin/bash

# shutdown.sh - To stop all services for WTF?! (Where The Function?!)

# Color Codes
GREEN = "\e[32m"
RED = "\e[31m"
NO_COLOR = "\e[0m"

# To check if a process is running
check_process_stop() {
local name = "$1"
local pid = "$2"
if ps -p "$pid" > /dev/null 2 > & 1 ; then
    echo -e "${RED}$name failed to stop (PID: $pid)${NO_COLOR}"
    else
    echo -e "${GREEN}$name stopped successfully${NO_COLOR}"
fi

}

echo "Stopping Project Services..."

# Stop PostgreSQL
echo "Stopping PostgreSQL..."
sudo systemctl stop postgresql
sleep 3
if systemctl is-active --quiet postgresql ; then
    echo -e "${RED}Failed to stop PostgreSQL${NO_COLOR}"
    else
    echo -e "${GREEN}PostgreSQL Stopped${NO_COLOR}"
fi

# Stop RabbitMQ
echo "Stopping RabbitMQ..."
sudo systemctl stop rabbitmq-server
sleep 3
if systemctl is-active --quiet rabbitmq-server ; then
    echo -e "${RED}Failed to stop RabbitMQ${NO_COLOR}"
    else
    echo -e "${GREEN}RabbitMQ stopped${NO_COLOR}"
fi

# Stop Frontend
FRONTEND_PORT = 7012
PHP_PID = $(lsof -ti tcp:$FRONTEND_PORT)
if [ -n "$PHP_PID" ] ; then
    kill "$PHP_PID"
    sleep 2
    check_process_stop "PHP Frontend" "$PHP_PID"
    else
    echo -e "${GREEN}PHP Frontend not running${NO_COLOR}"
fi

# Stop Backend
BACKEND_DIR = "./backend_1"
PY_PID = $(pgrep -f "python3 $BACKEND_DIR/app.py")
if [ -n "$PY_PID" ] ; then
    kill "$PY_PID"
    sleep 2
    check_process_stop "Python Backend" "$PY_PID"
    else
    echo -e "${GREEN}Python Backend not running${NO_COLOR}"
fi

echo "All services have been stopped."