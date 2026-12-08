#!/usr/bin/env bash
set -euo pipefail

ACCESS_FILE="/etc/postfix/sender_access"
TMP_FILE=$(mktemp)
trap 'rm -f "$TMP_FILE"' EXIT

# Read rules from PostgreSQL (postcoral DB)
su - postgres -c "psql -At -F '|' -d postcoral -c \"SELECT entry, rule_type FROM panel_antispam_rules ORDER BY id;\"" | while IFS='|' read -r entry rtype; do
  [[ -z "$entry" ]] && continue
  if [[ "$rtype" == "allow" ]]; then
    echo "${entry} OK" >> "$TMP_FILE"
  else
    echo "${entry} REJECT Blocked by Postcoral Antispam policy" >> "$TMP_FILE"
  fi
done

install -m 644 -o root -g root "$TMP_FILE" "$ACCESS_FILE"
postmap "$ACCESS_FILE"
systemctl reload postfix 2>/dev/null || true
echo "OK:SYNCED"
