By default APT verifies Nexus Release/InRelease using Debian's archive keyring.
If Nexus re-signs metadata, place the independently verified public signing key
(binary GPG keyring) at docker/apt/nexus.gpg before the build. No private keys.
