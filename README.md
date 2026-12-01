# Covoiturage régional
PFE Challenge EMC · Sujet 3

Squelette Symfony 7.4, Doctrine ORM et MySQL 8. La route GET / affiche le nom du projet. Les trajets, réservations, données de démonstration et tests restent à développer. Aucun niveau revendiqué à ce stade.

## Démarrage local
Avec Docker et Compose v2, copier `.env.example` vers `.env`. Remplacer les trois valeurs provisoires par des chaînes alphanumériques aléatoires distinctes, puis lancer `docker compose up --build`. Ouvrir http://localhost:8000. Le premier démarrage télécharge les dépendances. Ajouter le fichier composer.lock obtenu au prochain commit.

Pour vérifier la connexion MySQL, lancer `docker compose exec app php bin/console dbal:run-sql 'SELECT 1'`.

## Premier incrément
Modéliser un trajet et ses étapes ordonnées. Générer et relire la première migration, puis insérer un trajet Agadir–Marrakech–Casablanca pour tester la capacité sur chaque tronçon.
