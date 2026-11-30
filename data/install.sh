#!/usr/bin/env bash
set -euo pipefail

PANEL_DIR="${PTERODACTYL_DIRECTORY:-$(pwd)}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

php "${SCRIPT_DIR}/register_provider.php" install "${PANEL_DIR}"
