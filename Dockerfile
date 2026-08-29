FROM php:8.4-cli-alpine

WORKDIR /app

# CA certificates diperlukan untuk HTTPS
# cURL extension diperlukan oleh index.php
RUN apk add --no-cache \
        ca-certificates \
    && docker-php-ext-install curl

COPY index.php .

EXPOSE 8080

CMD ["php", "-S", "0.0.0.0:8080", "-t", "/app", "/app/index.php"]
