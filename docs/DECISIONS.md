# Décisions du 2 décembre 2026

1. **Libération au point de descente.** Une place occupée sur Agadir → Marrakech peut être revendue sur Marrakech → Casablanca. Chaque tronçon reçoit son propre total de places occupées. La disponibilité d’un parcours est le minimum des places libres parmi ses tronçons.
2. **Prix proportionnel au parcours.** Chaque arrêt fixe le prix jusqu’au suivant en centimes de MAD. Le service additionne les tarifs du parcours, multiplie par la quantité et enregistre le total à la confirmation. Le tarif à l’arrêt final vaut zéro.
3. **Horaires et arrêts immuables après publication.** Cette règle vaut dès la publication, y compris avant une première réservation, pour simplifier la concurrence et préserver les horaires affichés. Le conducteur peut annuler avant le départ et publier un autre trajet.
4. **Réservations de groupe.** Toute quantité entière entre 1 et 20 est admissible si elle tient sur chaque tronçon et si la montée est future. Le conducteur ne peut pas réserver son propre trajet. Le sélecteur en forme de voiture règle cette quantité. Les passagers choisissent leur place à bord.
5. **Avis après arrivée.** Le trajet est considéré terminé à l’heure du dernier arrêt si son statut est toujours publié. Chaque participant peut noter l’autre une fois par réservation confirmée. Une réservation annulée ou un trajet futur ne permettent aucun avis. Le modèle s’appuie sur l’heure planifiée pour la fin du trajet.

## Paiement et annulations

Le paiement est simulé lors de la création de la réservation confirmée. Le passager peut annuler avant son heure de montée et libère les places sur son parcours. Le conducteur peut annuler avant le premier arrêt et entraîne l’annulation et le remboursement simulé de toutes les réservations confirmées. La mise à jour cible uniquement les réservations confirmées, ce qui conserve la première date de remboursement.

La transaction verrouille d’abord la ligne du trajet avec `SELECT … FOR UPDATE`, puis lit la disponibilité. Les autres opérations de réservation ou d’annulation de ce trajet attendent le même verrou. Le premier accès cohérent aux réservations s’effectue après l’obtention du verrou. La confirmation relit la capacité, même si l’écran de recherche indiquait une place. Les horaires sont enregistrés en UTC et les limites de la date recherchée sont calculées en heure du Maroc avant conversion.

## Périmètre

Les comptes de démonstration couvrent les rôles de conducteur et de passager. Les espaces permettent de créer des véhicules et des trajets, voir les passagers et leurs arrêts, annuler et consulter l’historique. Un espace d’administration global, l’inscription libre et les fournisseurs de routage restent à développer.
