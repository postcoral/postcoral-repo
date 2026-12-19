#!/usr/bin/env bash
# Update an existing Postcoral install without reinstalling.
# Keeps mailboxes, mail, databases, passwords, logo and DNS records.
set -euo pipefail

BASE_DIR="/opt/postcoral"
REPO="postcoral/postcoral-repo"
REF="${PC_REF:-version2.2.0}"     # branch to update from

[[ $EUID -eq 0 ]] || { echo "ERROR: run as root (sudo bash update.sh)"; exit 1; }
[[ -f "$BASE_DIR/panel/.env.php" ]] || { echo "ERROR: Postcoral is not installed here. Use install.sh."; exit 1; }

echo "======================================================================"
echo "  Postcoral Native Mail Suite — Update"
echo "  Postcoral Official Website : https://postcoral.com"
echo "======================================================================"

if [[ -d "$BASE_DIR/roundcube" && "${PC_YES:-}" != "1" ]] && ! grep -qs "Written by Postcoral" /etc/sogo/sogo.conf; then
  echo ""
  echo "This update replaces the Roundcube webmail with SOGo."
  echo "  - All email stays."
  echo "  - Roundcube address books and settings do NOT move automatically."
  echo "    Ask your users to export their contacts (vCard) first."
  read -rp "Continue now? [y/N] " ANSWER < /dev/tty
  [[ "$ANSWER" =~ ^[Yy] ]] || { echo "Stopped. Nothing was changed."; exit 0; }
fi

WORK_DIR=""
trap '[[ -z "$WORK_DIR" ]] || rm -rf "${WORK_DIR:?}"' EXIT

SRC=""
SELF="${BASH_SOURCE[0]:-}"
if [[ -n "$SELF" && -f "$SELF" ]]; then SRC="$(cd "$(dirname "$SELF")" && pwd)"; fi
if [[ -z "$SRC" || ! -f "$SRC/scripts/setup.sh" || "$SRC" == "$BASE_DIR" ]]; then
  echo "[*] Downloading Postcoral (${REF}) from GitHub..."
  WORK_DIR=$(mktemp -d)
  curl -fsSL "https://github.com/${REPO}/archive/refs/heads/${REF}.tar.gz" | tar -xz -C "$WORK_DIR"
  SRC=$(find "$WORK_DIR" -maxdepth 2 -name install.sh -printf "%h\n" | head -n 1)
fi
[[ -f "$SRC/scripts/setup.sh" && -f "$SRC/scripts/platform.sh" ]] || { echo "ERROR: setup.sh not found in the package."; exit 1; }
# shellcheck source=scripts/platform.sh
source "$SRC/scripts/platform.sh"
if [[ "$PC_FAMILY" == unsupported ]]; then
  echo "ERROR: Supported systems are ${PC_SUPPORTED}."
  echo "       This server runs ${OS_NAME}. Nothing was changed."
  exit 1
fi

STAMP=$(date +%Y%m%d-%H%M%S)
BACKUP="$BASE_DIR/backups/pre-update-${STAMP}"
echo "[*] Saving the current version to ${BACKUP}"
mkdir -p "$BACKUP"
chmod 700 "$BACKUP"
cp -a "$BASE_DIR/panel" "$BASE_DIR/scripts" "$BACKUP/"
for f in /etc/nginx/sites-available/postcoral.conf /etc/nginx/conf.d/postcoral.conf /etc/sudoers.d/postcoral /etc/dovecot/dovecot.conf /etc/postfix/main.cf /etc/postfix/master.cf; do
  [[ -f "$f" ]] && cp -a "$f" "$BACKUP/$(basename "$f").bak"
done
echo "[*] Full backup of mail and databases (can take a while)..."
if ! "$BASE_DIR/scripts/backup.sh"; then
  [[ "${PC_NO_BACKUP:-}" == "1" ]] || { echo "ERROR: backup failed, update stopped. (Set PC_NO_BACKUP=1 to skip.)"; exit 1; }
fi

bash "$SRC/scripts/setup.sh"

echo ""
echo "Update complete."
echo "  Panel   : sign in and turn on 2FA in Security Center"
echo "  Webmail : SOGo, users sign in with their email address and password"
pc_closing_message
