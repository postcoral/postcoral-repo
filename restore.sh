#!/usr/bin/env bash
set -euo pipefail

ARCHIVE="${1:?Usage: ./restore.sh /opt/postcoral/backups/full/postcoral_YYYY-MM-DD_HH-MM-SS.tar}"
if [[ ! -f "$ARCHIVE" ]]; then
  echo "ERROR: Archive not found: $ARCHIVE" >&2
  exit 1
fi

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
tar -xf "$ARCHIVE" -C "$TMP"

systemctl stop postfix dovecot opendkim pdns || true

for db in postcoral pdns roundcube; do
  if [[ -f "${TMP}/${db}.dump" ]]; then
    su - postgres -c "psql -c \"SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='${db}' AND pid <> pg_backend_pid();\"" >/dev/null || true
    su - postgres -c "psql -c \"DROP DATABASE IF EXISTS ${db};\""
    su - postgres -c "psql -c \"CREATE DATABASE ${db} OWNER ${db};\""
    su - postgres -c "pg_restore -d ${db}" < "${TMP}/${db}.dump"
  fi
done

if [[ -f "${TMP}/files.tar.zst" ]]; then
  tar --zstd -xpf "${TMP}/files.tar.zst" -C /
elif [[ -f "${TMP}/files.tar.gz" ]]; then
  tar -xzpf "${TMP}/files.tar.gz" -C /
fi

chown -R vmail:vmail /var/vmail 2>/dev/null || true
chown -R opendkim:opendkim /etc/opendkim/keys 2>/dev/null || true

systemctl start pdns opendkim dovecot postfix nginx || true
echo "RESTORED:${ARCHIVE}"
