# planb-form-api: immagine ufficiale di OpnForm con le nostre modifiche.
FROM jhumanj/opnform-api:2.10.0
COPY . /tmp/planb
RUN apk add --no-cache --virtual .ritocchi patch \
    && /tmp/planb/ritocchi.sh /usr/share/nginx/html \
    && apk del .ritocchi \
    && rm -rf /tmp/planb
ARG VERSIONE=2.10.0-pb.0
ENV APP_VERSION_DOCKER=$VERSIONE
