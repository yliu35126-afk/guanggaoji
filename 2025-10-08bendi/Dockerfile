FROM php:7.4-fpm

# 设置工作目录
WORKDIR /var/www/html

# 安装基础依赖
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    zip \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# 安装Redis扩展
RUN pecl install redis-5.3.7 \
    && echo "extension=redis.so" > /usr/local/etc/php/conf.d/docker-php-ext-redis.ini

# 安装PHP扩展
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo \
        pdo_mysql \
        mbstring \
        zip \
        json \
        bcmath \
        gd

# 安装Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# 复制项目文件
COPY . /var/www/html

# 创建必要的目录
RUN mkdir -p /var/www/html/runtime \
    && mkdir -p /var/www/html/public/uploads \
    && mkdir -p /var/www/html/cert

# 设置权限
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 777 /var/www/html/runtime \
    && chmod -R 777 /var/www/html/public/uploads

# 暴露端口
EXPOSE 9000

# 启动PHP-FPM
CMD ["php-fpm"]