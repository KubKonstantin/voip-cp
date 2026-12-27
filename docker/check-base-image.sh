#!/bin/sh
set -eu
if ! printf '%s\n' "${BASE_IMAGE:-}" | grep -Eq '^[A-Za-z0-9._:/-]+@sha256:[0-9a-f]{64}$'; then
    echo 'Set BASE_IMAGE to an approved Debian trixie-slim image manifest digest (image@sha256:...)' >&2
    exit 1
fi
