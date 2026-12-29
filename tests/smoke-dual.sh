#!/bin/sh
# Read-only smoke checks for a running image (no authentication or service writes).
set -eu
BASE="${1:-http://127.0.0.1}"
BASE="${BASE%/}"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT HUP INT TERM
check() {
    path="$1"
    expected="$2"
    actual="$(curl -sS --max-time 15 -D "$tmp/headers" -o "$tmp/body" -w '%{http_code}' "$BASE$path")"
    if [ "$actual" != "$expected" ]; then
        printf 'FAIL %s: expected %s, got %s\n' "$path" "$expected" "$actual" >&2
        exit 1
    fi
    printf 'OK %s %s\n' "$actual" "$path"
}
check /cp/index.php 200
check /cp-next 301
grep -Eiq '^location: /cp-next/[[:space:]]*$' "$tmp/headers"
check /cp-next/ 302
grep -Eiq '^location: /cp/index.php[[:space:]]*$' "$tmp/headers"
check '/cp-next/main.php?product=asterisk' 302
grep -Eiq '^location: /cp/index.php\?err=1[[:space:]]*$' "$tmp/headers"
check /cp-next/products.css 200
check /cp-next/asterisk.css 200
check /cp-next/asterisk.js 200
check /cp-next/asterisk.php 401
check /cp-next/integrations/asterisk/realtime.php 404
check /cp-next/common/vendor/jquery-3.7.1.min.js 200
check /cp-next/common/vendor/d3-7.9.0.min.js 200
check /cp-next/config/db.inc.php 404
check /cp-next/tools/system/dashboard/lib/db_connect.php 403
check /cp-next/casdoor_callback.php 404
check /voip-cp/config/globals.php 404
check '/cp-next/product.php?product=queues' 200
grep -Fq '/cp/index.php?err=2' "$tmp/body"
if grep -Fq 'Интеграция пока не настроена' "$tmp/body"; then
    echo 'FAIL: product page rendered without login' >&2
    exit 1
fi
echo 'Unauthenticated HTTP checks passed. Test Casdoor and authenticated tools manually.'
