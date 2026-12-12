# Reprise des données — mode d'emploi

> Phase 10 (J-07, Q21 ; décisions D95 à D100, D104). Plan : `docs/plans/phase_10.md`.

## Ce qui est repris

| Données | Fichier | Modèle |
| --- | --- | --- |
| Clients (~1 000) | `clients.xlsx` | `docs/import_clients_modele.md` (phase 7) |
| Véhicules du parc | `vehicules.xlsx` | `modeles_fichiers.md` §1 |
| Leasings et crédits en cours | `financements.xlsx` | §2 |
| Contrats en cours à la bascule | `contrats_en_cours.xlsx` | §3 |
| Cautions détenues | `cautions.xlsx` | §4 |
| Factures impayées de l'ancien système | `impayes.xlsx` | §5 |

Pas de reprise de l'historique (contrats terminés, factures soldées, chiffre d'affaires passé, Q60). Les réservations à venir sont saisies à la main par les agences avant la bascule (Q112).

## Calendrier

1. **Échantillons anonymisés** de chaque fichier (10 lignes, noms et numéros remplacés) : pour adapter la correspondance des colonnes.
2. **Fichiers complets** : simulation puis **répétition générale en recette**, avec rapprochement (D104).
3. **Bascule** : ancien système gelé, derniers fichiers extraits, import en production dans l'ordre, rapprochement signé par la direction. Procédure détaillée : `procedure_bascule.md` (lot L5).

## Où vont les fichiers réels

Les fichiers réels contiennent des données personnelles (loi 2004-63) :

- **jamais dans le dépôt Git** (le `.gitignore` refuse les tableurs de ce dossier), jamais par une messagerie ou un service de partage hébergé hors de Tunisie ;
- remis au responsable technique sur un support chiffré, ou déposés directement dans l'écran **Administration › Import et sauvegarde** de la recette par le super admin ;
- conservés sur le disque privé de l'application, supprimés de la recette après la bascule.

Seuls les échantillons **anonymisés** peuvent servir sur le poste de développement.

## Où se fait l'import

Écran **Administration › Import et sauvegarde** (super admin seul) : déposer le fichier, lire la simulation et télécharger le rapport d'anomalies, puis lancer l'import. En secours, dans le terminal de cPanel : `php artisan aviator:migrate <type> <fichier>` (simulation), puis avec `--import`. Chaque étape est journalisée.
