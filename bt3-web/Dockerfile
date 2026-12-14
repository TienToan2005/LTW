# Chạy website bằng PHP (máy chủ tích hợp sẵn của PHP) kèm extension pdo_mysql.
# Dùng qua docker compose, xem docker-compose.yml và README.md.
FROM php:8.3-cli
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "/app/public"]
