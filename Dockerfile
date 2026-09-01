FROM php:8.5-cli-alpine

WORKDIR /app

# CA certificates diperlukan untuk HTTPS
# cURL extension diperlukan oleh index.php
RUN apk add --update libzip-dev curl-dev ca-certificates &&\
    docker-php-ext-install curl && \
    apk del gcc g++ &&\
    rm -rf /var/cache/apk/*


COPY index.php .

EXPOSE 8080

CMD ["php", "-S", "0.0.0.0:8080", "-t", "/app", "/app/index.php"]
