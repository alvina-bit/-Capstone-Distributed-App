#!/bin/bash

# Directory for logs
<<<<<<< HEAD
LOG_DIR="/~/"
=======
LOG_DIR="/~"
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
sudo mkdir -p "$LOG_DIR"
sudo chown "$USER:$USER" "$LOG_DIR"

# Directory where your consumers live
APP_DIR="/~/Capstone-Group-05/database"

echo "Starting PostgreSQL service..."
sudo systemctl start postgresql
sleep 5

echo "=== Starting Database Consumers ==="

# Login consumer
php "$APP_DIR/login_database_consumer.php" \
    >> "$LOG_DIR/login_database_consumer.log" 2>&1 &
echo "Started login_database_consumer.php (PID $!)"

# Registration consumer
php "$APP_DIR/registration_database_consumer.php" \
    >> "$LOG_DIR/registration_database_consumer.log" 2>&1 &
echo "Started registration_database_consumer.php (PID $!)"

# Reset password consumer
php "$APP_DIR/reset_password_database_consumer.php" \
    >> "$LOG_DIR/reset_password_database_consumer.log" 2>&1 &
echo "Started reset_password_database_consumer.php (PID $!)"

echo "=== All Database consumers started successfully ==="
