# Modèle de données

```mermaid
erDiagram
    APP_USER ||--o{ VEHICLE : possède
    APP_USER ||--o{ TRIP : conduit
    VEHICLE ||--o{ TRIP : transporte
    TRIP ||--|{ TRIP_STOP : ordonne
    CITY ||--o{ TRIP_STOP : localise
    TRIP ||--o{ BOOKING : reçoit
    APP_USER ||--o{ BOOKING : réserve
    TRIP_STOP ||--o{ BOOKING : "montée"
    TRIP_STOP ||--o{ BOOKING : "descente"
    BOOKING ||--o{ REVIEW : permet
    APP_USER ||--o{ REVIEW : rédige
    APP_USER ||--o{ REVIEW : reçoit
```

Le même compte peut conduire et réserver. Le véhicule fixe une limite de places passagers. Le service de publication la contrôle et la clé étrangère composite impose que le véhicule appartienne au conducteur. Une étape contient une ville, une position unique par trajet, une heure UTC et un tarif vers l’étape suivante. La publication exige entre deux et douze étapes et des heures strictement croissantes.

La réservation relie deux **arrêts**, ce qui permet de distinguer deux passages dans une même ville. Des clés étrangères composites imposent leur appartenance au trajet. Le service impose une montée avant la descente. Une réservation dont la montée est à la position i et la descente à j occupe les tronçons i inclus à j exclu.

La réservation conserve le montant, le nombre de places et la date de confirmation. Une annulation conserve le montant et enregistre une date de remboursement simulé. Un avis relie le passager et le conducteur par la réservation. La contrainte d’unicité porte sur la réservation et l’auteur.

L’index ville/heure sert à rechercher un départ local. L’index trajet/statut sert à charger les réservations actives. La migration Doctrine crée le schéma relationnel. L’ORM lit le catalogue de villes. Les écritures transactionnelles et les lectures de parcours utilisent DBAL pour rendre les requêtes et le verrou explicites.

La table technique `demo_seed` enregistre la clé de chaque lot d’exemples. Le chargement peut être relancé dans la journée sans recréer les trajets du lot.
