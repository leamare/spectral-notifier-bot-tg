#!/usr/bin/env bash
#
# Removes the spectral-notifier-bot-tg systemd unit installed by
# install_service.sh.
#
# Usage:
#   sudo ./uninstall_service.sh [--name=UNIT]

set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "Run this with sudo — stopping/disabling the unit needs root." >&2
  exit 1
fi

SERVICE_NAME="spectral-notifier-bot-tg"

for arg in "$@"; do
  case "$arg" in
    --name=*) SERVICE_NAME="${arg#*=}" ;;
    -h|--help)
      echo "Usage: sudo $0 [--name=UNIT]"
      exit 0
      ;;
    *)
      echo "Unknown argument: $arg" >&2
      exit 1
      ;;
  esac
done

UNIT_PATH="/etc/systemd/system/${SERVICE_NAME}.service"

if [[ ! -f "$UNIT_PATH" ]]; then
  echo "No unit at ${UNIT_PATH} — nothing to uninstall."
  exit 0
fi

echo "Stopping and disabling ${SERVICE_NAME}.service"
systemctl stop "${SERVICE_NAME}.service" 2>/dev/null || true
systemctl disable "${SERVICE_NAME}.service" 2>/dev/null || true
rm -f "$UNIT_PATH"
systemctl daemon-reload
systemctl reset-failed "${SERVICE_NAME}.service" 2>/dev/null || true

echo "Removed ${UNIT_PATH}"
