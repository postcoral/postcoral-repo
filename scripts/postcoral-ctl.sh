#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"

CMD="${1:-help}"
[[ "$CMD" == "help" || $EUID -eq 0 ]] || { echo "Run as root: sudo postcoral-ctl $*"; exit 1; }

sql() { su - postgres -c "psql -v ON_ERROR_STOP=1 -tA -d postcoral"; }
name_ok() { [[ "$1" =~ ^[A-Za-z0-9._-]{3,64}$ ]] || { echo "ERROR: invalid username"; exit 1; }; }

case "$CMD" in
  status)
    echo "=== Postcoral services ==="
    for svc in postgresql pdns opendkim rspamd redis-server dovecot postfix sogo memcached nginx fail2ban; do
      st=$(systemctl is-active "$(pc_unit "$svc")" 2>/dev/null) || st="${st:-inactive}"
      printf "  %-14s : %s\n" "$svc" "$st"
    done
    ;;
  reset-admin-pass)
    NEWPASS="${2:?Usage: postcoral-ctl reset-admin-pass <NEW_PASSWORD> [username]}"
    WHO="${3:-admin}"
    name_ok "$WHO"
    HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' -- "$NEWPASS")
    echo "UPDATE panel_users SET password_hash = '${HASH}', session_version = session_version + 1, active = TRUE WHERE username = '${WHO}';
          DELETE FROM panel_login_attempts WHERE result <> 'success';" | sql
    echo "Password updated for '${WHO}'."
    ;;
  reset-2fa)
    WHO="${2:-admin}"
    name_ok "$WHO"
    echo "UPDATE panel_users SET totp_enabled = FALSE, totp_secret = '', totp_backup = '[]', session_version = session_version + 1 WHERE username = '${WHO}';" | sql
    echo "2FA turned off for '${WHO}'. Sign in with the password, then set it up again."
    ;;
  unlock)
    echo "DELETE FROM panel_login_attempts WHERE result <> 'success';
          UPDATE panel_settings SET value = '' WHERE key = 'ip_allowlist';" | sql
    echo "Sign-in locks cleared and the IP allow list removed."
    ;;
  dkim)
    DOM="${2:?Usage: postcoral-ctl dkim <domain>}"
    /opt/postcoral/scripts/dkim-manager.sh generate "$DOM" mail
    ;;
  nextcloud)
    shift
    exec bash /opt/postcoral/scripts/nextcloud-addon.sh "$@"
    ;;
  ssl)
    /opt/postcoral/scripts/web-config.sh issue
    ;;
  backup)
    /opt/postcoral/scripts/backup.sh
    ;;
  sync)
    /opt/postcoral/scripts/sync-antispam.sh
    /opt/postcoral/scripts/sync-mail.sh
    ;;
  *)
    echo "Postcoral command line helper"
    echo "  postcoral-ctl status                    Show all services"
    echo "  postcoral-ctl reset-admin-pass <PASS>   New password for 'admin'"
    echo "  postcoral-ctl reset-2fa [user]          Turn off 2FA (lost phone)"
    echo "  postcoral-ctl unlock                    Clear sign-in locks and IP allow list"
    echo "  postcoral-ctl dkim <domain>             New DKIM key"
    echo "  postcoral-ctl ssl                       Get missing certificates, force HTTPS"
    echo "  postcoral-ctl backup                    Back up now"
    echo "  postcoral-ctl sync                      Rebuild spam and auto reply rules"
    echo "  postcoral-ctl nextcloud <hostname>      Optional: install Nextcloud Calendar"
    ;;
esac
