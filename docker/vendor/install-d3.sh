#!/bin/sh
set -eu
out="$1"
archive=/tmp/ocp-vendor/d3-7.9.0.tgz
if [ ! -f "$archive" ]; then
    php -r '
        $url = $argv[1];
        if (parse_url($url, PHP_URL_SCHEME) !== "https") exit(1);
        $ctx = stream_context_create(["http" => ["timeout" => 60, "follow_location" => 0], "ssl" => ["verify_peer" => true, "verify_peer_name" => true]]);
        $bytes = file_get_contents($url, false, $ctx);
        if ($bytes === false || file_put_contents($argv[2], $bytes) === false) exit(1);
    ' "${D3_TARBALL_URL:?}" "$archive"
fi
# Same SHA-512 as published npm package locks (D3 7.9.0).
php -r 'if (!hash_equals("e1U46jVP+w7Iut8Jt8ri1YsPOvFpg46k+K8TpCb0P+zjCkjkPnV7WzfDJzMHy1LnA+wj5pLT1wjO901gLXeEhA==", base64_encode(hash_file("sha512", $argv[1], true)))) { fwrite(STDERR, "D3 checksum mismatch\n"); exit(1); }' "$archive"
mkdir -p "$out"
tar -xOzf "$archive" package/dist/d3.min.js > "$out/d3-7.9.0.min.js"
tar -xOzf "$archive" package/LICENSE > "$out/d3-7.9.0.LICENSE"
test -s "$out/d3-7.9.0.min.js"
