#!/usr/bin/env bash
# Installs ONLY the SathiConnect local vhosts. Requires sudo. Idempotent.
# Does not modify or disable any existing site. Validates before reloading.
set -euo pipefail

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/sathiconnect.local.conf"
DEST=/etc/apache2/sites-available/sathiconnect.local.conf
HOSTS_LINE="127.0.0.1 sathiconnect.local portal.sathiconnect.local admin.sathiconnect.local"

if [[ -e "$DEST" ]] && ! cmp -s "$SRC" "$DEST"; then
  echo "Refusing to overwrite a different existing $DEST — compare it manually." >&2
  exit 1
fi

sudo install -m 0644 "$SRC" "$DEST"
grep -qF "portal.sathiconnect.local" /etc/hosts || echo "$HOSTS_LINE" | sudo tee -a /etc/hosts >/dev/null

sudo a2ensite sathiconnect.local.conf
sudo apache2ctl configtest   # aborts (set -e) before reload if invalid
sudo systemctl reload apache2

# Laravel must be able to write its own storage and cache (no chmod 777).
APP_DIR="$(cd "$(dirname "$SRC")/../.." && pwd)"
sudo chgrp -R www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
sudo chmod -R g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

for host in portal.sathiconnect.local admin.sathiconnect.local; do
  printf '%s -> ' "$host"; curl -s -o /dev/null -w '%{http_code}\n' "http://$host/up"
done
for host in consultancy.local portal.consultancy.local; do
  printf 'existing %s -> ' "$host"; curl -s -o /dev/null -w '%{http_code}\n' "http://$host/"
done
