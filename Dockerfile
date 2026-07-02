FROM serversideup/php:8.5-fpm-nginx

# Base image inherits STOPSIGNAL SIGQUIT from php:fpm, which s6-overlay's
# PID 1 ignores: docker stop / ECS then hangs until SIGKILL. s6 shuts down
# cleanly on SIGTERM.
STOPSIGNAL SIGTERM

USER root
COPY --chmod=755 ./docker/s6-rc.d/ /etc/s6-overlay/s6-rc.d/
USER www-data
