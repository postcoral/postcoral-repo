#!/usr/bin/env bash
set -euo pipefail

DOMAIN="${1:?Domain required}"
FULLCHAIN_SRC="${2:?Fullchain path required}"
PRIVKEY_SRC="${3:?Private key path required}"
MODE="${4:---mail-only}"

DEST="/opt/postcoral/ssl/custom"
mkdir -p "$DEST"

openssl x509 -in "$FULLCHAIN_SRC" -noout >/dev/null
openssl pkey -in "$PRIVKEY_SRC" -noout >/dev/null

install -m 644 "$FULLCHAIN_SRC" "${DEST}/${DOMAIN}.fullchain.pem"
install -m 600 "$PRIVKEY_SRC"   "${DEST}/${DOMAIN}.privkey.pem"

if [[ "$MODE" == "--nginx" ]]; then
  mkdir -p /etc/nginx/snippets
  cat > /etc/nginx/snippets/postcoral-custom-ssl.conf <<EOF
ssl_certificate ${DEST}/${DOMAIN}.fullchain.pem;
ssl_certificate_key ${DEST}/${DOMAIN}.privkey.pem;
EOF
  nginx -t && systemctl reload nginx
  echo "Applied to Postcoral Mail Engine SNI & Nginx"
else
  echo "Saved to ${DEST} for Postcoral Mail Engine SNI"
fi
