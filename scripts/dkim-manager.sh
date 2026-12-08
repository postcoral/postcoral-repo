#!/usr/bin/env bash
set -euo pipefail

ACTION="${1:-generate}"
DOMAIN="${2:?Domain required}"
SELECTOR="${3:-mail}"

# Strict domain & selector sanitization
if [[ ! "$DOMAIN" =~ ^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])$ ]]; then
  echo "ERROR: Invalid domain" >&2
  exit 1
fi
if [[ ! "$SELECTOR" =~ ^[a-z0-9._-]{1,40}$ ]]; then
  echo "ERROR: Invalid selector" >&2
  exit 1
fi

KEY_BASE="/etc/opendkim/keys"
KEY_DIR="${KEY_BASE}/${DOMAIN}"
KEY_TABLE="/etc/opendkim/KeyTable"
SIGNING_TABLE="/etc/opendkim/SigningTable"

mkdir -p "$KEY_BASE"
touch "$KEY_TABLE" "$SIGNING_TABLE"

if [[ "$ACTION" == "delete" ]]; then
  sed -i "\|\._domainkey\.${DOMAIN} |d" "$KEY_TABLE"
  sed -i "\|\*@${DOMAIN} |d" "$SIGNING_TABLE"
  rm -rf "$KEY_DIR"
  systemctl reload opendkim 2>/dev/null || systemctl restart opendkim 2>/dev/null || true
  echo "DELETED:${DOMAIN}"
  exit 0
fi

mkdir -p "$KEY_DIR"
rm -f "${KEY_DIR}/${SELECTOR}.private" "${KEY_DIR}/${SELECTOR}.txt"
opendkim-genkey -b 2048 -s "$SELECTOR" -d "$DOMAIN" -D "$KEY_DIR"

chown -R opendkim:opendkim "$KEY_BASE"
chmod 750 "$KEY_DIR"
chmod 600 "${KEY_DIR}/${SELECTOR}.private"
chmod 644 "${KEY_DIR}/${SELECTOR}.txt"

# Update KeyTable & SigningTable idempotently
sed -i "\|\._domainkey\.${DOMAIN} |d" "$KEY_TABLE"
sed -i "\|\*@${DOMAIN} |d" "$SIGNING_TABLE"

echo "${SELECTOR}._domainkey.${DOMAIN} ${DOMAIN}:${SELECTOR}:${KEY_DIR}/${SELECTOR}.private" >> "$KEY_TABLE"
echo "*@${DOMAIN} ${SELECTOR}._domainkey.${DOMAIN}" >> "$SIGNING_TABLE"

chown opendkim:opendkim "$KEY_TABLE" "$SIGNING_TABLE"
chmod 640 "$KEY_TABLE" "$SIGNING_TABLE"

systemctl reload opendkim 2>/dev/null || systemctl restart opendkim 2>/dev/null || true

# Extract clean single-line DKIM TXT value: v=DKIM1; h=sha256; k=rsa; p=...
TXT_VAL=$(grep -o '"[^"]*"' "${KEY_DIR}/${SELECTOR}.txt" | tr -d '"' | tr -d '\n' | sed 's/  */ /g')
echo "$TXT_VAL"
