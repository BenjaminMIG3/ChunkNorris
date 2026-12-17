# ChunkNorris — Apache 2 (SPA + proxy FCGI vers PHP-FPM)
ARG NODE_VERSION=22

# -----------------------------------------------------------------------------
# Stage 1 — build SPA (Vite lit .env à la racine du dépôt)
# -----------------------------------------------------------------------------
FROM node:${NODE_VERSION}-bookworm AS frontend-build

ARG VITE_API_URL=https://holy-tree.duckdns.org
ARG VITE_APP_NAME=ChunkNorris
ARG BUILD_REV=dev

WORKDIR /repo
RUN echo "$BUILD_REV" > /tmp/chunknorris-build-rev
COPY frontend/package.json frontend/package-lock.json* ./frontend/
RUN cd frontend && npm ci --no-audit --no-fund

COPY frontend/ ./frontend/
RUN printf 'VITE_API_URL=%s\nVITE_APP_NAME=%s\n' "$VITE_API_URL" "$VITE_APP_NAME" > .env \
    && cd frontend \
    && npm run build

# -----------------------------------------------------------------------------
# Stage 2 — Apache
# -----------------------------------------------------------------------------
FROM httpd:2.4-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        ca-certificates \
        openssl \
    && rm -rf /var/lib/apt/lists/* \
    && sed -i \
        -e 's/^#\(LoadModule rewrite_module\)/\1/' \
        -e 's/^#\(LoadModule proxy_module\)/\1/' \
        -e 's/^#\(LoadModule proxy_fcgi_module\)/\1/' \
        -e 's/^#\(LoadModule proxy_http_module\)/\1/' \
        -e 's/^#\(LoadModule ssl_module\)/\1/' \
        -e 's/^#\(LoadModule socache_shmcb_module\)/\1/' \
        -e 's/^#\(LoadModule headers_module\)/\1/' \
        -e 's/^#\(LoadModule remoteip_module\)/\1/' \
        /usr/local/apache2/conf/httpd.conf \
    && printf '\nInclude conf/extra/chunknorris.conf\n' >> /usr/local/apache2/conf/httpd.conf \
    && mkdir -p /var/www/frontend/dist /var/www/certbot /etc/letsencrypt \
    && printf '%s\n' '<html><body>ChunkNorris</body></html>' > /var/www/frontend/dist/index.html

COPY docker/apache/chunknorris.conf.template /usr/local/apache2/conf/extra/chunknorris.conf.template
COPY docker/apache/ssl-vhost.conf.template /usr/local/apache2/conf/extra/ssl-vhost.conf.template
COPY docker/apache/docker-entrypoint.sh /usr/local/bin/apache-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/apache-entrypoint \
    && chmod +x /usr/local/bin/apache-entrypoint \
    && cp /usr/local/apache2/conf/extra/chunknorris.conf.template \
          /usr/local/apache2/conf/extra/chunknorris.conf

COPY --from=frontend-build /repo/frontend/dist/ /var/www/frontend/dist/

EXPOSE 80 443
ENTRYPOINT ["apache-entrypoint"]
CMD ["httpd-foreground"]
