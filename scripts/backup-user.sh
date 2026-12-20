#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"
umask 077

# Backs up one user or reseller account: their panel_users row (and, for a
# reseller, every sub-user), the domains they own, those domains' mailboxes,
# aliases and app passwords, their mail files and DKIM keys. Everyone else on
# the server is untouched and not included. Full-system disaster recovery
# still goes through backup.sh / restore.sh.
USERNAME="${1:?Usage: backup-user.sh <username>}"
[[ "$USERNAME" =~ ^[a-zA-Z0-9._-]{3,64}$ ]] || { echo "ERROR: Invalid username" >&2; exit 1; }

ROOT="/opt/postcoral/backups/user"
TS=$(date +"%Y-%m-%d_%H-%M-%S")
mkdir -p "$ROOT"
DEST=$(mktemp -d "${ROOT}/.work-XXXXXX")
trap 'rm -rf "${DEST:?}"' EXIT

PSQL() { su - postgres -c "psql -v ON_ERROR_STOP=1 -tAd postcoral -c \"$1\""; }

UIDS=$(PSQL "WITH RECURSIVE t AS (SELECT id FROM panel_users WHERE username='${USERNAME}' UNION ALL SELECT u.id FROM panel_users u JOIN t ON u.parent_id = t.id) SELECT string_agg(id::text, ',') FROM t")
if [[ -z "$UIDS" ]]; then echo "ERROR: No such user" >&2; exit 1; fi

DOMAINS=$(PSQL "SELECT COALESCE(string_agg(name, ','), '') FROM mail_domains WHERE owner_id IN (${UIDS})")

dump() { # table, where-clause (may produce an empty file if nothing matches)
  su - postgres -c "psql -d postcoral -c \"\\copy (SELECT * FROM $1 WHERE $2) TO '${DEST}/$1.csv' WITH CSV\"" >/dev/null
}
dump panel_users        "id IN (${UIDS})"
dump mail_domains       "owner_id IN (${UIDS})"
dump mail_users         "domain_id IN (SELECT id FROM mail_domains WHERE owner_id IN (${UIDS}))"
dump mail_aliases       "domain_id IN (SELECT id FROM mail_domains WHERE owner_id IN (${UIDS}))"
dump panel_domain_admins "domain IN (SELECT name FROM mail_domains WHERE owner_id IN (${UIDS}))"
dump mail_app_passwords "email IN (SELECT email FROM mail_users WHERE domain_id IN (SELECT id FROM mail_domains WHERE owner_id IN (${UIDS})))"
dump panel_autoreplies  "(scope = 'mailbox' AND target IN (SELECT email FROM mail_users WHERE domain_id IN (SELECT id FROM mail_domains WHERE owner_id IN (${UIDS})))) OR (scope = 'domain' AND target IN (SELECT name FROM mail_domains WHERE owner_id IN (${UIDS})))"

printf '{"username":"%s","domains":"%s","created":"%s"}\n' "$USERNAME" "$DOMAINS" "$TS" > "$DEST/manifest.json"

TAR_ITEMS=()
IFS=',' read -ra DOMARR <<< "$DOMAINS"
for d in "${DOMARR[@]}"; do
  [[ -n "$d" && -d "/var/vmail/$d" ]] && TAR_ITEMS+=("/var/vmail/$d")
  [[ -n "$d" && -d "/etc/opendkim/keys/$d" ]] && TAR_ITEMS+=("/etc/opendkim/keys/$d")
done
if ((${#TAR_ITEMS[@]})); then
  if command -v zstd >/dev/null; then tar --zstd --warning=no-file-changed -cpf "$DEST/files.tar.zst" "${TAR_ITEMS[@]}" || true
  else tar --warning=no-file-changed -czpf "$DEST/files.tar.gz" "${TAR_ITEMS[@]}" || true; fi
fi

OUT="${ROOT}/user_${USERNAME}_${TS}.tar"
tar -cf "$OUT" -C "$DEST" .
chown "root:${WEB_USER}" "$OUT"
chmod 640 "$OUT"

KEEP=$(su - postgres -c "psql -tAd postcoral -c \"SELECT value FROM panel_settings WHERE key='backup_keep'\"" 2>/dev/null | tr -dc '0-9' || true)
case "$KEEP" in 1|3|7|14) ;; *) KEEP=7 ;; esac
mapfile -t OLD < <(find "$ROOT" -maxdepth 1 -name "user_${USERNAME}_*.tar" -printf '%T@ %p\n' | sort -rn | awk '{print $2}' | tail -n "+$((KEEP + 1))")
if ((${#OLD[@]})); then rm -f -- "${OLD[@]}"; fi
echo "OK:${OUT}"
