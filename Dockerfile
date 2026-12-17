FROM php:8.2-cli

# Install ekstensi PHP untuk koneksi database MySQL
RUN docker-php-ext-install mysqli pdo pdo_mysql

WORKDIR /app
COPY . /app

# Jalankan PHP built-in server mengarah ke folder public
CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} -t public"]