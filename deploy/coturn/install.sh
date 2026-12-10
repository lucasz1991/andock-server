#!/usr/bin/env bash
# Sets up coturn as the TURN relay for Andock's live picture. Run as root on the server.
#
#   sudo bash install.sh --domain andock.follow-flow.de --public-ip 82.165.55.230 \
#        [--port 3479] [--relay-ports 49160-49999] [--env /path/to/andock/.env]
#
# - Listens on UDP and TCP <port> (3478 belongs to LiveKit on this server).
# - Access only with time-limited credentials derived from a shared secret (use-auth-secret).
# - Refuses to relay into private and local networks, limits allocations per user and in total.
# - With --env the secret and URLs are written into Andock's .env; the secret is never printed.
# Safe to run again: an existing secret is kept, the configuration is rewritten.
set -euo pipefail

DOMAIN="" PUBLIC_IP="" PORT=3479 RELAY="49160-49999" ENV_FILE=""
while [ $# -gt 0 ]; do
  case "$1" in
    --domain) DOMAIN="$2"; shift 2 ;;
    --public-ip) PUBLIC_IP="$2"; shift 2 ;;
    --port) PORT="$2"; shift 2 ;;
    --relay-ports) RELAY="$2"; shift 2 ;;
    --env) ENV_FILE="$2"; shift 2 ;;
    *) echo "Unknown option: $1" >&2; exit 2 ;;
  esac
done
[ -n "$DOMAIN" ] && [ -n "$PUBLIC_IP" ] || { echo "--domain and --public-ip are required." >&2; exit 2; }
[ "$(id -u)" = 0 ] || { echo "Run as root." >&2; exit 1; }
[[ "$PORT" =~ ^[0-9]+$ && "$RELAY" =~ ^[0-9]+-[0-9]+$ ]] || { echo "Invalid --port or --relay-ports." >&2; exit 2; }
[ -z "$ENV_FILE" ] || [ -f "$ENV_FILE" ] || { echo "$ENV_FILE does not exist." >&2; exit 2; }
MIN_PORT="${RELAY%-*}" MAX_PORT="${RELAY#*-}"

# Nothing else may hold the listening port (LiveKit's own TURN sits on 3478).
if command -v ss >/dev/null && ss -Hlun "sport = :$PORT" | grep -v turnserver | grep -q .; then
  ss -Hlunp "sport = :$PORT" >&2
  echo "UDP port $PORT is already in use. Choose another with --port." >&2; exit 1
fi

if ! command -v turnserver >/dev/null; then
  if command -v apt-get >/dev/null; then
    DEBIAN_FRONTEND=noninteractive apt-get update -q && DEBIAN_FRONTEND=noninteractive apt-get install -y -q coturn
  elif command -v dnf >/dev/null; then
    dnf install -y coturn
  else
    echo "Neither apt-get nor dnf found; install coturn by hand and run this again." >&2; exit 1
  fi
fi

CONF=/etc/turnserver.conf
[ -f /etc/coturn/turnserver.conf ] && CONF=/etc/coturn/turnserver.conf
SECRET="$(sed -n 's/^static-auth-secret=//p' "$CONF" 2>/dev/null | head -1 || true)"
[ -n "$SECRET" ] || SECRET="$(openssl rand -hex 32)"
[ -f "$CONF" ] && [ ! -f "$CONF.before-andock" ] && cp -p "$CONF" "$CONF.before-andock"

# Only needed when the public address is not on an interface of this machine (NAT).
EXTERNAL=""
ip -4 -o addr show 2>/dev/null | grep -q " $PUBLIC_IP/" || EXTERNAL="external-ip=$PUBLIC_IP"

umask 077
cat > "$CONF" <<CONFIG
# Written by Andock's server/deploy/coturn/install.sh. Changes here are lost on the next run.
listening-port=$PORT
min-port=$MIN_PORT
max-port=$MAX_PORT
$EXTERNAL
realm=$DOMAIN
server-name=$DOMAIN
fingerprint

# Time-limited access: user name "<unix time>:<label>", password HMAC-SHA1 under this secret.
use-auth-secret
static-auth-secret=$SECRET
stale-nonce=600

# No TLS listener yet; add tls-listening-port, cert and pkey for networks that only allow 443.
no-tls
no-dtls
no-cli
no-multicast-peers
no-rfc5780
no-stun-backward-compatibility
response-origin-only-with-rfc5780

# A relay must not reach into this machine or private networks.
denied-peer-ip=0.0.0.0-0.255.255.255
denied-peer-ip=10.0.0.0-10.255.255.255
denied-peer-ip=100.64.0.0-100.127.255.255
denied-peer-ip=127.0.0.0-127.255.255.255
denied-peer-ip=169.254.0.0-169.254.255.255
denied-peer-ip=172.16.0.0-172.31.255.255
denied-peer-ip=192.0.0.0-192.0.0.255
denied-peer-ip=192.0.2.0-192.0.2.255
denied-peer-ip=192.88.99.0-192.88.99.255
denied-peer-ip=192.168.0.0-192.168.255.255
denied-peer-ip=198.18.0.0-198.19.255.255
denied-peer-ip=198.51.100.0-198.51.100.255
denied-peer-ip=203.0.113.0-203.0.113.255
denied-peer-ip=224.0.0.0-255.255.255.255
denied-peer-ip=::1
denied-peer-ip=64:ff9b::-64:ff9b::ffff:ffff
denied-peer-ip=::ffff:0.0.0.0-::ffff:255.255.255.255
denied-peer-ip=fc00::-fdff:ffff:ffff:ffff:ffff:ffff:ffff:ffff
denied-peer-ip=fe80::-febf:ffff:ffff:ffff:ffff:ffff:ffff:ffff

# One live picture needs two allocations (browser and computer).
user-quota=12
total-quota=200
# Bytes per second and session (12 Mbit/s).
max-bps=1500000

syslog
no-software-attribute
CONFIG
sed -i '/^$/N;/^\n$/D' "$CONF"
if id turnserver >/dev/null 2>&1; then chown root:turnserver "$CONF"; chmod 640 "$CONF"; else chmod 600 "$CONF"; fi

# Debian and Ubuntu keep the service off until this switch is set.
[ -f /etc/default/coturn ] && { grep -q '^TURNSERVER_ENABLED=1' /etc/default/coturn || echo 'TURNSERVER_ENABLED=1' >> /etc/default/coturn; }
systemctl enable coturn >/dev/null 2>&1 || true
systemctl restart coturn
sleep 2
systemctl is-active --quiet coturn || { journalctl -u coturn -n 30 --no-pager >&2; echo "coturn did not start." >&2; exit 1; }

# Open the ports where a local firewall is active. A firewall at the hosting provider is separate.
if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
  ufw allow "$PORT"/udp >/dev/null; ufw allow "$PORT"/tcp >/dev/null; ufw allow "$MIN_PORT:$MAX_PORT"/udp >/dev/null
elif command -v firewall-cmd >/dev/null && firewall-cmd --state >/dev/null 2>&1; then
  firewall-cmd -q --permanent --add-port="$PORT"/udp --add-port="$PORT"/tcp --add-port="$MIN_PORT-$MAX_PORT"/udp && firewall-cmd -q --reload
fi

if [ -n "$ENV_FILE" ]; then
  cp -p "$ENV_FILE" "$ENV_FILE.before-turn"
  set_env() {
    if grep -q "^$1=" "$ENV_FILE"; then sed -i "s|^$1=.*|$1=$2|" "$ENV_FILE"; else printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"; fi
  }
  set_env ANDOCK_STUN_URLS "stun:$DOMAIN:$PORT"
  set_env ANDOCK_TURN_URLS "turn:$DOMAIN:$PORT"
  set_env ANDOCK_TURN_SECRET "$SECRET"
  echo "Written to $ENV_FILE (copy of the old file: $ENV_FILE.before-turn). Now run: php artisan config:clear"
else
  echo "Add to Andock's .env:"
  echo "  ANDOCK_STUN_URLS=stun:$DOMAIN:$PORT"
  echo "  ANDOCK_TURN_URLS=turn:$DOMAIN:$PORT"
  echo "  ANDOCK_TURN_SECRET=<value of static-auth-secret in $CONF>"
fi
echo "coturn runs on UDP/TCP $PORT, relay ports UDP $MIN_PORT-$MAX_PORT."
echo "If the hosting provider has its own firewall (e.g. a cloud panel), open these ports there as well."
