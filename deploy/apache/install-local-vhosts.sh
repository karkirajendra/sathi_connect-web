#!/usr/bin/env bash
# Installs ONLY the SathiConnect local vhosts. Requires sudo. Idempotent.
# Replaces a previously installed SathiConnect vhost only if it is a known
# earlier version (checksum below); any other edits are refused.
# Does not modify or disable any other site. Validates before reloading.
set -euo pipefail

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/sathiconnect.local.conf"
DEST=/etc/apache2/sites-available/sathiconnect.local.conf
HOSTS_LINE="127.0.0.1 sathiconnect.local portal.sathiconnect.local admin.sathiconnect.local"

# sha256 of earlier SathiConnect vhost versions this script may replace.
KNOWN_PREVIOUS=(
  93328259cab8ee3ddef7d5f97fc817e8516a93a0e1c5166ec8efc687ef97ded6  # portal=user, admin=admin (+Reverb)
  4cf33ea0e95ffa4a402e5e8a1411da6c0c47fd453572c775c3ef53855ec591b1  # sathiconnect.local=user, portal=admin (/app/ proxied unconditionally)
)

if [[ -e "$DEST" ]] && ! cmp -s "$SRC" "$DEST"; then
  current="$(sha256sum "$DEST" | cut -d' ' -f1)"
  known=0
  for sum in "${KNOWN_PREVIOUS[@]}"; do [[ "$current" == "$sum" ]] && known=1; done
  if [[ $known -eq 0 ]]; then
    echo "Refusing to overwrite a different existing $DEST — compare it manually." >&2
    exit 1
  fi
  sudo cp "$DEST" "$DEST.previous"
  echo "Previous vhost kept at $DEST.previous"
fi

sudo install -m 0644 "$SRC" "$DEST"
grep -qE '^127\.0\.0\.1.*[[:space:]]sathiconnect\.local([[:space:]]|$)' /etc/hosts || echo "$HOSTS_LINE" | sudo tee -a /etc/hosts >/dev/null

sudo a2ensite sathiconnect.local.conf
sudo apache2ctl configtest   # aborts (set -e) before reload if invalid
sudo systemctl reload apache2

# Laravel must be able to write its own storage and cache (no chmod 777).
APP_DIR="$(cd "$(dirname "$SRC")/../.." && pwd)"
sudo chgrp -R www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
sudo chmod -R g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

for host in sathiconnect.local portal.sathiconnect.local; do
  printf '%s /up -> ' "$host"; curl -s -o /dev/null -w '%{http_code}\n' "http://$host/up"
done
printf 'admin.sathiconnect.local -> '; curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' "http://admin.sathiconnect.local/"
for host in consultancy.local portal.consultancy.local; do
  printf 'existing %s -> ' "$host"; curl -s -o /dev/null -w '%{http_code}\n' "http://$host/"
done
