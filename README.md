# VoIP Control Panel

Two releases of an OpenSIPS-based control panel in one nginx/PHP 8.4 container:

- `/cp/`: legacy OpenSIPS Control Panel 9.3.6.
- `/cp-next/`: extensible VoIP Control Panel with the same OpenSIPS tools and
  placeholder sections for Asterisk, FreeSWITCH and queue services.

Both editions use the same session and configured OpenSIPS database. New
product adapters are not connected to any servers yet. No deployment-specific
credentials, hosts or identity-provider identifiers are bundled.

## Build and configure

1. Copy `.env.example` to `.env` and set your database and Casdoor configuration.
   Keep the file private. The database and OpenSIPS privilege records must exist.
2. On a suitable Docker host, resolve the approved Debian trixie-slim image once:
   ```sh
   export BASE_IMAGE="$(sh docker/resolve-base-image.sh)"
   # Review and pin this exact digest for subsequent builds.
   sh build-and-run.sh
   ```
   The build requires PHP >= 8.4.28 and nginx >= 1.26.3-3+deb13u12 (Debian
   package thresholds). It fails if the repositories cannot supply them.
3. Start the control panel with `docker compose up -d`. For a private registry
   set `OCP_IMAGE` (same value in the build environment and Compose), and use
   `PUSH_IMAGE=1` after authenticating to that registry if you need to publish.
4. Sign in at `/cp/` and use the version switch in the header.

For production, configure HTTPS at the reverse proxy; route both URL prefixes
to the same origin. Register the exact legacy callback at your Casdoor provider.
The public build uses signed Debian repositories by default; custom signed
mirrors and their public keyrings are configurable.

## Details

- [Dual control panel](docs/DUAL-CP.ru.md)
- [Casdoor configuration](docs/CASDOOR-MIGRATION.ru.md)
- [Security hardening and build instructions](docs/SECURITY-HARDENING.ru.md)
- [Product adapter scaffold](voip-cp/integrations/README.md)

## License

OpenSIPS CP source preserves its upstream GPL license and notices:
[LICENSE](opensips-cp/LICENSE). Third-party libraries retain their own notices.
