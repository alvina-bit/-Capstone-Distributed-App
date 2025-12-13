#!/bin/bash
set -euo pipefail

# -------- CONFIG --------
SSH_USER="YOUR_SSH_USER"
SSH_OPTS="-o StrictHostKeyChecking=no -o ConnectTimeout=5"

# If your service name differs, change this (common: mariadb or mysql)
DB_SERVICE="mariadb"

# MySQL credentials for local wsrep checks (on each node)
MYSQL_USER="root"
MYSQL_PWD="YOUR_ROOT_PASSWORD"

# Nodes (name=ip)
NODES=(
  "databaseit490=35.236.236.76"
  "database-node=34.130.80.74"
  "database2=35.203.13.165"
)

log() { echo "[$(date '+%F %T')] $*"; }

ssh_cmd() {
  local ip="$1"
  shift
  ssh $SSH_OPTS "${SSH_USER}@${ip}" "$@"
}

# Basic reachability
is_pingable() {
  local ip="$1"
  ping -c1 -W1 "$ip" >/dev/null 2>&1
}

# Read wsrep status from node
wsrep_status() {
  local ip="$1"
  ssh_cmd "$ip" "MYSQL_PWD='${MYSQL_PWD}' mysql -N -s -u'${MYSQL_USER}' -e \
    \"SHOW STATUS LIKE 'wsrep_%';\" 2>/dev/null" || true
}

# Quick ready/synced check
wsrep_ready() {
  local ip="$1"
  ssh_cmd "$ip" "MYSQL_PWD='${MYSQL_PWD}' mysql -N -s -u'${MYSQL_USER}' -e \
    \"SHOW STATUS LIKE 'wsrep_ready';\" 2>/dev/null" | awk '{print $2}'
}

wsrep_local_state_comment() {
  local ip="$1"
  ssh_cmd "$ip" "MYSQL_PWD='${MYSQL_PWD}' mysql -N -s -u'${MYSQL_USER}' -e \
    \"SHOW STATUS LIKE 'wsrep_local_state_comment';\" 2>/dev/null" | awk '{print $2}'
}

wsrep_cluster_size() {
  local ip="$1"
  ssh_cmd "$ip" "MYSQL_PWD='${MYSQL_PWD}' mysql -N -s -u'${MYSQL_USER}' -e \
    \"SHOW STATUS LIKE 'wsrep_cluster_size';\" 2>/dev/null" | awk '{print $2}'
}

# Desync/resync node (safe rolling maintenance)
set_desync() {
  local ip="$1"
  local val="$2" # ON or OFF
  ssh_cmd "$ip" "MYSQL_PWD='${MYSQL_PWD}' mysql -u'${MYSQL_USER}' -e \
    \"SET GLOBAL wsrep_desync=${val};\""
}

stop_db() {
  local ip="$1"
  ssh_cmd "$ip" "sudo systemctl stop ${DB_SERVICE}"
}

start_db() {
  local ip="$1"
  ssh_cmd "$ip" "sudo systemctl start ${DB_SERVICE}"
}

bootstrap_db() {
  local ip="$1"
  ssh_cmd "$ip" "sudo galera_new_cluster"
}

# Find seqno + safe_to_bootstrap
grastate_info() {
  local ip="$1"
  ssh_cmd "$ip" "sudo awk -F: '
    \$1 ~ /safe_to_bootstrap/ {gsub(/ /, \"\", \$2); print \"safe_to_bootstrap=\"\$2}
    \$1 ~ /seqno/ {gsub(/ /, \"\", \$2); print \"seqno=\"\$2}
  ' /var/lib/mysql/grastate.dat 2>/dev/null" || true
}

# -------- ACTIONS --------

status_all() {
  for n in "${NODES[@]}"; do
    name="${n%%=*}"; ip="${n##*=}"
    log "Node ${name} (${ip})"
    if ! is_pingable "$ip"; then
      log "  - ping: DOWN"
      continue
    fi
    ready="$(wsrep_ready "$ip" || true)"
    state="$(wsrep_local_state_comment "$ip" || true)"
    size="$(wsrep_cluster_size "$ip" || true)"
    log "  - ping: OK | wsrep_ready=${ready:-?} | state=${state:-?} | cluster_size=${size:-?}"
  done
}

rolling_restart() {
  log "Starting rolling restart (one node at a time)."

  # sanity: ensure at least 2 nodes are ready before you begin
  local ready_count=0
  for n in "${NODES[@]}"; do
    ip="${n##*=}"
    if is_pingable "$ip" && [[ "$(wsrep_ready "$ip")" == "ON" ]]; then
      ready_count=$((ready_count+1))
    fi
  done
  if (( ready_count < 2 )); then
    log "ERROR: fewer than 2 nodes are wsrep_ready=ON. Rolling restart is NOT safe."
    exit 1
  fi

  for n in "${NODES[@]}"; do
    name="${n%%=*}"; ip="${n##*=}"

    log "---- Maintaining ${name} (${ip}) ----"
    if ! is_pingable "$ip"; then
      log "SKIP: node not pingable."
      continue
    fi

    log "Desync ON (reduce cluster impact)"
    set_desync "$ip" "ON" || true

    log "Stopping DB service"
    stop_db "$ip"

    log "Starting DB service"
    start_db "$ip"

    log "Waiting for node to rejoin (wsrep_ready=ON, state=Synced)"
    for i in {1..60}; do
      r="$(wsrep_ready "$ip" || true)"
      s="$(wsrep_local_state_comment "$ip" || true)"
      if [[ "$r" == "ON" && "$s" == "Synced" ]]; then
        break
      fi
      sleep 2
    done

    r="$(wsrep_ready "$ip" || true)"
    s="$(wsrep_local_state_comment "$ip" || true)"
    if [[ "$r" != "ON" || "$s" != "Synced" ]]; then
      log "ERROR: ${name} did not return to Synced/Ready. Aborting."
      exit 1
    fi

    log "Desync OFF"
    set_desync "$ip" "OFF" || true

    log "Done with ${name}."
  done

  log "Rolling restart complete."
}

emergency_bootstrap() {
  log "Emergency bootstrap mode (use ONLY if entire cluster is down)."
  log "Collecting grastate.dat info to choose best bootstrap node..."

  best_ip=""
  best_name=""
  best_seqno="-999999999"

  for n in "${NODES[@]}"; do
    name="${n%%=*}"; ip="${n##*=}"
    if ! is_pingable "$ip"; then
      log "Node ${name} (${ip}) ping DOWN; cannot read grastate."
      continue
    fi

    info="$(grastate_info "$ip" || true)"
    seqno="$(echo "$info" | awk -F= '/^seqno=/ {print $2}' | tail -n1)"
    safe="$(echo "$info" | awk -F= '/^safe_to_bootstrap=/ {print $2}' | tail -n1)"
    log "Node ${name} (${ip}): ${info:-NO_GRASTATE}"

    # seqno may be -1 if unclean; still compare
    if [[ -n "${seqno:-}" ]] && (( seqno > best_seqno )); then
      best_seqno="$seqno"
      best_ip="$ip"
      best_name="$name"
    fi
  done

  if [[ -z "$best_ip" ]]; then
    log "ERROR: could not pick a bootstrap node (no reachable nodes or missing grastate)."
    exit 1
  fi

  log "Chosen bootstrap node: ${best_name} (${best_ip}) with seqno=${best_seqno}"
  log "Stopping DB on all reachable nodes (safety)..."
  for n in "${NODES[@]}"; do
    ip="${n##*=}"
    is_pingable "$ip" && stop_db "$ip" || true
  done

  log "Bootstrapping on ${best_name} (${best_ip}) using galera_new_cluster"
  bootstrap_db "$best_ip"

  log "Starting DB on the other nodes..."
  for n in "${NODES[@]}"; do
    name="${n%%=*}"; ip="${n##*=}"
    if [[ "$ip" == "$best_ip" ]]; then
      continue
    fi
    is_pingable "$ip" && start_db "$ip" || true
  done

  log "Bootstrap procedure done. Run: $0 status"
}

usage() {
  cat <<EOF
Usage: $0 <command>

Commands:
  status              Show ping + wsrep summary for all nodes
  rolling-restart     Restart one node at a time (zero downtime if quorum holds)
  emergency-bootstrap Bootstrap cluster (ONLY if entire cluster is down)

EOF
}

cmd="${1:-}"
case "$cmd" in
  status) status_all ;;
  rolling-restart) rolling_restart ;;
  emergency-bootstrap) emergency_bootstrap ;;
  *) usage; exit 1 ;;
esac
