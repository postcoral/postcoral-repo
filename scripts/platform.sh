#!/usr/bin/env bash
# The differences between the supported systems, in one place. Sourced by the
# other Postcoral scripts; it changes nothing by itself.

PC_SUPPORTED="Ubuntu 22.04, 24.04, 26.04 · Debian 12, 13 · AlmaLinux, Rocky Linux, CentOS Stream, RHEL 8 and 9"

pc_detect_os() { # [os-release file]
  local file="${1:-/etc/os-release}"
  [[ -f "$file" ]] || { PC_FAMILY=unsupported; return 0; }
  OS_ID=$(. "$file"; echo "${ID,,}")
  OS_VERSION=$(. "$file"; echo "${VERSION_ID:-}")
  OS_CODENAME=$(. "$file"; echo "${VERSION_CODENAME:-}")
  OS_NAME=$(. "$file"; echo "${PRETTY_NAME:-unknown system}")
  EL_VERSION="${OS_VERSION%%.*}"
  case "${OS_ID}:${OS_VERSION}" in
    ubuntu:22.04|ubuntu:24.04|ubuntu:26.04|debian:12|debian:13) PC_FAMILY=deb ;;
    almalinux:8*|almalinux:9*|rocky:8*|rocky:9*|centos:8*|centos:9*|rhel:8*|rhel:9*) PC_FAMILY=el ;;
    *) PC_FAMILY=unsupported ;;
  esac
  if [[ "$PC_FAMILY" == el ]]; then
    WEB_USER=nginx
    REDIS_UNIT=redis
    SOGO_UNIT=sogod
    CRON_UNIT=crond
    PDNS_CONF=/etc/pdns/pdns.conf
    SOGO_LIB=/usr/lib64/GNUstep/SOGo
  else
    WEB_USER=www-data
    REDIS_UNIT=redis-server
    SOGO_UNIT=sogo
    CRON_UNIT=cron
    PDNS_CONF=/etc/powerdns/pdns.conf
    SOGO_LIB=/usr/lib/GNUstep/SOGo
  fi
}

# The panel always uses the names sogo, redis-server and cron
pc_unit() {
  case "$1" in
    sogo) echo "$SOGO_UNIT" ;;
    redis-server) echo "$REDIS_UNIT" ;;
    cron) echo "$CRON_UNIT" ;;
    *) echo "$1" ;;
  esac
}

pc_php_unit() {
  if [[ "$PC_FAMILY" == el ]]; then echo php-fpm; else echo "php$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-fpm"; fi
}

pc_php_socket() {
  if [[ "$PC_FAMILY" == el ]]; then echo /run/php-fpm/www.sock; else echo "/run/php/$(pc_php_unit).sock"; fi
}

# Dovecot 2.4 (Debian 13, Ubuntu 26.04) uses a different configuration language
pc_dovecot24() { dovecot --version 2>/dev/null | grep -Eq '^2\.([4-9]|[1-9][0-9])'; }

pc_dovecot_cert() { # <cert|key> : the file now configured in dovecot.conf
  if [[ "$1" == cert ]]; then
    sed -n 's/^ssl_cert = <//p; s/^ssl_server_cert_file = //p' /etc/dovecot/dovecot.conf 2>/dev/null | head -n 1
  else
    sed -n 's/^ssl_key = <//p; s/^ssl_server_key_file = //p' /etc/dovecot/dovecot.conf 2>/dev/null | head -n 1
  fi
}

pc_set_dovecot_cert() { # <cert> <key>
  sed -i -e "s|^ssl_cert = .*|ssl_cert = <$1|" -e "s|^ssl_key = .*|ssl_key = <$2|" \
    -e "s|^ssl_server_cert_file = .*|ssl_server_cert_file = $1|" -e "s|^ssl_server_key_file = .*|ssl_server_key_file = $2|" /etc/dovecot/dovecot.conf
}

pc_closing_message() {
  cat <<'MSG'

If you want to double-check that your system is configured correctly, here are some tools:
DNS, Email & Network: https://tools.emails.bd
Mail Tester: https://tester.emails.bd

Fuel the next project—treat me to a coffee! https://postcoral.com/fuel-me
MSG
}

pc_detect_os
