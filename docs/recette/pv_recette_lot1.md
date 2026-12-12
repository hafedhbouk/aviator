# Procès-verbal de recette — lot 1

Pour : la direction d'Aviator (signature) et le prestataire.

Modèle à compléter à la fin de la recette (D106). Il est signé par le super admin désigné par la direction (Q2).

## 1. Objet

Recette du lot 1 de l'application de gestion d'Aviator (modules A à K du cahier des charges), version **v1.0.0-rc.…**, installée sur l'environnement de recette.

| Élément | Valeur |
| --- | --- |
| Période de recette | du … au … |
| Version recettée | v1.0.0-rc.… (« Mon profil » ; archive `aviator-v1.0.0-rc.….tar.gz`, empreinte SHA-256 : …) |
| Participants | super admin : … ; admin du siège : … ; agences : Tunis …, Sousse …, Sfax …, Djerba … ; responsable technique : … |
| Cahier de recette | `docs/recette/cahier_de_recette_lot1.md`, version du … |
| Registre des anomalies | `docs/recette/anomalies.md`, état au … |

## 2. Résultats

| Élément | Résultat |
| --- | --- |
| Scénarios du cahier des charges (1 à 16, 19, 21) | … conformes sur 18 |
| Parcours par profil | … conformes sur … |
| Contrôles techniques (restauration, reprise, push, tablette) | … conformes sur 6 |
| Anomalies bloquantes ouvertes | **0** (condition de signature) |
| Anomalies majeures acceptées | … (liste au §3) |
| Anomalies mineures ouvertes | … |

## 3. Anomalies majeures acceptées

| N° | Description | Contournement | Échéance de correction |
| --- | --- | --- | --- |
| | | | |

## 4. Réserves

Réserves éventuelles de la direction (par exemple : pièces fiscales attendues du cabinet, réponses juridiques en attente) :

- …

## 5. Décision

☐ **Recette prononcée sans réserve.**
☐ **Recette prononcée avec les réserves du §4** et les anomalies majeures du §3, à corriger aux échéances indiquées.
☐ **Recette refusée** : motifs …

Après la signature, le responsable technique pose l'étiquette `v1.0.0` sur `main` (D107). Le workflow « Release » produit alors l'archive de production, et la mise en production suit `docs/mise_en_production.md`.

| | Nom | Date | Signature |
| --- | --- | --- | --- |
| Super admin, pour la direction d'Aviator | | | |
| Responsable technique | | | |
