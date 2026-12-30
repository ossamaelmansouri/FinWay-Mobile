# Image de déploiement FinWay : Apache + PHP + site web + API
FROM php:8.3-apache

# Extension utilisée par l'API pour parler à MySQL
RUN docker-php-ext-install pdo_mysql

WORKDIR /var/www/html
COPY . .

# Dans Docker, la connexion à la base vient des variables d'environnement
COPY api/config.docker.php api/config.php

EXPOSE 80
