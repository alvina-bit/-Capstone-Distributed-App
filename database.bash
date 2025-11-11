#!/bin/bash

cd "$(dirname "$0")/database" || { echo "Database directory not found!"; exit 1; }

echo "Starting PostgreSQL service..."
sudo service postgresql start

sleep 5

echo "Running database consumers..."
php login_database_consumer.php &
php registration_database_consumer.php &
php reset_password_database_consumer.php &

wait

echo "All Database consumers started successfully."
