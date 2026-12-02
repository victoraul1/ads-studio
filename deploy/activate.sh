#!/usr/bin/env bash
set -euo pipefail
# Run as ads-studio-deploy. Argument: an already extracted release directory.
base=/var/www/ads-studio
release=$(realpath "${1:?Release directory required}")
[[ "$release" == "$base/releases/"* && "$release" != "$base/releases/" ]] || exit 1
test -f "$release/artisan"
test -f "$base/shared/.env"
exec 9>"$base/shared/deploy.lock"
flock -n 9 || { echo 'Another deployment is active'; exit 1; }
umask 0027
previous=$(readlink -f "$base/current" || true)
cd "$release"
[ -L .env ] || ln -s "$base/shared/.env" .env
# Never replace a populated storage directory in a release.
if [ ! -L storage ]; then
 if find storage -type f ! -name .gitignore -print -quit | grep -q .; then echo 'Release contains runtime files'; exit 1; fi
 rm -r storage
 ln -s "$base/shared/storage" storage
fi
COMPOSER_HOME="$base/shared/composer" /usr/bin/php8.4 -d error_reporting=22527 /usr/bin/composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
/usr/bin/php8.4 -d error_reporting=22527 /usr/bin/composer check-platform-reqs --no-dev
# Consistent SQLite backup before migrations. Never copy other applications' data.
if [ -f "$base/shared/database/database.sqlite" ]; then
 /usr/bin/php8.4 -r '$db=new SQLite3($argv[1]); $db->backup(new SQLite3($argv[2]));' "$base/shared/database/database.sqlite" "$base/shared/backups/database-$(date -u +%Y%m%d%H%M%S).sqlite"
fi
# Isolated per-release Python environment; no system or other-app packages are changed.
/usr/bin/python3 -m venv "$release/.venv"
"$release/.venv/bin/python" -m pip install --disable-pip-version-check --no-cache-dir -r engine/requirements.lock
PYTHONPATH=engine "$release/.venv/bin/python" -m unittest discover -s engine/tests
/usr/bin/php8.4 artisan migrate --force
ADS_PYTHON="$release/.venv/bin/python" /usr/bin/php8.4 artisan ads:import-workflows
/usr/bin/php8.4 artisan config:cache
/usr/bin/php8.4 artisan route:cache
/usr/bin/php8.4 artisan view:cache
chgrp -R ads-studio "$release"
find "$release" -type d -exec chmod 0750 {} +
find "$release" -type f -exec chmod 0640 {} +
# Restore executable modes in the Python environment after normalizing source permissions.
find "$release/.venv/bin" -type f -exec chmod 0750 {} +
chmod 0711 "$release"
find public -type d -exec chmod 0755 {} +
find public -type f -exec chmod 0644 {} +
chmod 2770 bootstrap/cache
chmod 0660 bootstrap/cache/*.php
# Stop only this application's worker before changing the release symlink.
sudo /usr/bin/systemctl stop ads-studio-worker.service
ln -s "$release" "$base/current.next"
mv -Tf "$base/current.next" "$base/current"
if ! sudo /usr/bin/systemctl restart ads-studio-php.service; then
 if [ -n "$previous" ]; then ln -s "$previous" "$base/current.rollback"; mv -Tf "$base/current.rollback" "$base/current"; sudo /usr/bin/systemctl restart ads-studio-php.service; fi
 echo 'PHP restart failed. Investigate before starting worker.' >&2; exit 1
fi
# FPM startup can fail after systemctl returns. Verify its own socket and process.
for attempt in 1 2 3 4 5; do
 if systemctl is-active --quiet ads-studio-php.service && [ -S /run/ads-studio/php.sock ]; then break; fi
 sleep 1
done
systemctl is-active --quiet ads-studio-php.service
test -S /run/ads-studio/php.sock
sudo /usr/bin/systemctl start ads-studio-worker.service
printf 'Activated %s\n' "$release"
