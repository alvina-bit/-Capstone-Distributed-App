#!/bin/bash

echo "Starting PostgreSQL service..."
sudo systemctl start postgresql

sleep 5

echo "Running database consumers..."
php /home/sa2787/Capstone-Group-05/database/login_database_consumer.php
php /home/sa2787/Capstone-Group-05/database/registration_database_consumer.php
php /home/sa2787/Capstone-Group-05/database/reset_password_database_consumer.php

echo "All Database consumers started successfully."

