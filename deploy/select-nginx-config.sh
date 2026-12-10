#!/bin/sh
set -eu

if [ -s /etc/letsencrypt/live/happanohito.tokyo/fullchain.pem ] \
    && [ -s /etc/letsencrypt/live/happanohito.tokyo/privkey.pem ]; then
    cp /etc/nginx/nginx-https.conf /etc/nginx/conf.d/default.conf
else
    cp /etc/nginx/nginx-http.conf /etc/nginx/conf.d/default.conf
fi
