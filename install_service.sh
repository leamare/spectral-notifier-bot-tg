#!/usr/bin/env bash
#
# Installs spectral-notifier-bot-tg as a systemd service so it survives
# reboots/crashes without a screen/nohup session.
#
# Usage:
#   sudo ./install_service.sh [--user=NAME] [--php=/path/to/php] [--name=UNIT]
#
# Re-run any time (e.g. after moving the repo, or to pick up a different
# --user/--php) — it just rewrites the unit file and restarts the service.
#
# Remove with: sudo ./uninstall_service.sh

set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "Run this with sudo — installing a unit file + systemctl daemon-reload need root." >&2
  exit 1
fi

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" &>/dev/null && pwd)"
SERVICE_NAME="spectral-notifier-bot-tg"
RUN_USER="${SUDO_USER:-$(logname 2>/dev/null || whoami)}"
PHP_BIN="$(command -v php || true)"

for arg in "$@"; do
  case "$arg" in
    --user=*) RUN_USER="${arg#*=}" ;;
    --php=*)  PHP_BIN="${arg#*=}" ;;
    --name=*) SERVICE_NAME="${arg#*=}" ;;
    -h|--help)
      echo "Usage: sudo $0 [--user=NAME] [--php=/path/to/php] [--name=UNIT]"
      exit 0
      ;;
    *)
      echo "Unknown argument: $arg" >&2
      exit 1
      ;;
  esac
done

if [[ -z "$PHP_BIN" ]]; then
  echo "Could not find a php binary on PATH — pass --php=/path/to/php." >&2
  exit 1
fi
if [[ ! -f "$SCRIPT_DIR/bin/bot.php" ]]; then
  echo "bin/bot.php not found next to this script ($SCRIPT_DIR) — something's off." >&2
  exit 1
fi
if [[ ! -f "$SCRIPT_DIR/config.json" ]]; then
  echo "Warning: $SCRIPT_DIR/config.json doesn't exist yet." >&2
  echo "  Copy config.example.json -> config.json and fill it in before the bot can start." >&2
fi
if [[ ! -d "$SCRIPT_DIR/vendor" ]]; then
  echo "Warning: $SCRIPT_DIR/vendor doesn't exist yet — run 'composer install' first." >&2
fi
if ! id "$RUN_USER" &>/dev/null; then
  echo "User '$RUN_USER' doesn't exist — pass --user=NAME to pick a different one." >&2
  exit 1
fi

UNIT_PATH="/etc/systemd/system/${SERVICE_NAME}.service"

echo "Installing ${UNIT_PATH}"
echo "  WorkingDirectory = $SCRIPT_DIR"
echo "  User             = $RUN_USER"
echo "  ExecStart        = $PHP_BIN bin/bot.php"

cat > "$UNIT_PATH" <<EOF
[Unit]
Description=Spectral Notifier Bot for Telegram
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=${RUN_USER}
WorkingDirectory=${SCRIPT_DIR}
ExecStart=${PHP_BIN} bin/bot.php
StandardInput=null

KillSignal=SIGTERM
TimeoutStopSec=30
Restart=on-failure
RestartSec=5

StandardOutput=journal
StandardError=journal
SyslogIdentifier=${SERVICE_NAME}

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable "${SERVICE_NAME}.service"
systemctl restart "${SERVICE_NAME}.service"

echo
echo "Done. Useful commands:"
echo "  systemctl status ${SERVICE_NAME}"
echo "  journalctl -u ${SERVICE_NAME} -f"
echo "  systemctl restart ${SERVICE_NAME}"
echo "  systemctl stop ${SERVICE_NAME}"
echo "  sudo ./uninstall_service.sh [--name=${SERVICE_NAME}]"
