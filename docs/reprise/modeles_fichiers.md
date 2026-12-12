# Reprise des données — modèles de fichiers

> Phase 10, lot L0 (D95 à D100). **Proposition d'Aviator Laravel en attendant les fichiers réels (Q21).** Si vos fichiers actuels ont d'autres colonnes, l'import s'y adaptera par une table de correspondance : envoyez d'abord un **échantillon anonymisé** de chaque fichier (10 lignes suffisent, au format réel).
> Les clients se reprennent avec le modèle de la phase 7 : `docs/import_clients_modele.md`.

## Règles communes à tous les fichiers

- Format `.xlsx` (première feuille) ou `.csv` (UTF-8, séparateur `;`). Une ligne par objet. Première ligne : les en-têtes ci-dessous, dans n'importe quel ordre, sans tenir compte des accents ni de la casse ; colonnes inconnues ignorées et signalées.
- **Dates** : `JJ/MM/AAAA` ; **date et heure** : `JJ/MM/AAAA HH:MM` (heure de Tunis).
- **Montants** en dinars, 3 décimales au plus, virgule ou point décimal, **sans séparateur de milliers** (`1250,500`). Les montants HT et TTC sont ceux de vos documents : l'application ne calcule aucune taxe à la reprise.
- **Agence** : code `DJE` (Djerba), `SFX` (Sfax), `SOU` (Sousse), `TUN` (Tunis).
- **Référence d'origine** (`reference_origine`) : obligatoire dans chaque fichier. C'est le numéro de l'objet dans votre système actuel (numéro de contrat, de reçu, de facture…). Elle rend l'import **rejouable sans doublon** : une ligne dont la référence a déjà été importée est ignorée et signalée, jamais écrasée.
- **Ordre d'import** : paramétrage saisi → clients → véhicules → financements → contrats en cours → cautions → impayés. Un fichier est refusé si ce dont il dépend n'est pas encore importé.
- **Simulation d'abord** : chaque fichier est contrôlé sans rien écrire ; le rapport donne, ligne par ligne, ce qui sera importé, ignoré ou rejeté, avec la colonne en cause. Les valeurs des pièces d'identité et des permis ne sont jamais recopiées dans le rapport.

## 1. Véhicules — `vehicules.xlsx`

Un véhicule par ligne, **tous les véhicules du parc**, y compris ceux en location à la date de bascule.

| En-tête | Obligatoire | Contenu | Contrôle |
| --- | --- | --- | --- |
| `reference_origine` | Oui | Code du véhicule dans votre système (ou l'immatriculation) | Unique dans le fichier |
| `immatriculation` | Oui | Ex. `245 TU 1234` | Unique ; un véhicule déjà présent est ignoré et signalé |
| `numero_chassis` | Oui | VIN, 17 caractères en principe | Unique |
| `code_interne` | Non | Code court utilisé dans les agences | 16 caractères ; créé par l'application s'il est vide |
| `categorie` | Oui | Code de la catégorie saisi au paramétrage | Catégorie existante |
| `marque`, `modele` | Oui | Ex. `Renault`, `Clio` | 64 caractères |
| `annee` | Oui | Année du modèle | 4 chiffres |
| `couleur` | Non | | 32 caractères |
| `carburant` | Oui | `essence`, `diesel`, `hybride` ou `electrique` | Valeur de la liste |
| `boite` | Oui | `manuelle` ou `automatique` | Valeur de la liste |
| `agence_rattachement` | Oui | Agence propriétaire | Code d'agence |
| `agence_actuelle` | Non | Agence où se trouve le véhicule ; vide = agence de rattachement | Code d'agence |
| `kilometrage` | Oui | Kilométrage au compteur **le jour de la bascule** | Nombre entier |
| `date_acquisition` | Oui | Date d'achat ou de mise à disposition | Date dans le passé |
| `fournisseur_acquisition` | Non | Concessionnaire, tel que saisi dans les fournisseurs | Fournisseur existant |
| `mode_financement` | Oui | `comptant`, `credit` ou `leasing` | Valeur de la liste ; `credit` et `leasing` demandent une ligne dans le fichier des financements |
| `prix_achat_ht` | Si comptant | Prix d'achat HT | Montant |
| `apport` | Non | Apport initial versé | Montant |
| `duree_detention_mois` | Non | Durée de détention prévue (statistiques, Q19) | Nombre entier |
| `statut` | Non | Vide = disponible ; `maintenance` ou `indisponible` si le véhicule est immobilisé à la bascule | **`loue` et `reserve` refusés** : ils viennent des contrats et des réservations |
| `motif_indisponibilite` | Si `indisponible` | `sinistre`, `administratif` ou `autre` | Valeur de la liste |
| `assurance_compagnie`, `assurance_police`, `assurance_debut`, `assurance_fin`, `assurance_montant_ttc` | `assurance_fin` oui | Contrat d'assurance en cours | Dates valides ; **un véhicule sans assurance valide ne pourra pas partir** (scénario 10) |
| `visite_technique_fin` | Oui | Échéance de la visite technique | Date |
| `vignette_fin` | Oui | Échéance de la vignette | Date |
| `carte_grise_reference` | Non | Numéro de la carte grise | 64 caractères |

Les copies des documents (carte grise, attestation d'assurance) ne s'importent pas par le fichier : elles se déposent ensuite sur la fiche du véhicule.

## 2. Financements — `financements.xlsx`

Un financement en cours par ligne (leasing ou crédit), pour les véhicules marqués `credit` ou `leasing` (Q12).

| En-tête | Obligatoire | Contenu | Contrôle |
| --- | --- | --- | --- |
| `reference_origine` | Oui | Numéro du contrat de leasing ou de crédit | Unique |
| `immatriculation` | Oui | Véhicule financé | Véhicule déjà importé |
| `type` | Oui | `leasing` ou `credit` | Cohérent avec le mode du véhicule |
| `organisme` | Oui | Société de leasing ou banque, telle que saisie dans les fournisseurs | Fournisseur existant |
| `date_debut`, `date_fin` | Oui | Période du contrat | Fin après le début |
| `date_premiere_echeance` | Oui | | Date |
| `nombre_echeances` | Oui | Nombre total de loyers ou de mensualités | Nombre entier |
| `apport` | Non | Premier loyer majoré ou apport | Montant |
| `loyer_ht`, `loyer_ttc` | Oui | Montant d'une échéance | Montants ; TTC ≥ HT |
| `valeur_residuelle` | Leasing | Prix de levée d'option | Montant |
| `capital_emprunte`, `taux_interet` | Crédit | Taux annuel en %, ex. `9,25` | Montant ; nombre |
| `date_levee_option` | Non | | Date |

L'échéancier est **calculé par l'application** (le même que pour une saisie à la main). Les échéances antérieures à la bascule sont marquées « payées avant la reprise » : elles ne créent ni dépense ni encaissement (D96).

## 3. Contrats en cours — `contrats_en_cours.xlsx`

Les contrats dont le véhicule **est parti et n'est pas revenu** au moment de la bascule. Les réservations à venir ne figurent pas ici : les agences les saisissent dans l'application avant la bascule (Q112).

| En-tête | Obligatoire | Contenu | Contrôle |
| --- | --- | --- | --- |
| `reference_origine` | Oui | Numéro du contrat dans votre système | Unique ; conservé et affiché sur le contrat de l'application, qui reçoit aussi un numéro `CTR-` |
| `agence_depart` | Oui | | Code d'agence |
| `agence_retour` | Non | Vide = agence de départ | Code d'agence (Q3 : retour à l'agence de départ par défaut) |
| `immatriculation` | Oui | Véhicule loué | Véhicule importé, disponible sur la période restante |
| `client_numero_piece` | Particulier | N° de CIN, de passeport ou de carte de séjour du client | Client déjà importé (recherche par empreinte, la valeur n'est pas recopiée) |
| `client_matricule_fiscal` | Entreprise | | Client entreprise déjà importé |
| `conducteur_numero_permis` | Oui | Permis du conducteur principal | Conducteur connu (client particulier importé avec son permis, ou conducteur saisi) |
| `date_heure_depart` | Oui | Départ réel | Avant la bascule |
| `date_heure_retour_prevu` | Oui | Retour prévu | Après le départ |
| `kilometrage_depart` | Oui | Compteur au départ | Nombre entier |
| `carburant_depart` | Oui | Niveau en huitièmes, de `0` à `8` | Nombre entier |
| `tarif_journalier_ht` | Oui | Tarif convenu | Montant |
| `montant_location_ht` | Oui | Montant de la location prévue, hors options | Montant |
| `remise_ht` | Non | | Montant |
| `options` | Non | Codes des options séparés par `,`, avec la quantité : `CHILD_SEAT:1,GPS:1` (codes du paramétrage) | Options existantes et actives |
| `kilometrage_illimite` | Non | `oui` (par défaut) ou `non` | |
| `km_inclus_par_jour` | Si `non` | | Nombre entier |
| `caution_prevue` | Non | Montant de caution prévu | Montant |
| `deja_encaisse` | Non | Total déjà reçu sur ce contrat (acompte, location payée d'avance) | Montant ; repris comme « encaissement repris » (D98, Q109) |
| `deja_encaisse_mode`, `deja_encaisse_reference`, `deja_encaisse_date` | Si `deja_encaisse` | Mode : `especes`, `cheque`, `carte`, `virement` ou `traite` ; numéro du reçu d'origine | |

Le départ est enregistré comme **« départ repris »** : pas de photos ni de signature, avec la mention « Repris de l'ancien système le … » (D97). **Aucune facture n'est créée à la reprise** : elle sera émise au retour, comme pour tout contrat de l'application.

## 4. Cautions détenues — `cautions.xlsx`

Les cautions des contrats en cours, encore détenues à la bascule.

| En-tête | Obligatoire | Contenu | Contrôle |
| --- | --- | --- | --- |
| `reference_origine` | Oui | Numéro du reçu de caution | Unique |
| `contrat_reference_origine` | Oui | Numéro d'origine du contrat | Contrat en cours déjà importé |
| `montant` | Oui | Montant reçu | Montant |
| `mode` | Oui | `especes`, `cheque`, `carte` (empreinte) ou `virement` | Valeur de la liste |
| `reference_paiement` | Selon le mode | Numéro du chèque ou **référence d'autorisation** de l'empreinte | **Jamais de numéro de carte** : une ligne qui ressemble à un numéro de carte est rejetée (Q54) |
| `banque` | Non | Banque du chèque | 120 caractères |
| `date_reception` | Oui | | Date |

Les cautions en espèces sont suivies comme cautions détenues, **hors fond de caisse** par défaut (D99, Q111).

## 5. Impayés — `impayes.xlsx`

Les factures de l'ancien système **non soldées** à la bascule. Elles deviennent des **créances reprises**, pas des factures de l'application : elles gardent leur numéro d'origine et n'entrent ni dans les séries `AVI-` / `AV-` ni dans le journal des ventes (D100, Q110).

| En-tête | Obligatoire | Contenu | Contrôle |
| --- | --- | --- | --- |
| `reference_origine` | Oui | Numéro de la facture d'origine | Unique |
| `date_facture` | Oui | | Date avant la bascule |
| `agence` | Oui | Agence qui a facturé | Code d'agence |
| `client_numero_piece` ou `client_matricule_fiscal` | Oui | Client | Client déjà importé |
| `montant_ttc` | Oui | Montant total de la facture | Montant |
| `reste_du` | Oui | Montant restant dû à la bascule | Montant, > 0 et ≤ `montant_ttc` |
| `echeance` | Non | Date d'échéance | Date |
| `commentaire` | Non | Ex. relances déjà faites | 500 caractères |

## Rapprochement (D104)

Après chaque import, l'application produit un état : véhicules par agence et par statut, contrats en cours, total des cautions détenues par mode, total des créances reprises par agence. **Préparez les mêmes totaux depuis votre système actuel** : la direction signe le rapprochement avant l'abandon de l'ancien système. Un écart non expliqué suspend la bascule.

L'état se télécharge dans **Administration › Import et sauvegarde**, section « Rapprochement (D104) », bouton « Télécharger l'état à signer ». Il comporte une colonne « Ancien système » et une colonne « Écart expliqué » à remplir, puis une ligne de signature. Déroulé complet : `procedure_bascule.md` §6.
