FROM php:8.4-cli

RUN docker-php-ext-install mysqli pdo pdo_mysql

WORKDIR /app
COPY . /app

CMD php -S 0.0.0.0:${PORT:-8080} -t /app
#redeploy 2
