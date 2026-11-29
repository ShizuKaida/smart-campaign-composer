#!/bin/sh
# Installs frontend dependencies into the node_modules volume when package-lock.json changes, then runs the command.
set -e

lock_hash=$(sha256sum package-lock.json | cut -d ' ' -f 1)

if [ "$(cat node_modules/.lock-hash 2>/dev/null)" != "$lock_hash" ]; then
    # `npm ci` would try to remove node_modules itself, which fails because it is a volume mount point.
    npm install --no-audit --no-fund
    echo "$lock_hash" > node_modules/.lock-hash
fi

exec "$@"
