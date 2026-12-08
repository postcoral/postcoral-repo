#!/usr/bin/env bash
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "ERROR: Please run as root (sudo bash install.sh)"
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="/opt/postcoral"
ROUNDCUBE_FALLBACK_VER="1.6.14"

# ------------------------------------------------------------------
# Detect OS Family (Ubuntu/Debian vs AlmaLinux/Rocky/CentOS)
# ------------------------------------------------------------------
if [[ ! -f /etc/os-release ]]; then
  echo "ERROR: Cannot detect OS (/etc/os-release missing)."
  exit 1
fi
# shellcheck source=/dev/null
source /etc/os-release

OS_ID="${ID,,}"
OS_LIKE="${ID_LIKE:-}"
OS_VER="${VERSION_ID%%.*}"
OS_FAMILY=""

if [[ "$OS_ID" == "ubuntu" || "$OS_ID" == "debian" || "$OS_LIKE" == *"debian"* ]]; then
  OS_FAMILY="debian"
elif [[ "$OS_ID" == "almalinux" || "$OS_ID" == "rocky" || "$OS_ID" == "centos" || "$OS_ID" == "rhel" || "$OS_ID" == "ol" || "$OS_LIKE" == *"rhel"* || "$OS_LIKE" == *"fedora"* ]]; then
  OS_FAMILY="rhel"
else
  echo "ERROR: Unsupported OS '${PRETTY_NAME:-$OS_ID}'. Supported: Ubuntu, Debian, AlmaLinux, Rocky, CentOS."
  exit 1
fi

echo "======================================================================"
echo "  Postcoral Native Mail Suite — Zero-Docker Installer"
echo "  Detected OS : ${PRETTY_NAME:-$OS_ID} (Family: ${OS_FAMILY})"
echo "======================================================================"
echo ""

TTY_IN="/dev/stdin"
if [[ ! -t 0 && -r /dev/tty ]]; then
  TTY_IN="/dev/tty"
fi

read -rp "Primary Mail & Panel Hostname (e.g., mail.example.com): " MAIL_HOST < "$TTY_IN"
read -rp "Roundcube Webmail Hostname    (e.g., webmail.example.com): " WEBMAIL_HOST < "$TTY_IN"
read -rp "Primary Mail Domain           (e.g., example.com): " PRIMARY_DOMAIN < "$TTY_IN"
read -rp "Admin Email (SSL & Alerts)    (e.g., admin@example.com): " ADMIN_EMAIL < "$TTY_IN"
read -rp "Panel SuperAdmin Password     (Enter to auto-generate): " PANEL_ADMIN_PASS < "$TTY_IN"

MAIL_HOST=$(echo "$MAIL_HOST" | tr '[:upper:]' '[:lower:]' | xargs)
WEBMAIL_HOST=$(echo "$WEBMAIL_HOST" | tr '[:upper:]' '[:lower:]' | xargs)
PRIMARY_DOMAIN=$(echo "$PRIMARY_DOMAIN" | tr '[:upper:]' '[:lower:]' | xargs)
ADMIN_EMAIL=$(echo "$ADMIN_EMAIL" | tr '[:upper:]' '[:lower:]' | xargs)

if [[ -z "$MAIL_HOST" || -z "$WEBMAIL_HOST" || -z "$PRIMARY_DOMAIN" || -z "$ADMIN_EMAIL" ]]; then
  echo "ERROR: Mail Hostname, Webmail Hostname, Primary Domain, and Admin Email are required."
  exit 1
fi

if [[ -z "$PANEL_ADMIN_PASS" ]]; then
  PANEL_ADMIN_PASS=$(openssl rand -base64 16 | tr -dc 'A-Za-z0-9!@#%' | head -c 16)
fi

SERVER_IP=$(curl -4 -fsSL https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')
DB_PASS=$(openssl rand -hex 20)
PDNS_API_KEY=$(openssl rand -hex 24)
PANEL_SECRET=$(openssl rand -hex 24)
RC_DES_KEY=$(openssl rand -hex 12)

hostnamectl set-hostname "$MAIL_HOST" 2>/dev/null || true

# ------------------------------------------------------------------
# [1/9] Install Native Mail, DNS, DB & Web Packages (NO DOCKER)
# ------------------------------------------------------------------
echo ""
echo "[1/9] Installing native packages for ${OS_FAMILY} (Zero Docker)..."

# Free port 53 from systemd-resolved BEFORE installing PowerDNS
if systemctl is-active --quiet systemd-resolved; then
  mkdir -p /etc/systemd/resolved.conf.d
  printf "[Resolve]\nDNS=1.1.1.1 8.8.8.8\nDNSStubListener=no\n" > /etc/systemd/resolved.conf.d/postcoral-dns.conf
  ln -sf /run/systemd/resolve/resolv.conf /etc/resolv.conf
  systemctl restart systemd-resolved
fi

if [[ "$OS_FAMILY" == "debian" ]]; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq
  apt-get install -y -qq debconf-utils curl gnupg ca-certificates unzip tar zstd jq openssl

  # Preseed Postfix & PowerDNS so installation is 100% non-interactive
  debconf-set-selections <<PRE
postfix postfix/mailname string ${MAIL_HOST}
postfix postfix/main_mailer_type string 'Internet Site'
pdns-backend-pgsql pdns-backend-pgsql/dbconfig-install boolean false
PRE

  apt-get install -y -qq \
    postgresql postgresql-contrib \
    postfix postfix-pgsql \
    dovecot-core dovecot-imapd dovecot-lmtpd dovecot-pgsql dovecot-sieve dovecot-managesieved \
    opendkim opendkim-tools \
    pdns-server pdns-backend-pgsql \
    nginx certbot python3-certbot-nginx fail2ban python3-systemd \
    php-fpm php-cli php-curl php-pgsql php-mbstring php-xml php-intl php-zip php-gd

  WEB_USER="www-data"
  WEB_GROUP="www-data"
  PDNS_CONF="/etc/powerdns/pdns.conf"
  PDNS_DIR="/etc/powerdns"
  NGINX_CONF="/etc/nginx/sites-available/postcoral.conf"
  NGINX_ENABLE_SYMLINK="yes"

  PHP_FPM_SVC=$(systemctl list-unit-files 'php*-fpm.service' --no-legend | awk '{print $1}' | head -n 1)
  systemctl enable --now "$PHP_FPM_SVC"
  PHP_SOCK=$(find /run/php/ -name 'php*-fpm.sock' | head -n 1)

  if command -v ufw &>/dev/null && ufw status | grep -q "Status: active"; then
    for p in 25 53 80 443 465 587 143 993 4190; do
      ufw allow "${p}" >/dev/null || true
    done
  fi

else
  # AlmaLinux / Rocky Linux / CentOS 8 & 9
  dnf install -y -q epel-release dnf-plugins-core || true
  if [[ "$OS_VER" == "8" ]]; then
    dnf config-manager --set-enabled powertools >/dev/null 2>&1 || true
  else
    dnf config-manager --set-enabled crb >/dev/null 2>&1 || true
  fi

  dnf install -y -q \
    curl ca-certificates unzip tar zstd jq openssl \
    postgresql-server postgresql-contrib \
    postfix postfix-pgsql \
    dovecot dovecot-pgsql dovecot-pigeonhole \
    opendkim opendkim-tools \
    pdns pdns-backend-postgresql \
    nginx certbot python3-certbot-nginx fail2ban python3-systemd \
    php-fpm php-cli php-common php-pgsql php-pdo php-mbstring php-xml php-intl php-zip php-gd

  # Initialize native PostgreSQL on RHEL family if not already initialized
  if [[ ! -f /var/lib/pgsql/data/PG_VERSION ]]; then
    postgresql-setup --initdb
  fi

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
  PDNS_CONF="/etc/pdns/pdns.conf"
  PDNS_DIR="/etc/pdns"
  NGINX_CONF="/etc/nginx/conf.d/postcoral.conf"
  NGINX_ENABLE_SYMLINK="no"

  if systemctl is-active --quiet firewalld; then
    for p in 25/tcp 53/tcp 53/udp 80/tcp 443/tcp 465/tcp 587/tcp 143/tcp 993/tcp 4190/tcp; do
      firewall-cmd --permanent --add-port="$p" >/dev/null || true
    done
    firewall-cmd --reload >/dev/null || true
  fi

  if command -v getenforce &>/dev/null && [[ "$(getenforce)" != "Disabled" ]]; then
    setsebool -P httpd_can_network_connect 1 || true
    setsebool -P httpd_can_network_connect_db 1 || true
  fi
fi



# ------------------------------------------------------------------
# [2/9] Copy Postcoral Panel, Scripts & Create vmail User
# ------------------------------------------------------------------
echo "[2/9] Preparing /opt/postcoral and vmail storage..."
mkdir -p "$BASE_DIR"/{panel/uploads,scripts,sql,backups/full,ssl/custom,roundcube}

cp -r "$SCRIPT_DIR/panel/"* "$BASE_DIR/panel/"
cp -r "$SCRIPT_DIR/scripts/"* "$BASE_DIR/scripts/"
cp -r "$SCRIPT_DIR/sql/"* "$BASE_DIR/sql/"

chmod 750 "$BASE_DIR/scripts/"*.sh
chown root:root "$BASE_DIR/scripts/"*.sh
ln -sf "$BASE_DIR/scripts/postcoral-ctl.sh" "$BASE_DIR/postcoral-ctl.sh"
ln -sf "$BASE_DIR/scripts/postcoral-ctl.sh" /usr/local/bin/postcoral-ctl

if ! id -u vmail >/dev/null 2>&1; then
  groupadd -g 5000 vmail
  useradd -g vmail -u 5000 -d /var/vmail -m -s /usr/sbin/nologin vmail
fi
mkdir -p /var/vmail
chown -R vmail:vmail /var/vmail
chmod 750 /var/vmail

# Generate initial fallback self-signed TLS cert (replaced by Let's Encrypt in Step 9)
SSL_CERT="$BASE_DIR/ssl/selfsigned.crt"
SSL_KEY="$BASE_DIR/ssl/selfsigned.key"
openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
  -keyout "$SSL_KEY" -out "$SSL_CERT" \
  -subj "/CN=${MAIL_HOST}" >/dev/null 2>&1
chmod 600 "$SSL_KEY"
chmod 644 "$SSL_CERT"

# ------------------------------------------------------------------
# [3/9] Configure Native PostgreSQL & Initialize All 3 Databases
# ------------------------------------------------------------------
echo "[3/9] Initializing Native PostgreSQL databases..."
systemctl enable --now postgresql

# Locate pg_hba.conf cleanly on both Debian/Ubuntu and RHEL/AlmaLinux
PG_HBA=$(su - postgres -c "psql -tAc 'SHOW hba_file;'")
if ! grep -q "# POSTCORAL-AUTH" "$PG_HBA"; then
  TMP_HBA=$(mktemp)
  {
    echo "# POSTCORAL-AUTH"
    echo "host postcoral postcoral 127.0.0.1/32 md5"
    echo "host pdns      pdns      127.0.0.1/32 md5"
    echo "host roundcube roundcube 127.0.0.1/32 md5"
    echo "host postcoral postcoral ::1/128      md5"
    echo "host pdns      pdns      ::1/128      md5"
    echo "host roundcube roundcube ::1/128      md5"
    cat "$PG_HBA"
  } > "$TMP_HBA"
  cp "$TMP_HBA" "$PG_HBA"
  rm -f "$TMP_HBA"
  chown postgres:postgres "$PG_HBA"
  chmod 640 "$PG_HBA"
  systemctl reload postgresql
fi

su - postgres -c "psql -v ON_ERROR_STOP=1" <<SQL
DO \$\$
BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'postcoral') THEN CREATE ROLE postcoral LOGIN PASSWORD '${DB_PASS}'; ELSE ALTER ROLE postcoral WITH PASSWORD '${DB_PASS}'; END IF;
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'pdns')      THEN CREATE ROLE pdns      LOGIN PASSWORD '${DB_PASS}'; ELSE ALTER ROLE pdns      WITH PASSWORD '${DB_PASS}'; END IF;
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'roundcube') THEN CREATE ROLE roundcube LOGIN PASSWORD '${DB_PASS}'; ELSE ALTER ROLE roundcube WITH PASSWORD '${DB_PASS}'; END IF;
END
\$\$;
SQL

for db in postcoral pdns roundcube; do
  if ! su - postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='${db}'\"" | grep -q 1; then
    su - postgres -c "createdb -O ${db} ${db}"
  fi
done

su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral" < "$BASE_DIR/sql/postcoral-schema.sql" >/dev/null
su - postgres -c "psql -v ON_ERROR_STOP=1 -d pdns"      < "$BASE_DIR/sql/pdns-schema.sql" >/dev/null

# Ensure ownership of all tables/sequences for respective users
for db in postcoral pdns; do
  su - postgres -c "psql -d ${db} -c \"GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO ${db}; GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO ${db};\"" >/dev/null
done

# Seed SuperAdmin & Primary Domain
ADMIN_HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$PANEL_ADMIN_PASS")
su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral" <<SQL >/dev/null
INSERT INTO panel_users (username, email, password_hash, role)
VALUES ('admin', '${ADMIN_EMAIL}', '${ADMIN_HASH}', 'superadmin')
ON CONFLICT (username) DO UPDATE SET email = EXCLUDED.email, password_hash = EXCLUDED.password_hash;

INSERT INTO mail_domains (name, description, dkim_selector)
VALUES ('${PRIMARY_DOMAIN}', 'Primary Domain', 'mail')
ON CONFLICT (name) DO NOTHING;
SQL

# ------------------------------------------------------------------
# [4/9] Configure Native PowerDNS Authoritative
# ------------------------------------------------------------------
echo "[4/9] Configuring Native PowerDNS Authoritative..."
rm -f "${PDNS_DIR}/pdns.d/"* 2>/dev/null || true

cat > "$PDNS_CONF" <<EOF
launch=gpgsql
gpgsql-host=127.0.0.1
gpgsql-port=5432
gpgsql-dbname=pdns
gpgsql-user=pdns
gpgsql-password=${DB_PASS}

local-address=0.0.0.0
local-port=53
api=yes
api-key=${PDNS_API_KEY}
webserver=yes
webserver-address=127.0.0.1
webserver-port=8081
webserver-allow-from=127.0.0.1
EOF

chown root:pdns "$PDNS_CONF" 2>/dev/null || true
chmod 640 "$PDNS_CONF"
systemctl enable --now pdns
systemctl restart pdns
sleep 2

# Provision initial DNS zone via PowerDNS REST API
curl -fsS -X POST "http://127.0.0.1:8081/api/v1/servers/localhost/zones" \
  -H "X-API-Key: ${PDNS_API_KEY}" -H "Content-Type: application/json" \
  -d "{\"name\":\"${PRIMARY_DOMAIN}.\",\"kind\":\"Native\",\"nameservers\":[\"ns1.${PRIMARY_DOMAIN}.\",\"ns2.${PRIMARY_DOMAIN}.\"]}" >/dev/null 2>&1 || true

curl -fsS -X PATCH "http://127.0.0.1:8081/api/v1/servers/localhost/zones/${PRIMARY_DOMAIN}." \
  -H "X-API-Key: ${PDNS_API_KEY}" -H "Content-Type: application/json" \
  -d "{\"rrsets\":[
    {\"name\":\"${PRIMARY_DOMAIN}.\",\"type\":\"MX\",\"ttl\":300,\"changetype\":\"REPLACE\",\"records\":[{\"content\":\"10 ${MAIL_HOST}.\",\"disabled\":false}]},
    {\"name\":\"${PRIMARY_DOMAIN}.\",\"type\":\"TXT\",\"ttl\":300,\"changetype\":\"REPLACE\",\"records\":[{\"content\":\"\\\"v=spf1 mx ip4:${SERVER_IP} ~all\\\"\",\"disabled\":false}]},
    {\"name\":\"_dmarc.${PRIMARY_DOMAIN}.\",\"type\":\"TXT\",\"ttl\":300,\"changetype\":\"REPLACE\",\"records\":[{\"content\":\"\\\"v=DMARC1; p=quarantine; rua=mailto:postmaster@${PRIMARY_DOMAIN}\\\"\",\"disabled\":false}]},
    {\"name\":\"${MAIL_HOST}.\",\"type\":\"A\",\"ttl\":300,\"changetype\":\"REPLACE\",\"records\":[{\"content\":\"${SERVER_IP}\",\"disabled\":false}]},
    {\"name\":\"${WEBMAIL_HOST}.\",\"type\":\"A\",\"ttl\":300,\"changetype\":\"REPLACE\",\"records\":[{\"content\":\"${SERVER_IP}\",\"disabled\":false}]}
  ]}" >/dev/null 2>&1 || true

# ------------------------------------------------------------------
# [5/9] Configure Native OpenDKIM (2048-bit RSA + inet:8891)
# ------------------------------------------------------------------
echo "[5/9] Configuring Native OpenDKIM..."
mkdir -p /etc/opendkim/keys
cat > /etc/opendkim/TrustedHosts <<EOF
127.0.0.1
localhost
::1
${MAIL_HOST}
*.${PRIMARY_DOMAIN}
EOF

cat > /etc/opendkim.conf <<EOF
Syslog                  yes
UMask                   007
Mode                    sv
Canonicalization        relaxed/simple
SubDomains              no
Background              no
DNSTimeout              5
SignatureAlgorithm      rsa-sha256
Socket                  inet:8891@127.0.0.1
KeyTable                refile:/etc/opendkim/KeyTable
SigningTable            refile:/etc/opendkim/SigningTable
ExternalIgnoreList      /etc/opendkim/TrustedHosts
InternalHosts           /etc/opendkim/TrustedHosts
UserID                  opendkim
EOF

touch /etc/opendkim/KeyTable /etc/opendkim/SigningTable
chown -R opendkim:opendkim /etc/opendkim
chmod 640 /etc/opendkim/KeyTable /etc/opendkim/SigningTable

# Systemd drop-in: run OpenDKIM in foreground (Type=simple) so it never times out waiting for a PIDFile
mkdir -p /etc/systemd/system/opendkim.service.d
cat > /etc/systemd/system/opendkim.service.d/override.conf <<'UNIT'
[Service]
Type=simple
PIDFile=
RuntimeDirectory=opendkim
RuntimeDirectoryMode=0755
ExecStart=
ExecStart=/usr/sbin/opendkim -f -x /etc/opendkim.conf
Restart=on-failure
RestartSec=3
UNIT

systemctl daemon-reload
systemctl enable --now opendkim
systemctl restart opendkim

DKIM_TXT=$("$BASE_DIR/scripts/dkim-manager.sh" generate "$PRIMARY_DOMAIN" mail)
if [[ -n "$DKIM_TXT" ]]; then
  DKIM_QUOTED=$(php -r '$c=str_split($argv[1],250); echo json_encode(implode(" ",array_map(fn($x)=>"\"".$x."\"",$c)));' "$DKIM_TXT")
  curl -fsS -X PATCH "http://127.0.0.1:8081/api/v1/servers/localhost/zones/${PRIMARY_DOMAIN}." \
    -H "X-API-Key: ${PDNS_API_KEY}" -H "Content-Type: application/json" \
    -d "{\"rrsets\":[{\"name\":\"mail._domainkey.${PRIMARY_DOMAIN}.\",\"type\":\"TXT\",\"ttl\":300,\"changetype\":\"REPLACE\",\"records\":[{\"content\":${DKIM_QUOTED},\"disabled\":false}]}]}" >/dev/null 2>&1 || true
fi

# ------------------------------------------------------------------
# [6/9] Configure Native Dovecot (IMAP, LMTP, SASL, ManageSieve)
# ------------------------------------------------------------------
echo "[6/9] Configuring Native Dovecot..."
[[ -f /etc/dovecot/dovecot.conf && ! -f /etc/dovecot/dovecot.conf.orig ]] && cp /etc/dovecot/dovecot.conf /etc/dovecot/dovecot.conf.orig

cat > /etc/dovecot/dovecot-sql.conf.ext <<EOF
driver = pgsql
connect = host=127.0.0.1 dbname=postcoral user=postcoral password=${DB_PASS}
default_pass_scheme = SHA512-CRYPT
password_query = SELECT email AS user, password_hash AS password FROM mail_users WHERE email = '%u' AND active = TRUE
user_query = SELECT '/var/vmail/' || split_part(email, '@', 2) || '/' || split_part(email, '@', 1) AS home, 5000 AS uid, 5000 AS gid, '*:bytes=' || (quota_mb::bigint * 1048576) AS quota_rule FROM mail_users WHERE email = '%u' AND active = TRUE
iterate_query = SELECT email AS user FROM mail_users WHERE active = TRUE
EOF
chown root:dovecot /etc/dovecot/dovecot-sql.conf.ext
chmod 640 /etc/dovecot/dovecot-sql.conf.ext

cat > /etc/dovecot/dovecot.conf <<EOF
protocols = imap lmtp sieve
listen = *, ::

mail_location = maildir:/var/vmail/%d/%n/Maildir
mail_uid = vmail
mail_gid = vmail
first_valid_uid = 5000
last_valid_uid = 5000
mail_privileged_group = vmail
mail_plugins = quota

ssl = required
ssl_cert = <${SSL_CERT}
ssl_key = <${SSL_KEY}
ssl_min_protocol = TLSv1.2
ssl_cipher_list = HIGH:!aNULL:!MD5:!DH

auth_mechanisms = plain login
disable_plaintext_auth = yes

passdb {
  driver = sql
  args = /etc/dovecot/dovecot-sql.conf.ext
}

userdb {
  driver = sql
  args = /etc/dovecot/dovecot-sql.conf.ext
}

namespace inbox {
  inbox = yes
  mailbox Drafts {
    auto = subscribe
    special_use = \Drafts
  }
  mailbox Junk {
    auto = subscribe
    special_use = \Junk
  }
  mailbox Sent {
    auto = subscribe
    special_use = \Sent
  }
  mailbox Trash {
    auto = subscribe
    special_use = \Trash
  }
}

service lmtp {
  unix_listener /var/spool/postfix/private/dovecot-lmtp {
    mode = 0600
    user = postfix
    group = postfix
  }
}

service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
  unix_listener auth-userdb {
    mode = 0600
    user = vmail
  }
}

service managesieve-login {
  inet_listener sieve {
    port = 4190
  }
}

protocol imap {
  mail_plugins = \$mail_plugins imap_quota
}

protocol lmtp {
  postmaster_address = postmaster@${PRIMARY_DOMAIN}
  mail_plugins = \$mail_plugins sieve
}

plugin {
  quota = maildir:User quota
  sieve = file:~/sieve;active=~/.dovecot.sieve
}
EOF

mkdir -p /var/spool/postfix/private
chown postfix:postfix /var/spool/postfix/private
doveconf -n >/dev/null
systemctl enable --now dovecot
systemctl restart dovecot

# ------------------------------------------------------------------
# [7/9] Configure Native Postfix (SMTP 25/465/587 + PostgreSQL + OpenDKIM)
# ------------------------------------------------------------------
echo "[7/9] Configuring Native Postfix..."

cat > /etc/postfix/pgsql-virtual-domains.cf <<EOF
user = postcoral
password = ${DB_PASS}
hosts = 127.0.0.1
dbname = postcoral
query = SELECT 1 FROM mail_domains WHERE name = '%s' AND active = TRUE
EOF

cat > /etc/postfix/pgsql-virtual-mailboxes.cf <<EOF
user = postcoral
password = ${DB_PASS}
hosts = 127.0.0.1
dbname = postcoral
query = SELECT 1 FROM mail_users WHERE email = '%s' AND active = TRUE
EOF

cat > /etc/postfix/pgsql-virtual-aliases.cf <<EOF
user = postcoral
password = ${DB_PASS}
hosts = 127.0.0.1
dbname = postcoral
query = SELECT destination FROM mail_aliases WHERE source = '%s' AND active = TRUE
EOF

chown root:postfix /etc/postfix/pgsql-virtual-*.cf
chmod 640 /etc/postfix/pgsql-virtual-*.cf

touch /etc/postfix/sender_access
postmap /etc/postfix/sender_access

postconf -e "myhostname = ${MAIL_HOST}"
postconf -e "mydomain = ${PRIMARY_DOMAIN}"
postconf -e "myorigin = \$mydomain"
postconf -e "mydestination = localhost"
postconf -e "inet_interfaces = all"
postconf -e "inet_protocols = ipv4"
postconf -e "message_size_limit = 52428800"
postconf -e "mailbox_size_limit = 0"

# Virtual mail backed by PostgreSQL + Dovecot LMTP
postconf -e "virtual_transport = lmtp:unix:private/dovecot-lmtp"
postconf -e "virtual_mailbox_domains = pgsql:/etc/postfix/pgsql-virtual-domains.cf"
postconf -e "virtual_mailbox_maps = pgsql:/etc/postfix/pgsql-virtual-mailboxes.cf"
postconf -e "virtual_alias_maps = pgsql:/etc/postfix/pgsql-virtual-aliases.cf"

# TLS & Dovecot SASL
postconf -e "smtpd_tls_cert_file = ${SSL_CERT}"
postconf -e "smtpd_tls_key_file = ${SSL_KEY}"
postconf -e "smtpd_tls_security_level = may"
postconf -e "smtp_tls_security_level = may"
postconf -e "smtpd_tls_protocols = !SSLv2, !SSLv3, !TLSv1, !TLSv1.1"
postconf -e "smtpd_sasl_type = dovecot"
postconf -e "smtpd_sasl_path = private/auth"
postconf -e "smtpd_sasl_auth_enable = yes"
postconf -e "smtpd_recipient_restrictions = permit_sasl_authenticated, permit_mynetworks, check_sender_access hash:/etc/postfix/sender_access, reject_unauth_destination"

# OpenDKIM Milter
postconf -e "milter_protocol = 6"
postconf -e "milter_default_action = accept"
postconf -e "smtpd_milters = inet:127.0.0.1:8891"
postconf -e "non_smtpd_milters = inet:127.0.0.1:8891"

# Enable Submission (587) & SMTPS (465) cleanly in master.cf
postconf -M submission/inet="submission inet n - n - - smtpd"
postconf -P "submission/inet/syslog_name=postfix/submission"
postconf -P "submission/inet/smtpd_tls_security_level=encrypt"
postconf -P "submission/inet/smtpd_sasl_auth_enable=yes"
postconf -P "submission/inet/smtpd_recipient_restrictions=permit_sasl_authenticated,reject"

postconf -M smtps/inet="smtps inet n - n - - smtpd"
postconf -P "smtps/inet/syslog_name=postfix/smtps"
postconf -P "smtps/inet/smtpd_tls_wrappermode=yes"
postconf -P "smtps/inet/smtpd_sasl_auth_enable=yes"
postconf -P "smtps/inet/smtpd_recipient_restrictions=permit_sasl_authenticated,reject"

systemctl enable --now postfix
systemctl restart postfix

# Configure Fail2Ban for Postfix & Dovecot
cat > /etc/fail2ban/jail.d/postcoral.local <<EOF
[DEFAULT]
backend = systemd

[postfix]
enabled = true
maxretry = 5
bantime = 3600

[postfix-sasl]
enabled = true
maxretry = 5
bantime = 3600

[dovecot]
enabled = true
maxretry = 5
bantime = 3600
EOF
systemctl enable --now fail2ban || true
systemctl restart fail2ban || true

# ------------------------------------------------------------------
# [8/9] Install Native Roundcube Webmail + Postcoral Panel + Nginx
# ------------------------------------------------------------------
echo "[8/9] Installing Native Roundcube Webmail & Postcoral Control Panel..."
RC_URL=$(curl -fsSL "https://api.github.com/repos/roundcube/roundcubemail/releases/latest" 2>/dev/null \
  | jq -r '.assets[] | select(.name | test("^roundcubemail-[0-9.]+-complete\\.tar\\.gz$")) | .browser_download_url' \
  | head -n 1 || true)
if [[ -z "$RC_URL" || "$RC_URL" == "null" ]]; then
  RC_URL="https://github.com/roundcube/roundcubemail/releases/download/${ROUNDCUBE_FALLBACK_VER}/roundcubemail-${ROUNDCUBE_FALLBACK_VER}-complete.tar.gz"
fi
echo "  Downloading Roundcube from: ${RC_URL}"
RC_TAR="/tmp/roundcubemail-complete.tar.gz"
curl -fL "$RC_URL" -o "$RC_TAR"
rm -rf "$BASE_DIR/roundcube"/*
tar -xzf "$RC_TAR" -C "$BASE_DIR/roundcube" --strip-components=1
rm -f "$RC_TAR"

su - postgres -c "psql -d roundcube" < "$BASE_DIR/roundcube/SQL/postgres.initial.sql" >/dev/null 2>&1 || true
su - postgres -c "psql -d roundcube -c \"GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO roundcube; GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO roundcube;\"" >/dev/null

cat > "$BASE_DIR/roundcube/config/config.inc.php" <<PHP
<?php
\$config['db_dsnw'] = 'pgsql://roundcube:${DB_PASS}@127.0.0.1/roundcube';
\$config['imap_host'] = 'ssl://127.0.0.1:993';
\$config['smtp_host'] = 'tls://127.0.0.1:587';
\$config['imap_conn_options'] = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]];
\$config['smtp_conn_options'] = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]];
\$config['support_url'] = '';
\$config['product_name'] = 'Postcoral Webmail';
\$config['des_key'] = '${RC_DES_KEY}';
\$config['skin'] = 'elastic';
\$config['layout'] = 'widescreen';
\$config['plugins'] = ['archive', 'zipdownload', 'managesieve', 'markasjunk', 'vcard_attachments'];
\$config['managesieve_host'] = '127.0.0.1';
\$config['managesieve_port'] = 4190;
PHP

rm -rf "$BASE_DIR/roundcube/installer"
chown -R "${WEB_USER}:${WEB_GROUP}" "$BASE_DIR/roundcube"
chmod 755 "$BASE_DIR/roundcube/temp" "$BASE_DIR/roundcube/logs"

# Write Postcoral Panel .env.php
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

chown -R "${WEB_USER}:${WEB_GROUP}" "$BASE_DIR/panel"
chmod 640 "$BASE_DIR/panel/.env.php"
chmod 755 "$BASE_DIR/panel/uploads"

if [[ "$OS_FAMILY" == "rhel" ]] && command -v chcon &>/dev/null && [[ "$(getenforce 2>/dev/null || echo Disabled)" != "Disabled" ]]; then
  chcon -R -t httpd_sys_content_t "$BASE_DIR/panel" "$BASE_DIR/roundcube" || true
  chcon -R -t httpd_sys_rw_content_t "$BASE_DIR/panel/uploads" "$BASE_DIR/roundcube/temp" "$BASE_DIR/roundcube/logs" || true
fi

cat > /etc/sudoers.d/postcoral <<SUDO
${WEB_USER} ALL=(root) NOPASSWD: /opt/postcoral/scripts/backup.sh, /opt/postcoral/scripts/restore.sh, /opt/postcoral/scripts/apply-ssl.sh, /opt/postcoral/scripts/dkim-manager.sh, /opt/postcoral/scripts/sync-antispam.sh, /opt/postcoral/scripts/service-ctl.sh, /usr/bin/certbot
SUDO
chmod 440 /etc/sudoers.d/postcoral

echo "0 3 * * * root /opt/postcoral/scripts/backup.sh >> /var/log/postcoral-backup.log 2>&1" > /etc/cron.d/postcoral-backup

# Configure Nginx for Control Panel & Roundcube Webmail
cat > "$NGINX_CONF" <<NGINX
server {
    listen 80;
    server_name ${MAIL_HOST};
    root ${BASE_DIR}/panel;
    index index.php;

    client_max_body_size 10M;

    location ~ ^/(\.env\.php|config\.php|auth\.php) {
        deny all;
        return 404;
    }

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
}

server {
    listen 80;
    server_name ${WEBMAIL_HOST};
    root ${BASE_DIR}/roundcube;
    index index.php;

    client_max_body_size 50M;

    location ~ ^/(config|temp|logs|SQL|bin)/ {
        deny all;
        return 404;
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_pass unix:${PHP_SOCK};
    }
}
NGINX

if [[ "$NGINX_ENABLE_SYMLINK" == "yes" ]]; then
  ln -sf "$NGINX_CONF" /etc/nginx/sites-enabled/postcoral.conf
  rm -f /etc/nginx/sites-enabled/default
fi

nginx -t && systemctl enable --now nginx && systemctl reload nginx

# ------------------------------------------------------------------
# [9/9] Issue Let's Encrypt SSL + Wire Postfix/Dovecot Auto-Reload Hook
# ------------------------------------------------------------------
echo "[9/9] Issuing Let's Encrypt SSL Certificates..."
mkdir -p /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/postcoral-reload.sh <<'HOOK'
#!/usr/bin/env bash
systemctl reload postfix dovecot nginx 2>/dev/null || true
HOOK
chmod 755 /etc/letsencrypt/renewal-hooks/deploy/postcoral-reload.sh

if certbot --nginx -d "$MAIL_HOST" -d "$WEBMAIL_HOST" --non-interactive --agree-tos -m "$ADMIN_EMAIL" --redirect; then
  LE_CERT="/etc/letsencrypt/live/${MAIL_HOST}/fullchain.pem"
  LE_KEY="/etc/letsencrypt/live/${MAIL_HOST}/privkey.pem"
  if [[ -f "$LE_CERT" && -f "$LE_KEY" ]]; then
    postconf -e "smtpd_tls_cert_file = ${LE_CERT}"
    postconf -e "smtpd_tls_key_file = ${LE_KEY}"
    sed -i "s|^ssl_cert = .*|ssl_cert = <${LE_CERT}|" /etc/dovecot/dovecot.conf
    sed -i "s|^ssl_key = .*|ssl_key = <${LE_KEY}|" /etc/dovecot/dovecot.conf
    systemctl reload postfix dovecot
  fi
else
  echo "WARNING: Let's Encrypt could not verify ${MAIL_HOST} / ${WEBMAIL_HOST} yet."
  echo "Point both DNS A records to ${SERVER_IP}, then run:"
  echo "  certbot --nginx -d ${MAIL_HOST} -d ${WEBMAIL_HOST} --agree-tos -m ${ADMIN_EMAIL} --redirect"
fi

cat > "$BASE_DIR/CREDENTIALS.txt" <<CRED
====================================================================
Postcoral Native Installation Summary (Zero Docker)
OS: ${PRETTY_NAME:-$OS_ID}
====================================================================
Control Panel URL : https://${MAIL_HOST}/login.php
Roundcube Webmail : https://${WEBMAIL_HOST}
Server IP         : ${SERVER_IP}

Panel SuperAdmin  : admin
Panel Password    : ${PANEL_ADMIN_PASS}
PowerDNS API Key  : ${PDNS_API_KEY}

READY TO USE IMMEDIATELY — No extra password sync required!
Check all 7 native services anytime with:
  postcoral-ctl status
====================================================================
CRED
chmod 600 "$BASE_DIR/CREDENTIALS.txt"

echo ""
cat "$BASE_DIR/CREDENTIALS.txt"
