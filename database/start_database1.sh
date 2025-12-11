#!/bin/bash

echo "Starting PostgreSQL service..."
sudo systemctl start postgresql
cd ~/../sa2787/Capstone-Group-05/database/

echo "All Database consumers started successfully."

php registration_database_consumer.php &
php loginthreat.php &
php reset_password_database_consumer.php &
php events_database.php &
php rsvp_database.php &
php ratings_database.php
