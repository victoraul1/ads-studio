#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../public"
# Run PHP directly so upload limits apply to the actual development server.
php -d upload_max_filesize=100M -d post_max_size=110M -S 127.0.0.1:8097 -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
