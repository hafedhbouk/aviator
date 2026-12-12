# Formation des utilisateurs — lot 1

Pour : le responsable technique, qui anime la formation des 6 utilisateurs d'Aviator en recette (phase 10, lot L10).

| Élément | Valeur |
| --- | --- |
| Public | Les 4 agents des agences, l'admin du siège, le super admin |
| Lieu | La recette (`recette.aviator.tn`), sur les postes et les tablettes des agences |
| Version | `v1.0.0-rc.N`, affichée en bas de « Mon profil » |
| Durée | 4 séances, environ 10 h d'animation, soit 1,5 j avec la préparation (estimation du plan, à confirmer) |
| Supports | Ce plan ; le [cahier d'exercices](exercices.md) ; les trois [guides utilisateurs](../guides/README.md), en PDF |
| Inclut | L'atelier avec les agences reporté depuis la phase 4 ([préparation](../rapports/atelier_phase_4_preparation.md)) |

## 1. Objectifs

À la fin de la formation, chaque utilisateur fait seul, sur la recette, les tâches de son profil :

- **agent** : trouver ou créer un client, réserver, faire un départ et un retour, facturer, encaisser, restituer une caution, ouvrir et clôturer la caisse ;
- **admin du siège** : tenir le parc et la maintenance, saisir les dépenses, établir un avoir, produire les exports du mois et le clôturer ;
- **super admin** : décider les approbations depuis son smartphone, gérer les comptes, lire le journal d'audit, utiliser le carnet d'adresses en connaissant ses limites.

Chacun sait aussi ce que l'application **refuse** et pourquoi : c'est la moitié des exercices. Ensuite, chacun déroule le [cahier de recette](../recette/cahier_de_recette_lot1.md) avec son compte.

## 2. Préalables

À cocher avant la première séance. Les préalables 1 à 4 sont communs avec l'[atelier](../rapports/atelier_phase_4_preparation.md) (son §1).

| N° | Préalable | Qui | Fait |
| --- | --- | --- | --- |
| 1 | Recette installée en `v1.0.0-rc.N` ; `aviator:check-environment` sans ERREUR ([installation](../installation_recette.md)) | Responsable technique | ☐ |
| 2 | Paramétrage réel saisi ([guide de saisie](../guide_saisie_parametrage.md)) : agences et horaires, catégories, saisons et grilles couvrant les deux semaines qui suivent la formation, options, moyens de paiement | Admin du siège | ☐ |
| 3 | Fiche société et mentions des factures saisies **sur la recette** : sans elles, **Valider** une facture est refusé, et les exercices de facturation sont impossibles | Super admin | ☐ |
| 4 | Un compte nominatif par personne : 4 agents, chacun rattaché à son agence ; l'admin du siège ; le super admin. Double authentification active pour l'admin et le super admin, avec leur smartphone | Super admin, responsable technique | ☐ |
| 5 | **Aucune donnée réelle dans la recette.** La répétition de la reprise avec les vrais fichiers se fait après la formation, ou la recette en est purgée avant ([procédure de bascule](../reprise/procedure_bascule.md), §7) | Responsable technique | ☐ |
| 6 | Données de démonstration chargées : `php artisan db:seed --class=DemoFleetSeeder`, dans le terminal de cPanel (§3) | Responsable technique | ☐ |
| 7 | Seuil de remise laissé à 0 % (Q10) : toute remise part en approbation, ce que les exercices utilisent | Super admin | ☐ |
| 8 | Notifications push autorisées sur le smartphone du super admin (**Profil → Mes notifications**, « Envoyer une notification d'essai ») | Super admin | ☐ |
| 9 | Guides imprimés ou envoyés en PDF (`scripts/guides-pdf.sh` sur le poste) ; cahier d'exercices imprimé, un par personne | Responsable technique | ☐ |
| 10 | Une tablette par agence, chargée, connectée à la recette (états des lieux, signature) | Agences | ☐ |

## 3. Données de formation

Toutes **fictives**. Deux sources :

- **Les données de démonstration** (`DemoFleetSeeder`, refusé en production). Par agence : 4 véhicules `DEMO-<agence>-NN`, dont un en maintenance, 2 clients « DEMO » et 3 réservations. S'y ajoutent : un véhicule à l'assurance expirée (`DEMO-…-90`), un client sur liste noire (« Client liste noire DEMO ») et un leasing. Le détail est au §2 de la [préparation de l'atelier](../rapports/atelier_phase_4_preparation.md#2-données-de-démonstration).
- **Ce que les stagiaires créent pendant les exercices** : des clients nommés « FORMATION <agence> <n> », avec des numéros de pièce et de permis fictifs de la forme `FORM-<agence>-<n>` et des téléphones en `00 000 0nn`.

Les réservations, contrats, factures et encaissements créés gardent leur numéro (RG-11) : ils ne se suppriment pas. Les numéros de la recette ne touchent pas ceux de la production, qui démarre sur une base neuve. Si la recette doit retrouver un état propre avant le cahier de recette, elle est réinstallée, ou restaurée depuis la sauvegarde prise avant la formation.

**Règles pour tous**, rappelées au début de chaque séance :

1. Chacun travaille avec **son** compte, et ne le prête pas.
2. Aucune vraie personne dans la recette : ni client, ni numéro, ni photo de pièce.
3. Aucune copie d'écran envoyée hors de l'entreprise.
4. Un comportement surprenant n'est pas « une erreur de manipulation » par défaut : on le note (§7).

## 4. Séances

| Séance | Public | Durée | Contenu | Exercices |
| --- | --- | --- | --- | --- |
| **1. Démonstration et atelier** | 4 agents, admin du siège ; super admin pour les approbations | 3 h 45 | Le déroulé de l'atelier, par écran partagé, avec la fiche de recueil des décisions | Démonstrations 1 à 15 de la [préparation de l'atelier](../rapports/atelier_phase_4_preparation.md) |
| **2. Le comptoir** | 4 agents, chacun sur son poste et sa tablette ; super admin joignable sur son smartphone | 3 h | Le fil rouge d'une location, de la recherche du client à la clôture de la caisse | A1 à A12 |
| **3. Le siège** | Admin du siège | 2 h | Parc, maintenance, dépenses, avoir, exports et clôture du mois | S1 à S8 |
| **4. La direction** | Super admin | 1 h 30 | Approbations, utilisateurs, audit, carnet d'adresses, réglages, sauvegardes | D1 à D8 |
| En autonomie | Agents | 45 min, le lendemain matin | Le retour en retard, sa facture et la retenue sur caution | A13 à A15 |

Les séances 1 et 2 peuvent se tenir le même jour, la 1 le matin. Les approbations de la séance 2 sont décidées par le super admin, en direct, sur son smartphone.

### 4.1 Séance 1 — démonstration et atelier

Suivre le déroulé du §3 de la [préparation de l'atelier](../rapports/atelier_phase_4_preparation.md#3-déroulé-2-h-30) et de son complément de la phase 5 (§6). Les décisions vont sur la fiche de recueil (§4 et §6 du même document), et non dans ce plan.

Points à souligner pour la formation, au fil de la démonstration :

- la recherche de client **exacte**, journalisée ; l'absence de liste de clients au comptoir (RG-14) ;
- le statut d'un véhicule, qui n'est jamais saisi : il suit les réservations, les contrats et les interventions ;
- la facture : brouillon, **Valider** (numéro, TVA, timbre, client figé), puis **Émettre** ; la correction par avoir ;
- les cautions, suivies à part, hors chiffre d'affaires.

### 4.2 Séance 2 — le comptoir

| Horaire | Exercices | Point d'attention |
| --- | --- | --- |
| 0:00 | Règles (§3), connexion, installation sur la tablette | Chacun son compte |
| 0:10 | A1 caisse, A2 et A3 clients | La recherche partielle qui ne trouve rien ; le doublon détecté |
| 0:30 | A4 réservation avec remise, A5 réservation sans véhicule et planning | La remise, motivée, part au super admin : il décide pendant A6 |
| 0:55 | A6 départ refusé, puis A7 départ complet | Lire le message de refus ; état des lieux sur la tablette |
| 1:35 | Pause | |
| 1:45 | A8 prolongation, A9 refus de liste noire | Prolongation sur une période déjà réservée |
| 2:00 | A10 retour anticipé, facture, encaissement en deux fois, clôture du contrat | La dernière période ne se facture qu'après le retour ; facture validée non modifiable |
| 2:30 | A11 accès refusés | « Page introuvable », journalisée |
| 2:40 | A12 clôture de caisse avec écart | Le motif obligatoire |
| 2:50 | Tour de table, auto-évaluation (§6) | |

### 4.3 Séance 3 — le siège

| Horaire | Exercices | Point d'attention |
| --- | --- | --- |
| 0:00 | S1 agence de travail, S2 véhicule et documents | Assurance échue : le véhicule devient indisponible |
| 0:25 | S3 maintenance, S4 dépense | Les réservations touchées par une immobilisation |
| 0:55 | S5 avoir partiel | Plafond au reste de la facture ; numéro sans trou |
| 1:15 | S6 contrôles de clôture et journaux, S7 clôture du mois | Clôturer le mois **précédent** fige ses documents : en recette seulement |
| 1:45 | S8 statistiques ; auto-évaluation | Exports en agrégats, sans colonne client |

### 4.4 Séance 4 — la direction

| Horaire | Exercices | Point d'attention |
| --- | --- | --- |
| 0:00 | D1 smartphone et notifications, D2 approbations | Le refus demande un motif |
| 0:20 | D3 utilisateurs et remplacement | Le compte désactivé garde son historique |
| 0:35 | D4 journal d'audit, D5 carnet d'adresses | Chaque consultation est journalisée, l'export aussi |
| 0:55 | D6 liste noire, D7 réglages et paramètres fiscaux | Fiscalité : seulement à partir d'une règle validée par le cabinet |
| 1:15 | D8 réouverture d'une période ; sauvegardes ; auto-évaluation | Le motif de réouverture ; prévenir le cabinet |

## 5. Feuille de présence

| Séance | Date | Nom | Profil | Agence | Signature |
| --- | --- | --- | --- | --- | --- |
| | | | | | |
| | | | | | |
| | | | | | |
| | | | | | |
| | | | | | |
| | | | | | |

## 6. Auto-évaluation

En fin de séance, chaque stagiaire coche la liste de son profil en tête de sa partie du [cahier d'exercices](exercices.md) (« Je sais faire seul » ou « À revoir »). Un « À revoir » donne lieu à une reprise de l'exercice, en séance ou pendant la recette, avant que la personne déroule le cahier de recette sur ce point.

## 7. Remarques et anomalies

- **Un comportement contraire au guide ou au résultat attendu d'un exercice** : c'est une anomalie possible. Elle va au [registre des anomalies](../recette/anomalies.md), avec l'exercice, l'heure, le compte et le message affiché.
- **Une demande d'évolution** (un champ en plus, un autre ordre des étapes) : elle va sur la fiche de recueil de l'atelier, pour être chiffrée avant tout développement.
- **Une question de paramétrage** (un prix, un délai, un seuil) : elle va à l'admin du siège ou au super admin, qui la règle dans **Paramétrage** si c'est de leur ressort.

## 8. Après la formation

1. Compte rendu `docs/rapports/formation_lot1.md` : présents, séances tenues, auto-évaluations, reprises à faire, anomalies inscrites. Il reprend aussi le compte rendu de l'atelier (`docs/rapports/atelier_phase_4.md`).
2. Les réponses de l'atelier sont reportées dans `docs/questions_ouvertes.md`.
3. La réserve « atelier avec les agences » (phases 1, 4 et 5) est levée dans `docs/projet.md`, et le point 22 de la [liste de mise en production](../mise_en_production.md) est coché.
4. Chacun commence le [cahier de recette](../recette/cahier_de_recette_lot1.md) avec son compte.
