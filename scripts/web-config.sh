#!/usr/bin/env bash
# Postcoral web setup: writes the Nginx config for the panel and webmail,
# gets Let's Encrypt certificates and forces HTTP -> HTTPS.
# Usage: web-config.sh [issue|render]      (default: issue)
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"

BASE_DIR="/opt/postcoral"
CONF="${BASE_DIR}/web.env"
ACME_ROOT="/var/www/postcoral-acme"
CUSTOM_DIR="${BASE_DIR}/ssl/custom"
LE_LIVE="/etc/letsencrypt/live"
SELF_CRT="${BASE_DIR}/ssl/selfsigned.crt"
SELF_KEY="${BASE_DIR}/ssl/selfsigned.key"
MODE="${1:-issue}"

die() { echo "ERROR: $*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "run as root"
[[ "$MODE" == "issue" || "$MODE" == "render" ]] || die "usage: web-config.sh [issue|render]"
[[ -f "$CONF" ]] || die "$CONF is missing (run update.sh or install.sh first)"

# Values are read as plain text, never executed.
conf_get() { sed -n "s/^$1=//p" "$CONF" | head -n 1; }
MAIL_HOST=$(conf_get MAIL_HOST)
WEBMAIL_HOST=$(conf_get WEBMAIL_HOST)
ADMIN_EMAIL=$(conf_get ADMIN_EMAIL)
PHP_SOCK=$(conf_get PHP_SOCK)

HOST_RE='^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$'
[[ "$MAIL_HOST" =~ $HOST_RE ]] || die "invalid MAIL_HOST in $CONF"
[[ "$WEBMAIL_HOST" =~ $HOST_RE ]] || die "invalid WEBMAIL_HOST in $CONF"
[[ "$MAIL_HOST" != "$WEBMAIL_HOST" ]] || die "panel and webmail need two different hostnames"

if [[ ! -S "$PHP_SOCK" ]]; then
  PHP_SOCK=$(find /run/php /run/php-fpm -name '*.sock' 2>/dev/null | sort -V | tail -n 1 || true)
fi
[[ -n "$PHP_SOCK" ]] || die "PHP-FPM socket not found (is php-fpm running?)"

if [[ -d /etc/nginx/sites-available ]]; then
  NGINX_CONF="/etc/nginx/sites-available/postcoral.conf"
else
  NGINX_CONF="/etc/nginx/conf.d/postcoral.conf"
fi

# ---------------- certificates ----------------
covers() { # <certfile> <host>
  [[ -f "$1" ]] || return 1
  openssl x509 -in "$1" -noout -checkend 0 >/dev/null 2>&1 || return 1
  openssl x509 -in "$1" -noout -checkhost "$2" 2>/dev/null | grep -q "does match certificate"
}

# Sets CERT / KEY for a host. Returns 1 when no trusted certificate exists.
find_cert() { # <host>
  local host="$1" f dom end best=0
  CERT="" KEY=""
  for f in "$CUSTOM_DIR"/*.fullchain.pem; do
    [[ -f "$f" ]] || continue
    dom="${f%.fullchain.pem}"
    [[ -f "${dom}.web" && -f "${dom}.privkey.pem" ]] || continue
    if covers "$f" "$host"; then CERT="$f"; KEY="${dom}.privkey.pem"; return 0; fi
  done
  for f in "$LE_LIVE"/*/fullchain.pem; do
    covers "$f" "$host" || continue
    end=$(date -d "$(openssl x509 -in "$f" -noout -enddate | cut -d= -f2)" +%s 2>/dev/null || echo 1)
    if (( end > best )); then best=$end; CERT="$f"; KEY="$(dirname "$f")/privkey.pem"; fi
  done
  [[ -n "$CERT" ]]
}

# ---------------- webmail login design ----------------
THEME_DIR=/var/lib/postcoral/webmail
THEME_VERSION=$(date +%s)
write_theme() {
  local name
  name=$(su - postgres -c "psql -tAd postcoral -c \"SELECT value FROM panel_settings WHERE key='app_name'\"" 2>/dev/null | tr -dc 'A-Za-z0-9 ._-' | head -c 48 || true)
  mkdir -p "$THEME_DIR"
  chmod 755 /var/lib/postcoral "$THEME_DIR"
  sed "s/@APP_NAME@/${name:-Postcoral}/g" "${BASE_DIR}/panel/webmail/theme.css" > "$THEME_DIR/theme.css"
  chmod 644 "$THEME_DIR/theme.css"
}

# ---------------- nginx blocks ----------------
IPV6=0
[[ -f /proc/net/if_inet6 ]] && IPV6=1

listen() { # <port> [ssl]
  echo "    listen $1${2:+ $2};"
  if (( IPV6 )); then echo "    listen [::]:$1${2:+ $2};"; fi
}

acme_location() {
  cat <<NG
    location ^~ /.well-known/acme-challenge/ {
        root ${ACME_ROOT};
        default_type text/plain;
    }
NG
}

panel_body() {
  cat <<NG
    root ${BASE_DIR}/panel;
    index index.php;
    client_max_body_size 10M;
    server_tokens off;

    location ~ ^/(lib|views|lang|cli)(/|\$) { return 404; }
    location ~ ^/(\.|config\.php|auth\.php|i18n\.php|totp\.php|qr\.php) { return 404; }

    location ^~ /uploads/ {
        location ~ \.php { return 403; }
    }

    # Slows down password guessing
    location = /login.php {
        limit_req zone=pc_login burst=10 nodelay;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_pass unix:${PHP_SOCK};
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        try_files \$uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_read_timeout 600;
        fastcgi_pass unix:${PHP_SOCK};
    }
NG
}

webmail_body() {
  local gnustep="$SOGO_LIB"
  cat <<NG
    client_max_body_size 50M;
    server_tokens off;
    root /var/www/postcoral-acme;

    location = / { return 301 /SOGo/; }
    location = /pc-webmail/theme.css {
        alias ${THEME_DIR}/theme.css;
        expires 1h;
    }
    location = /principals/ { return 301 /SOGo/dav/; }
    location = /.well-known/caldav { return 301 /SOGo/dav/; }
    location = /.well-known/carddav { return 301 /SOGo/dav/; }

    # Postcoral logo on the SOGo login page
    location ~ ^/SOGo(\.woa/WebServerResources|/so/ControlPanel/Products/[^/]+/Resources|/WebServerResources)/img/sogo-full\.svg\$ {
        root ${BASE_DIR}/panel/assets;
        rewrite ^ /postcoral-logo.svg break;
    }
    location ~ ^/SOGo/so/ControlPanel/Products/([^/]*UI)/Resources/(.*\.(jpg|png|gif|css|js))\$ {
        alias ${gnustep}/\$1.SOGo/Resources/\$2;
    }
    location /SOGo.woa/WebServerResources/ { alias ${gnustep}/WebServerResources/; }
    location /SOGo/WebServerResources/ { alias ${gnustep}/WebServerResources/; }

    location /SOGo {
        # Postcoral look for the login page (needs an uncompressed answer from SOGo)
        proxy_set_header Accept-Encoding "";
        sub_filter '</head>' '<link rel="stylesheet" href="/pc-webmail/theme.css?v=${THEME_VERSION}"/></head>';
        sub_filter_once on;
        proxy_pass http://127.0.0.1:20000;
        proxy_redirect http://127.0.0.1:20000 default;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        # Only the real client address, so Fail2Ban cannot be fooled
        proxy_set_header X-Forwarded-For \$remote_addr;
        proxy_set_header x-webobjects-server-protocol HTTP/1.0;
        proxy_set_header x-webobjects-remote-host \$remote_addr;
        proxy_set_header x-webobjects-server-name \$server_name;
        proxy_set_header x-webobjects-server-url \$scheme://\$host;
        proxy_set_header x-webobjects-server-port \$server_port;
        proxy_connect_timeout 90s;
        proxy_send_timeout 90s;
        proxy_read_timeout 90s;
        proxy_buffer_size 8k;
        proxy_buffers 8 32k;
    }
NG
}

site() { # <host> <body-function>
  local host="$1" body="$2"
  if find_cert "$host"; then
    cat <<NG
# ${host}: HTTP always redirects to HTTPS
server {
$(listen 80)
    server_name ${host};
$(acme_location)
    location / {
        return 301 https://${host}\$request_uri;
    }
}

server {
$(listen 443 ssl)
    server_name ${host};
    ssl_certificate     ${CERT};
    ssl_certificate_key ${KEY};
    ssl_protocols       TLSv1.2 TLSv1.3;
    add_header Strict-Transport-Security "max-age=31536000" always;

$($body)
}

NG
  else
    # No trusted certificate yet: keep HTTP usable, no forced redirect
    cat <<NG
# ${host}: waiting for a Let's Encrypt certificate
server {
$(listen 80)
$(listen 443 ssl)
    server_name ${host};
    ssl_certificate     ${SELF_CRT};
    ssl_certificate_key ${SELF_KEY};

$(acme_location)
$($body)
}

NG
  fi
}

apply_nginx() {
  local backup=""
  mkdir -p "$ACME_ROOT/.well-known/acme-challenge"
  chmod -R 755 "$ACME_ROOT"
  if [[ -f "$NGINX_CONF" ]]; then
    backup=$(mktemp)
    cp "$NGINX_CONF" "$backup"
  fi
  {
    echo "# Generated by ${BASE_DIR}/scripts/web-config.sh - edits are overwritten"
    echo 'limit_req_zone $binary_remote_addr zone=pc_login:10m rate=20r/m;'
    site "$MAIL_HOST" panel_body
    site "$WEBMAIL_HOST" webmail_body
  } > "$NGINX_CONF"

  if [[ -d /etc/nginx/sites-enabled ]]; then
    ln -sf "$NGINX_CONF" /etc/nginx/sites-enabled/postcoral.conf
    rm -f /etc/nginx/sites-enabled/default
  fi

  if ! nginx -t; then
    if [[ -n "$backup" ]]; then cp "$backup" "$NGINX_CONF"; rm -f "$backup"; fi
    die "Nginx rejected the new config; the previous one was restored"
  fi
  [[ -n "$backup" ]] && rm -f "$backup"
  systemctl enable --now nginx >/dev/null 2>&1 || true
  systemctl reload nginx
}

issue_missing() {
  local host email_args=()
  if [[ "$ADMIN_EMAIL" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]]; then
    email_args=(-m "$ADMIN_EMAIL")
  else
    email_args=(--register-unsafely-without-email)
  fi
  # One certificate per host, so a DNS problem on one does not block the other
  for host in "$MAIL_HOST" "$WEBMAIL_HOST"; do
    if find_cert "$host"; then continue; fi
    echo "Requesting Let's Encrypt certificate for ${host}..."
    certbot certonly --webroot -w "$ACME_ROOT" --cert-name "$host" -d "$host" \
      --non-interactive --agree-tos --renew-with-new-domains "${email_args[@]}" \
      || echo "WARNING: no certificate for ${host}. Check its DNS A record and port 80."
  done
}

use_cert_for_mail() {
  local current
  find_cert "$MAIL_HOST" || return 0
  current=$(postconf -h smtpd_tls_cert_file 2>/dev/null || true)
  # Do not replace a custom certificate uploaded for the mail services
  [[ "$current" == "$CUSTOM_DIR"/* && "$CERT" != "$CUSTOM_DIR"/* ]] && return 0
  postconf -e "smtpd_tls_cert_file = ${CERT}"
  postconf -e "smtpd_tls_key_file = ${KEY}"
  pc_set_dovecot_cert "$CERT" "$KEY"
  systemctl reload postfix dovecot || true
}

write_theme
apply_nginx
if [[ "$MODE" == "issue" ]]; then
  issue_missing
  apply_nginx
fi
use_cert_for_mail

for h in "$MAIL_HOST" "$WEBMAIL_HOST"; do
  if find_cert "$h"; then
    echo "OK: https://${h} (HTTP redirects to HTTPS)"
  else
    echo "PENDING: ${h} has no certificate yet. After fixing DNS run: postcoral-ctl ssl"
  fi
done
