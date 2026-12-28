# Required: full, approved image reference including @sha256:<64 hex digits>.
ARG BASE_IMAGE
FROM ${BASE_IMAGE} AS voip-cp
ARG BASE_IMAGE
ARG APT_REPOSITORY=http://deb.debian.org/debian
ARG APT_SECURITY_REPOSITORY=http://deb.debian.org/debian-security
ARG D3_TARBALL_URL=https://registry.npmjs.org/d3/-/d3-7.9.0.tgz
ENV DEBIAN_FRONTEND=noninteractive

COPY docker/apt/ /tmp/ocp-apt/
RUN set -eu; \
    printf '%s\n' "$BASE_IMAGE" | grep -Eq '^.+@sha256:[0-9a-f]{64}$'; \
    key=/usr/share/keyrings/debian-archive-keyring.gpg; \
    if [ -f /tmp/ocp-apt/nexus.gpg ]; then \
        install -m 0644 /tmp/ocp-apt/nexus.gpg /usr/share/keyrings/ocp-nexus.gpg; \
        key=/usr/share/keyrings/ocp-nexus.gpg; \
    fi; \
    test -s "$key"; \
    rm -f /etc/apt/sources.list /etc/apt/sources.list.d/*.list /etc/apt/sources.list.d/*.sources; \
    printf 'deb [signed-by=%s] %s trixie main\n' "$key" "$APT_REPOSITORY" > /etc/apt/sources.list.d/ocp.list; \
    if [ -n "$APT_SECURITY_REPOSITORY" ]; then \
        printf 'deb [signed-by=%s] %s trixie-security main\n' "$key" "$APT_SECURITY_REPOSITORY" >> /etc/apt/sources.list.d/ocp.list; \
    fi; \
    apt-get -o Acquire::AllowInsecureRepositories=false -o Acquire::AllowDowngradeToInsecureRepositories=false -o APT::Update::Error-Mode=any update; \
    apt-get -y upgrade; \
    apt-get -y --no-install-recommends install \
        ca-certificates nginx nginx-common qrencode \
        php8.4-fpm php8.4-cli php8.4-common php8.4-curl php8.4-gd \
        php8.4-mysql php8.4-apcu php8.4-opcache; \
    for p in php8.4-fpm php8.4-cli php8.4-common php8.4-curl php8.4-gd php8.4-mysql php8.4-opcache; do \
        v="$(dpkg-query -W -f='${Version}' "$p")"; \
        dpkg --compare-versions "$v" ge '8.4.28-1~deb13u1' || { echo "$p $v is below the security floor" >&2; exit 1; }; \
    done; \
    for p in nginx nginx-common; do \
        v="$(dpkg-query -W -f='${Version}' "$p")"; \
        dpkg --compare-versions "$v" ge '1.26.3-3+deb13u12' || { echo "$p $v is below the security floor" >&2; exit 1; }; \
    done; \
    for p in git php-pear; do \
        if dpkg-query -W -f='${Status}' "$p" 2>/dev/null | grep -q '^install ok installed$'; then apt-get -y purge "$p"; fi; \
    done; \
    rm -f /etc/nginx/sites-enabled/default; \
    ln -s /etc/nginx/sites-available/ocp.conf /etc/nginx/sites-enabled/ocp.conf; \
    rm -f /etc/php/8.4/fpm/pool.d/www.conf; \
    rm -rf /var/lib/apt/lists/* /tmp/ocp-apt

COPY docker/nginx/ocp.conf /etc/nginx/sites-available/ocp.conf
COPY docker/php/ocp-fpm.conf /etc/php/8.4/fpm/pool.d/ocp.conf
COPY docker/php/99-hardening.ini /etc/php/8.4/fpm/conf.d/99-hardening.ini
COPY docker/php/99-hardening.ini /etc/php/8.4/cli/conf.d/99-hardening.ini
COPY --chmod=0755 docker/entrypoint.sh /entrypoint.sh
COPY opensips-cp/ /var/www/html/opensips-cp/
COPY voip-cp/ /var/www/voip-cp/
COPY docker/vendor/ /tmp/ocp-vendor/
RUN set -eu; \
    mkdir -p /etc/ssl/certs; \
    chmod 0755 /etc/ssl/certs; \
    update-ca-certificates --fresh; \
    test -s /etc/ssl/certs/ca-certificates.crt; \
    chmod 0644 /etc/ssl/certs/ca-certificates.crt; \
    runuser -u www-data -- test -r /etc/ssl/certs/ca-certificates.crt; \
    vendor=/var/www/html/opensips-cp/web/common/vendor; \
    printf '%s  %s\n' fc9a93dd241f6b045cbff0481cf4e1901becd0e12fb45166a8f17f95823f0b1a "$vendor/jquery-3.7.1.min.js" | sha256sum -c -; \
    sh /tmp/ocp-vendor/install-d3.sh "$vendor"; \
    next=/var/www/voip-cp; \
    next_vendor="$next/web/common/vendor"; \
    install -m 0644 "$vendor/d3-7.9.0.min.js" "$next_vendor/d3-7.9.0.min.js"; \
    install -m 0644 "$vendor/d3-7.9.0.LICENSE" "$next_vendor/d3-7.9.0.LICENSE"; \
    cmp "$vendor/jquery-3.7.1.min.js" "$next_vendor/jquery-3.7.1.min.js"; \
    ln -sf /var/www/html/opensips-cp/config/db.inc.php "$next/config/db.inc.php"; \
    rm -rf /tmp/ocp-vendor; \
    for file in /var/www/html/opensips-cp/web/header.php "$next"/web/header.php "$next"/web/index.php "$next"/web/main.php "$next"/web/menu.php "$next"/web/product.php "$next"/config/products.inc.php; do php -l "$file"; done; \
    php-fpm8.4 -t

# Test on an unprivileged port, then restore both original listeners.
RUN set -eu; \
    site=/etc/nginx/sites-available/ocp.conf; \
    sed -i.bak '/^[[:space:]]*listen /s/80 default_server/8080 default_server/' "$site"; \
    nginx -t; \
    mv "$site.bak" "$site"

EXPOSE 80
ENTRYPOINT ["/entrypoint.sh"]
