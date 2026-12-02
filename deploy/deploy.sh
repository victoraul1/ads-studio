#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
key=/Users/victorgalindo/.ssh/studio_worker_deploy
test -f "$key"
test -f artifacts/release.tgz
release="$(date -u +%Y%m%d%H%M%S)"
remote=ads-studio-deploy@146.190.76.75
scp -i "$key" -o BatchMode=yes -o StrictHostKeyChecking=yes artifacts/release.tgz "$remote:/var/www/ads-studio/incoming/$release.tgz"
ssh -i "$key" -o BatchMode=yes -o StrictHostKeyChecking=yes "$remote" "set -eu; mkdir /var/www/ads-studio/releases/$release; tar -xzf /var/www/ads-studio/incoming/$release.tgz -C /var/www/ads-studio/releases/$release; bash /var/www/ads-studio/releases/$release/deploy/activate.sh /var/www/ads-studio/releases/$release"
# Validates public TLS as well as the expected login page. Does not ignore TLS failures.
curl --fail --silent --show-error --resolve ww2.victorgalindo.com:443:146.190.76.75 https://ww2.victorgalindo.com/login | grep -q 'Sign in'
printf 'Release deployed and HTTPS login verified.\n'
