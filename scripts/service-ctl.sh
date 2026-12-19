#!/usr/bin/env bash
set -euo pipefail
# shellcheck source=platform.sh
source "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/platform.sh"

CMD="${1:-status-json}"
ARG="${2:-}"

SERVICES=("postfix" "dovecot" "sogo" "rspamd" "opendkim" "pdns" "postgresql" "nginx" "fail2ban" "redis-server" "memcached" "postsrsd")
JAILS="postfix postfix-sasl dovecot sogo-auth"
EMAIL_RE='^[a-z0-9][a-z0-9._+-]*@[a-z0-9][a-z0-9.-]*$'

is_allowed_service() {
  local item
  for item in "${SERVICES[@]}"; do
    [[ "$item" == "$1" ]] && return 0
  done
  return 1
}

case "$CMD" in
  status-json)
    out=""
    for svc in "${SERVICES[@]}"; do
      st=$(systemctl is-active "$(pc_unit "$svc")" 2>/dev/null) || st="${st:-inactive}"
      out+="${out:+,}\"${svc}\":\"${st}\""
    done
    echo "{${out}}"
    ;;

  restart)
    is_allowed_service "$ARG" || { echo "ERROR: Service not allowed" >&2; exit 1; }
    systemctl restart "$(pc_unit "$ARG")"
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
    [[ "$ARG" =~ ^[A-Za-z0-9]+$ && "$ARG" != "ALL" ]] || { echo "ERROR: Invalid queue ID" >&2; exit 1; }
    postsuper -d "$ARG"
    echo "DELETED:${ARG}"
    ;;

  f2b-list)
    command -v fail2ban-client &>/dev/null || exit 0
    for jail in $JAILS; do
      ips=$(fail2ban-client status "$jail" 2>/dev/null | grep "Banned IP list:" | sed 's/.*Banned IP list://' | xargs || true)
      for ip in $ips; do
        echo "${jail}|${ip}"
      done
    done
    ;;

  f2b-unban)
    JAIL="${2:-}"
    IP="${3:-}"
    [[ -n "$JAIL" && " $JAILS " == *" $JAIL "* ]] || { echo "ERROR: Invalid jail" >&2; exit 1; }
    [[ "$IP" =~ ^[0-9a-fA-F:.]+$ ]] || { echo "ERROR: Invalid IP" >&2; exit 1; }
    fail2ban-client set "$JAIL" unbanip "$IP"
    echo "UNBANNED:${IP}"
    ;;

  kick)
    # Close open mail-app sessions after a password change
    [[ "$ARG" =~ $EMAIL_RE ]] || { echo "ERROR: Invalid address" >&2; exit 1; }
    doveadm kick "$ARG" >/dev/null 2>&1 || true
    echo "OK"
    ;;

  sogo-reset-2fa)
    [[ "$ARG" =~ $EMAIL_RE ]] || { echo "ERROR: Invalid address" >&2; exit 1; }
    runuser -u sogo -- sogo-tool user-preferences set defaults "$ARG" SOGoTOTPEnabled '{"SOGoTOTPEnabled":0}'
    echo "OK"
    ;;

  del-maildir)
    DOM="${2:-}"
    USER_LOCAL="${3:-}"
    [[ "$DOM" =~ ^[a-z0-9][a-z0-9.-]*$ && "$USER_LOCAL" =~ ^[a-z0-9][a-z0-9._+-]*$ && "$DOM$USER_LOCAL" != *..* ]] || { echo "ERROR: Invalid mailbox path" >&2; exit 1; }
    # Close open sessions, then remove calendars, contacts and the mail itself, so a
    # later mailbox with the same address starts empty
    doveadm kick "${USER_LOCAL}@${DOM}" >/dev/null 2>&1 || true
    if command -v sogo-tool >/dev/null; then
      timeout 60 runuser -u sogo -- sogo-tool remove "${USER_LOCAL}@${DOM}" </dev/null >/dev/null 2>&1 || echo "WARNING: webmail data of ${USER_LOCAL}@${DOM} was not removed" >&2
    fi
    rm -rf "/var/vmail/${DOM:?}/${USER_LOCAL:?}"
    echo "REMOVED:/var/vmail/${DOM}/${USER_LOCAL}"
    ;;

  *)
    echo "ERROR: Unknown command" >&2
    exit 1
    ;;
esac
