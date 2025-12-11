#!/bin/bash

LOG_DIR=/home/sa2787/

echo "Creating logs directory at $LOG_DIR..."
mkdir -p "$LOG_DIR"

echo "Starting MySQL service..."
sudo systemctl start mysqld.service
sudo systemctl status mysqld.service >> /home/sa2787/cron_startup.log 2>&1


echo "Changing directory to Capstone database folder..."
cd /home/sa2787/Capstone-Group-05/database/ || {
    echo "❌ ERROR: Could not enter database directory."
    exit 1
}

echo "Starting Database Consumers..."

php registration_database_consumer.php      > "$LOG_DIR/registration.log"       2>&1 &
php loginthreat.php                          > "$LOG_DIR/loginthreat.log"        2>&1 &
php reset_password_database_consumer.php     > "$LOG_DIR/reset_password.log"     2>&1 &
php events_database.php                       > "$LOG_DIR/events.log"            2>&1 &
php rsvp_database.php                         > "$LOG_DIR/rsvp.log"             2>&1 &
php ratings_database.php                      > "$LOG_DIR/ratings.log"          2>&1 &

echo "All Database consumers started successfully."
echo "Logs are being written to: $LOG_DIR"
