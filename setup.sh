#!/bin/bash

# setup.sh - Install all dependencies for WTF?! project

# Exit immediately if a command fails
set -e

# Colors for output
GREEN = "\e[32m"
RED = "\e[31m"
NC = "\e[0m"

echo -e "${GREEN}Starting setup for WTF?! project${NC}"

##################################
# Update system packages
##################################
echo -e "${GREEN}Updating system packages...${NC}"
sudo apt update
sudo apt upgrade -y

##################################
# Install system dependencies
##################################
echo -e "${GREEN}Installing system dependencies...${NC}"
sudo apt install -y \
python3 \
python3-pip \
php-cli \
postgresql \
postgresql-contrib \
rabbitmq-server \
libpq-dev \
python3-dev \
lsof \
net-tools \
curl \
unzip \
git

##################################
# Install Python dependencies
##################################
echo -e "${GREEN}Installing Python dependencies...${NC}"
<<<<<<< HEAD
<<<<<<< HEAD
<<<<<<< HEAD
<<<<<<< HEAD
<<<<<<< HEAD
pip3 install --user --upgrade pip
pip3 install --user \
flask \
pika \
psycopg2-binary
=======
pip3 install --upgrade pip
=======
pip3 install  --upgrade pip
>>>>>>> 3fabd3fb39462897df7bc740470c95408104fbdc
=======
pip3 install --upgrade pip
>>>>>>> 927f0d6a7b1452a26ffb69055d7c182aa48cb99f
=======
pip3 install --upgrade pip
>>>>>>> 4056a96523fee386e64b760391875e87d64a056d
=======
pip3 install --upgrade pip
>>>>>>> 060c9f5afd281d112ae96a1a77a0ebc3eb843f7c
pip3 install \
    flask \
    pika \
    psycopg2-binary

echo -e "${GREEN}Setup complete!${NC}"
echo "Python and PHP dependencies installed."
