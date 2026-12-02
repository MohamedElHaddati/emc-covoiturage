# Covoiturage régional

EMC PFE Challenge · Sujet 3

Application de covoiturage régional en français. Le passager choisit ses arrêts de montée et de descente, voit sa portion sur l’itinéraire complet du conducteur et réserve une ou plusieurs places au tarif de cette portion. Le sélecteur en forme de voiture affiche le total en MAD selon le nombre de places choisi.

## Démarrer

Copier `.env.example` vers `.env` à la première installation, puis exécuter `docker compose up --build -d` et ouvrir http://localhost:8000 après le démarrage de PHP. Les prérequis, commandes de vérification et comptes de démonstration figurent dans [INSTALL.md](INSTALL.md).

Sur l’accueil, **Essayer Marrakech → Casablanca** ouvre une recherche avec la date d’un trajet de démonstration à venir. Le trajet d’Amina avec une seule place permet à Youssef et Salma de la réserver sur deux tronçons adjacents. Le trajet Agadir → Marrakech → Casablanca → Rabat permet d’essayer la réservation de groupe avec trois places.

La procédure de test utilise une base MySQL 8 dédiée. [Lancer PHPUnit](INSTALL.md#tests-et-clone-isolé)

## État de la réalisation

| Niveau | État |
| --- | --- |
| 1 · Modèle | Schéma et données de démonstration implémentés. DDL contrôlé sur MariaDB. L’administration se limite aux opérations proposées dans les espaces conducteur et passager. |
| 2 · Réservation | Tarification et capacité par tronçon, annulations et avis implémentés. Quatre assertions SQL exécutées sur MariaDB. La suite PHPUnit et la contention MySQL 8 restent à exécuter. |
| 3 · Parcours web | Itinéraire complet avec portion mise en évidence, choix visuel de la quantité et reprise de la réservation après connexion. Logique JavaScript et liens contrôlés. Parcours navigateur à vérifier. |
| 4 · Routage | Tarifs saisis à la publication. Intégrations Nominatim, OSRM et carte absentes. |
| 5 · Installation | Commande de lancement, migration et chargement de démonstration fournis. Configuration Compose contrôlée sur Fedora. Verrou Composer suivi. Démarrage complet à vérifier. |

Le [modèle](docs/MODELE.md) et les [décisions](docs/DECISIONS.md) décrivent les invariants et la transaction de réservation.
