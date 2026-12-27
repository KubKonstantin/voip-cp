#!/bin/sh
# Resolve once on a trusted host; review and save the approved digest for CI.
set -eu
image="${BASE_IMAGE_TAG:-debian:trixie-slim}"
docker pull --platform linux/amd64 "$image" >&2
# Docker may normalize a registry/repository alias; RepoDigests is the canonical
# manifest reference associated with the pulled image.
digest=$(docker image inspect --format '{{range .RepoDigests}}{{println .}}{{end}}' "$image" | head -n 1)
test -n "$digest"
BASE_IMAGE="$digest" sh "$(dirname "$0")/check-base-image.sh"
printf '%s\n' "$digest"
