#!/usr/bin/env bash
# Block rules go to Postfix (rejected at the door). Allow rules lower the spam
# score in Rspamd; they never skip the relay protection.
set -euo pipefail

ACCESS_FILE="/etc/postfix/sender_access"
MAP_DIR="/var/lib/postcoral/antispam"
TMP=$(mktemp -d)
trap 'rm -rf "${TMP:?}"' EXIT
touch "$TMP/block" "$TMP/allow_emails" "$TMP/allow_domains"

while IFS='|' read -r entry rtype; do
  [[ "$entry" =~ ^[a-z0-9._+@-]+$ ]] || continue
  if [[ "$rtype" == "block" ]]; then
    echo "${entry} REJECT Blocked by Postcoral Antispam policy" >> "$TMP/block"
  elif [[ "$entry" == *@* ]]; then
    echo "$entry" >> "$TMP/allow_emails"
  else
    echo "$entry" >> "$TMP/allow_domains"
  fi
done < <(su - postgres -c "psql -At -F '|' -d postcoral -c \"SELECT lower(entry), rule_type FROM panel_antispam_rules ORDER BY id;\"")

install -m 644 -o root -g root "$TMP/block" "$ACCESS_FILE"
postmap "$ACCESS_FILE"
mkdir -p "$MAP_DIR"
install -m 644 "$TMP/allow_emails" "$MAP_DIR/allow_emails.map"
install -m 644 "$TMP/allow_domains" "$MAP_DIR/allow_domains.map"
systemctl reload postfix 2>/dev/null || true
echo "OK:SYNCED"
