# Installation locale

Prévoir Docker Engine avec accès au socket, le plugin Compose et un accès à Docker Hub et Packagist. Le conteneur utilise PHP 8.3. MySQL 8.0 stocke ses données dans un volume du projet Compose.

Depuis la racine du dépôt, copier `.env.example` vers `.env` à la première installation. Conserver le fichier `.env` s’il existe déjà. L’application installe les dépendances Composer, applique les migrations et charge les données de démonstration avant de servir http://localhost:8000. Les valeurs de l’exemple et les comptes de démonstration sont destinés à un usage local.

```sh
[ -f .env ] || cp .env.example .env
docker compose up --build -d
docker compose logs -f app
curl --fail http://localhost:8000/
docker compose exec app php bin/console list
docker compose exec app php bin/console dbal:run-sql 'SELECT 1'
```

## Démonstration

Les comptes `amina@example.test`, `youssef@example.test` et `salma@example.test` utilisent le mot de passe `Demo-EMC-2026`. À la première installation, Amina propose une place d’Agadir à Casablanca via Marrakech, avec un départ le lendemain à 08 h, heure du Maroc. Youssef peut réserver Agadir → Marrakech à 65 MAD et Salma Marrakech → Casablanca à 55 MAD. Une réservation Agadir → Casablanca devient impossible dès qu’un tronçon est complet. Le lien **Essayer Marrakech → Casablanca** utilise la date du prochain exemple correspondant. Pour tester le sélecteur visuel de quantité, se connecter avec Salma et ouvrir le trajet de Youssef Agadir → Marrakech → Casablanca → Rabat, qui propose trois places. Le total estimé se met à jour avec la quantité, et le paiement est simulé. Le chargement ajoute cinq exemples répartis sur les deux jours suivants. Relancer `docker compose exec app php bin/console app:demo` un autre jour pour générer un lot pour la nouvelle date. Le chargement répété le même jour conserve les trajets et réservations déjà présents.

## Tests et clone isolé

Créer la base dédiée `covoiturage_test` et lancer PHPUnit dans le conteneur PHP. La suite recrée ses tables dans cette base et exige MySQL 8. Lancer une seule suite à la fois.

```sh
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot' <<'SQL'
CREATE DATABASE IF NOT EXISTS covoiturage_test CHARACTER SET utf8mb4;
GRANT ALL ON covoiturage_test.* TO 'emc'@'%';
SQL
docker compose exec -T app vendor/bin/phpunit tests/BookingTest.php
```

Pour vérifier un clone isolé, démarrer le projet puis reprendre les deux commandes de test ci-dessus.

```sh
clone_dir=$(mktemp -d)
git clone --no-local . "$clone_dir/app"
cd "$clone_dir/app"
export COMPOSE_PROJECT_NAME=emc-relecture HTTP_PORT=18000
cp .env.example .env
docker compose up --build -d
curl --fail http://localhost:18000/
```

Le projet Compose et le port isolés permettent de garder le volume de développement. `docker compose down` conserve les volumes. Pour diagnostiquer un démarrage incomplet, consulter `docker compose ps` puis `docker compose logs app db`. Sur Fedora, le montage du code utilise le label SELinux `:Z`. Si le socket Docker est inaccessible, lancer ces commandes dans une session autorisée à l’utiliser. En cas de port occupé, définir `HTTP_PORT` avant le démarrage.

## Vérifications effectuées

Le 2 décembre 2026, Fedora avec Docker Compose 5.5.1. La configuration Compose, la syntaxe des scripts shell et JavaScript et la résolution statique des noms de routes et inclusions Twig ont été contrôlées. Le DDL et quatre assertions SQL ont été exécutés avec MariaDB 11.8.8 en mode bootstrap dans un répertoire temporaire, avec une base indépendante des données du projet.

Les requêtes de sélection des arrêts, du prochain trajet de démonstration et du tarif de la portion ont aussi été vérifiées sur MariaDB. La logique JavaScript du sélecteur a été exercée pour des capacités de 1, 3 et 20 places.

Le refus d’accès au socket Docker a bloqué le démarrage, le contrôle HTTP, la migration Symfony et la concurrence PHPUnit sur MySQL 8. PHP et Composer étaient absents de la session et la résolution DNS de Packagist a échoué. Le fichier `composer.lock` généré depuis une autre session est désormais suivi. Son empreinte correspond à `composer.json`. Le clone isolé a servi au contrôle statique de la configuration, et son démarrage reste à vérifier.

## Démonstration sous Traefik

Sur un VPS doté d’un Traefik Docker, cloner le dépôt dans le dossier des projets et créer `.env` avec `.env.example` comme modèle. Avant le premier démarrage public, définir `APP_ENV=prod`, `APP_DEBUG=0`, un `APP_SECRET` aléatoire et deux mots de passe MySQL aléatoires distincts. Utiliser des valeurs hexadécimales pour qu’elles puissent être incluses directement dans l’URL de connexion.

Définir `TRAEFIK_NETWORK`, `TRAEFIK_ENTRYPOINT` et `TRAEFIK_CERT_RESOLVER` selon la configuration du VPS. Définir `DEMO_HOST` avec le nom d’hôte choisi au moment du déploiement.

```sh
docker compose -f compose.yaml -f compose.traefik.yaml config --quiet
docker compose -f compose.yaml -f compose.traefik.yaml up --build -d
```

La surcharge raccorde uniquement le conteneur web au réseau Traefik et retire le port publié par défaut. MySQL reste sur le réseau interne du projet.
