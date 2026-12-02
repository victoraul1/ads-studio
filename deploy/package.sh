#!/usr/bin/env bash
set -euo pipefail
# Package this application's source and compiled assets, never runtime data or secrets.
cd "$(dirname "$0")/.."
php artisan test
PYTHONPATH=engine .venv/bin/python -m unittest discover -s engine/tests
npm ci --ignore-scripts --cache /private/tmp/vg-ads-npm-cache
npm run build
stage=$(mktemp -d /private/tmp/vg-ads-package.XXXXXX)
trap 'rm -rf "$stage"' EXIT
rsync -a --exclude='.git' --exclude='.env' --exclude='.env.*' --include='.env.example' --exclude='.private' --exclude='artifacts' --exclude='vendor' --exclude='node_modules' --exclude='.venv' --exclude='__pycache__' --exclude='*.pyc' --exclude='/storage' --exclude='/bootstrap/cache/*.php' --exclude='/database/*.sqlite*' --exclude='.phpunit.result.cache' --exclude='.DS_Store' ./ "$stage/"
# Explicitly include only the public environment template.
cp .env.example "$stage/.env.example"
mkdir -p "$stage/storage"
mkdir -p artifacts
COPYFILE_DISABLE=1 tar --no-xattrs -czf artifacts/release.tgz -C "$stage" .
printf 'Release: %s/artifacts/release.tgz\n' "$PWD"
