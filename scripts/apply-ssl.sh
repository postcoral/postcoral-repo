#!/usr/bin/env bash
set -euo pipefail

DOMAIN="${1:?Domain required}"
FULLCHAIN_SRC="${2:?Fullchain path required}"
PRIVKEY_SRC="${3:?Private key path required}"
MODE="${4:---mail-only}"

[[ "$DOMAIN" =~ ^[a-z0-9][a-z0-9.-]*$ && "$DOMAIN" != *..* ]] || { echo "ERROR: Invalid domain"; exit 1; }

DEST="/opt/postcoral/ssl/custom"
mkdir -p "$DEST"
TMP=$(mktemp -d)
trap 'rm -rf "${TMP:?}"' EXIT

# Read the uploaded files with web-user rights, so this script can never be
# tricked into copying a root-only file.
runuser -u www-data -- cat -- "$FULLCHAIN_SRC" > "$TMP/fullchain.pem"
runuser -u www-data -- cat -- "$PRIVKEY_SRC" > "$TMP/privkey.pem"
openssl x509 -in "$TMP/fullchain.pem" -noout >/dev/null
openssl pkey -in "$TMP/privkey.pem" -noout -passin pass: >/dev/null

FULLCHAIN_DST="${DEST}/${DOMAIN}.fullchain.pem"
PRIVKEY_DST="${DEST}/${DOMAIN}.privkey.pem"
install -m 644 "$TMP/fullchain.pem" "$FULLCHAIN_DST"
install -m 600 "$TMP/privkey.pem" "$PRIVKEY_DST"

postconf -e "smtpd_tls_cert_file = ${FULLCHAIN_DST}"
postconf -e "smtpd_tls_key_file = ${PRIVKEY_DST}"
systemctl reload postfix

sed -i "s|^ssl_cert = .*|ssl_cert = <${FULLCHAIN_DST}|" /etc/dovecot/dovecot.conf
sed -i "s|^ssl_key = .*|ssl_key = <${PRIVKEY_DST}|" /etc/dovecot/dovecot.conf
systemctl reload dovecot

WEB_FLAG="/opt/postcoral/ssl/custom/${DOMAIN:?}.web"
if [[ "$MODE" == "--nginx" ]]; then
  touch "$WEB_FLAG"
  /opt/postcoral/scripts/web-config.sh render
  echo "Applied to Postfix, Dovecot & Nginx"
else
  [[ ! -f "$WEB_FLAG" ]] || unlink "$WEB_FLAG"
  echo "Applied to Postfix & Dovecot"
fi
