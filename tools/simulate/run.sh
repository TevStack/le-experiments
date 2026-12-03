#!/usr/bin/env bash
# Asks for the staging details once, then runs the simulator.
# Usage: ./run.sh [any extra simulator options, e.g. --visitors 150 --lift "CTA bar:B=1.4" --backdate 30]
set -e
cd "$(dirname "$0")"
CONF=.sim-site
if [ ! -f "$CONF" ]; then
  read -rp "Staging site URL (https://…): " SITE
  read -rp "WordPress username: " WPUSER
  read -rsp "Application Password: " PASS; echo
  printf 'SITE=%q\nWPUSER=%q\nPASS=%q\n' "$SITE" "$WPUSER" "$PASS" > "$CONF"
  chmod 600 "$CONF"
fi
# shellcheck disable=SC1090
source "$CONF"
if ! grep -q -- "--exp" <<< "$*"; then
  read -rp "Experiment id (from the results page address, &id=…): " EXP
  set -- --exp "$EXP" "$@"
fi
node simulate.mjs --site "$SITE" --user "$WPUSER" --app-pass "$PASS" "$@"
