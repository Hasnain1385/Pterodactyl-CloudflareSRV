#!/usr/bin/env bash
set -euo pipefail

PANEL_DIR="${PTERODACTYL_DIRECTORY:-$(pwd)}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

php "${SCRIPT_DIR}/register_provider.php" remove "${PANEL_DIR}"
rm -f "${PANEL_DIR}/bootstrap/cache/config.php" "${PANEL_DIR}/bootstrap/cache/services.php"
