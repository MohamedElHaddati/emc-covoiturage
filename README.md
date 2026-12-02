# Covoiturage régional

EMC PFE Challenge · Sujet 3

Application de covoiturage régional en français. Un passager choisit deux arrêts d’un trajet et réserve une ou plusieurs places sur les tronçons compris entre ces arrêts.

## Démarrer

Exécuter `./bin/start` puis ouvrir http://localhost:8000 après le démarrage de PHP. Les prérequis, commandes de vérification et comptes de démonstration figurent dans [INSTALL.md](INSTALL.md).

La démonstration suit le trajet Agadir → Marrakech → Casablanca. À la première installation, il part le lendemain et propose une place. Youssef et Salma peuvent l’occuper sur deux tronçons adjacents.

Tester les règles sur une base MySQL 8 dédiée avec `./bin/test-mysql`.

## État de la réalisation

| Niveau | État |
| --- | --- |
| 1 · Modèle | Schéma et données de démonstration implémentés. DDL contrôlé sur MariaDB. L’administration se limite aux opérations proposées dans les espaces conducteur et passager. |
| 2 · Réservation | Tarification et capacité par tronçon, annulations et avis implémentés. Quatre assertions SQL exécutées sur MariaDB. La suite PHPUnit et la contention MySQL 8 restent à exécuter. |
| 3 · Parcours web | Écrans français et actions protégées implémentés. Routes, inclusions et scripts contrôlés statiquement. Parcours navigateur à vérifier. |
| 4 · Routage | Tarifs saisis à la publication. Intégrations Nominatim, OSRM et carte absentes. |
| 5 · Installation | Commande de lancement, migration et chargement de démonstration fournis. Configuration Compose contrôlée sur Fedora. Démarrage complet et fichier `composer.lock` à vérifier et finaliser. |

Le [modèle](docs/MODELE.md) et les [décisions](docs/DECISIONS.md) décrivent les invariants et la transaction de réservation.
