#!/usr/bin/env bash
# Asks for the staging details once, then runs the simulator.
# Usage: ./run.sh [any extra simulator options, e.g. --visitors 150 --lift "CTA bar:B=1.4" --backdate 30]
# Forget the saved details: rm tools/simulate/.sim-site
set -e
cd "$(dirname "$0")"
CONF=.sim-site
if [ ! -f "$CONF" ]; then
  read -rp "Staging site address: " SITE
  echo "If the staging site has its own password prompt (Basic Authentication), enter it. Otherwise press Enter."
  read -rp "  Staging prompt username: " SAUSER
  SAPASS=""
  if [ -n "$SAUSER" ]; then read -rsp "  Staging prompt password: " SAPASS; echo; fi
  read -rsp "Testing key (the LE_X_TESTING value in the staging wp-config.php): " KEY; echo
  printf 'SITE=%q\nSAUSER=%q\nSAPASS=%q\nKEY=%q\n' "$SITE" "$SAUSER" "$SAPASS" "$KEY" > "$CONF"
  chmod 600 "$CONF"
fi
# shellcheck disable=SC1090
source "$CONF"
if ! grep -q -- "--exp" <<< "$*"; then
  read -rp "Experiment id (from the results page address, &id=…): " EXP
  set -- --exp "$EXP" "$@"
fi
EXTRA=()
if [ -n "$SAUSER" ]; then EXTRA+=(--site-auth "$SAUSER:$SAPASS"); fi
node simulate.mjs --site "$SITE" --key "$KEY" "${EXTRA[@]}" "$@"
