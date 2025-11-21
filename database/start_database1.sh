#!/bin/bash
cd /home/sa2787/Capstone-Group-05/database || exit 1

echo "Starting PostgreSQL service..."
systemctl start postgresql   # if using root's crontab and postgres already allowed

sleep 5

echo "Running database consumers..."
/usr/bin/php registration_database_consumer.php &
/usr/bin/php login_database_consumer.php &
/usr/bin/php reset_password_database_consumer.php &

