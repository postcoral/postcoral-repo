#!/usr/bin/env bash
set -euo pipefail

CMD="${1:-status}"
ARG="${2:-}"

ALLOWED_SERVICES=("postfix" "dovecot" "opendkim" "pdns" "postgresql" "nginx" "fail2ban")

is_allowed_service() {
  local s="$1"
  for item in "${ALLOWED_SERVICES[@]}"; do
    [[ "$item" == "$s" ]] && return 0
  done
  return 1
}

case "$CMD" in
  status-json)
    echo -n "{"
    first=1
    for svc in "${ALLOWED_SERVICES[@]}"; do
      st=$(systemctl is-active "$svc" 2>/dev/null || echo "inactive")
      [[ $first -eq 0 ]] && echo -n ","
      echo -n "\"${svc}\":\"${st}\""
      first=0
    done
    echo "}"
    ;;

  restart)
    if ! is_allowed_service "$ARG"; then
      echo "ERROR: Service not allowed" >&2
      exit 1
    fi
    systemctl restart "$ARG"
    echo "RESTARTED:${ARG}"
    ;;

  queue-list)
    postqueue -j 2>/dev/null || true
    ;;

  queue-flush)
    postqueue -f
    echo "FLUSHED"
    ;;

  queue-delete)
    if [[ ! "$ARG" =~ ^[A-Za-z0-9]+$ ]]; then
      echo "ERROR: Invalid queue ID" >&2
      exit 1
    fi
    postsuper -d "$ARG"
    echo "DELETED:${ARG}"
    ;;

  f2b-list)
    if ! command -v fail2ban-client &>/dev/null; then
      echo "[]"
      exit 0
    fi
    for jail in postfix postfix-sasl dovecot; do
      ips=$(fail2ban-client status "$jail" 2>/dev/null | grep "Banned IP list:" | sed 's/.*Banned IP list://' | xargs || true)
      for ip in $ips; do
        echo "${jail}|${ip}"
      done
    done
    ;;

  f2b-unban)
    JAIL="${2:-}"
    IP="${3:-}"
    if [[ ! "$JAIL" =~ ^(postfix|postfix-sasl|dovecot)$ ]]; then
      echo "ERROR: Invalid jail" >&2
      exit 1
    fi
    if [[ ! "$IP" =~ ^[0-9a-fA-F:.]+$ ]]; then
      echo "ERROR: Invalid IP" >&2
      exit 1
    fi
    fail2ban-client set "$JAIL" unbanip "$IP"
    echo "UNBANNED:${IP}"
    ;;

  del-maildir)
    DOM="${2:-}"
    USER_LOCAL="${3:-}"
    if [[ ! "$DOM" =~ ^[a-z0-9.-]+$ || ! "$USER_LOCAL" =~ ^[a-z0-9._+-]+$ ]]; then
      echo "ERROR: Invalid mailbox path" >&2
      exit 1
    fi
    rm -rf "/var/vmail/${DOM}/${USER_LOCAL}"
    echo "REMOVED:/var/vmail/${DOM}/${USER_LOCAL}"
    ;;

  *)
    echo "ERROR: Unknown command" >&2
    exit 1
    ;;
esac
