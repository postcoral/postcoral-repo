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

docker compose -f /opt/postcoral/docker-compose.yml stop mailcore pdns roundcube

for db in mailcore pdns roundcube panel; do
  if [[ -f "${TMP}/${db}.dump" ]]; then
    docker exec -i postcoral-db psql -U postgres -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='${db}' AND pid <> pg_backend_pid();" >/dev/null || true
    docker exec -i postcoral-db psql -U postgres -c "DROP DATABASE IF EXISTS ${db};"
    docker exec -i postcoral-db psql -U postgres -c "CREATE DATABASE ${db} OWNER ${db};"
    docker exec -i postcoral-db pg_restore -U postgres -d "${db}" < "${TMP}/${db}.dump"
  fi
done

rm -rf /opt/postcoral/data/mailcore/*
tar --zstd -xf "${TMP}/data.tar.zst" -C /opt/postcoral

docker compose -f /opt/postcoral/docker-compose.yml up -d
echo "RESTORED:${ARCHIVE}"
