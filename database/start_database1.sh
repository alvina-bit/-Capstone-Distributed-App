#!/bin/bash

echo "Starting PostgreSQL service..."
sudo systemctl start postgresql

sleep 5

echo "Running database consumers..."

php registration_database_consumer.php & php login_database_consumer.php & php reset_password_database_consumer.php

echo "All Database consumers started successfully."

