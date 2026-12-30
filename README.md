# FinWay

Application mobile de covoiturage urbain et d'envoi d'objets.

## Architecture

| Partie | Technologie | Rôle |
|---|---|---|
| Mobile | Expo / React Native | Affiche l'application web dans une WebView |
| Web | HTML, CSS, JavaScript (`web/index.html`) | Interface de FinWay |
| API | PHP 8.3 avec Apache (`web/api/finway.php`) | Lit et enregistre les données |
| Base de données | MariaDB (compatible MySQL) | Base `finway_web`, créée automatiquement par l'API |

## Lancer avec Docker (déploiement)

```sh
cp .env.example .env        # puis changer DB_PASSWORD dans .env
docker compose up -d --build
docker compose ps
```

- Application : http://localhost:8080
- Test de l'API : http://localhost:8080/api/finway.php?action=ping
- Arrêter sans perdre les données : `docker compose down`

Deux conteneurs sont lancés : `web` (Apache, PHP, site et API) et `db` (MariaDB). Les données restent dans le volume `db_data`. La base n'est pas accessible depuis l'extérieur.

Le fichier `.env` contient le mot de passe et n'est jamais envoyé sur GitHub.

## Lancer l'application mobile (développement)

1. Double-cliquer sur `lancer-expo-go.bat`.
2. Scanner le QR code avec l'appareil photo (iPhone) ou Expo Go (Android).

Avec Docker, pour le développement seulement :

```sh
docker build -f Dockerfile.dev -t finway-expo-go .
docker run --rm -it -p 8081:8081 finway-expo-go
```

Si le téléphone joint le serveur web, les données sont enregistrées dans la base. Sinon, l'application utilise sa copie locale et les données restent dans le téléphone.

## Branches Git

- `main` : version stable
- `feature/github-actions-ci` : pipeline CI
- `feature/docker-file` : premier Dockerfile (développement)
- `feature/deploiement` : Docker de déploiement et CI/CD complet
- `feature/publication-image` : correction de la publication de l'image
- `feature/github-pages` : déploiement de l'interface web

Chaque branche est fusionnée dans `main` avec une Pull Request.

## Pipeline CI/CD (GitHub Actions)

| Job | Ce qu'il fait |
|---|---|
| Install and Build | Installe les dépendances, génère le HTML, vérifie la syntaxe PHP |
| Docker Build and Test | Construit l'image, lance `web` et `db`, teste la page et l'API |
| Publish Docker Image | Sur `main` seulement : publie l'image sur GitHub Container Registry |
| Deploy Web App | Sur `main` seulement : déploie l'interface web sur GitHub Pages |

Application en ligne : https://ossamaelmansouri.github.io/FinWay-Mobile/

## Limites

- L'infrastructure n'est pas encore automatisée avec Terraform.
- La version en ligne (GitHub Pages) contient seulement l'interface : les données restent dans le navigateur. La version complète, avec l'API et la base, se lance avec Docker.
