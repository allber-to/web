FROM invoiceninja/invoiceninja-debian@sha256:05efd0913eb0d72d0246ec96d6cb6adf5ac3d3e59b9b91514b9f64b892f21c92 AS official

FROM official AS package
ARG OVERLAY_URL=https://github.com/allber-to/invoiceninja/releases/download/pagarme-overlay-083bcde68-1/overlay.tar.gz
ARG OVERLAY_SHA256=5af6e14d2f80713d673969d03fa19e3d59ac75930c4094987736920768fe97f6
RUN --mount=type=bind,target=/build \
    test -n "$OVERLAY_SHA256" \
    && if [ -n "$OVERLAY_URL" ]; then \
         curl --fail --silent --show-error --location "$OVERLAY_URL" -o /tmp/overlay.tar.gz; \
       else cp /build/overlay.tar.gz /tmp/overlay.tar.gz; fi \
    && printf '%s  %s\n' "$OVERLAY_SHA256" /tmp/overlay.tar.gz | sha256sum -c - \
    && mkdir /overlay \
    && tar -xzf /tmp/overlay.tar.gz -C /overlay \
    && find /overlay -type d -exec chmod 755 {} + \
    && find /overlay -type f -exec chmod 644 {} + \
    && rm /tmp/overlay.tar.gz

FROM official
# Originais de 15ea35e: um upgrade exige revisar o overlay antes da cópia.
RUN cd /var/www/html && printf '%s\n' \
      'c4489b59bdaee7d2d962b3a9ac6358adb58af660e42ec85145669cbfc2f09c03  app/Models/Gateway.php' \
      '28854e4c535dafe2407336bb89b82d8860352868f8c58d171f347a3880e962a6  app/Services/Invoice/InvoiceService.php' \
      '65194053d68498358627f13ecda41308eb0bba32e7fe354034c68e11c5e7b70b  app/Console/Kernel.php' \
    | sha256sum -c -
COPY --from=package --chown=www-data:www-data /overlay/ /var/www/html/
COPY --chmod=755 entrypoint.sh /usr/local/bin/allberto-init
COPY --chmod=755 supervisord /usr/local/lib/allberto/supervisord
COPY --chmod=644 zz-allberto-jit.ini /usr/local/etc/php/conf.d/zz-allberto-jit.ini
RUN --mount=type=bind,source=verify.php,target=/tmp/verify-overlay.php \
    php /tmp/verify-overlay.php
ENTRYPOINT ["/usr/local/bin/allberto-init"]
CMD ["supervisord", "-c", "/etc/supervisor/supervisord.conf"]
