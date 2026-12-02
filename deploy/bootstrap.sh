#!/usr/bin/env bash
set -euo pipefail
# Run as root once on the existing droplet. Only creates ads-studio resources.
test "$(id -u)" -eq 0
test ! -e /var/www/ads-studio
getent passwd ads-studio >/dev/null && { echo 'ads-studio already exists; inspect first'; exit 1; }
getent passwd ads-studio-deploy >/dev/null && { echo 'Deployment account already exists; inspect first'; exit 1; }
useradd --system --user-group --home-dir /var/www/ads-studio --shell /usr/sbin/nologin ads-studio
useradd --user-group --create-home --shell /bin/bash ads-studio-deploy
usermod -a -G ads-studio ads-studio-deploy
install -d -o ads-studio-deploy -g ads-studio -m 0711 /var/www/ads-studio
install -d -o ads-studio-deploy -g ads-studio -m 0711 /var/www/ads-studio/releases
install -d -o ads-studio-deploy -g ads-studio -m 0750 /var/www/ads-studio/incoming
install -d -o ads-studio-deploy -g ads-studio -m 0770 /var/www/ads-studio/shared
install -d -o ads-studio -g ads-studio -m 2770 /var/www/ads-studio/shared/database /var/www/ads-studio/shared/storage /var/www/ads-studio/shared/storage/app /var/www/ads-studio/shared/storage/app/private /var/www/ads-studio/shared/storage/framework /var/www/ads-studio/shared/storage/framework/cache /var/www/ads-studio/shared/storage/framework/cache/data /var/www/ads-studio/shared/storage/framework/sessions /var/www/ads-studio/shared/storage/framework/views /var/www/ads-studio/shared/storage/logs
install -d -o ads-studio-deploy -g ads-studio-deploy -m 0700 /var/www/ads-studio/shared/backups /var/www/ads-studio/shared/composer
install -d -o root -g root -m 0755 /var/www/ads-studio/acme /etc/ads-studio /var/log/ads-studio
install -d -o ads-studio-deploy -g ads-studio-deploy -m 0700 /home/ads-studio-deploy/.ssh
install -m 0644 deploy/php-fpm.conf /etc/ads-studio/php-fpm.conf
install -m 0644 deploy/ads-studio-php.service /etc/systemd/system/ads-studio-php.service
install -m 0644 deploy/ads-studio-worker.service /etc/systemd/system/ads-studio-worker.service
cat > /etc/sudoers.d/ads-studio-deploy <<'SUDO'
ads-studio-deploy ALL=(root) NOPASSWD: /usr/bin/systemctl restart ads-studio-php.service, /usr/bin/systemctl restart ads-studio-worker.service, /usr/bin/systemctl stop ads-studio-worker.service, /usr/bin/systemctl start ads-studio-worker.service
SUDO
chmod 0440 /etc/sudoers.d/ads-studio-deploy
install -m 0644 deploy/logrotate.conf /etc/logrotate.d/ads-studio
visudo -cf /etc/sudoers.d/ads-studio-deploy
systemctl daemon-reload
printf 'Dedicated accounts and service configuration created. No Nginx reload performed.\n'
