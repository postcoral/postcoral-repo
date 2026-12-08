#!/usr/bin/env bash
set -euo pipefail

# Postcoral Universal One-Command Installer
# GitHub  : https://github.com/postcoral/postcoral
# Website : https://postcoral.com
# License : GNU AGPL-3.0
#
# Usage:
#   curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral/main/get-postcoral.sh | sudo bash

if [[ $EUID -ne 0 ]]; then
  echo "ERROR: Please run as root:"
  echo "  curl -fsSL https://raw.githubusercontent.com/postcoral/postcoral/main/get-postcoral.sh | sudo bash"
  exit 1
fi

REF="${1:-main}"
REPO="postcoral/postcoral"
TARBALL_URL="https://github.com/${REPO}/archive/refs/heads/${REF}.tar.gz"

echo "======================================================================"
echo "  Postcoral Mail Suite — Remote Installer"
echo "  Repository : https://github.com/${REPO} (${REF})"
echo "  Website    : https://postcoral.com"
echo "======================================================================"

# Ensure curl, tar, gzip, and ca-certificates exist on Ubuntu/Debian or AlmaLinux/CentOS/Rocky
if command -v apt-get &>/dev/null; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq && apt-get install -y -qq curl tar gzip ca-certificates
elif command -v dnf &>/dev/null; then
  dnf install -y -q curl tar gzip ca-certificates
elif command -v yum &>/dev/null; then
  yum install -y -q curl tar gzip ca-certificates
fi

WORK_DIR="/tmp/postcoral-install-$$"
mkdir -p "$WORK_DIR"
trap 'rm -rf "$WORK_DIR"' EXIT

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
chmod +x install.sh scripts/*.sh

echo "[*] Launching Postcoral Universal OS Installer..."
if [[ -r /dev/tty ]]; then
  bash install.sh </dev/tty
else
  bash install.sh
fi
