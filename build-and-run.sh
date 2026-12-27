#!/usr/bin/env sh
set -eu
sh docker/check-base-image.sh
image="${OCP_IMAGE:-voip-opensips-cp:9.3.6-v2-dual}"
docker build --build-arg "BASE_IMAGE=$BASE_IMAGE" \
  --build-arg "APT_REPOSITORY=${APT_REPOSITORY:-http://deb.debian.org/debian}" \
  --build-arg "APT_SECURITY_REPOSITORY=${APT_SECURITY_REPOSITORY-http://deb.debian.org/debian-security}" \
  --build-arg "D3_TARBALL_URL=${D3_TARBALL_URL:-https://registry.npmjs.org/d3/-/d3-7.9.0.tgz}" \
  -t "$image" .
if [ "${PUSH_IMAGE:-0}" = "1" ]; then
    docker push "$image"
fi
