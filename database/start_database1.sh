#!/bin/bash
<<<<<<< HEAD

echo "Starting PostgreSQL service..."
sudo systemctl start postgresql
=======
cd /home/sa2787/Capstone-Group-05/database || exit 1

echo "Starting PostgreSQL service..."
systemctl start postgresql   # if using root's crontab and postgres already allowed
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

sleep 5

echo "Running database consumers..."
<<<<<<< HEAD
php ~/Capstone-Group-05/database/login_database_consumer.php ~/Capstone-Group-05/database/registration_database_consumer.php ~/Capstone-Group-05/database/reset_password_database_consumer.php

echo "All Database consumers started successfully."
=======
/usr/bin/php registration_database_consumer.php &
/usr/bin/php login_database_consumer.php &
/usr/bin/php reset_password_database_consumer.php &
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c

