#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"
umask 077

ROOT="/opt/postcoral/backups/full"
TS=$(date +"%Y-%m-%d_%H-%M-%S")
mkdir -p "$ROOT"
DEST=$(mktemp -d "${ROOT}/.work-XXXXXX")
trap 'rm -rf "${DEST:?}"' EXIT

# 1. PostgreSQL dumps
for db in postcoral pdns sogo roundcube nextcloud; do
  if su - postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='${db}'\"" | grep -q 1; then
    su - postgres -c "pg_dump -Fc ${db}" > "$DEST/${db}.dump"
  fi
done

# 2. Mail, DKIM keys, certificates, uploads and mail configs
TAR_ITEMS=()
for p in /var/vmail /etc/opendkim/keys /opt/postcoral/ssl /opt/postcoral/panel/uploads /etc/postfix/pgsql-virtual-domains.cf /etc/postfix/pgsql-virtual-mailboxes.cf /etc/postfix/pgsql-virtual-aliases.cf /etc/default/postsrsd /etc/postsrsd.secret /etc/dovecot/dovecot.conf /etc/dovecot/dovecot-sql.conf.ext /etc/dovecot/postcoral-auth.conf /etc/sogo/sogo.conf /var/lib/nextcloud-data /var/www/nextcloud/config; do
  [[ -e "$p" ]] && TAR_ITEMS+=("$p")
done
if command -v zstd >/dev/null; then COMPRESS=--zstd; FILES="files.tar.zst"; else COMPRESS=--gzip; FILES="files.tar.gz"; fi
RC=0
tar "$COMPRESS" --warning=no-file-changed --warning=no-file-removed -cpf "$DEST/$FILES" "${TAR_ITEMS[@]}" || RC=$?
# Code 1 only means some mail changed while it was being copied, which is normal on a live server
(( RC <= 1 )) || { echo "ERROR: could not archive the mail files" >&2; exit 1; }

# 3. One downloadable archive, readable by root and the panel only
OUT="${ROOT}/postcoral_${TS}.tar"
tar -cf "$OUT" -C "$DEST" .
chown "root:${WEB_USER}" "$OUT"
chmod 640 "$OUT"

# 4. Keep only the admin's chosen number of most-recent backups (default 14)
KEEP=$(su - postgres -c "psql -tAd postcoral -c \"SELECT value FROM panel_settings WHERE key='backup_keep'\"" 2>/dev/null | tr -dc '0-9' || true)
case "$KEEP" in 1|3|7|14) ;; *) KEEP=14 ;; esac
mapfile -t OLD < <(find "$ROOT" -maxdepth 1 -name "postcoral_*.tar" -printf '%T@ %p\n' | sort -rn | awk '{print $2}' | tail -n "+$((KEEP + 1))")
if ((${#OLD[@]})); then rm -f -- "${OLD[@]}"; fi
echo "OK:${OUT}"
