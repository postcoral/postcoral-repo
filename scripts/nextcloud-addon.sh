#!/usr/bin/env bash
# Optional add-on: Nextcloud with Calendar and Contacts on its own hostname.
# Usage: sudo postcoral-ctl nextcloud cloud.example.com
# Nextcloud runs as its own system user, so it cannot read the Postcoral panel.
set -euo pipefail
umask 022
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"

die() { echo "ERROR: $*" >&2; exit 1; }
step() { echo ""; echo "==> $*"; }

[[ $EUID -eq 0 ]] || die "run as root: sudo postcoral-ctl nextcloud cloud.example.com"
[[ -f /opt/postcoral/web.env ]] || die "Postcoral is not installed here"
HOST=$(echo "${1:-}" | tr '[:upper:]' '[:lower:]')
[[ "$HOST" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]] || die "give a hostname: postcoral-ctl nextcloud cloud.example.com"
conf_get() { sed -n "s/^$1=//p" /opt/postcoral/web.env | head -n 1; }
MAIL_HOST=$(conf_get MAIL_HOST)
WEBMAIL_HOST=$(conf_get WEBMAIL_HOST)
ADMIN_EMAIL=$(conf_get ADMIN_EMAIL)
[[ "$HOST" != "$MAIL_HOST" && "$HOST" != "$WEBMAIL_HOST" ]] || die "use a new hostname, not the panel or webmail one"

NC=/var/www/nextcloud
DATA=/var/lib/nextcloud-data
SOCK=/run/php-nextcloud.sock
ACME=/var/www/postcoral-acme
NGINX_CONF=/etc/nginx/conf.d/postcoral-nextcloud.conf
[[ ! -e "$NC" ]] || die "$NC already exists; Nextcloud seems to be installed"

php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || die "Nextcloud needs PHP 8.2 or newer. This system (${OS_NAME}) has an older PHP. The SOGo calendar keeps working."
if php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then ARCHIVE=latest.tar.bz2; else ARCHIVE=latest-34.tar.bz2; fi

step "[1/5] Packages"
if [[ "$PC_FAMILY" == el ]]; then
  dnf install -y -q bzip2 php-bcmath php-gmp php-process php-pecl-zip php-pecl-apcu
else
  export DEBIAN_FRONTEND=noninteractive
  apt-get install -y -qq bzip2 php-bcmath php-gmp php-zip php-apcu
fi

step "[2/5] Certificate for ${HOST}"
mkdir -p "$ACME/.well-known/acme-challenge"
cat > "$NGINX_CONF" <<NG
server {
    listen 80;
    server_name ${HOST};
    location ^~ /.well-known/acme-challenge/ { root ${ACME}; default_type text/plain; }
    location / { return 404; }
}
NG
nginx -t -q && systemctl reload nginx
if ! certbot certonly --webroot -w "$ACME" --cert-name "$HOST" -d "$HOST" --non-interactive --agree-tos ${ADMIN_EMAIL:+-m "$ADMIN_EMAIL"}; then
  unlink "$NGINX_CONF"
  systemctl reload nginx
  die "no certificate for ${HOST}. Point its DNS A record to this server, then run this command again."
fi

step "[3/5] Download and check Nextcloud"
TMP=$(mktemp -d)
trap 'rm -rf "${TMP:?}"' EXIT
curl -fL --progress-bar "https://download.nextcloud.com/server/releases/${ARCHIVE}" -o "$TMP/${ARCHIVE}"
curl -fsSL "https://download.nextcloud.com/server/releases/${ARCHIVE}.sha256" -o "$TMP/sum"
echo "$(awk '{print $1}' "$TMP/sum" | head -n 1)  $TMP/${ARCHIVE}" | sha256sum -c --quiet - || die "the download does not match its checksum"
tar -xjf "$TMP/${ARCHIVE}" -C /var/www

id -u ncloud >/dev/null 2>&1 || useradd -r -d "$NC" -s /usr/sbin/nologin ncloud
mkdir -p "$DATA" /var/lib/postcoral/nextcloud-session
chown -R ncloud:ncloud "$NC" "$DATA" /var/lib/postcoral/nextcloud-session
chmod 755 "$NC"
chmod 750 "$NC/config" "$DATA" /var/lib/postcoral/nextcloud-session

DB_PASS=$(openssl rand -hex 20)
ADMIN_PASS=$(openssl rand -base64 30 | tr -dc 'A-Za-z0-9' | head -c 18)
su - postgres -c "psql -v ON_ERROR_STOP=1 -q" <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'nextcloud') THEN CREATE ROLE nextcloud LOGIN PASSWORD '${DB_PASS}'; ELSE ALTER ROLE nextcloud WITH LOGIN PASSWORD '${DB_PASS}'; END IF;
END \$\$;
SQL
su - postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='nextcloud'\"" | grep -q 1 || su - postgres -c "createdb -O nextcloud nextcloud"
HBA=$(su - postgres -c "psql -tAc 'SHOW hba_file;'")
if ! grep -Eq '^host[[:space:]]+nextcloud[[:space:]]' "$HBA"; then
  sed -i '1i host nextcloud nextcloud 127.0.0.1/32 md5' "$HBA"
  systemctl reload postgresql
fi

step "[4/5] PHP and web server"
if [[ "$PC_FAMILY" == el ]]; then
  POOL=/etc/php-fpm.d/nextcloud.conf
else
  POOL="/etc/php/$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')/fpm/pool.d/nextcloud.conf"
fi
cat > "$POOL" <<CONF
[nextcloud]
user = ncloud
group = ncloud
listen = ${SOCK}
listen.owner = ${WEB_USER}
listen.group = ${WEB_USER}
listen.mode = 0660
pm = ondemand
pm.max_children = 12
env[PATH] = /usr/local/bin:/usr/bin:/bin
php_admin_value[memory_limit] = 512M
php_admin_value[upload_max_filesize] = 512M
php_admin_value[post_max_size] = 512M
php_admin_value[max_execution_time] = 300
php_admin_value[session.save_path] = /var/lib/postcoral/nextcloud-session
CONF
systemctl restart "$(pc_php_unit)"

cat > "$NGINX_CONF" <<NG
server {
    listen 80;
    server_name ${HOST};
    location ^~ /.well-known/acme-challenge/ { root ${ACME}; default_type text/plain; }
    location / { return 301 https://${HOST}\$request_uri; }
}

server {
    listen 443 ssl;
    server_name ${HOST};
    ssl_certificate     /etc/letsencrypt/live/${HOST}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/${HOST}/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;

    root ${NC};
    index index.php index.html /index.php\$request_uri;
    client_max_body_size 512M;
    server_tokens off;
    include mime.types;
    types { text/javascript mjs; }

    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "no-referrer" always;
    add_header X-Robots-Tag "noindex, nofollow" always;

    location ^~ /.well-known {
        location = /.well-known/carddav { return 301 /remote.php/dav/; }
        location = /.well-known/caldav  { return 301 /remote.php/dav/; }
        location /.well-known/acme-challenge { root ${ACME}; }
        return 301 /index.php\$request_uri;
    }
    location ~ ^/(?:build|tests|config|lib|3rdparty|templates|data)(?:\$|/) { return 404; }
    location ~ ^/(?:\.|autotest|occ|issue|indie|db_|console) { return 404; }

    location ~ \.php(?:\$|/) {
        rewrite ^/(?!index|remote|public|cron|core/ajax/update|status|ocs/v[12]|updater/.+|ocs-provider/.+) /index.php\$request_uri;
        fastcgi_split_path_info ^(.+?\.php)(/.*)\$;
        set \$path_info \$fastcgi_path_info;
        try_files \$fastcgi_script_name =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param PATH_INFO \$path_info;
        fastcgi_param HTTPS on;
        fastcgi_param front_controller_active true;
        fastcgi_pass unix:${SOCK};
        fastcgi_intercept_errors on;
        fastcgi_request_buffering off;
        fastcgi_read_timeout 300;
    }
    location ~ \.(?:css|js|mjs|svg|gif|ico|jpg|png|webp|wasm|map|woff2?|otf)\$ {
        try_files \$uri /index.php\$request_uri;
        access_log off;
    }
    location /remote { return 301 /remote.php\$request_uri; }
    location / { try_files \$uri \$uri/ /index.php\$request_uri; }
}
NG
nginx -t || { unlink "$NGINX_CONF"; die "Nginx rejected the Nextcloud config"; }
systemctl reload nginx

step "[5/5] Setting up Nextcloud, Calendar and Contacts"
occ() { runuser -u ncloud -- php -d apc.enable_cli=1 "$NC/occ" "$@"; }
cd "$NC"
occ maintenance:install --database pgsql --database-host 127.0.0.1 --database-name nextcloud --database-user nextcloud \
  --database-pass "$DB_PASS" --admin-user ncadmin --admin-pass "$ADMIN_PASS" --data-dir "$DATA"
occ config:system:set trusted_domains 1 --value="$HOST"
occ config:system:set overwrite.cli.url --value="https://${HOST}"
occ config:system:set overwriteprotocol --value=https
occ config:system:set memcache.local --value='\OC\Memcache\APCu'
occ app:install calendar || echo "WARNING: install the Calendar app from the Nextcloud app store"
occ app:install contacts || echo "WARNING: install the Contacts app from the Nextcloud app store"

MAIL_LOGIN="no"
if occ app:install user_external; then
  occ config:system:set user_backends 0 class --value='\OCA\UserExternal\IMAP'
  occ config:system:set user_backends 0 arguments 0 --value="$MAIL_HOST"
  occ config:system:set user_backends 0 arguments 1 --value=993 --type=integer
  occ config:system:set user_backends 0 arguments 2 --value=ssl
  MAIL_LOGIN="yes"
fi
occ background:cron
echo "*/5 * * * * ncloud php -f ${NC}/cron.php >/dev/null 2>&1" > /etc/cron.d/postcoral-nextcloud
chmod 644 /etc/cron.d/postcoral-nextcloud

su - postgres -c "psql -v ON_ERROR_STOP=1 -q -d postcoral -c \"INSERT INTO panel_settings (key, value) VALUES ('nextcloud_url', 'https://${HOST}') ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value\""

umask 077
cat > /opt/postcoral/NEXTCLOUD.txt <<TXT
Nextcloud     : https://${HOST}
Administrator : ncadmin
Password      : ${ADMIN_PASS}
TXT
echo ""
cat /opt/postcoral/NEXTCLOUD.txt
if [[ "$MAIL_LOGIN" == yes ]]; then
  echo "Mailbox users can sign in with their email address and mailbox password."
else
  echo "Mailbox sign-in could not be added for this Nextcloud version. Create users in Nextcloud."
fi
echo "Calendar and contacts of SOGo and Nextcloud are separate: they do not sync with each other."
