#!/usr/bin/env bash
set -euo pipefail

[[ $EUID -eq 0 ]] || { echo "ERROR: Please run as root (sudo bash install.sh)"; exit 1; }

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="/opt/postcoral"

# shellcheck source=scripts/platform.sh
source "$SCRIPT_DIR/scripts/platform.sh"
if [[ "$PC_FAMILY" == unsupported ]]; then
  echo "ERROR: Supported systems are ${PC_SUPPORTED}."
  echo "       This server runs ${OS_NAME}. Nothing was changed."
  exit 1
fi

if [[ -f "$BASE_DIR/.installed" || -f "$BASE_DIR/CREDENTIALS.txt" ]]; then
  echo "Postcoral is already installed. Use update.sh to upgrade it."
  exit 1
fi

echo "======================================================================"
echo "  Postcoral Native Mail Suite — Installer"
echo "  Postcoral Official Website : https://postcoral.com"
echo "  Detected OS : ${OS_NAME}"
echo "======================================================================"
echo ""

TTY_IN="/dev/stdin"
if [[ ! -t 0 && -r /dev/tty ]]; then TTY_IN="/dev/tty"; fi

# SELinux and CentOS 8 questions come first, before anything is changed
SELINUX_PERMISSIVE=""
if [[ "$PC_FAMILY" == el ]]; then
  [[ "${OS_ID}:${EL_VERSION}" != "centos:8" ]] || echo "NOTE: CentOS 8 has reached end of life and its package servers are closed. AlmaLinux 8 is the safe choice."
  if [[ "$(getenforce 2>/dev/null || true)" == "Enforcing" ]]; then
    echo "SELinux is enforcing on this server. Postcoral does not have SELinux rules yet,"
    echo "so it needs SELinux in permissive mode (it logs, but does not block)."
    read -rp "Set SELinux to permissive and continue? [y/N] " ANSWER < "$TTY_IN"
    [[ "$ANSWER" =~ ^[Yy] ]] || { echo "Stopped. Nothing was changed."; exit 0; }
    SELINUX_PERMISSIVE=yes
  fi
fi

# Reads a password and shows * for every key, so you can see that typing works
read_secret() { # <prompt>  -> SECRET
  local fd char saved=""
  SECRET=""
  exec {fd}<"$TTY_IN"
  printf '%s' "$1"
  if [[ -t $fd ]]; then
    saved=$(stty -g <&"$fd")
    trap 'stty "$saved" <&'"$fd"'; echo; exit 130' INT TERM
    stty -echo <&"$fd"
  fi
  while IFS= read -r -n1 -u "$fd" char; do
    case "$char" in
      "") break ;;
      $'\x7f'|$'\b') if [[ -n "$SECRET" ]]; then SECRET="${SECRET%?}"; printf '\b \b'; fi ;;
      $'\e') read -r -n2 -t 0.1 -u "$fd" _ || true ;;
      [[:cntrl:]]) ;;
      *) SECRET+="$char"; printf '*' ;;
    esac
  done
  [[ -z "$saved" ]] || stty "$saved" <&"$fd"
  trap - INT TERM
  exec {fd}<&-
  printf '\n'
}

read -rp "Primary Mail & Panel Hostname (e.g., mail.example.com): " MAIL_HOST < "$TTY_IN"
read -rp "Webmail Hostname              (e.g., webmail.example.com): " WEBMAIL_HOST < "$TTY_IN"
read -rp "Primary Mail Domain           (e.g., example.com): " PRIMARY_DOMAIN < "$TTY_IN"
read -rp "Admin Email (SSL & Alerts)    (e.g., admin@example.com): " ADMIN_EMAIL < "$TTY_IN"
echo "Panel admin password: 10 or more characters, or just press Enter to generate one."
while true; do
  read_secret "Panel Admin Password: "
  PANEL_ADMIN_PASS="$SECRET"
  [[ -z "$PANEL_ADMIN_PASS" || ${#PANEL_ADMIN_PASS} -ge 10 ]] && break
  echo "Too short (${#PANEL_ADMIN_PASS} characters). Please use at least 10."
done

clean() { echo "$1" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]'; }
MAIL_HOST=$(clean "$MAIL_HOST")
WEBMAIL_HOST=$(clean "$WEBMAIL_HOST")
PRIMARY_DOMAIN=$(clean "$PRIMARY_DOMAIN")
ADMIN_EMAIL=$(clean "$ADMIN_EMAIL")

HOST_RE='^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$'
for v in "$MAIL_HOST" "$WEBMAIL_HOST" "$PRIMARY_DOMAIN"; do
  [[ "$v" =~ $HOST_RE ]] || { echo "ERROR: '$v' is not a valid hostname."; exit 1; }
done
[[ "$MAIL_HOST" != "$WEBMAIL_HOST" ]] || { echo "ERROR: panel and webmail need two different hostnames."; exit 1; }
[[ "$ADMIN_EMAIL" =~ ^[a-z0-9._+-]+@[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "ERROR: invalid admin email."; exit 1; }

if [[ -z "$PANEL_ADMIN_PASS" ]]; then
  R=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9')
  PANEL_ADMIN_PASS="${R:0:18}"
fi

SERVER_IP=$(curl -4 -fsS --max-time 10 https://api.ipify.org 2>/dev/null || true)
[[ "$SERVER_IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || SERVER_IP=$(hostname -I | awk '{print $1}')
DB_PASS=$(openssl rand -hex 20)
PDNS_API_KEY=$(openssl rand -hex 24)
PANEL_SECRET=$(openssl rand -hex 32)

# Reuse secrets if an earlier run stopped half way
if [[ -f "$BASE_DIR/panel/.env.php" ]]; then
  old() { sed -n "s/^define('$1', *'\([A-Za-z0-9._:-]*\)');.*/\1/p" "$BASE_DIR/panel/.env.php" | head -n 1; }
  DB_PASS=$(old DB_PASS)
  PDNS_API_KEY=$(old PDNS_API_KEY)
  PANEL_SECRET=$(old PANEL_SECRET)
fi

hostnamectl set-hostname "$MAIL_HOST" 2>/dev/null || true

mkdir -p "$BASE_DIR/panel"
umask 027
cat > "$BASE_DIR/panel/.env.php" <<ENV
<?php
define('MAIL_HOST', '${MAIL_HOST}');
define('WEBMAIL_HOST', '${WEBMAIL_HOST}');
define('SERVER_IP', '${SERVER_IP}');
define('PANEL_SECRET', '${PANEL_SECRET}');

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '5432');
define('DB_NAME', 'postcoral');
define('DB_USER', 'postcoral');
define('DB_PASS', '${DB_PASS}');

define('PDNS_URL', 'http://127.0.0.1:8081/api/v1/servers/localhost');
define('PDNS_API_KEY', '${PDNS_API_KEY}');

define('BACKUP_DIR', '/opt/postcoral/backups/full');
define('CUSTOM_SSL_DIR', '/opt/postcoral/ssl/custom');
ENV
printf 'MAIL_HOST=%s\nWEBMAIL_HOST=%s\nADMIN_EMAIL=%s\nPRIMARY_DOMAIN=%s\n' "$MAIL_HOST" "$WEBMAIL_HOST" "$ADMIN_EMAIL" "$PRIMARY_DOMAIN" > "$BASE_DIR/web.env"
[[ -z "$SELINUX_PERMISSIVE" ]] || export SELINUX_PERMISSIVE
umask 022

bash "$SCRIPT_DIR/scripts/setup.sh"

echo ""
echo "==> Creating the admin account and the first domain"
command -v php >/dev/null || { echo "ERROR: PHP is not installed"; exit 1; }
ADMIN_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$PANEL_ADMIN_PASS")
su - postgres -c "psql -v ON_ERROR_STOP=1 -q -d postcoral" <<SQL
INSERT INTO panel_users (username, email, password_hash, role)
VALUES ('admin', '${ADMIN_EMAIL}', '${ADMIN_HASH}', 'superadmin')
ON CONFLICT (username) DO UPDATE SET email = EXCLUDED.email, password_hash = EXCLUDED.password_hash;
INSERT INTO mail_domains (name, description, dkim_selector)
VALUES ('${PRIMARY_DOMAIN}', 'Primary Domain', 'mail')
ON CONFLICT (name) DO NOTHING;
SQL

pdns() { # <method> <path> <json>
  curl -fsS -X "$1" "http://127.0.0.1:8081/api/v1/servers/localhost$2" \
    -H "X-API-Key: ${PDNS_API_KEY}" -H "Content-Type: application/json" -d "$3" >/dev/null 2>&1 || true
}
rr() { # <name> <type> <content-as-json-string>
  printf '{"name":"%s","type":"%s","ttl":300,"changetype":"REPLACE","records":[{"content":%s,"disabled":false}]}' "$1" "$2" "$3"
}
js() { php -r 'echo json_encode($argv[1]);' -- "$1"; }
pdns POST /zones "{\"name\":\"${PRIMARY_DOMAIN}.\",\"kind\":\"Native\",\"nameservers\":[\"ns1.${PRIMARY_DOMAIN}.\",\"ns2.${PRIMARY_DOMAIN}.\"]}"
SETS="$(rr "${PRIMARY_DOMAIN}." MX "$(js "10 ${MAIL_HOST}.")")"
SETS+=",$(rr "${PRIMARY_DOMAIN}." TXT "$(js "\"v=spf1 mx ip4:${SERVER_IP} ~all\"")")"
SETS+=",$(rr "_dmarc.${PRIMARY_DOMAIN}." TXT "$(js "\"v=DMARC1; p=quarantine; rua=mailto:postmaster@${PRIMARY_DOMAIN}\"")")"
for h in "$MAIL_HOST" "$WEBMAIL_HOST"; do
  [[ "$h" == *".${PRIMARY_DOMAIN}" ]] && SETS+=",$(rr "${h}." A "$(js "$SERVER_IP")")"
done
pdns PATCH "/zones/${PRIMARY_DOMAIN}." "{\"rrsets\":[${SETS}]}"

DKIM_TXT=$("$BASE_DIR/scripts/dkim-manager.sh" generate "$PRIMARY_DOMAIN" mail || true)
if [[ "$DKIM_TXT" == v=DKIM1* ]]; then
  QUOTED=$(php -r 'echo json_encode(implode(" ", array_map(fn($x) => "\"".$x."\"", str_split($argv[1], 250))));' -- "$DKIM_TXT")
  pdns PATCH "/zones/${PRIMARY_DOMAIN}." "{\"rrsets\":[$(rr "mail._domainkey.${PRIMARY_DOMAIN}." TXT "$QUOTED")]}"
fi

cat > "$BASE_DIR/CREDENTIALS.txt" <<CRED
====================================================================
Postcoral Installation Summary
Official Website: https://postcoral.com
====================================================================
Control Panel URL : https://${MAIL_HOST}/login.php
Webmail (SOGo)    : https://${WEBMAIL_HOST}/SOGo/
Server IP         : ${SERVER_IP}

Panel SuperAdmin  : admin
Panel Password    : ${PANEL_ADMIN_PASS}
PowerDNS API Key  : ${PDNS_API_KEY}

Next steps:
  1. Sign in and turn on 2FA (Security Center).
  2. Create your mailboxes.
  3. Open Deliverability and fix anything marked red.
  4. Check services any time:  postcoral-ctl status
====================================================================
$(pc_closing_message)
CRED
chmod 600 "$BASE_DIR/CREDENTIALS.txt"
echo ""
cat "$BASE_DIR/CREDENTIALS.txt"
