#!/usr/bin/env bash
set -euo pipefail

CMD="${1:-help}"

case "$CMD" in
  status)
    echo "=== Postcoral Native Services Status ==="
    for svc in postgresql pdns opendkim dovecot postfix nginx fail2ban; do
      st=$(systemctl is-active "$svc" 2>/dev/null || echo "inactive")
      printf "  %-14s : %s\n" "$svc" "$st"
    done
    ;;
  reset-admin-pass)
    NEWPASS="${2:?Usage: postcoral-ctl.sh reset-admin-pass <NEW_PASSWORD>}"
    HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$NEWPASS")
    su - postgres -c "psql -v ON_ERROR_STOP=1 -d postcoral" <<SQL
UPDATE panel_users SET password_hash = '${HASH}' WHERE username = 'admin';
SQL
    echo "Postcoral SuperAdmin 'admin' password updated."
    ;;
  dkim)
    DOM="${2:?Usage: postcoral-ctl.sh dkim <domain>}"
    /opt/postcoral/scripts/dkim-manager.sh generate "$DOM" mail
    ;;
  backup)
    /opt/postcoral/scripts/backup.sh
    ;;
  *)
    echo "Postcoral Native CLI Helper (No Docker)"
    echo "Usage:"
    echo "  $0 status                         Show all native mail & DNS services"
    echo "  $0 reset-admin-pass <PASS>        Reset Panel SuperAdmin 'admin' password"
    echo "  $0 dkim <domain>                  Generate/rotate OpenDKIM key for domain"
    echo "  $0 backup                         Run immediate full-stack backup"
    ;;
esac
