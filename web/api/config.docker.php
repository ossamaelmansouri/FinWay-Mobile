<?php
// Connexion MySQL dans Docker : les valeurs viennent de docker-compose.yml et du fichier .env.
return [
    'host'     => getenv('DB_HOST') ?: 'db',
    'port'     => (int) (getenv('DB_PORT') ?: 3306),
    'user'     => getenv('DB_USER') ?: 'finway',
    'password' => getenv('DB_PASSWORD') ?: '',
    'database' => getenv('DB_NAME') ?: 'finway_web',
];
