#!/usr/bin/env bash
set -euo pipefail
# Run as root only after DNS is exclusively 146.190.76.75 and no unexpected AAAA records.
test "$(id -u)" -eq 0
for resolver in ns1.netfirms.com ns2.netfirms.com 1.1.1.1 8.8.8.8; do
 answer=$(dig +short "@$resolver" ads.victorgalindo.com A | sort -u)
 [ "$answer" = '146.190.76.75' ] || { echo "DNS not ready at $resolver: $answer"; exit 1; }
 [ -z "$(dig +short "@$resolver" ads.victorgalindo.com AAAA)" ] || { echo 'Unexpected AAAA record; inspect before continuing'; exit 1; }
done
certbot certonly --webroot -w /var/www/ads-studio/acme -d ads.victorgalindo.com --cert-name ads.victorgalindo.com --non-interactive --agree-tos --email victorgalindo475@gmail.com --keep-until-expiring
cp /etc/nginx/sites-available/ads.victorgalindo.com /etc/ads-studio/nginx-before-https.conf
install -m 0644 deploy/nginx-https.conf /etc/nginx/sites-available/ads.victorgalindo.com
if ! nginx -t; then cp /etc/ads-studio/nginx-before-https.conf /etc/nginx/sites-available/ads.victorgalindo.com; exit 1; fi
systemctl reload nginx
curl --fail --silent --show-error --resolve ads.victorgalindo.com:443:127.0.0.1 https://ads.victorgalindo.com/up
# Dedicated renewal hook; only validates and gracefully reloads shared Nginx.
install -d -m 0755 /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/ads-studio-nginx <<'HOOK'
#!/bin/sh
if [ "$RENEWED_LINEAGE" = '/etc/letsencrypt/live/ads.victorgalindo.com' ]; then
 /usr/sbin/nginx -t && /usr/bin/systemctl reload nginx
fi
HOOK
chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/ads-studio-nginx
