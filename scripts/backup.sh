#!/usr/bin/env bash
set -euo pipefail

ROOT="/opt/postcoral/backups/full"
TS=$(date +"%Y-%m-%d_%H-%M-%S")
DEST="${ROOT}/${TS}"
mkdir -p "$DEST"

# 1. Data store FIRST (PostgreSQL: Mail Engine, PowerDNS, Roundcube, Panel)
for db in mailcore pdns roundcube panel; do
  docker exec postcoral-db pg_dump -U postgres -Fc "$db" > "$DEST/${db}.dump"
done

# 2. Blob store, configs, branding uploads, SSL & docker-compose SECOND
tar --zstd -cf "$DEST/data.tar.zst" -C /opt/postcoral config data/mailcore panel/uploads ssl docker-compose.yml

# 3. Single downloadable archive
tar -cf "${ROOT}/postcoral_${TS}.tar" -C "$DEST" .
rm -rf "$DEST"

# 4. Retain last 14 days
find "$ROOT" -name "postcoral_*.tar" -mtime +14 -delete
echo "OK:${ROOT}/postcoral_${TS}.tar"
