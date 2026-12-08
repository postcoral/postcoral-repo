#!/usr/bin/env bash
set -euo pipefail

ROOT="/opt/postcoral/backups/full"
TS=$(date +"%Y-%m-%d_%H-%M-%S")
DEST="${ROOT}/${TS}"
mkdir -p "$DEST"

# 1. Native PostgreSQL dumps (postcoral, pdns, roundcube)
for db in postcoral pdns roundcube; do
  su - postgres -c "pg_dump -Fc ${db}" > "$DEST/${db}.dump"
done

# 2. Maildir, OpenDKIM keys, SSL, Panel branding uploads & Mail configs
TAR_ITEMS=()
for p in /var/vmail /etc/opendkim/keys /opt/postcoral/ssl /opt/postcoral/panel/uploads /etc/postfix/pgsql-virtual-domains.cf /etc/postfix/pgsql-virtual-mailboxes.cf /etc/postfix/pgsql-virtual-aliases.cf /etc/dovecot/dovecot.conf /etc/dovecot/dovecot-sql.conf.ext; do
  [[ -e "$p" ]] && TAR_ITEMS+=("$p")
done

tar --zstd -cpf "$DEST/files.tar.zst" "${TAR_ITEMS[@]}" 2>/dev/null || tar -czpf "$DEST/files.tar.gz" "${TAR_ITEMS[@]}"

# 3. Bundle into single downloadable archive
tar -cf "${ROOT}/postcoral_${TS}.tar" -C "$DEST" .
rm -rf "$DEST"

# 4. Retain last 14 days
find "$ROOT" -name "postcoral_*.tar" -mtime +14 -delete
echo "OK:${ROOT}/postcoral_${TS}.tar"
