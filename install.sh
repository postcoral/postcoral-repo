#!/usr/bin/env bash
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "ERROR: Please run as root (sudo bash install.sh)"
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="/opt/postcoral"

# ------------------------------------------------------------------
# Detect OS Family (Debian/Ubuntu vs RHEL/AlmaLinux/CentOS/Rocky)
# ------------------------------------------------------------------
if [[ ! -f /etc/os-release ]]; then
  echo "ERROR: Cannot detect operating system (/etc/os-release missing)."
  exit 1
fi
# shellcheck source=/dev/null
source /etc/os-release

OS_ID="${ID,,}"
OS_LIKE="${ID_LIKE:-}"
OS_FAMILY=""

if [[ "$OS_ID" == "ubuntu" || "$OS_ID" == "debian" || "$OS_LIKE" == *"debian"* ]]; then
  OS_FAMILY="debian"
elif [[ "$OS_ID" == "almalinux" || "$OS_ID" == "rocky" || "$OS_ID" == "centos" || "$OS_ID" == "rhel" || "$OS_ID" == "ol" || "$OS_LIKE" == *"rhel"* || "$OS_LIKE" == *"fedora"* ]]; then
  OS_FAMILY="rhel"
else
  echo "ERROR: Unsupported OS '${PRETTY_NAME:-$OS_ID}'. Supported: Ubuntu, Debian, AlmaLinux, Rocky Linux, CentOS."
  exit 1
fi

echo "======================================================================"
echo "  Postcoral Mail Suite — Universal Installer"
echo "  Detected OS : ${PRETTY_NAME:-$OS_ID} (Family: ${OS_FAMILY})"
echo "======================================================================"
echo ""

# Read from /dev/tty if invoked via `curl | sudo bash`
TTY_IN="/dev/stdin"
if [[ ! -t 0 && -r /dev/tty ]]; then
  TTY_IN="/dev/tty"
fi

read -rp "Primary Mail & Panel Hostname (e.g., mail.example.com): " MAIL_HOST < "$TTY_IN"
read -rp "Roundcube Webmail Hostname    (e.g., webmail.example.com): " WEBMAIL_HOST < "$TTY_IN"
read -rp "Primary Mail Domain           (e.g., example.com): " PRIMARY_DOMAIN < "$TTY_IN"
read -rp "Admin Email (SSL & Alerts)    (e.g., admin@example.com): " ADMIN_EMAIL < "$TTY_IN"
read -rp "Panel SuperAdmin Password     (Enter to auto-generate): " PANEL_ADMIN_PASS < "$TTY_IN"

if [[ -z "$MAIL_HOST" || -z "$WEBMAIL_HOST" || -z "$PRIMARY_DOMAIN" || -z "$ADMIN_EMAIL" ]]; then
  echo "ERROR: Mail Hostname, Webmail Hostname, Primary Domain, and Admin Email are all required."
  exit 1
fi

if [[ -z "$PANEL_ADMIN_PASS" ]]; then
  PANEL_ADMIN_PASS=$(openssl rand -base64 16 | tr -dc 'A-Za-z0-9!@#%' | head -c 16)
fi

DB_PASS=$(openssl rand -hex 20)
PDNS_API_KEY=$(openssl rand -hex 24)
PANEL_SECRET=$(openssl rand -hex 24)

# ------------------------------------------------------------------
# [1/8] Install Packages & Docker per OS Family
# ------------------------------------------------------------------
echo ""
echo "[1/8] Installing system dependencies for ${OS_FAMILY}..."

if [[ "$OS_FAMILY" == "debian" ]]; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq
  apt-get install -y -qq curl gnupg ca-certificates unzip nginx certbot python3-certbot-nginx \
    zstd jq openssl php-fpm php-cli php-curl php-pgsql php-mbstring php-xml

  if ! command -v docker &>/dev/null; then
    curl -fsSL https://get.docker.com | sh
  fi
  systemctl enable --now docker

  WEB_USER="www-data"
  WEB_GROUP="www-data"
  PHP_FPM_SVC=$(systemctl list-unit-files 'php*-fpm.service' --no-legend | awk '{print $1}' | head -n 1)
  systemctl enable --now "$PHP_FPM_SVC"
  PHP_SOCK=$(find /run/php/ -name 'php*-fpm.sock' | head -n 1)
  NGINX_CONF="/etc/nginx/sites-available/postcoral.conf"
  NGINX_ENABLE_SYMLINK="yes"

  if command -v ufw &>/dev/null && ufw status | grep -q "Status: active"; then
    for p in 25 53 80 443 465 587 143 993 4190; do
      ufw allow "${p}" >/dev/null || true
    done
  fi

else
  # RHEL / AlmaLinux / Rocky / CentOS 8 & 9
  dnf install -y -q epel-release dnf-plugins-core || true
  dnf install -y -q curl ca-certificates unzip nginx certbot python3-certbot-nginx \
    zstd jq openssl php-fpm php-cli php-common php-pgsql php-pdo php-mbstring php-xml

  if ! command -v docker &>/dev/null; then
    dnf config-manager --add-repo https://download.docker.com/linux/centos/docker-ce.repo
    dnf install -y -q docker-ce docker-ce-cli containerd.io docker-compose-plugin
  fi
  systemctl enable --now docker

  # Align PHP-FPM to run as nginx so permissions match Nginx cleanly
  if [[ -f /etc/php-fpm.d/www.conf ]]; then
    sed -i 's/^user = .*/user = nginx/' /etc/php-fpm.d/www.conf
    sed -i 's/^group = .*/group = nginx/' /etc/php-fpm.d/www.conf
    sed -i 's/^;listen.owner = .*/listen.owner = nginx/' /etc/php-fpm.d/www.conf
    sed -i 's/^;listen.group = .*/listen.group = nginx/' /etc/php-fpm.d/www.conf
    sed -i 's/^listen.acl_users = .*/;listen.acl_users =/' /etc/php-fpm.d/www.conf
  fi
  systemctl enable --now php-fpm nginx

  WEB_USER="nginx"
  WEB_GROUP="nginx"
  PHP_SOCK="/run/php-fpm/www.sock"
  NGINX_CONF="/etc/nginx/conf.d/postcoral.conf"
  NGINX_ENABLE_SYMLINK="no"

  # Open firewalld ports if active
  if systemctl is-active --quiet firewalld; then
    for p in 25/tcp 53/tcp 53/udp 80/tcp 443/tcp 465/tcp 587/tcp 143/tcp 993/tcp 4190/tcp; do
      firewall-cmd --permanent --add-port="$p" >/dev/null || true
    done
    firewall-cmd --reload >/dev/null || true
  fi

  # Configure SELinux booleans if enforcing
  if command -v getenforce &>/dev/null && [[ "$(getenforce)" != "Disabled" ]]; then
    setsebool -P httpd_can_network_connect 1 || true
    setsebool -P httpd_can_network_connect_db 1 || true
  fi
fi

# Free port 53 from systemd-resolved if active
if systemctl is-active --quiet systemd-resolved; then
  mkdir -p /etc/systemd/resolved.conf.d
  printf "[Resolve]\nDNS=1.1.1.1 8.8.8.8\nDNSStubListener=no\n" > /etc/systemd/resolved.conf.d/postcoral-dns.conf
  ln -sf /run/systemd/resolve/resolv.conf /etc/resolv.conf
  systemctl restart systemd-resolved
fi

# ------------------------------------------------------------------
# [2/8] Copy Application Files & Set Permissions
# ------------------------------------------------------------------
echo "[2/8] Setting up /opt/postcoral directory tree..."
mkdir -p "$BASE_DIR"/{config/{mailcore,roundcube},data/{postgres,mailcore,roundcube},backups/{mailcore,full},panel/uploads,ssl/custom,sql}

cp -r "$SCRIPT_DIR/panel/"* "$BASE_DIR/panel/"
cp -r "$SCRIPT_DIR/sql/"* "$BASE_DIR/sql/"
cp "$SCRIPT_DIR/scripts/backup.sh" "$BASE_DIR/backup.sh"
cp "$SCRIPT_DIR/scripts/restore.sh" "$BASE_DIR/restore.sh"
cp "$SCRIPT_DIR/scripts/apply-ssl.sh" "$BASE_DIR/apply-ssl.sh"
cp "$SCRIPT_DIR/scripts/postcoral-ctl.sh" "$BASE_DIR/postcoral-ctl.sh"

chmod 750 "$BASE_DIR/backup.sh" "$BASE_DIR/restore.sh" "$BASE_DIR/apply-ssl.sh" "$BASE_DIR/postcoral-ctl.sh"
chown root:root "$BASE_DIR/backup.sh" "$BASE_DIR/restore.sh" "$BASE_DIR/apply-ssl.sh" "$BASE_DIR/postcoral-ctl.sh"

cat > "$BASE_DIR/init-db.sql" <<SQL
CREATE USER pdns WITH PASSWORD '${DB_PASS}';
CREATE DATABASE pdns OWNER pdns;
CREATE USER mailcore WITH PASSWORD '${DB_PASS}';
CREATE DATABASE mailcore OWNER mailcore;
CREATE USER roundcube WITH PASSWORD '${DB_PASS}';
CREATE DATABASE roundcube OWNER roundcube;
CREATE USER panel WITH PASSWORD '${DB_PASS}';
CREATE DATABASE panel OWNER panel;
SQL

cat > "$BASE_DIR/config/pdns.conf" <<EOF
launch=gpgsql
gpgsql-host=172.30.0.10
gpgsql-port=5432
gpgsql-dbname=pdns
gpgsql-user=pdns
gpgsql-password=${DB_PASS}

api=yes
api-key=${PDNS_API_KEY}
webserver=yes
webserver-address=0.0.0.0
webserver-port=8081
webserver-allow-from=127.0.0.1,172.30.0.0/24

dnsupdate=yes
allow-dnsupdate-from=172.30.0.30/32
EOF

cat > "$BASE_DIR/config/roundcube/custom.inc.php" <<'PHP'
<?php
$config['skin'] = 'elastic';
$config['product_name'] = 'Postcoral Webmail';
$config['layout'] = 'widescreen';
$config['managesieve_host'] = 'tls://172.30.0.30';
$config['managesieve_port'] = 4190;
$config['managesieve_usetls'] = true;
$config['managesieve_conn_options'] = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]];
PHP

# ------------------------------------------------------------------
# [3/8] Docker Compose Stack
# ------------------------------------------------------------------
echo "[3/8] Writing docker-compose.yml..."
cat > "$BASE_DIR/docker-compose.yml" <<YAML
services:
  postgres:
    image: postgres:16-alpine
    container_name: postcoral-db
    restart: unless-stopped
    ports:
      - "127.0.0.1:5433:5432"
    environment:
      POSTGRES_USER: postgres
      POSTGRES_PASSWORD: ${DB_PASS}
    volumes:
      - ./data/postgres:/var/lib/postgresql/data
      - ./init-db.sql:/docker-entrypoint-initdb.d/init-db.sql:ro
    networks:
      postcoralnet:
        ipv4_address: 172.30.0.10

  pdns:
    image: powerdns/pdns-auth-52:latest
    container_name: postcoral-pdns
    restart: unless-stopped
    depends_on: [postgres]
    ports:
      - "53:53/udp"
      - "53:53/tcp"
      - "127.0.0.1:8081:8081"
    volumes:
      - ./config/pdns.conf:/etc/powerdns/pdns.conf:ro
    networks:
      postcoralnet:
        ipv4_address: 172.30.0.20

  mailcore:
    image: stalwartlabs/stalwart:v1
    container_name: postcoral-mta
    init: true
    restart: unless-stopped
    depends_on: [postgres, pdns]
    ports:
      - "25:25"
      - "465:465"
      - "587:587"
      - "143:143"
      - "993:993"
      - "4190:4190"
      - "127.0.0.1:8080:8080"
    volumes:
      - ./config/mailcore:/etc/stalwart
      - ./data/mailcore:/var/lib/stalwart
      - ./backups/mailcore:/var/backups/stalwart
    networks:
      postcoralnet:
        ipv4_address: 172.30.0.30

  roundcube:
    image: roundcube/roundcubemail:latest
    container_name: postcoral-roundcube
    restart: unless-stopped
    depends_on: [postgres, mailcore]
    ports:
      - "127.0.0.1:8082:80"
    environment:
      ROUNDCUBEMAIL_DB_TYPE: pgsql
      ROUNDCUBEMAIL_DB_HOST: 172.30.0.10
      ROUNDCUBEMAIL_DB_USER: roundcube
      ROUNDCUBEMAIL_DB_PASSWORD: ${DB_PASS}
      ROUNDCUBEMAIL_DB_NAME: roundcube
      ROUNDCUBEMAIL_DEFAULT_HOST: ssl://${MAIL_HOST}
      ROUNDCUBEMAIL_DEFAULT_PORT: 993
      ROUNDCUBEMAIL_SMTP_SERVER: tls://${MAIL_HOST}
      ROUNDCUBEMAIL_SMTP_PORT: 587
      ROUNDCUBEMAIL_SKIN: elastic
      ROUNDCUBEMAIL_PLUGINS: archive,zipdownload,managesieve,markasjunk,vcard_attachments
    volumes:
      - ./data/roundcube:/var/www/html
      - ./config/roundcube/custom.inc.php:/var/roundcube/config/custom.inc.php:ro
    networks:
      postcoralnet:
        ipv4_address: 172.30.0.40

networks:
  postcoralnet:
    driver: bridge
    ipam:
      config:
        - subnet: 172.30.0.0/24
YAML

echo "[4/8] Starting containers & waiting for PostgreSQL..."
cd "$BASE_DIR"
docker compose up -d

for i in $(seq 1 30); do
  if docker exec postcoral-db pg_isready -U postgres >/dev/null 2>&1; then
    break
  fi
  sleep 2
done

echo "[5/8] Initializing PowerDNS & Postcoral Panel databases..."
docker exec -i postcoral-db psql -U pdns -d pdns < "$BASE_DIR/sql/pdns-schema.sql"
docker exec -i postcoral-db psql -U panel -d panel < "$BASE_DIR/sql/panel-schema.sql"

ADMIN_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PANEL_ADMIN_PASS")
docker exec -i postcoral-db psql -U panel -d panel -c \
  "INSERT INTO panel_users (username, email, password_hash, role) VALUES ('admin', '${ADMIN_EMAIL}', '${ADMIN_HASH}', 'superadmin') ON CONFLICT (username) DO NOTHING;"

docker restart postcoral-pdns
sleep 3
TSIG_OUTPUT=$(docker exec postcoral-pdns pdnsutil generate-tsig-key postcoral-key hmac-sha256 2>&1 || true)
docker exec postcoral-pdns pdnsutil create-zone "$PRIMARY_DOMAIN" "ns1.${PRIMARY_DOMAIN}" 2>&1 || true
docker exec postcoral-pdns pdnsutil set-meta "$PRIMARY_DOMAIN" TSIG-ALLOW-DNSUPDATE postcoral-key 2>&1 || true

echo "[6/8] Writing Panel .env.php & securing permissions..."
cat > "$BASE_DIR/panel/.env.php" <<ENV
<?php
define('MAIL_HOST', '${MAIL_HOST}');
define('WEBMAIL_HOST', '${WEBMAIL_HOST}');
define('PANEL_SECRET', '${PANEL_SECRET}');

define('PANEL_DB_HOST', '127.0.0.1');
define('PANEL_DB_PORT', '5433');
define('PANEL_DB_NAME', 'panel');
define('PANEL_DB_USER', 'panel');
define('PANEL_DB_PASS', '${DB_PASS}');

define('MAILCORE_URL', 'http://127.0.0.1:8080');
define('MAILCORE_USER', 'admin');
define('MAILCORE_PASS', 'REPLACE_WITH_ENGINE_PASS');

define('PDNS_URL', 'http://127.0.0.1:8081/api/v1/servers/localhost');
define('PDNS_API_KEY', '${PDNS_API_KEY}');

define('BACKUP_DIR', '/opt/postcoral/backups/full');
define('CUSTOM_SSL_DIR', '/opt/postcoral/ssl/custom');
ENV

chown -R "${WEB_USER}:${WEB_GROUP}" "$BASE_DIR/panel"
chmod 640 "$BASE_DIR/panel/.env.php"
chmod 755 "$BASE_DIR/panel/uploads"

if [[ "$OS_FAMILY" == "rhel" ]] && command -v chcon &>/dev/null && [[ "$(getenforce 2>/dev/null || echo Disabled)" != "Disabled" ]]; then
  chcon -R -t httpd_sys_content_t "$BASE_DIR/panel" || true
  chcon -R -t httpd_sys_rw_content_t "$BASE_DIR/panel/uploads" || true
fi

cat > /etc/sudoers.d/postcoral <<SUDO
${WEB_USER} ALL=(root) NOPASSWD: /opt/postcoral/backup.sh, /opt/postcoral/restore.sh, /opt/postcoral/apply-ssl.sh, /usr/bin/certbot
SUDO
chmod 440 /etc/sudoers.d/postcoral

echo "0 3 * * * root /opt/postcoral/backup.sh >> /var/log/postcoral-backup.log 2>&1" > /etc/cron.d/postcoral-backup

# ------------------------------------------------------------------
# [7/8] Configure Nginx Reverse Proxy + Hardening
# ------------------------------------------------------------------
echo "[7/8] Configuring Nginx..."
cat > "$NGINX_CONF" <<NGINX
server {
    listen 80;
    server_name ${MAIL_HOST};
    root ${BASE_DIR}/panel;
    index index.php;

    client_max_body_size 10M;

    # Block internal config & schema files
    location ~ ^/(\.env\.php|config\.php|auth\.php|panel-schema\.sql) {
        deny all;
        return 404;
    }

    # Block PHP execution inside custom logo uploads directory
    location ^~ /uploads/ {
        location ~ \.php\$ {
            deny all;
            return 403;
        }
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_pass unix:${PHP_SOCK};
    }

    location /mailcore-admin/ {
        proxy_pass http://127.0.0.1:8080/;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
    }

    location ~ ^/(jmap|dav|\.well-known|autodiscover|mail/config-v1\.1\.xml) {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
    }
}

server {
    listen 80;
    server_name ${WEBMAIL_HOST};

    location / {
        proxy_pass http://127.0.0.1:8082;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        client_max_body_size 50M;
    }
}
NGINX

if [[ "$NGINX_ENABLE_SYMLINK" == "yes" ]]; then
  ln -sf "$NGINX_CONF" /etc/nginx/sites-enabled/postcoral.conf
  rm -f /etc/nginx/sites-enabled/default
fi

nginx -t && systemctl reload nginx

# ------------------------------------------------------------------
# [8/8] Issue Let's Encrypt SSL
# ------------------------------------------------------------------
echo "[8/8] Issuing Let's Encrypt SSL Certificates..."
if ! certbot --nginx -d "$MAIL_HOST" -d "$WEBMAIL_HOST" --non-interactive --agree-tos -m "$ADMIN_EMAIL" --redirect; then
  echo "WARNING: Let's Encrypt could not verify ${MAIL_HOST} / ${WEBMAIL_HOST} yet."
  echo "Point both DNS A records to this server IP, then run:"
  echo "  certbot --nginx -d ${MAIL_HOST} -d ${WEBMAIL_HOST} --agree-tos -m ${ADMIN_EMAIL} --redirect"
fi

cat > "$BASE_DIR/CREDENTIALS.txt" <<CRED
====================================================================
Postcoral Installation Summary (${PRETTY_NAME:-$OS_ID})
====================================================================
Control Panel URL : https://${MAIL_HOST}/login.php
Roundcube Webmail : https://${WEBMAIL_HOST}

Panel SuperAdmin  : admin
Panel Password    : ${PANEL_ADMIN_PASS}

PowerDNS API Key  : ${PDNS_API_KEY}
PowerDNS TSIG Key : ${TSIG_OUTPUT}

FINAL STEP (Sync Mail Engine Admin Password):
1. View initial engine bootstrap password:
     /opt/postcoral/postcoral-ctl.sh engine-pass
2. Sync that password into Postcoral Panel:
     /opt/postcoral/postcoral-ctl.sh set-engine-pass "<ENGINE_PASSWORD>"
====================================================================
CRED
chmod 600 "$BASE_DIR/CREDENTIALS.txt"

echo ""
cat "$BASE_DIR/CREDENTIALS.txt"
