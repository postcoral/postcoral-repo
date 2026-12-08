#!/usr/bin/env bash
set -euo pipefail

CMD="${1:-help}"
ENV_FILE="/opt/postcoral/panel/.env.php"

case "$CMD" in
  status)
    echo "=== Postcoral Docker Containers ==="
    docker ps --filter "name=postcoral-" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
    echo ""
    echo "=== Web Server ==="
    systemctl is-active nginx || true
    ;;
  engine-pass)
    echo "=== Checking Postcoral Mail Engine Bootstrap Logs ==="
    docker logs postcoral-mta 2>&1 | grep -i -E "password|admin|bootstrap" | tail -n 20 || echo "No bootstrap lines found."
    ;;
  set-engine-pass)
    NEWPASS="${2:?Usage: postcoral-ctl.sh set-engine-pass <ENGINE_ADMIN_PASSWORD>}"
    php -r '
      $f = "/opt/postcoral/panel/.env.php";
      $c = file_get_contents($f);
      $p = var_export($argv[1], true);
      $c = preg_replace("/define\(\x27MAILCORE_PASS\x27,\s*.*?\);/", "define(\x27MAILCORE_PASS\x27, " . $p . ");", $c);
      file_put_contents($f, $c);
    ' "$NEWPASS"
    echo "Updated MAILCORE_PASS in $ENV_FILE"
    ;;
  reset-admin-pass)
    NEWPASS="${2:?Usage: postcoral-ctl.sh reset-admin-pass <NEW_PASSWORD>}"
    HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$NEWPASS")
    docker exec -i postcoral-db psql -U panel -d panel -c \
      "UPDATE panel_users SET password_hash = '${HASH}' WHERE username = 'admin';"
    echo "Postcoral SuperAdmin 'admin' password updated."
    ;;
  *)
    echo "Postcoral CLI Helper"
    echo "Usage:"
    echo "  $0 status                         Show container & service status"
    echo "  $0 engine-pass                    Inspect Mail Engine initial bootstrap logs"
    echo "  $0 set-engine-pass <PASS>         Sync Mail Engine admin password to Panel .env.php"
    echo "  $0 reset-admin-pass <PASS>        Reset Panel SuperAdmin 'admin' password"
    ;;
esac
