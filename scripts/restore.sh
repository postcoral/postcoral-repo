#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"

ARCHIVE="${1:?Usage: restore.sh /opt/postcoral/backups/full/postcoral_DATE.tar}"
# Only archives made by backup.sh may be restored
ARCHIVE=$(readlink -f -- "$ARCHIVE")
[[ "$ARCHIVE" =~ ^/opt/postcoral/backups/full/postcoral_[0-9_-]+\.tar$ && -f "$ARCHIVE" ]] || { echo "ERROR: Not a Postcoral backup" >&2; exit 1; }

TMP=$(mktemp -d)
trap 'rm -rf "${TMP:?}"' EXIT
tar -xf "$ARCHIVE" -C "$TMP"

systemctl stop postfix dovecot opendkim pdns postsrsd "$SOGO_UNIT" 2>/dev/null || true

for db in postcoral pdns sogo roundcube nextcloud; do
  if [[ -f "${TMP}/${db}.dump" ]]; then
    su - postgres -c "psql -c \"SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='${db}' AND pid <> pg_backend_pid();\"" >/dev/null || true
    su - postgres -c "psql -c \"DROP DATABASE IF EXISTS ${db};\""
    su - postgres -c "psql -c \"CREATE DATABASE ${db} OWNER ${db};\""
    su - postgres -c "pg_restore -d ${db}" < "${TMP}/${db}.dump"
  fi
done

# An older backup may need the newer tables
su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral" < /opt/postcoral/sql/upgrade.sql >/dev/null
su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral" < /opt/postcoral/sql/grants.sql >/dev/null

if [[ -f "${TMP}/files.tar.zst" ]]; then
  tar --zstd -xpf "${TMP}/files.tar.zst" -C /
elif [[ -f "${TMP}/files.tar.gz" ]]; then
  tar -xzpf "${TMP}/files.tar.gz" -C /
fi

chown -R vmail:vmail /var/vmail 2>/dev/null || true
chown -R opendkim:opendkim /etc/opendkim/keys 2>/dev/null || true

systemctl start pdns opendkim dovecot postsrsd postfix "$SOGO_UNIT" nginx || true
/opt/postcoral/scripts/sync-mail.sh >/dev/null || true
echo "RESTORED:${ARCHIVE}"
