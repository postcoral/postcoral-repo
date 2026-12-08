#!/usr/bin/env bash
set -euo pipefail

# Postcoral Native Mail Suite — One-Command Remote Installer
# GitHub  : https://github.com/postcoral/postcoral-repo
# Website : https://postcoral.com
# License : GNU AGPL-3.0

if [[ $EUID -ne 0 ]]; then
  echo "ERROR: Please run as root:"
  echo "  curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral-repo/v2/get-postcoral.sh | sudo bash -s v2"
  exit 1
fi

REF="${1:-v2}"
REPO="postcoral/postcoral-repo"
TARBALL_URL="https://github.com/${REPO}/archive/refs/heads/${REF}.tar.gz"

echo "[*] Preparing the Postcoral installer..."

if command -v apt-get &>/dev/null; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq && apt-get install -y -qq curl tar gzip ca-certificates
elif command -v dnf &>/dev/null; then
  dnf install -y -q curl tar gzip ca-certificates findutils
else
  echo "ERROR: Postcoral needs Ubuntu 22.04/24.04/26.04, Debian 12/13, or AlmaLinux/Rocky/CentOS Stream 8 or 9."
  exit 1
fi

WORK_DIR=$(mktemp -d /tmp/postcoral-install-XXXXXX)
trap 'rm -rf "${WORK_DIR:?}"' EXIT

echo "[*] Downloading Postcoral (${REF}) from GitHub..."
curl -fL --progress-bar "$TARBALL_URL" -o "$WORK_DIR/postcoral.tar.gz"

echo "[*] Extracting package..."
tar -xzf "$WORK_DIR/postcoral.tar.gz" -C "$WORK_DIR"

INSTALL_DIR=$(find "$WORK_DIR" -maxdepth 2 -name "install.sh" -printf "%h\n" | head -n 1)
if [[ -z "$INSTALL_DIR" || ! -f "$INSTALL_DIR/install.sh" ]]; then
  echo "ERROR: install.sh not found in downloaded archive."
  exit 1
fi

cd "$INSTALL_DIR"
chmod +x install.sh update.sh scripts/*.sh

echo "[*] Starting installer..."
if [[ -r /dev/tty ]]; then
  bash install.sh </dev/tty
else
  bash install.sh
fi
