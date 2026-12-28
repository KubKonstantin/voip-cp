# VoIP Control Panel

Two releases of an OpenSIPS-based control panel in one nginx/PHP 8.4 container:

- `/cp/`: legacy OpenSIPS Control Panel 9.3.6.
- `/cp-next/`: extensible VoIP Control Panel with the same OpenSIPS tools,
  a read-only [Asterisk PJSIP Realtime view](voip-cp/integrations/asterisk/README.md)
  and placeholder sections for FreeSWITCH and queue services.

Both editions use the same session and configured OpenSIPS database. The optional
Asterisk adapter uses its own database credentials and login allowlist. No deployment-specific
credentials, hosts or identity-provider identifiers are bundled.

## Build

GitLab CI builds the image with Kaniko. Set the build and registry variables
listed in [.gitlab-ci.yml](.gitlab-ci.yml), including the approved `BASE_IMAGE`
digest and the target `OCP_IMAGE`. Leave MySQL and Casdoor settings for deployment.
The build works without an application `.env` file.

For a local Docker build, resolve and review the base digest once.

```sh
export BASE_IMAGE="$(sh docker/resolve-base-image.sh)"
sh build-and-run.sh
```

The build requires PHP >= 8.4.28 and nginx >= 1.26.3-3+deb13u12 (Debian
package thresholds). Set `OCP_IMAGE` and `PUSH_IMAGE=1` to publish a local
build after authenticating to your registry.

## Deploy

Use the deployment environment or create a private `.env` from `.env.example`
on the deployment host. Set `OCP_IMAGE` to the image published by GitLab.
The entrypoint checks `MYSQL_HOST`, `MYSQL_USER`, `MYSQL_PASSWORD` and
`MYSQL_DATABASE` before starting PHP-FPM and nginx. The database and OpenSIPS
privilege records must already exist. For Casdoor, supply the application
settings in [the SSO guide](docs/CASDOOR-MIGRATION.ru.md).

```sh
docker compose --env-file .env pull voip-opensips-cp
docker compose --env-file .env up -d --force-recreate voip-opensips-cp
```

Skip the pull step for a local image. If the deployment job exports variables
directly, omit `--env-file .env`. Sign in at `/cp/` and use the header switch.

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
