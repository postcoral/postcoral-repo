#!/usr/bin/env bash
# Installs and configures every Postcoral component. Safe to run again.
# Called by install.sh and update.sh. Needs /opt/postcoral/panel/.env.php.
set -euo pipefail
umask 022

[[ $EUID -eq 0 ]] || { echo "ERROR: run as root"; exit 1; }

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BASE="/opt/postcoral"
ENV_FILE="$BASE/panel/.env.php"
export DEBIAN_FRONTEND=noninteractive

step() { echo ""; echo "==> $*"; }
die() { echo "ERROR: $*" >&2; exit 1; }

# unattended-upgrades (on by default on many cloud server images) can hold
# the package manager's lock for a few minutes right after a server first
# boots. Without this, an apt-get call made while that is happening fails
# outright and can stop the whole install. Wait for the lock instead.
wait_for_apt_lock() {
  [[ "${PC_FAMILY:-}" == el ]] && return 0
  command -v flock >/dev/null 2>&1 || return 0
  local i=0
  while ! flock -n 200; do
    i=$((i + 1))
    [[ "$i" -eq 1 ]] && echo "Waiting for another package manager process to finish (common right after a server first boots)..."
    if [[ "$i" -gt 60 ]]; then
      echo "WARNING: still waiting for the package manager lock after 5 minutes; continuing anyway."
      return 0
    fi
    sleep 5
  done 200>/var/lib/dpkg/lock-frontend
}

# shellcheck source=platform.sh
source "$SRC/scripts/platform.sh"
[[ "$PC_FAMILY" != unsupported ]] || die "Supported systems: ${PC_SUPPORTED}. This is ${OS_NAME}."
WEB="$WEB_USER"

[[ -f "$ENV_FILE" ]] || die "$ENV_FILE is missing (use install.sh)"
env_value() { sed -n "s/^define('$1', *'\([A-Za-z0-9._:-]*\)');.*/\1/p" "$ENV_FILE" | head -n 1; }
MAIL_HOST=$(env_value MAIL_HOST)
WEBMAIL_HOST=$(env_value WEBMAIL_HOST)
DB_PASS=$(env_value DB_PASS)
PDNS_API_KEY=$(env_value PDNS_API_KEY)
[[ -n "$MAIL_HOST" && -n "$WEBMAIL_HOST" && -n "$DB_PASS" && -n "$PDNS_API_KEY" ]] || die "cannot read $ENV_FILE"

mkdir -p "$BASE"
SETUP_ENV="$BASE/setup.env"
setup_get() { [[ -f "$SETUP_ENV" ]] && sed -n "s/^$1=//p" "$SETUP_ENV" | head -n 1 || true; }
SOGO_DB_PASS=$(setup_get SOGO_DB_PASS)
[[ -n "$SOGO_DB_PASS" ]] || SOGO_DB_PASS=$(openssl rand -hex 20)
SOGO_SOURCE="${SOGO_SOURCE:-$(setup_get SOGO_SOURCE)}"
SOGO_SOURCE="${SOGO_SOURCE:-nightly}"
STRICT_SENDER="${STRICT_SENDER:-$(setup_get STRICT_SENDER)}"
STRICT_SENDER="${STRICT_SENDER:-yes}"
SELINUX_PERMISSIVE="${SELINUX_PERMISSIVE:-$(setup_get SELINUX_PERMISSIVE)}"
printf 'SOGO_DB_PASS=%s\nSOGO_SOURCE=%s\nSTRICT_SENDER=%s\nSELINUX_PERMISSIVE=%s\n' "$SOGO_DB_PASS" "$SOGO_SOURCE" "$STRICT_SENDER" "$SELINUX_PERMISSIVE" > "$SETUP_ENV"
chmod 600 "$SETUP_ENV"

# ---------------------------------------------------------------- packages
step "Checking network and DNS"
# Without working DNS, every package download below fails with a cryptic
# "Could not resolve host" error that looks like a Postcoral problem but is
# really the server itself not being able to reach the internet yet - often
# because it has no nameserver configured at all (common on a brand new,
# minimal cloud image). Catch that here with one clear message instead of
# letting dnf/apt fail confusingly a few steps in, and make one safe,
# temporary attempt to fix it for this install run.
if ! getent hosts google.com >/dev/null 2>&1 && ! getent hosts cloudflare.com >/dev/null 2>&1; then
  echo "DNS lookups are not working on this server yet."
  if ! grep -q '^nameserver' /etc/resolv.conf 2>/dev/null; then
    echo "No nameserver is set in /etc/resolv.conf - adding a temporary one (1.1.1.1, 8.8.8.8) so this install can continue."
    { echo "nameserver 1.1.1.1"; echo "nameserver 8.8.8.8"; } > /etc/resolv.conf
  fi
  if ! getent hosts google.com >/dev/null 2>&1 && ! getent hosts cloudflare.com >/dev/null 2>&1; then
    die "This server cannot resolve domain names or reach the internet yet. This is a server/network setup issue, not Postcoral - check with your hosting provider that the network is up, then run this installer again."
  fi
  echo "DNS is working now."
fi

step "[1/10] Installing packages"
# PowerDNS needs port 53, which systemd-resolved holds by default
if systemctl is-active --quiet systemd-resolved && [[ ! -f /etc/systemd/resolved.conf.d/postcoral-dns.conf ]]; then
  mkdir -p /etc/systemd/resolved.conf.d
  printf "[Resolve]\nDNS=1.1.1.1 8.8.8.8\nDNSStubListener=no\n" > /etc/systemd/resolved.conf.d/postcoral-dns.conf
  ln -sf /run/systemd/resolve/resolv.conf /etc/resolv.conf
  systemctl restart systemd-resolved
fi
install_deb() {
  wait_for_apt_lock
  apt-get update -qq
  wait_for_apt_lock
  apt-get install -y -qq debconf-utils curl gnupg ca-certificates unzip tar zstd jq openssl sudo cron
  debconf-set-selections <<PRE
postfix postfix/mailname string ${MAIL_HOST}
postfix postfix/main_mailer_type string 'Internet Site'
pdns-backend-pgsql pdns-backend-pgsql/dbconfig-install boolean false
PRE
  # Rspamd comes from the system; where it is missing, from the Rspamd project
  if ! apt-cache policy rspamd | grep -Eq 'Candidate: [0-9]'; then
    install -d -m 755 /etc/apt/keyrings
    curl -fsSL https://rspamd.com/apt-stable/gpg.key -o /etc/apt/keyrings/rspamd.asc
    echo "deb [signed-by=/etc/apt/keyrings/rspamd.asc] https://rspamd.com/apt-stable/ ${OS_CODENAME} main" > /etc/apt/sources.list.d/rspamd.list
    wait_for_apt_lock
    apt-get update -qq
  fi
  wait_for_apt_lock
  apt-get install -y -qq \
    postgresql postgresql-contrib \
    postfix postfix-pgsql \
    dovecot-core dovecot-imapd dovecot-lmtpd dovecot-pgsql dovecot-sieve dovecot-managesieved \
    opendkim opendkim-tools \
    rspamd redis-server memcached \
    pdns-server pdns-backend-pgsql \
    nginx certbot fail2ban python3-systemd \
    php-fpm php-cli php-curl php-pgsql php-mbstring php-xml php-intl php-gd

  step "[2/10] Installing SOGo webmail"
  local list=/etc/apt/sources.list.d/sogo.list adaptor
  # The SOGo project builds nightly packages for these releases; newer ones use the system package
  if [[ "$SOGO_SOURCE" == "nightly" && "$(dpkg --print-architecture)" == "amd64" && " jammy noble bookworm " == *" ${OS_CODENAME} "* ]]; then
    install -d -m 755 /etc/apt/keyrings
    if curl -fsSL "https://keys.openpgp.org/vks/v1/by-fingerprint/74FFC6D72B925A34B5D356BDF8A27B36A6E2EAE9" -o /etc/apt/keyrings/sogo.asc; then
      echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/sogo.asc] https://packages.sogo.nu/nightly/5/${OS_ID}/ ${OS_CODENAME} ${OS_CODENAME}" > "$list"
      wait_for_apt_lock
      apt-get update -qq || true
      if ! apt-cache policy sogo | grep -q "packages.sogo.nu"; then
        echo "WARNING: the SOGo repository is not reachable. Using the ${OS_NAME} package instead."
        : > "$list"
        wait_for_apt_lock
        apt-get update -qq
      fi
    else
      echo "WARNING: could not download the SOGo signing key. Using the ${OS_NAME} package instead."
    fi
  fi
  adaptor=$(apt-cache search --names-only 'gdl1-postgresql' | awk '{print $1}' | head -n 1)
  [[ -n "$adaptor" ]] || die "the SOGo PostgreSQL adaptor is not available for ${OS_NAME}"
  wait_for_apt_lock
  apt-get install -y -qq --no-install-recommends sogo "$adaptor"
}

install_el() {
  dnf install -y -q dnf-plugins-core
  dnf install -y -q epel-release || dnf install -y -q "https://dl.fedoraproject.org/pub/epel/epel-release-latest-${EL_VERSION}.noarch.rpm"
  if [[ "$EL_VERSION" == 8 ]]; then
    dnf config-manager --set-enabled powertools >/dev/null 2>&1 || dnf config-manager --set-enabled PowerTools >/dev/null 2>&1 || true
  else
    dnf config-manager --set-enabled crb >/dev/null 2>&1 || true
  fi
  dnf module reset -y -q php postgresql >/dev/null
  dnf module enable -y -q php:8.2 postgresql:15 >/dev/null
  # SOGo brings its own GNUstep; the EPEL one would conflict
  dnf config-manager --save --setopt=epel.excludepkgs='gnustep*' >/dev/null
  curl -fsSL "https://rspamd.com/rpm-stable/centos-${EL_VERSION}/rspamd.repo" -o /etc/yum.repos.d/rspamd.repo
  rpm --import https://rspamd.com/rpm-stable/gpg.key
  dnf install -y -q \
    curl ca-certificates unzip tar zstd jq openssl sudo cronie hostname \
    postgresql-server postgresql-contrib \
    postfix postfix-pgsql \
    dovecot dovecot-pgsql dovecot-pigeonhole \
    opendkim opendkim-tools \
    rspamd redis memcached \
    pdns pdns-backend-postgresql \
    nginx certbot fail2ban-server fail2ban-firewalld fail2ban-systemd \
    php-fpm php-cli php-pgsql php-mbstring php-xml php-intl php-gd

  step "[2/10] Installing SOGo webmail"
  cat > /etc/yum.repos.d/sogo.repo <<REPO
[sogo-nightly]
name=SOGo nightly
baseurl=https://packages.sogo.nu/nightly/5/rhel/${EL_VERSION}/\$basearch
gpgcheck=1
gpgkey=https://keys.openpgp.org/vks/v1/by-fingerprint/74FFC6D72B925A34B5D356BDF8A27B36A6E2EAE9
enabled=1
REPO
  local log answer=""
  if ! log=$(dnf install -y sogo 'sope*-gdl1-postgresql' 2>&1); then
    echo "$log" | tail -n 20
    grep -qiE 'gpg|signature|public key' <<<"$log" || die "SOGo could not be installed"
    echo ""
    echo "${OS_NAME} could not check the signature of the SOGo packages."
    echo "They can be installed without that check, over HTTPS from packages.sogo.nu."
    if [[ -r /dev/tty ]]; then read -rp "Install without the signature check? [y/N] " answer < /dev/tty; fi
    [[ "$answer" =~ ^[Yy] ]] || die "stopped: SOGo was not installed"
    dnf install -y --nogpgcheck sogo 'sope*-gdl1-postgresql'
  fi

  if [[ "$(getenforce 2>/dev/null || true)" == "Enforcing" ]]; then
    [[ "$SELINUX_PERMISSIVE" == "yes" ]] || die "SELinux is enforcing. Postcoral needs it in permissive mode; run install.sh again and agree to it."
    setenforce 0
    sed -i 's/^SELINUX=enforcing/SELINUX=permissive/' /etc/selinux/config
  fi

  [[ -f /var/lib/pgsql/data/PG_VERSION ]] || postgresql-setup --initdb
  # PHP runs as the web server user and keeps its sessions in a folder of its own
  mkdir -p /var/lib/postcoral/php-session
  chown "${WEB}:${WEB}" /var/lib/postcoral/php-session
  chmod 700 /var/lib/postcoral/php-session
  sed -i -e "s/^user = .*/user = ${WEB}/" -e "s/^group = .*/group = ${WEB}/" -e "s/^listen\.acl_users = .*/listen.acl_users = ${WEB}/" \
    -e 's|^php_value\[session\.save_path\].*|php_value[session.save_path] = /var/lib/postcoral/php-session|' /etc/php-fpm.d/www.conf
  chmod 755 /var/lib/postcoral
}

if [[ "$PC_FAMILY" == el ]]; then install_el; else install_deb; fi

# ---------------------------------------------------------------- files
step "[3/10] Copying Postcoral files"
mkdir -p "$BASE"/{panel/uploads,scripts,sql,cli,backups/full,backups/user,ssl/custom}
if [[ "$SRC" != "$BASE" ]]; then
  tar -C "$SRC/panel" --exclude=./.env.php --exclude=./uploads -cf - . | tar -C "$BASE/panel" --no-same-owner -xf -
  cp "$SRC"/scripts/*.sh "$BASE/scripts/"
  cp "$SRC"/sql/*.sql "$BASE/sql/"
  cp "$SRC"/cli/*.php "$BASE/cli/"
fi
ln -sf "$BASE/scripts/postcoral-ctl.sh" /usr/local/bin/postcoral-ctl

if ! id -u vmail >/dev/null 2>&1; then
  getent group vmail >/dev/null || groupadd -g 5000 vmail
  useradd -g vmail -u 5000 -d /var/vmail -m -s /usr/sbin/nologin vmail
fi
mkdir -p /var/vmail
chown vmail:vmail /var/vmail
chmod 750 /var/vmail

SELF_CRT="$BASE/ssl/selfsigned.crt"
SELF_KEY="$BASE/ssl/selfsigned.key"
if [[ ! -f "$SELF_CRT" || ! -f "$SELF_KEY" ]]; then
  openssl req -x509 -nodes -days 825 -newkey rsa:2048 -keyout "$SELF_KEY" -out "$SELF_CRT" -subj "/CN=${MAIL_HOST}" >/dev/null 2>&1
fi
chmod 600 "$SELF_KEY"
chmod 644 "$SELF_CRT"

# ---------------------------------------------------------------- database
step "[4/10] Preparing PostgreSQL"
systemctl enable --now postgresql >/dev/null 2>&1
PG_HBA=$(su - postgres -c "psql -tAc 'SHOW hba_file;'")
NEW_HBA=""
for pair in "postcoral postcoral" "pdns pdns" "sogo sogo" "postcoral sogo"; do
  read -r db role <<<"$pair"
  for addr in 127.0.0.1/32 ::1/128; do
    grep -Eq "^host[[:space:]]+${db}[[:space:]]+${role}[[:space:]]+${addr}[[:space:]]" "$PG_HBA" || NEW_HBA+="host ${db} ${role} ${addr} md5"$'\n'
  done
done
if [[ -n "$NEW_HBA" ]]; then
  TMP_HBA=$(mktemp)
  { printf '# POSTCORAL-AUTH\n%s' "$NEW_HBA"; cat "$PG_HBA"; } > "$TMP_HBA"
  cp "$TMP_HBA" "$PG_HBA"
  chown postgres:postgres "$PG_HBA"
  chmod 640 "$PG_HBA"
  systemctl reload postgresql
fi

psql_su() { su - postgres -c "psql -v ON_ERROR_STOP=1 -q $*"; }
role_sql() { # <role> <password>
  psql_su <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$1') THEN CREATE ROLE $1 LOGIN PASSWORD '$2'; ELSE ALTER ROLE $1 WITH LOGIN PASSWORD '$2'; END IF;
END \$\$;
SQL
}
db_exists() { su - postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='$1'\"" | grep -q 1; }

role_sql postcoral "$DB_PASS"
role_sql sogo "$SOGO_DB_PASS"
NEED_PDNS=0
grep -q "^gpgsql-dbname=pdns" "$PDNS_CONF" 2>/dev/null || NEED_PDNS=1
if (( NEED_PDNS )); then role_sql pdns "$DB_PASS"; fi
for db in postcoral pdns sogo; do
  db_exists "$db" || su - postgres -c "createdb -O ${db} ${db}"
done
psql_su -d postcoral < "$BASE/sql/postcoral-schema.sql" >/dev/null
psql_su -d postcoral < "$BASE/sql/upgrade.sql" >/dev/null
psql_su -d postcoral < "$BASE/sql/grants.sql" >/dev/null
if ! su - postgres -c "psql -tAd pdns -c \"SELECT to_regclass('public.domains')\"" | grep -q domains; then
  psql_su -d pdns < "$BASE/sql/pdns-schema.sql" >/dev/null
  psql_su -d pdns -c "'GRANT ALL ON ALL TABLES IN SCHEMA public TO pdns; GRANT ALL ON ALL SEQUENCES IN SCHEMA public TO pdns;'"
fi

PRIMARY_DOMAIN=$(sed -n 's/^PRIMARY_DOMAIN=//p' "$BASE/web.env" 2>/dev/null | head -n 1 || true)
[[ -n "$PRIMARY_DOMAIN" ]] || PRIMARY_DOMAIN=$(postconf -h mydomain 2>/dev/null || true)
[[ "$PRIMARY_DOMAIN" == *.* ]] || PRIMARY_DOMAIN="${MAIL_HOST#*.}"

# ---------------------------------------------------------------- DNS and DKIM
step "[5/10] PowerDNS and DKIM"
if (( NEED_PDNS )); then
  if [[ -d /etc/powerdns/pdns.d ]]; then
    for f in /etc/powerdns/pdns.d/*; do [[ -f "$f" ]] && unlink "$f"; done
  fi
  cat > "$PDNS_CONF" <<CONF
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
CONF
fi
chown root:pdns "$PDNS_CONF" 2>/dev/null || true
chmod 640 "$PDNS_CONF"

mkdir -p /etc/opendkim/keys
[[ -s /etc/opendkim/TrustedHosts ]] || printf '127.0.0.1\nlocalhost\n::1\n%s\n*.%s\n' "$MAIL_HOST" "$PRIMARY_DOMAIN" > /etc/opendkim/TrustedHosts
if ! grep -q "^KeyTable" /etc/opendkim.conf 2>/dev/null; then
  cat > /etc/opendkim.conf <<'CONF'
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
CONF
fi
touch /etc/opendkim/KeyTable /etc/opendkim/SigningTable
chown -R opendkim:opendkim /etc/opendkim
chmod 640 /etc/opendkim/KeyTable /etc/opendkim/SigningTable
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

# ---------------------------------------------------------------- Dovecot
step "[6/10] Dovecot (mail storage, app passwords, filters)"
DC=/etc/dovecot/dovecot.conf
[[ -f "$DC" && ! -f "$DC.orig" ]] && cp "$DC" "$DC.orig"
[[ -f "$DC" ]] && cp "$DC" "$DC.pc-bak"
CERT=$(pc_dovecot_cert cert || true)
KEY=$(pc_dovecot_cert key || true)
if [[ ! -f "$CERT" || ! -f "$KEY" ]]; then CERT="$SELF_CRT"; KEY="$SELF_KEY"; fi

write_dovecot23() {
sql_head="driver = pgsql
connect = host=127.0.0.1 dbname=postcoral user=postcoral password=${DB_PASS}
default_pass_scheme = SHA512-CRYPT"

# Real password: refused from outside when the mailbox is set to "app passwords only"
cat > /etc/dovecot/dovecot-sql.conf.ext <<CONF
${sql_head}
password_query = SELECT email AS user, password_hash AS password FROM mail_users WHERE email = '%u' AND active = TRUE AND NOT EXISTS (SELECT 1 FROM mail_domains d WHERE d.id = mail_users.domain_id AND d.suspended) AND (app_only = FALSE OR '%r' IN ('127.0.0.1','::1'))
user_query = SELECT '/var/vmail/' || split_part(email, '@', 2) || '/' || split_part(email, '@', 1) AS home, 5000 AS uid, 5000 AS gid, '*:bytes=' || (quota_mb::bigint * 1048576) AS quota_rule FROM mail_users WHERE email = '%u' AND active = TRUE
iterate_query = SELECT email AS user FROM mail_users WHERE active = TRUE
CONF

APP_PASSDBS=""
for n in 0 1 2 3 4; do
  cat > "/etc/dovecot/dovecot-sql-app${n}.conf.ext" <<CONF
${sql_head}
password_query = SELECT u.email AS user, p.password_hash AS password FROM mail_users u JOIN mail_app_passwords p ON p.email = u.email WHERE u.email = '%u' AND u.active = TRUE AND NOT EXISTS (SELECT 1 FROM mail_domains d WHERE d.id = u.domain_id AND d.suspended) ORDER BY p.id OFFSET ${n} LIMIT 1
CONF
  APP_PASSDBS+="passdb {
  driver = sql
  args = /etc/dovecot/dovecot-sql-app${n}.conf.ext
}
"
done
chown root:dovecot /etc/dovecot/dovecot-sql*.conf.ext
chmod 640 /etc/dovecot/dovecot-sql*.conf.ext

cat > "$DC" <<CONF
# Written by Postcoral (scripts/setup.sh)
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
ssl_cert = <${CERT}
ssl_key = <${KEY}
ssl_min_protocol = TLSv1.2
ssl_cipher_list = HIGH:!aNULL:!MD5:!DH

auth_mechanisms = plain login
disable_plaintext_auth = yes
auth_failure_delay = 3 secs

passdb {
  driver = sql
  args = /etc/dovecot/dovecot-sql.conf.ext
}
${APP_PASSDBS}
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
  sieve_before = /var/lib/postcoral/sieve/before.d/
}
CONF
}

write_dovecot24() {
  local auth=/etc/dovecot/postcoral-auth.conf open="NOT EXISTS (SELECT 1 FROM mail_domains d WHERE d.id = u.domain_id AND d.suspended)" n
  # The database password is kept apart from the main file
  cat > "$auth" <<CONF
sql_driver = pgsql
pgsql 127.0.0.1 {
  parameters {
    dbname = postcoral
    user = postcoral
    password = ${DB_PASS}
  }
}

# Real password: refused from outside when the mailbox is set to "app passwords only"
passdb sql {
  passdb_default_password_scheme = SHA512-CRYPT
  query = SELECT u.email AS user, u.password_hash AS password FROM mail_users u WHERE u.email = '%{user}' AND u.active = TRUE AND ${open} AND (u.app_only = FALSE OR '%{remote_ip}' IN ('127.0.0.1','::1'))
}
CONF
  for n in 0 1 2 3 4; do
    cat >> "$auth" <<CONF
passdb app${n} {
  driver = sql
  passdb_default_password_scheme = SHA512-CRYPT
  passdb_sql_query = SELECT u.email AS user, p.password_hash AS password FROM mail_users u JOIN mail_app_passwords p ON p.email = u.email WHERE u.email = '%{user}' AND u.active = TRUE AND ${open} ORDER BY p.id OFFSET ${n} LIMIT 1
}
CONF
  done
  cat >> "$auth" <<CONF
userdb sql {
  query = SELECT '/var/vmail/' || split_part(email, '@', 2) || '/' || split_part(email, '@', 1) AS home, 5000 AS uid, 5000 AS gid, quota_mb::text || 'M' AS quota_storage_size FROM mail_users WHERE email = '%{user}' AND active = TRUE
  iterate_query = SELECT email AS user FROM mail_users WHERE active = TRUE
}
CONF
  chown root:dovecot "$auth"
  chmod 640 "$auth"

  cat > "$DC" <<CONF
dovecot_config_version = 2.4.0
dovecot_storage_version = 2.4.0
# Written by Postcoral (scripts/setup.sh)
protocols = imap lmtp sieve
listen = *, ::

mail_driver = maildir
mail_home = /var/vmail/%{user | domain}/%{user | username}
mail_path = %{home}/Maildir
mail_uid = vmail
mail_gid = vmail
first_valid_uid = 5000
last_valid_uid = 5000
mail_privileged_group = vmail
mail_plugins {
  quota = yes
}

ssl = required
ssl_server_cert_file = ${CERT}
ssl_server_key_file = ${KEY}
ssl_min_protocol = TLSv1.2
ssl_cipher_list = HIGH:!aNULL:!MD5:!DH

auth_mechanisms = plain login
auth_allow_cleartext = no
auth_failure_delay = 3 secs

!include ${auth}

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
  mail_plugins {
    imap_quota = yes
  }
}

protocol lmtp {
  postmaster_address = postmaster@${PRIMARY_DOMAIN}
  mail_plugins {
    sieve = yes
  }
}

quota "User quota" {
}

sieve_script before {
  type = before
  driver = file
  path = /var/lib/postcoral/sieve/before.d/
}
sieve_script personal {
  type = personal
  driver = file
  path = ~/sieve
  active_path = ~/.dovecot.sieve
}
CONF
}

if pc_dovecot24; then write_dovecot24; else write_dovecot23; fi
if ! doveconf -n >/dev/null; then
  [[ -f "$DC.pc-bak" ]] && cp "$DC.pc-bak" "$DC"
  die "Dovecot rejected the new configuration; the old one was restored"
fi
mkdir -p /var/spool/postfix/private
chown postfix:postfix /var/spool/postfix/private

mkdir -p /var/lib/postcoral/sieve/before.d /var/lib/postcoral/antispam
chmod 755 /var/lib/postcoral /var/lib/postcoral/sieve /var/lib/postcoral/sieve/before.d /var/lib/postcoral/antispam
cat > /var/lib/postcoral/sieve/before.d/10-spam.sieve <<'SIEVE'
require ["fileinto", "mailbox"];
if header :is "X-Spam" "Yes" {
    fileinto :create "Junk";
    stop;
}
SIEVE
sievec /var/lib/postcoral/sieve/before.d/10-spam.sieve

# ---------------------------------------------------------------- Rspamd
step "[7/10] Spam filter and sending limit (Rspamd)"
mkdir -p /etc/rspamd/local.d
cat > /etc/rspamd/local.d/worker-proxy.inc <<'CONF'
bind_socket = "127.0.0.1:11332";
milter = yes;
timeout = 120s;
upstream "local" {
  default = yes;
  self_scan = yes;
}
CONF
echo 'servers = "127.0.0.1";' > /etc/rspamd/local.d/redis.conf
echo 'enabled = false;' > /etc/rspamd/local.d/dkim_signing.conf
echo 'enabled = false;' > /etc/rspamd/local.d/arc.conf
echo 'enabled = false;' > /etc/rspamd/local.d/greylist.conf
cat > /etc/rspamd/local.d/multimap.conf <<'CONF'
POSTCORAL_ALLOW_EMAIL {
  type = "from";
  map = "/var/lib/postcoral/antispam/allow_emails.map";
  score = -12.0;
}
POSTCORAL_ALLOW_DOMAIN {
  type = "from";
  filter = "email:domain";
  map = "/var/lib/postcoral/antispam/allow_domains.map";
  score = -12.0;
}
CONF
touch /var/lib/postcoral/antispam/allow_emails.map /var/lib/postcoral/antispam/allow_domains.map

# ---------------------------------------------------------------- Postfix
step "[8/10] Postfix (SMTP)"
write_map() { # <file> <query>
  cat > "$1" <<CONF
user = postcoral
password = ${DB_PASS}
hosts = 127.0.0.1
dbname = postcoral
query = $2
CONF
  chown root:postfix "$1"
  chmod 640 "$1"
}
write_map /etc/postfix/pgsql-virtual-domains.cf "SELECT 1 FROM mail_domains WHERE name = '%s' AND active = TRUE"
write_map /etc/postfix/pgsql-virtual-mailboxes.cf "SELECT 1 FROM mail_users WHERE email = '%s' AND active = TRUE"
write_map /etc/postfix/pgsql-virtual-aliases.cf "SELECT destination FROM mail_aliases WHERE source = '%s' AND active = TRUE"
write_map /etc/postfix/pgsql-sender-logins.cf "SELECT email FROM mail_users WHERE email = '%s' AND active = TRUE UNION SELECT destination FROM mail_aliases WHERE source = '%s' AND active = TRUE"
write_map /etc/postfix/pgsql-sender-transport.cf "SELECT 'smtp-ip' || i.id || ':' FROM mail_domains d JOIN panel_users u ON u.id = d.owner_id JOIN mail_ips i ON i.owner_id IN (d.owner_id, u.parent_id) AND i.kind = 'dedicated' AND i.active = TRUE WHERE ('%s' = d.name OR '%s' LIKE '%%@' || d.name) ORDER BY (i.owner_id = d.owner_id) DESC, random() LIMIT 1"
touch /etc/postfix/sender_access
postmap /etc/postfix/sender_access
DBTYPE=$(postconf -h default_database_type 2>/dev/null || true)
DBTYPE="${DBTYPE:-hash}"
# Daily sending limit of the hosting packages (cli/policy.php)
postconf -M "pc-policy/unix=pc-policy unix - n n - 0 spawn user=${WEB} argv=/usr/bin/php ${BASE}/cli/policy.php"
postconf -e "pc-policy_time_limit = 3600" "smtpd_policy_service_default_action = DUNNO"
LIMIT_CHECK="check_policy_service unix:private/pc-policy"

PF_CERT=$(postconf -h smtpd_tls_cert_file 2>/dev/null || true)
PF_KEY=$(postconf -h smtpd_tls_key_file 2>/dev/null || true)
if [[ "$PF_CERT" != /etc/letsencrypt/* && "$PF_CERT" != "$BASE"/ssl/* ]]; then PF_CERT="$SELF_CRT"; PF_KEY="$SELF_KEY"; fi

postconf -e "myhostname = ${MAIL_HOST}" \
  "mydomain = ${PRIMARY_DOMAIN}" \
  'myorigin = $mydomain' \
  "mydestination = localhost" \
  "inet_interfaces = all" \
  "inet_protocols = all" \
  "message_size_limit = 52428800" \
  "mailbox_size_limit = 0" \
  "virtual_transport = lmtp:unix:private/dovecot-lmtp" \
  "virtual_mailbox_domains = pgsql:/etc/postfix/pgsql-virtual-domains.cf" \
  "virtual_mailbox_maps = pgsql:/etc/postfix/pgsql-virtual-mailboxes.cf" \
  "virtual_alias_maps = pgsql:/etc/postfix/pgsql-virtual-aliases.cf" \
  "smtpd_sender_login_maps = pgsql:/etc/postfix/pgsql-sender-logins.cf" \
  "sender_dependent_default_transport_maps = pgsql:/etc/postfix/pgsql-sender-transport.cf" \
  "smtpd_tls_cert_file = ${PF_CERT}" \
  "smtpd_tls_key_file = ${PF_KEY}" \
  "smtpd_tls_security_level = may" \
  "smtp_tls_security_level = may" \
  "smtpd_tls_protocols = !SSLv2, !SSLv3, !TLSv1, !TLSv1.1" \
  "smtpd_sasl_type = dovecot" \
  "smtpd_sasl_path = private/auth" \
  "smtpd_sasl_auth_enable = yes" \
  "disable_vrfy_command = yes" \
  "smtpd_relay_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination" \
  "smtpd_recipient_restrictions = ${LIMIT_CHECK}, permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination, check_sender_access ${DBTYPE}:/etc/postfix/sender_access" \
  "milter_protocol = 6" \
  "milter_default_action = accept" \
  "smtpd_milters = inet:127.0.0.1:11332, inet:127.0.0.1:8891" \
  "non_smtpd_milters = inet:127.0.0.1:8891"

# SRS (Sender Rewriting Scheme): lets forwarded/alias mail pass SPF at the
# receiving side, by rewriting the envelope sender to this server's own
# domain. Non-fatal: if the package or the service is not available, the
# mail server still works, just without this extra feature for forwards.
step "Setting up sender rewriting (SRS) for forwarded mail"
if [[ "$PC_FAMILY" == el ]]; then
  dnf install -y -q postsrsd || echo "WARNING: postsrsd is not available; forwarded mail may be rejected by Gmail/Yahoo as unauthenticated."
else
  wait_for_apt_lock
  apt-get install -y -qq postsrsd || echo "WARNING: postsrsd is not available; forwarded mail may be rejected by Gmail/Yahoo as unauthenticated."
fi
if [[ -f /etc/default/postsrsd ]]; then
  if grep -q '^SRS_DOMAIN=' /etc/default/postsrsd; then
    sed -i "s/^SRS_DOMAIN=.*/SRS_DOMAIN=${MAIL_HOST}/" /etc/default/postsrsd
  else
    echo "SRS_DOMAIN=${MAIL_HOST}" >> /etc/default/postsrsd
  fi
  grep -q '^SRS_EXCLUDE_DOMAINS=' /etc/default/postsrsd || echo "SRS_EXCLUDE_DOMAINS=" >> /etc/default/postsrsd
  systemctl enable --now postsrsd >/dev/null 2>&1 || systemctl restart postsrsd >/dev/null 2>&1 || true
  SRS_OK=no
  for _ in 1 2 3 4 5; do
    if (exec 3<>/dev/tcp/127.0.0.1/10001) 2>/dev/null; then exec 3<&- 3>&-; SRS_OK=yes; break; fi
    sleep 1
  done
  if [[ "$SRS_OK" == yes ]]; then
    postconf -e \
      "sender_canonical_maps = tcp:localhost:10001" \
      "sender_canonical_classes = envelope_sender" \
      "recipient_canonical_maps = tcp:localhost:10002" \
      "recipient_canonical_classes = envelope_recipient,header_recipient"
  else
    echo "WARNING: postsrsd did not start; skipping sender rewriting. Forwarded mail to Gmail/Yahoo may be rejected. Run 'systemctl status postsrsd' to see why."
  fi
else
  echo "WARNING: postsrsd was not installed; skipping sender rewriting."
fi

SENDER_RULE="permit_sasl_authenticated"
[[ "$STRICT_SENDER" == "yes" ]] && SENDER_RULE="reject_sender_login_mismatch"
postconf -M "submission/inet=submission inet n - n - - smtpd"
postconf -P "submission/inet/syslog_name=postfix/submission" \
  "submission/inet/smtpd_tls_security_level=encrypt" \
  "submission/inet/smtpd_sasl_auth_enable=yes" \
  "submission/inet/smtpd_sender_restrictions=${SENDER_RULE}" \
  "submission/inet/smtpd_relay_restrictions=permit_sasl_authenticated,reject" \
  "submission/inet/smtpd_recipient_restrictions=check_policy_service,unix:private/pc-policy,permit_sasl_authenticated,reject"
postconf -M "smtps/inet=smtps inet n - n - - smtpd"
postconf -P "smtps/inet/syslog_name=postfix/smtps" \
  "smtps/inet/smtpd_tls_wrappermode=yes" \
  "smtps/inet/smtpd_sasl_auth_enable=yes" \
  "smtps/inet/smtpd_sender_restrictions=${SENDER_RULE}" \
  "smtps/inet/smtpd_relay_restrictions=permit_sasl_authenticated,reject" \
  "smtps/inet/smtpd_recipient_restrictions=check_policy_service,unix:private/pc-policy,permit_sasl_authenticated,reject"

# ---------------------------------------------------------------- SOGo
step "[9/10] SOGo configuration and login protection"
APP_NAME=$(su - postgres -c "psql -tAd postcoral -c \"SELECT value FROM panel_settings WHERE key='app_name'\"" | tr -dc 'A-Za-z0-9 ._-' || true)
APP_NAME="${APP_NAME:-Postcoral}"
PW_MIN=$(su - postgres -c "psql -tAd postcoral -c \"SELECT value FROM panel_settings WHERE key='password_min'\"" | tr -dc '0-9' || true)
PW_MIN="${PW_MIN:-10}"
TZ_NAME=$(timedatectl show -p Timezone --value 2>/dev/null || true)
TZ_NAME="${TZ_NAME:-UTC}"
SDB="postgresql://sogo:${SOGO_DB_PASS}@127.0.0.1:5432"
mkdir -p /etc/sogo /var/log/sogo
[[ -f /etc/sogo/sogo.conf && ! -f /etc/sogo/sogo.conf.orig ]] && cp /etc/sogo/sogo.conf /etc/sogo/sogo.conf.orig
cat > /etc/sogo/sogo.conf <<CONF
{
  /* Written by Postcoral (scripts/setup.sh) */
  SOGoProfileURL = "${SDB}/sogo/sogo_user_profile";
  OCSFolderInfoURL = "${SDB}/sogo/sogo_folder_info";
  OCSSessionsFolderURL = "${SDB}/sogo/sogo_sessions_folder";
  OCSEMailAlarmsFolderURL = "${SDB}/sogo/sogo_alarms_folder";
  OCSStoreURL = "${SDB}/sogo/sogo_store";
  OCSAclURL = "${SDB}/sogo/sogo_acl";
  OCSCacheFolderURL = "${SDB}/sogo/sogo_cache_folder";

  SOGoUserSources = (
    {
      type = sql;
      id = postcoral;
      viewURL = "${SDB}/postcoral/sogo_users";
      canAuthenticate = YES;
      isAddressBook = NO;
      userPasswordAlgorithm = sha512-crypt;
      prependPasswordScheme = YES;
      userPasswordPolicy = (
        { label = "At least ${PW_MIN} characters"; regex = ".{${PW_MIN},}"; },
        { label = "At least one letter"; regex = "[A-Za-z]"; },
        { label = "At least one number"; regex = "[0-9]"; }
      );
    }
  );

  SOGoPageTitle = "${APP_NAME} Webmail";
  SOGoTimeZone = "${TZ_NAME}";
  SOGoLanguage = English;
  SOGoDraftsFolderName = Drafts;
  SOGoSentFolderName = Sent;
  SOGoTrashFolderName = Trash;
  SOGoJunkFolderName = Junk;

  SOGoIMAPServer = "imap://127.0.0.1:143/?tls=YES&tlsVerifyMode=allowInsecureLocalhost";
  SOGoMailingMechanism = smtp;
  SOGoSMTPServer = "smtp://127.0.0.1:587/?tls=YES&tlsVerifyMode=allowInsecureLocalhost";
  SOGoSMTPAuthenticationType = PLAIN;
  SOGoSieveServer = "sieve://127.0.0.1:4190/?tls=YES&tlsVerifyMode=allowInsecureLocalhost";
  SOGoSieveScriptsEnabled = YES;
  SOGoVacationEnabled = YES;
  SOGoForwardEnabled = YES;
  SOGoPasswordChangeEnabled = YES;
  SOGoMaximumFailedLoginCount = 5;
  SOGoMaximumFailedLoginInterval = 300;
  SOGoFailedLoginBlockInterval = 900;

  SOGoMemcachedHost = "127.0.0.1";
  WOPort = "127.0.0.1:20000";
  WOLogFile = "/var/log/sogo/sogo.log";
  WOWorkersCount = 5;
}
CONF
chown root:sogo /etc/sogo/sogo.conf
chmod 640 /etc/sogo/sogo.conf
touch /var/log/sogo/sogo.log
chown sogo:sogo /var/log/sogo /var/log/sogo/sogo.log

cat > /etc/fail2ban/jail.d/postcoral.local <<'CONF'
[DEFAULT]
backend = systemd
bantime.increment = true
bantime.maxtime = 1w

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

[sogo-auth]
enabled = true
backend = auto
port = http,https
logpath = /var/log/sogo/sogo.log
maxretry = 5
bantime = 3600
CONF
if [[ "$PC_FAMILY" == el ]] && ! systemctl is-active --quiet firewalld; then
  sed -i 's/^bantime\.maxtime = 1w$/bantime.maxtime = 1w\nbanaction = nftables-multiport/' /etc/fail2ban/jail.d/postcoral.local
fi
if command -v firewall-cmd &>/dev/null && systemctl is-active --quiet firewalld; then
  for p in 25 53 80 443 465 587 143 993 4190; do firewall-cmd -q --permanent --add-port="$p/tcp" || true; done
  firewall-cmd -q --permanent --add-port=53/udp || true
  firewall-cmd -q --reload || true
fi

if command -v ufw &>/dev/null && ufw status | grep -q "Status: active"; then
  for p in 25 53 80 443 465 587 143 993 4190; do ufw allow "$p" >/dev/null || true; done
fi

# ---------------------------------------------------------------- permissions
step "[10/10] Permissions, services and HTTPS"
chown root:root "$BASE" "$BASE/scripts" "$BASE/cli" "$BASE/sql" "$BASE/backups" "$BASE/ssl" "$BASE/ssl/custom"
chmod 755 "$BASE" "$BASE/cli" "$BASE/backups" "$BASE/ssl" "$BASE/ssl/custom"
chown root:root "$BASE"/scripts/*.sh "$BASE"/cli/*.php "$BASE"/sql/*.sql
chmod 750 "$BASE"/scripts "$BASE"/scripts/*.sh
chmod 644 "$BASE"/cli/*.php "$BASE"/sql/*.sql
# The web server may read the panel but not change it; only uploads are writable
chown -R "root:${WEB}" "$BASE/panel"
find "$BASE/panel" -type d -exec chmod 750 {} +
find "$BASE/panel" -type f -exec chmod 640 {} +
chown -R "${WEB}:${WEB}" "$BASE/panel/uploads"
chmod 755 "$BASE/panel/uploads"
find "$BASE/panel/uploads" -type f -exec chmod 644 {} +
# Backups are private to root and the panel
chown "root:${WEB}" "$BASE/backups/full" "$BASE/backups/user"
chmod 750 "$BASE/backups/full" "$BASE/backups/user"
find "$BASE/backups/full" -maxdepth 1 -type f -name 'postcoral_*.tar' -exec chown "root:${WEB}" {} + -exec chmod 640 {} +
find "$BASE/backups/user" -maxdepth 1 -type f -name 'user_*.tar' -exec chown "root:${WEB}" {} + -exec chmod 640 {} +

SUDO_TMP=$(mktemp)
S="$BASE/scripts"
cat > "$SUDO_TMP" <<SUDO
${WEB} ALL=(root) NOPASSWD: ${S}/backup.sh, ${S}/restore.sh, ${S}/backup-user.sh, ${S}/restore-user.sh, ${S}/apply-ssl.sh, ${S}/dkim-manager.sh, ${S}/sync-antispam.sh, ${S}/sync-mail.sh, ${S}/service-ctl.sh, ${S}/web-config.sh
${WEB} ALL=(vmail) NOPASSWD: /usr/bin/php ${BASE}/cli/mailbox.php *
SUDO
visudo -cf "$SUDO_TMP" >/dev/null || die "sudoers check failed"
install -m 440 -o root -g root "$SUDO_TMP" /etc/sudoers.d/postcoral

cat > /etc/cron.d/postcoral <<CRON
* * * * * root /usr/bin/php ${BASE}/cli/worker.php events >/dev/null 2>&1
* * * * * root /usr/bin/php ${BASE}/cli/worker.php watch >/dev/null 2>&1
* * * * * root /usr/bin/php ${BASE}/cli/worker.php migrate >/dev/null 2>&1
5 0 * * * root ${BASE}/scripts/sync-mail.sh >/dev/null 2>&1
0 3 * * * root ${BASE}/scripts/backup.sh >> /var/log/postcoral-backup.log 2>&1
CRON
chmod 644 /etc/cron.d/postcoral
[[ -f /etc/cron.d/postcoral-backup ]] && unlink /etc/cron.d/postcoral-backup

mkdir -p /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/postcoral-reload.sh <<'HOOK'
#!/usr/bin/env bash
systemctl reload postfix dovecot nginx 2>/dev/null || true
HOOK
chmod 755 /etc/letsencrypt/renewal-hooks/deploy/postcoral-reload.sh

PHP_SVC=$(pc_php_unit)
# The panel's helper scripts (run through sudo) must be able to update these folders
# even where the PHP service is started with a read-only /etc
mkdir -p "/etc/systemd/system/${PHP_SVC}.service.d"
printf '[Service]\nReadWritePaths=-/etc/postfix -/etc/dovecot -/etc/nginx -/etc/opendkim -/etc/rspamd -/etc/letsencrypt -/var/lib/postcoral -/var/lib/letsencrypt -/var/log\n' > "/etc/systemd/system/${PHP_SVC}.service.d/postcoral.conf"
systemctl daemon-reload
for name in "$PHP_SVC" redis-server memcached rspamd opendkim pdns dovecot postfix sogo fail2ban cron nginx; do
  svc=$(pc_unit "$name")
  systemctl enable "$svc" >/dev/null 2>&1 || true
  systemctl restart "$svc" || echo "WARNING: ${svc} did not start. Check: journalctl -u ${svc}"
done
# Certificate renewal is not switched on by itself on every system
systemctl enable --now certbot-renew.timer >/dev/null 2>&1 || true

ADMIN_EMAIL=$(sed -n 's/^ADMIN_EMAIL=//p' "$BASE/web.env" 2>/dev/null | head -n 1 || true)
[[ -n "$ADMIN_EMAIL" ]] || ADMIN_EMAIL=$(su - postgres -c "psql -tAd postcoral -c \"SELECT email FROM panel_users WHERE username='admin'\"" | head -n 1 || true)
cat > "$BASE/web.env" <<WEBENV
MAIL_HOST=${MAIL_HOST}
WEBMAIL_HOST=${WEBMAIL_HOST}
ADMIN_EMAIL=${ADMIN_EMAIL}
PHP_SOCK=$(pc_php_socket)
PRIMARY_DOMAIN=${PRIMARY_DOMAIN}
WEBENV
chmod 644 "$BASE/web.env"

"$BASE/scripts/web-config.sh" issue
"$BASE/scripts/sync-antispam.sh" >/dev/null || echo "WARNING: spam rules were not synced"
"$BASE/scripts/sync-mail.sh" >/dev/null || echo "WARNING: auto reply rules were not synced"
touch "$BASE/.installed"
