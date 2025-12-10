#!/bin/bash
USER=$1
PASS=$2
VHOST=$3

if [ -z "$USER" ] || [ -z "$PASS" ] || [ -z "$VHOST" ]; then
  echo "Usage: $0 <user> <password> <vhost>"
  exit 1
fi

if sudo rabbitmqctl list_users | awk '{print $1}' | grep -qx "$USER"; then
  echo "User $USER exists. Password updating."
  sudo rabbitmqctl change_password "$USER" "$PASS"
else
  echo "Creating user $USER"
  sudo rabbitmqctl add_user "$USER" "$PASS"
fi

sudo rabbitmqctl set_user_tags "$USER" administrator
sudo rabbitmqctl set_permissions -p "$VHOST" "$USER" ".*" ".*" ".*"

echo "User $USER configured with vhost $VHOST"
