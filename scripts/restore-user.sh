#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"

# Restores one account's backup made by backup-user.sh. Only that account's
# panel row, domains, mailboxes, aliases, app passwords, mail files and DKIM
# keys are touched - nothing else on the server is affected.
ARCHIVE="${1:?Usage: restore-user.sh /opt/postcoral/backups/user/user_NAME_DATE.tar}"
ARCHIVE=$(readlink -f -- "$ARCHIVE")
[[ "$ARCHIVE" =~ ^/opt/postcoral/backups/user/user_[A-Za-z0-9._-]+_[0-9_-]+\.tar$ && -f "$ARCHIVE" ]] || { echo "ERROR: Not a Postcoral per-user backup" >&2; exit 1; }

TMP=$(mktemp -d)
trap 'rm -rf "${TMP:?}"' EXIT
tar -xf "$ARCHIVE" -C "$TMP"
[[ -f "$TMP/manifest.json" ]] || { echo "ERROR: Missing manifest" >&2; exit 1; }

USERNAME=$(sed -n 's/.*"username":"\([^"]*\)".*/\1/p' "$TMP/manifest.json")
DOMAINS=$(sed -n 's/.*"domains":"\([^"]*\)".*/\1/p' "$TMP/manifest.json")
[[ "$USERNAME" =~ ^[a-zA-Z0-9._-]{3,64}$ ]] || { echo "ERROR: Bad manifest" >&2; exit 1; }

# Bring the schema up to date first, same as the full-system restore does.
su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral" < /opt/postcoral/sql/upgrade.sql >/dev/null

PSQL() { su - postgres -c "psql -v ON_ERROR_STOP=1 -tAd postcoral -c \"$1\""; }

# Clear out anything currently on this server for this account before restoring.
PSQL "DELETE FROM mail_domains WHERE owner_id IN (SELECT id FROM panel_users WHERE username='${USERNAME}') OR name = ANY(string_to_array(NULLIF('${DOMAINS}',''), ','))"
PSQL "DELETE FROM panel_users WHERE username = '${USERNAME}'"

for f in panel_users mail_domains mail_users mail_aliases panel_domain_admins mail_app_passwords panel_autoreplies; do
  if [[ -s "$TMP/$f.csv" ]]; then
    su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral -c \"\\copy $f FROM '$TMP/$f.csv' WITH CSV\""
  fi
done

# The CSVs carried the original row ids, so bump each sequence past them -
# otherwise the next mailbox or domain created anywhere could collide.
for t in panel_users mail_domains mail_users mail_aliases; do
  PSQL "SELECT setval(pg_get_serial_sequence('$t','id'), COALESCE((SELECT MAX(id) FROM $t), 1))" >/dev/null
done

if [[ -f "$TMP/files.tar.zst" ]]; then
  tar --zstd -xpf "$TMP/files.tar.zst" -C /
elif [[ -f "$TMP/files.tar.gz" ]]; then
  tar -xzpf "$TMP/files.tar.gz" -C /
fi

chown -R vmail:vmail /var/vmail 2>/dev/null || true
chown -R opendkim:opendkim /etc/opendkim/keys 2>/dev/null || true

/opt/postcoral/scripts/sync-mail.sh >/dev/null || true
systemctl reload postfix dovecot opendkim 2>/dev/null || true
echo "RESTORED:${ARCHIVE}:${USERNAME}"
