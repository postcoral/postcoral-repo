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

FULLCHAIN_DST="${DEST}/${DOMAIN}.fullchain.pem"
PRIVKEY_DST="${DEST}/${DOMAIN}.privkey.pem"

install -m 644 "$FULLCHAIN_SRC" "$FULLCHAIN_DST"
install -m 600 "$PRIVKEY_SRC"   "$PRIVKEY_DST"

# Update Postfix & Dovecot TLS certificates
postconf -e "smtpd_tls_cert_file = ${FULLCHAIN_DST}"
postconf -e "smtpd_tls_key_file = ${PRIVKEY_DST}"
systemctl reload postfix

sed -i "s|^ssl_cert = .*|ssl_cert = <${FULLCHAIN_DST}|" /etc/dovecot/dovecot.conf
sed -i "s|^ssl_key = .*|ssl_key = <${PRIVKEY_DST}|" /etc/dovecot/dovecot.conf
systemctl reload dovecot

if [[ "$MODE" == "--nginx" ]]; then
  mkdir -p /etc/nginx/snippets
  cat > /etc/nginx/snippets/postcoral-custom-ssl.conf <<EOF
ssl_certificate ${FULLCHAIN_DST};
ssl_certificate_key ${PRIVKEY_DST};
EOF
  nginx -t && systemctl reload nginx
  echo "Applied to Postfix, Dovecot & Nginx"
else
  echo "Applied to Postfix & Dovecot"
fi
