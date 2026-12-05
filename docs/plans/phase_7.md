# Plan de la phase 7 — CRM et recommandations

| Élément | Valeur |
| --- | --- |
| Phase | 7. CRM et recommandations (lot 1) |
| Branche | `phase/07-crm`, créée le 04/12/2026 depuis `main` (`b1f3fd9`, fusion de la pull request n° 12) |
| Budget | **21 j** de référence ; projeté **20,75 j**, car la table `customer_recommendations` a été créée en phase 4. **Seuil d'alerte : 25,2 j** (référence + 20 %). Le plan prévoit **20 j** (§4) |
| Statut | **Plan validé le 04/12/2026** (lots, décisions D60 à D66, application par défaut de Q17, Q48, Q64, Q65, Q66) ; **lots L1 à L10 réalisés** ; rapport `docs/rapports/phase_7.md` remis, en attente de validation |
| Critère d'acceptation | **Scénario 13** vert : l'admin du siège ou un utilisateur d'agence tente d'ouvrir le carnet d'adresses complet ou d'exporter les clients ; refus, tentative journalisée. **Scénario 14** vert : client mis sur liste noire à Tunis ; alerte à Djerba dès la recherche ; réservation bloquée sans dérogation du super admin. **Import des clients avec rapport des doublons et des anomalies** |
| Sources | Cahier, module K (K-01 à K-18), §3.1, §6.3, RG-14 à RG-16 ; D11, D13, D15, D17, D24, D40, D46 ; Q17, Q18, Q48, Q64 à Q67, Q77 ; fiches UI `docs/ui/ecrans/15-relation-client.md` (BO-CRM-Recherche, BO-Carnet, BO-Client-Fiche, BO-Recos, BO-CRM) ; `docs/modele_donnees.md` (tables de la phase 7) |

## 0. Préalables et réserves héritées

**Préalables propres à cette phase**, signalés et non bloquants pour le développement :

1. **Cadre juridique des recommandations et de la liste noire.** Le cahier (§4.11) demande sa validation par le conseil juridique **avant la phase 7** : motifs factuels, durée de conservation, droit d'accès du client (Q17, Q67). Il n'existe pas à ce jour. Le plan applique les valeurs par défaut de Q17 : liste fermée de motifs, plus un commentaire factuel ; durée de conservation **vide**, donc aucune purge. La phase peut être développée, mais la mise en production de la liste noire reste soumise à la réponse du conseil juridique et au récépissé de déclaration à l'INPDP (Q67, phase 10).
2. **Échantillon du fichier des ~1 000 clients (Q18).** Il faut un échantillon anonymisé, d'au moins 50 lignes, au format réel (Excel, colonnes, encodage), pour écrire l'import (lot L7). Sans lui, l'import est écrit sur un modèle de colonnes proposé par nous, avec un risque de reprise. **C'est le seul point qui peut retarder la phase.**

**Réserves héritées**, toujours prioritaires de ton côté :
- installation de la recette (phase 2) ;
- saisie du paramétrage (phase 3) ;
- atelier avec les agences et remesure du planning (phase 4) ;
- essai sur une vraie tablette (phase 5) ;
- mentions légales des factures (phase 6).

## 1. Périmètre

### Déjà en place (phases 4 et 5)

- **Recherche exacte (D24, `CustomerSearch`) :** par nom complet, pièce, permis ou téléphone ; 10 résultats au plus ; journal `customer_access` sans la valeur recherchée ; 30 recherches par heure au plus.
- **Création minimale au comptoir (D40, `CreateCounterCustomer`) :** détection des doublons par empreinte et contrôle de la liste noire.
- **Recommandations (`AddRecommendation`, `CustomerRiskGate`) :** ajout seul (RG-16) ; niveau effectif valable dans toutes les agences ; blocage de la réservation et du contrat ; dérogation par approbation (D46).
- **Conducteurs (`drivers`) :** permis et pièce chiffrés, retrouvés par empreinte.

Il manque les écrans, la fiche complète, le carnet, l'import, la proposition de liste noire, les interactions et le suivi.

### Dans la phase

| Exigence | Contenu |
| --- | --- |
| K-04, K-05, K-10, D24 | Page **Rechercher un client** (BO-CRM-Recherche) : critère en contrôle segmenté, carte du résultat limitée au contrat, alerte de vigilance ou de liste noire, « + Nouveau client » avec doublons. Onglet « Recherche » de la barre du super admin sur smartphone (03-navigation) |
| D11, Q64 | Accès à une fiche pour l'admin et l'agence : seulement si le client a été trouvé par **leur** recherche depuis moins de 8 h (`crm.search_grant_hours`, table `customer_search_grants`), ou s'il a un document actif dans leur agence ; sinon 404, journalisé dans `customer_access` |
| K-01, K-07, K-13 | **Fiche client** complète (BO-Client-Fiche) : identité, particulier ou entreprise (matricule fiscal, RNE), coordonnées, pièce et permis (chiffrés, affichés masqués), conducteurs associés, agence d'origine, source d'acquisition, parrain (K-13, colonne existante). **Consentement** aux messages commerciaux, avec sa date, en ajout seul (`customer_consents`). Modification par `App\Domain\Crm`, journalisée |
| K-02 | **Vue d'ensemble** sur la fiche : réservations, contrats, factures, impayés, cautions, sinistres (dossiers de dommage), interactions, recommandations ; portée par agence pour l'agence (RG-13) |
| K-03, RG-14, D13, scénario 13 | **Carnet d'adresses** (BO-Carnet) pour le **super admin seul** : liste, filtres, export ; chaque consultation et chaque export journalisés. Refus journalisé pour les autres profils. **Contrôle des fuites indirectes** : recherche globale de Filament, sélecteurs de client (réservation, facture, imputation), exports de tableaux, relations, adresses de page, recherche de tableau, notifications |
| K-08, K-09, K-11, RG-15, RG-16, Q65, Q66, scénario 14 | Page **Recommandations et liste noire** (BO-Recos). Saisie d'une recommandation par tout utilisateur après une location. **Proposition de liste noire** par une agence ou l'admin, transformée en demande d'approbation de type `blacklist` (D46) ; client affiché en « vigilance » pendant l'attente (Q65). Validation ou refus par le super admin. Sortie de liste noire par le super admin seul, par une nouvelle recommandation (Q66). Historique en ajout seul |
| K-10, Q48 | **Alertes** de vigilance et de liste noire, partout et dans toutes les agences : recherche, fiche, nouvelle réservation, contrat, conducteurs additionnels (contrôlés sur pièce et permis, Q48) |
| K-06, Q18 | **Import** des clients existants depuis Excel : modèle de colonnes, **simulation obligatoire** (aucune écriture), rapport des doublons et des anomalies, import par lots, reprise sans double import. Commande Artisan et page réservée au super admin |
| K-14 | **Journal des interactions** : appel, e-mail, visite, réclamation, litige ; objet, texte, suite donnée ; sur la fiche, dans la portée de l'agence |
| K-15 | **Réclamations** : responsable, statut (ouverte, en cours, traitée), échéance, délai de traitement |
| K-16, K-17, D15 | Page **Suivi clients** (BO-CRM) : segments (particuliers, entreprises, fidèles, inactifs depuis X mois, meilleurs clients) **réservés au super admin** (D15) ; rappels de suivi assignés |

### Hors phase

| Exigence | Raison |
| --- | --- |
| K-12 (P2) | Avantages des clients recommandés (remise, caution réduite) : les règles ne sont pas définies par la direction. Proposé en phase 9, ou sur décision (D65) |
| K-18 (P3) | Notifications groupées aux clients consentants : lot 2. Le bouton « Notifier (lot 2) » reste absent |
| I-18, I-19 | Répartition et meilleurs clients en statistiques : phase 9. Le segment « meilleurs clients » de K-16 est fait ici |
| Purges (Q17, Q20, Q77) | Tâche de purge en phase 9, une fois les durées fixées |
| Compte client, pièces envoyées par le client | Lot 2 (phase 11) |

## 2. Décisions proposées (à valider)

| N° | Décision proposée | Raison |
| --- | --- | --- |
| **D60** | Accès à une fiche pour l'admin et l'agence (D11, Q64) : autorisation créée par une recherche exacte de l'utilisateur, valable **8 h** (`crm.search_grant_hours`, réglable par le super admin), **ou** document actif dans son agence (réservation ou contrat non clos, facture impayée, caution en cours). Toute autre ouverture renvoie 404 et est journalisée | Empêche de parcourir le carnet en changeant le numéro dans l'adresse de la page (RG-14) |
| **D61** | Proposition de liste noire = demande d'approbation de type `blacklist`, avec un motif de la liste fermée et un commentaire factuel. Pendant l'attente, le client est affiché et traité en « vigilance » (Q65) : alerte, mais pas de blocage. Validée : recommandation effective « liste noire », blocage immédiat dans les 4 agences (RG-15). Refusée : statut `rejected`, aucun effet. Sortie par le super admin seul, par une nouvelle recommandation (Q66) | Q65, Q66 par défaut ; réutilise les approbations de la phase 5 |
| **D62** | Niveaux et motifs (Q17) : les 4 niveaux du cahier ; motifs en liste fermée réglable par le super admin (par exemple « impayé », « dommage non réglé », « retard grave », « comportement », « document falsifié », « autre motif factuel ») ; commentaire facultatif sauf pour « autre », avec la mention « motif factuel uniquement ». Durée de conservation vide, aucune purge. **Les recommandations ne sont jamais visibles par le client** | Q17 par défaut ; cadre juridique en attente |
| **D63** | Import (K-06) : fichier `.xlsx` ou `.csv` ; modèle de colonnes fourni ; **simulation obligatoire** avant l'import réel. Doublons, dans le fichier ou avec la base (même pièce, permis ou téléphone, par empreinte) : **non importés**, listés au rapport. Ligne sans pièce ni permis : importée avec le statut « à compléter », **sans pouvoir louer** tant que la pièce ou le permis n'est pas saisi (respect de D40). Rapport téléchargeable sur le disque privé, journalisé. Import par paquets de 200 lignes, reprenable sans double import (clé de ligne) | K-06, D40 ; hébergement mutualisé : pas de traitement long en une seule requête |
| **D64** | Segments (K-16) : calculés à la demande, sans tâche permanente ; « inactifs depuis X mois » réglable (`crm.inactive_months`, **6** par défaut) ; « fidèles » = au moins 3 locations sur 12 mois (`crm.loyal_min_rentals`) ; « meilleurs clients » = 20 premiers en chiffre d'affaires HT net des avoirs sur 12 mois. Super admin seul (D15) | D15 ; valeurs par défaut réglables |
| **D65** | K-12 (avantages des clients recommandés) **non développé** en phase 7, faute de règles. Nouvelle question à la direction (Q98) | Ne pas inventer de règle de remise ni de caution |
| **D66** | Consentement (K-07) : un seul canal, la **notification push** (lot 2) ; ni SMS ni e-mail commercial (hors périmètre) ; ajout seul, la dernière entrée fait foi, avec sa date et sa source (comptoir, import, espace client) | K-07, RG-20 ; périmètre |

## 3. Modèle de données

Tables prévues par `docs/modele_donnees.md` pour la phase 7 :

| Table | Contenu |
| --- | --- |
| `customer_search_grants` | `user_id`, `customer_id`, `expires_at` ; index (`user_id`, `customer_id`, `expires_at`) (D60) |
| `customer_consents` | `customer_id`, `channel` (`push`), `granted`, `recorded_at`, `source`, `recorded_by` N ; ajout seul (D66) |
| `customer_interactions` | `customer_id`, `agency_id`, `user_id`, `type`, `subject`, `body`, `follow_up` N, `occurred_at` ; index (`customer_id`, `occurred_at`) |
| `complaints` | `customer_id`, `agency_id`, `assigned_to` N, `subject`, `body`, `status`, `due_on` N, `resolved_at` N, `interaction_id` N |
| `customer_follow_ups` | `customer_id` N, `segment` N, `assigned_to`, `due_on`, `done_at` N, `note` |
| `customer_imports`, `customer_import_rows` **[ajout]** | Fichier (chemin privé, SHA-256), état (simulé, importé), compteurs ; une ligne par ligne du fichier : clé, résultat (importée, doublon, anomalie), message, client créé (D63) |
| `customers` | Colonnes ajoutées : `needs_completion` BOOLEAN (import sans pièce ni permis, D63) ; `import_row_id` N |

`customer_segments` et `customer_segment_members` ne sont pas créées : les segments sont calculés à la demande (D64). C'est un écart au modèle de données, à reporter dans `docs/modele_donnees.md`.

## 4. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | --- |
| **L1. Données et accès aux fiches** | Migrations du §3 ; autorisations de recherche (D60) ; `CustomerPolicy::view` (super admin, autorisation valide ou document actif) ; refus journalisés | Accès par autorisation, expiration, document actif, numéro deviné dans l'adresse : 404 et journal | 1,5 j |
| **L2. Recherche et création au comptoir** | Page BO-CRM-Recherche ; carte du résultat ; « + Nouveau client » (D40, doublons) ; onglet « Recherche » du super admin sur smartphone | Recherche par critère ; refus d'une recherche partielle ; création en doublon refusée ; rendu à 390 px | 1,5 j |
| **L3. Fiche client** | BO-Client-Fiche : identité, type, matricule et RNE, coordonnées, pièce et permis masqués, conducteurs, origine, source, parrain ; modification par `UpdateCustomer` (journalisée, empreintes recalculées, doublons) ; consentement (D66) ; client « à compléter » | Modification et journal ; doublon à la modification ; consentement en ajout seul ; fiche hors portée : 404 | 2,5 j |
| **L4. Vue d'ensemble** | Onglets ou cartes : réservations, contrats, factures et impayés, cautions, sinistres, interactions, recommandations ; portée par agence | L'agence ne voit que les documents de son agence ; le super admin voit tout | 1,5 j |
| **L5. Carnet d'adresses et fuites** | BO-Carnet (super admin) : liste, filtres, export journalisé ; audit des fuites indirectes et tests d'architecture correspondants | **Scénario 13** ; recherche globale, sélecteurs, exports et relations sans fuite pour l'admin et l'agence | 2,5 j |
| **L6. Recommandations et liste noire** | BO-Recos ; saisie après location ; proposition, approbation `blacklist` (D61), vigilance pendant l'attente ; sortie par le super admin ; alertes partout, conducteurs compris (Q48) ; carte dans la file d'approbations du tableau de bord | **Scénario 14** ; ajout seul ; approbation et refus ; alerte dans les 4 agences ; conducteur sur liste noire | 3 j |
| **L7. Import des clients** | Modèle de colonnes, simulation, rapport, import par paquets, reprise ; commande `aviator:import-customers` et page du super admin (D63) | Fichier de 1 000 lignes avec doublons internes et externes, anomalies, ligne sans pièce ; reprise sans double import | 3 j |
| **L8. Interactions et réclamations** | Journal des interactions sur la fiche ; réclamations (statut, responsable, échéance, délai) ; liste des réclamations | Portée par agence ; délai calculé ; journal | 1,75 j |
| **L9. Segments et rappels** | Page BO-CRM : segments du super admin (D64) ; rappels de suivi assignés et cochés | Effectifs des segments sur un jeu connu ; segments refusés à l'admin et à l'agence | 1,5 j |
| **L10. Droits, revue, rapport** | Matrice des droits de la phase 7 ; parcours manuels au navigateur ; revue de la branche ; rapport | Matrice par profil ; `composer check` | 1,25 j |
| **Total** | | | **20 j** |

## 5. Risques

| Risque | Effet | Parade |
| --- | --- | --- |
| Échantillon du fichier client absent (Q18) | Import à reprendre | Modèle de colonnes publié dès le lot L1 ; import écrit en dernier (L7) |
| Fuite indirecte du carnet (RG-14) | Non-conformité grave | Lot L5 dédié ; tests d'architecture sur les sélecteurs et la recherche globale ; contrôle par profil dans la matrice |
| Cadre juridique non validé (Q17, Q67) | Liste noire inutilisable en production | Motifs fermés, aucune purge, mise en production conditionnée (phase 10) |
| Import long sur l'hébergement mutualisé | Délai dépassé | Paquets de 200 lignes, reprise ; commande Artisan dans le terminal de cPanel en secours |
| Données sensibles dans les interactions | Données personnelles exposées | Portée par agence ; texte jamais repris dans les notifications (RG-20) ; aucune donnée sensible dans les journaux |

## 6. À valider

1. Les lots et leur charge (20 j pour un budget de 21 j).
2. Les décisions D60 à D66.
3. L'application par défaut de Q17, Q48, Q64, Q65 et Q66.
4. Le préalable Q18 : envoi d'un échantillon anonymisé du fichier des clients, si possible avant le lot L7.
5. La nouvelle question Q98 (K-12, avantages des clients recommandés), à transmettre à la direction.

## 7. Suivi de la charge

| Lot | Prévu | Réalisé | Cumul | Écart |
| --- | --- | --- | --- | --- |
| L1. Données et accès aux fiches | 1,5 j | 1,25 j | 1,25 j | −0,25 j |
| L2. Recherche et création au comptoir | 1,5 j | 1,5 j | 2,75 j | −0,25 j |
| L3. Fiche client | 2,5 j | 2,25 j | 5 j | −0,5 j |
| L4. Vue d'ensemble | 1,5 j | 1,25 j | 6,25 j | −0,75 j |
| L5. Carnet d'adresses et fuites | 2,5 j | 2,5 j | 8,75 j | −0,75 j |
| L6. Recommandations et liste noire | 3 j | 2,75 j | 11,5 j | −1 j |
| L7. Import des clients | 3 j | 2,75 j | 14,25 j | −1,25 j |
| L8. Interactions et réclamations | 1,75 j | 1,5 j | 15,75 j | −1,5 j |
| L9. Segments et rappels | 1,5 j | 1,25 j | 17 j | −1,75 j |
| L10. Droits, revue, rapport | 1,25 j | 1 j | 18 j | −2 j |

### Écarts du lot L1

- `customer_search_grants` : **unique** (`user_id`, `customer_id`), une ligne prolongée à chaque recherche, au lieu de l'index à trois colonnes (historique des recherches déjà dans `customer_access`).
- « Caution en cours » : la caution n'a pas de colonne de statut ; elle est active tant que reçu − restitué − retenu est positif (même calcul que `Deposit::status()`).
- Fiche client provisoire (`CustomerResource`, page de consultation seule, hors menu et hors recherche globale) pour porter la route et son contrôle d'accès ; contenu complet au lot L3, liste (carnet) au lot L5.
- Création ou retrouvaille d'un client au comptoir (D40) : ouvre aussi la fiche à son auteur pour 8 h, comme une recherche exacte.
- Modèle de colonnes de l'import publié dès L1 : `docs/import_clients_modele.md` (parade au risque Q18).
- Réglages `crm.*` (D60, D64) sur la page « Relation client » du paramétrage.

### Écarts du lot L2

- Page `CustomerSearchPage` à l'adresse `/admin/recherche-clients` (et non `/admin/clients/recherche`, déjà prise par la fiche `/admin/clients/{numéro}`).
- Carte du résultat construite par `App\Domain\Crm\CustomerCard` (domaine, réutilisée par la réservation) : initiales, nom, type, agence d'origine, niveau de recommandation, nombre de contrats non annulés (toutes agences), 4 derniers caractères du permis et validité, « à compléter ». Aucune coordonnée. Le test de la forme du résultat (`CounterCustomerTest`) liste désormais ces clés.
- Alerte de vigilance ou de liste noire : agence et date de la dernière recommandation effective ; le motif n'est pas affiché sur la carte (fiche et écran des recommandations, lots L3 et L6).
- « Nouvelle réservation » ouvre la réservation avec `?client=` : le client n'est repris que si l'utilisateur peut ouvrir sa fiche (D60), sinon le paramètre est ignoré.
- Champs de la création au comptoir mis en commun (`App\Filament\Forms\CounterCustomerFields`) entre la réservation et la page.
- Menu : section « Clients » avec « Recherche de clients » (libellé court « Clients » sur le rail) ; onglets smartphone « Recherche » (super admin) et « Clients » (agence). Carnet, Recommandations et Suivi clients restent absents jusqu'à leurs lots (C24).
- Rendu comparé à la capture `BO-CRM-Recherche` à 1 440 et 390 px (compte local `qa.ui.agence`) : un débordement horizontal à 390 px (bouton radio masqué hors de la rangée de pastilles) a été corrigé.

### Écarts du lot L3

- **Fuite corrigée** : par défaut, la page de consultation de Filament recopie tous les attributs du client dans l'état Livewire envoyé au navigateur (téléphone, e-mail, adresse), même pour l'agence. `ViewCustomer::fillForm()` ne remplit plus rien ; la fiche n'affiche que ce que renvoie `App\Domain\Crm\CustomerProfile`. Test : la page de la fiche ouverte par l'agence, état Livewire (`wire:snapshot`) compris, ne contient aucune coordonnée. Les autres pages de consultation seront vérifiées au lot L5.
- **Droits de modification (valeur par défaut, à confirmer)** : l'admin et l'agence modifient l'identité, la pièce et le permis d'un client dont ils peuvent ouvrir la fiche ; les coordonnées (téléphone, e-mail, adresse) et le parrain restent réservés au super admin (RG-14). Contrôle dans `UpdateCustomer`, pas seulement dans le formulaire.
- Choix du parrain (K-13) reporté au lot L5 : un sélecteur de client est une fuite possible du carnet ; il sera traité avec les autres sélecteurs.
- Numéros de pièce et de permis jamais affichés en clair, même au super admin : fin du numéro seulement (3 caractères sur la fiche, comme la capture ; 4 sur la carte de la recherche). Champ vide à la modification = numéro conservé ; empreintes recalculées ; doublon de pièce ou de permis sur une autre fiche refusé (K-05).
- Chaque ouverture de fiche est inscrite au journal `customer_access` (`customer_record_viewed`), avec l'identifiant du client et le motif d'accès (carnet, recherche, document actif), sans autre donnée.
- Consentement : un consentement identique à celui en vigueur est refusé (pas de doublon d'historique) ; l'entrée est en ajout seul (modification et suppression refusées par le modèle).
- Pas de fil d'Ariane sur la fiche tant que le carnet (liste des clients) n'existe pas (lot L5) ; le menu « Recherche de clients » reste actif sur la fiche.

### Écarts du lot L4

- **Portée** : la capture `BO-Client-Fiche` (vue de l'agence de Sousse) montre des contrats de Sfax. Le plan validé et RG-13 s'appliquent : l'utilisateur d'agence ne voit que les documents et les chiffres de ses agences, avec la mention « Chiffres et documents de vos agences seulement (RG-13) » ; le super admin et l'admin voient les 4 agences. Calcul dans `App\Domain\Crm\CustomerOverview`, agence filtrée pour l'utilisateur passé en paramètre (et non par `AgencyScope`, qui dépend de l'utilisateur connecté).
- Tuiles : **Locations** (contrats non annulés) ; **CA · 12 mois** (HT des factures validées, émises ou créditées sur 12 mois glissants, net des avoirs de la période, comme D64) ; **Impayés** (reste dû, `InvoiceBalance`) ; **Retards** (retour au-delà de la tolérance `pricing.late_tolerance_minutes`, ou contrat en cours dont le retour prévu est dépassé) ; **Sinistres** (dossiers de dommage). Aucune nouvelle règle.
- Liste : réservations (sauf celles transformées en contrat, montrées par leur contrat), contrats avec leurs factures, cautions et sinistres, factures sans contrat ; du plus récent au plus ancien ; 30 documents au plus par type, avec « N sur M » au-delà. Lien vers un document seulement si sa policy l'autorise.
- La carte « Recommandations » (troisième colonne de la capture) arrive au lot L6 ; d'ici là, la liste occupe deux colonnes. « Interactions (K-14) » au lot L8.
- Smartphone (390 px) : les trois compteurs sur une rangée, chaque montant sur toute la largeur (montants coupés sur deux lignes sinon).
- Rendu comparé à la capture à 1 440 et 390 px (compte local `qa.ui.agence`, client de développement de Sousse).

### Écarts du lot L5

- **Faille corrigée (D60)** : `SaveReservation` et `OpenContract::atCounter` acceptaient n'importe quel numéro de client existant. Un utilisateur d'agence pouvait réserver pour un client deviné (numéro modifié dans l'état Livewire de la page de réservation), puis ouvrir sa fiche par « document actif ». Les deux actions exigent désormais que l'utilisateur puisse ouvrir la fiche du client (recherche exacte, création au comptoir ou document actif) ; sinon refus « retrouvez-le d'abord par la recherche exacte », journalisé dans `customer_access`. La liste des résultats de recherche de la page de réservation est verrouillée (`#[Locked]`). Conséquence sur les tests existants des phases 4 à 6 : leurs clients, créés directement en base, sont désormais « retrouvés » par l'utilisateur avant la réservation (assistant de test `customerFoundBy()`, qui passe par `CustomerRecordAccess::grant`, comme la recherche).
- **Carnet d'adresses** (`ListCustomers`, `App\Domain\Crm\AddressBook`) : super admin seul. Les autres profils voient l'état « accès refusé » de la fiche UI (texte de la maquette, profil réel), la tentative est journalisée (`access_denied`, `address_book`), aucune ligne n'est lue. Ouverture (`address_book_viewed`) et export (`address_book_exported`, nombre de clients et filtres) journalisés ; la valeur recherchée n'est jamais inscrite (`search: true`), comme D24.
- Recherche du carnet partielle (nom, téléphone, e-mail) : réservée au super admin, qui détient le carnet ; la recherche exacte (D24) reste la seule pour les autres profils.
- Sans recommandation effective, le carnet affiche le niveau « Standard », niveau par défaut (K-08) ; le filtre « Standard » inclut ces clients.
- Filtre « Segment » de la maquette : au lot L9, avec les segments (D64).
- **Export Excel** (OpenSpout, déjà installé par Filament, déclaré en dépendance directe) : coordonnées, agence d'origine, **type et numéro complet de la pièce, validité ; numéro complet du permis du particulier (dernier conducteur enregistré), validité** (décision du 04/12/2026 ; d'abord livré sans ces numéros), locations, CA 12 mois, recommandation, consentement, date de création. Fichier temporaire supprimé après l'envoi, aucune copie conservée sur le serveur. Pas d'export par la file d'attente de Filament (table `exports`, notifications) : aucun export générique.
- CA 12 mois : une seule règle, `App\Domain\Crm\CustomerRevenue`, partagée par la fiche (L4), le carnet et les segments (L9).
- **Parrain (K-13)** : choisi par le super admin dans la modification de la fiche, par une recherche dans le carnet ; les autres profils n'ont pas le champ et `UpdateCustomer` le refuse.
- **Audit des fuites indirectes** (`CustomerLeakAuditTest`) : aucune ressource cherchable par la recherche globale de Filament ; aucun sélecteur de client alimenté par la base (relation ou liste de tous les clients) ; aucun export générique de Filament, et deux téléchargements seulement dans `app/` (rapport de configuration fiscale, carnet) ; cartes et résultats de recherche sans coordonnée ; `?client=` deviné ignoré. Les listes métier (réservations, contrats, factures, encaissements) n'affichent que le nom (D13) et n'ont pas de recherche sur le client. Les approbations n'affichent que le nom, le niveau et le nombre de réservations.
- **Exposition connue, non modifiée** : la facture validée garde un instantané du client (nom, matricule, RNE, adresse), mention de la facture imprimée par l'agence (phase 6). L'agence voit donc l'adresse d'un client sur ses propres factures, comme sur le document papier.
- **Rendu comparé à la capture BO-Carnet** (1440 px) : colonne « Type » affichée à partir de 1536 px et e-mail tronqué à 26 caractères (titre au survol), pour que le tableau tienne sans défilement horizontal à 1440 px avec le menu latéral ; filtres appliqués dès le choix (pas de bouton « Appliquer », absent de la maquette). Sur mobile, le tableau défile horizontalement (écran de bureau réservé au super admin).

### Écarts du lot L6

- **Proposition de liste noire (D61)** : une ligne `proposed` dans `customer_recommendations`, liée à sa demande d'approbation `blacklist` (objet : le client). Ajout seul (RG-16) : la proposition n'est jamais modifiée ; la décision est portée par la demande. Validée : une recommandation effective « liste noire » est ajoutée **dans la transaction de la décision** (`ApprovalEffects::withinDecision`), reprise de la proposition (auteur, agence, motif). Refusée : aucun effet. Le statut `rejected` de l'énumération, inutilisé, est retiré.
- **Vigilance pendant l'attente (Q65)** : `CustomerRiskGate::levelOf` renvoie « vigilance » tant qu'une proposition attend (sauf client déjà sur liste noire), partout : carte de recherche, fiche, carnet, répartition de BO-Recos. Seule une liste noire **effective** bloque, conducteurs additionnels compris (Q48).
- **Saisie** : tout utilisateur qui peut ouvrir la fiche (D60), refus journalisé sinon. Le super admin inscrit directement sur liste noire. Il ne peut rien saisir pour un client dont une proposition attend : il doit d'abord la trancher (évite deux listes noires effectives). Une seule proposition en attente par client.
- **Sortie de liste noire (Q66)** : un client sur liste noire ne change de niveau que par le super admin, **quel que soit le niveau saisi** (sinon une simple « vigilance » d'une agence lèverait le blocage).
- **Agence de la proposition** : l'agence courante de l'utilisateur ; pour l'admin en « Toutes agences », l'agence d'origine du client (`approval_requests.agency_id` obligatoire).
- **« Après une location » (K-09)** : non imposé. Le « contrat concerné » est facultatif, choisi parmi les contrats du client visibles de l'utilisateur (RG-13). À confirmer si la direction veut l'exiger.
- **Motifs (D62, Q17)** : liste fermée réglable par le super admin (Paramétrage › Relation client, `crm.recommendation_reasons`). Valeur par défaut : motifs de D62, plus trois motifs positifs pour « Recommandé » (location sans incident, règlements à l'échéance, client fidèle) et « réservation non honorée » (maquette). **À valider par le conseil juridique (Q17)**. Commentaire obligatoire pour « autre motif factuel » (5 caractères au moins). Un motif retiré de la liste reste affiché par son code.
- Les tests des phases 4 à 6 utilisaient des motifs libres (« fraude ») : remplacés par des codes de la liste. Le test « recommandations réservées au super admin en phase 4 » est remplacé par le refus à l'agence qui n'a pas retrouvé le client, la règle ayant changé (D61). Les données de démonstration (`DevSampleDataSeeder`) utilisent la liste ; les données déjà en base de développement gardent leurs anciens codes, affichés tels quels.
- **Fiche (BO-Client-Fiche)** : action « + Recommandation » (niveaux en cartes, alerte « proposée au super admin » pour une liste noire hors super admin), carte « Recommandations » en troisième colonne (historique, proposition en attente ou refusée, niveau par défaut à la création de la fiche). L'alerte cite l'agence, la date et le libellé du motif ; le commentaire n'apparaît que dans l'historique.
- **BO-Recos** : menu « Recommandations » pour les 3 profils, libellé court « Recos » sur le rail de la tablette (absent de la maquette). Demandes en attente : propositions de liste noire et dérogations, super admin seul (le composant refuse de s'ouvrir aux autres, 403), « Refuser » en bouton à contour, décisions de la session. Dernières recommandations : filtres Niveau et Agence ajoutés (absents de la maquette), **aucune recherche par nom** (RG-14), date complète (jj/mm/aaaa) au lieu de « 27/11 », motif et date masqués sur smartphone.
- **Lien vers la fiche dans les listes** : affiché seulement si l'utilisateur peut ouvrir la fiche, par `CustomerRecordAccess::canOpen`, **sans journaliser de refus** : `CustomerResource::canView` aurait inscrit un refus `access_denied` pour chaque ligne affichée.
- File d'approbations du tableau de bord et demande d'approbation : type « Liste noire », nom du client, lien vers la fiche ; notification de la décision avec « Ouvrir la fiche ».

### Validation des points ouverts des lots L1 à L6 (04/12/2026)

Validés par le responsable technique : Q48, Q64, Q65, Q66 (répondues) ; Q17 (développement sur la liste par défaut, production soumise au conseil juridique) ; Q67 (avant la mise en production) ; Q18 (import développé sur des données de test). Écarts acceptés : contrat concerné facultatif (K-09) ; droits de modification de la fiche ; portée RG-13 de la fiche pour l'agence ; adresse sur les factures ; écarts d'interface du carnet, de la recherche et de BO-Recos. **Changement** : numéros complets de pièce et de permis ajoutés à l'export du carnet (voir les écarts du lot L5). Q98 : proposition de règles dans `docs/questions_ouvertes.md`, non codée (D65).

### Écarts du lot L7

- **Données de test** (décision du 04/12/2026, Q18) : l'import suit le modèle `docs/import_clients_modele.md` ; testé sur un fichier généré de 1 000 lignes (doublons internes et externes, anomalies, lignes sans pièce ni permis). L'import réel attend le fichier d'Aviator ; si ses colonnes diffèrent, la reconnaissance des en-têtes est à compléter (petite reprise).
- **Colonnes reconnues automatiquement** : en-têtes sans accents, casse ni ponctuation, avec quelques synonymes (`Téléphone`, `Tél`, `GSM`, `E-mail`, `N° de pièce`, `Agence`…) ; colonnes inconnues ou en double ignorées et signalées. **Pas d'écran de correspondance manuelle** (étape « 2. Colonnes » de la maquette réduite à ce constat) tant que le fichier réel n'est pas connu. Fichier refusé sans `type` ni `agence_origine`, ou sans `nom` ni `raison_sociale` ; 5 000 lignes au plus ; 5 Mo au plus par la page.
- **Doublons non importés (D63)**, au lieu des « doublons fusionnés » de la maquette : même pièce, même permis ou même téléphone, par empreinte, qu'une ligne précédente du fichier (« que la ligne N ») ou qu'un client en base ; la fiche existante n'est pas modifiée. Le téléphone suffit à écarter une ligne (D63), alors qu'au comptoir il ne donne qu'un avertissement.
- **Lignes rejetées** : la colonne en cause est nommée, **jamais la valeur** (rapport et page). Une CIN de moins de 8 chiffres est rejetée (zéro initial perdu par une colonne Excel au format nombre) : rien n'est deviné. Un permis sur une ligne « entreprise » est rejeté (ses conducteurs se saisissent sur la fiche). `pays` et `nationalite` : code à deux lettres (colonne de la fiche), précisé dans le modèle.
- **Fiche « à compléter »** (ni pièce ni permis) : importée avec `needs_completion` ; **réservation et contrat refusés côté serveur** (`CustomerRiskGate::assertComplete`, appelé par `SaveReservation` et `OpenContract`, au comptoir comme depuis une réservation) jusqu'à la saisie de la pièce ou du permis sur la fiche, qui lève la mention. Aucune dérogation possible.
- **Simulation obligatoire** : le fichier est copié sur le disque privé (`imports/customers`, nom aléatoire, SHA-256) et contrôlé sans écrire de client ; l'import réel exige la même empreinte (fichier inchangé). Un fichier déjà importé (même empreinte) est refusé. Le fichier source est conservé sur le disque privé, comme le rapport (purge avec les autres pièces, Q20).
- **Import par paquets de 200 lignes** : chaque paquet est une transaction sous le verrou de création des clients (D38) ; chaque ligne traitée est inscrite dans `customer_import_rows` (unique par numéro de ligne) avec le client créé, d'où une reprise sans double import. Page : un paquet par rafraîchissement (`wire:poll`, aucun traitement long dans une requête) ; s'il est interrompu, l'import reprend à la réouverture de la page. Commande `aviator:import-customers` (simulation seule par défaut, `--import`, `--resume=N`, `--user=` d'un super admin) en secours dans le terminal de cPanel.
- **Rapport** (xlsx, disque privé) : une ligne par ligne du fichier (ligne, client, résultat, détail, traitement), réécrit après l'import. Téléchargement par le super admin seul, journalisé (`customer_access`, sans valeur). Le test d'audit des fuites (`CustomerLeakAuditTest`) admet ce troisième téléchargement dans `app/`.
- **Droits** : super admin seul, par la permission du carnet complet (`customers.address_book`, RG-14) plutôt qu'une permission nouvelle ; refus journalisé (`access_denied`, cible `customer_import`). Menu « Import et sauvegarde » (Administration, libellé court « Outils »).
- **Page BO-Outils** : bloc « Import des clients depuis Excel » seul ; « Sauvegardes » (J-08) et « Mes notifications » (J-13) relèvent d'autres phases. Tuile « prêts à importer » = clients complets ; le bouton « Importer N clients » compte aussi les fiches « à compléter », qui sont importées (la maquette les excluait du nombre). Aucun consentement importé (pas de colonne au modèle : consentement absent, D66).
- Rendu comparé à la capture `BO-Outils` à 1 440 et 390 px (compte local `qa.ui.sa`, dépôt d'un `.xlsx` fictif dans le navigateur). Constat hors lot : la page de connexion renvoie une erreur 500 (« No hint path defined for [layouts] ») quand un utilisateur déjà connecté y revient ; présente dans le journal depuis le 03/12, à traiter à part.

### Écarts du lot L8

- **Saisie** (« + Interaction » sur la fiche, BO-Client-Fiche) : tout utilisateur qui peut ouvrir la fiche (D60), refus journalisé. Types : appel entrant, appel sortant, e-mail, visite, réclamation, litige (K-14) ; objet court, compte rendu, date (passée), suite donnée facultative. Règles : `App\Domain\Crm\Actions\RecordInteraction`.
- **Portée (RG-13)** : l'interaction et la réclamation appartiennent à l'agence courante de l'auteur (agence d'origine du client pour le siège en « Toutes agences ») ; l'agence ne lit et ne traite que celles de ses agences, le super admin et l'admin toutes. La carte K-14 de la fiche le signale à l'agence. Policies `CustomerInteractionPolicy`, `ComplaintPolicy` (aucune suppression).
- **Réclamation (K-15)** : ouverte par une interaction « réclamation » **ou « litige »** (même suivi). Responsable parmi les utilisateurs actifs de l'agence et le siège, par défaut l'auteur ; échéance proposée par le nouveau réglage `crm.complaint_due_days` (**3 jours, Q99**), modifiable. Statuts : Ouverte, En cours, Traitée.
- **Traitement** (« Traiter », page « Suivi clients ») : « Traitée » exige la suite donnée, inscrite sur l'interaction d'origine et datée (`resolved_at`) ; rouvrir efface la date. La suite donnée d'une réclamation ne se saisit qu'en la traitant ; celle des autres interactions se complète sur la fiche (`RecordFollowUp`).
- **Délai** : par réclamation, en jours de calendrier (« traitée en 2 jours le… », « le jour même ») ; délai moyen = moyenne des durées exactes des réclamations traitées sur 12 mois, à une décimale (`brick/math`), dans la portée de l'utilisateur. Réclamation en retard (échéance passée, non traitée) signalée.
- **Aucune notification au responsable** désigné (non demandé par K-15 ; à ajouter avec les rappels si la direction le souhaite). **Aucun texte dans les journaux** (RG-20) : objet, compte rendu et suite donnée exclus de l'audit (test).
- **Page « Suivi clients » (BO-CRM)** : menu des 3 profils (03-navigation §2), après « Recommandations » ; lot L8 : bloc « Réclamations (K-15) » seul (à traiter par échéance, puis 10 dernières traitées). Segments et rappels au lot L9 ; tuiles d'indicateurs, meilleurs clients et répartition (I-18, I-19) avec les statistiques. « Ouvrir le carnet d'adresses » pour le super admin seul.
- Rendu comparé aux captures `BO-Client-Fiche` (carte « Interactions (K-14) » sous l'identité) et `BO-CRM` à 1 440 et 390 px (compte local `qa.ui.agence`) : statut d'une réclamation répété à côté de son badge, corrigé.

### Écarts du lot L9

- **Segments (K-16, D64)** : calculés à la demande sur les 4 agences (`App\Domain\Crm\CustomerSegments`), sans table ni tâche. Cinq segments : particuliers et entreprises (type de la fiche), fidèles (au moins `crm.loyal_min_rentals` contrats non annulés partis sur 12 mois), meilleurs clients (20 premiers en CA HT net des avoirs sur 12 mois, `CustomerRevenue`, CA positif), inactifs. La maquette montre quatre cartes ; la fiche UI et K-16 en citent cinq : « Particuliers » est ajouté.
- **Inactifs** : aucun contrat non annulé parti depuis `crm.inactive_months` mois, **fiche créée avant cette date**. Un client importé sans location y figure ; un client créé récemment, non. « Entreprises » = type entreprise, sans exiger le matricule fiscal (mention de la maquette non retenue : un matricule manquant n'en fait pas un particulier).
- **Super admin seul (D15)** : bloc « Segments » et bouton « + Rappel pour un segment » absents pour l'admin et l'agence, rien n'est calculé pour eux ; accès par la permission du carnet complet (`customers.address_book`), comme l'import. « Voir la liste » ouvre le **carnet filtré** par le nouveau filtre « Segment » (premier filtre, comme la maquette), journalisé avec les autres filtres de l'export. « Notifier (lot 2) » (K-18) absent.
- **Rappels de suivi (K-17)** : texte court (255 caractères), responsable, date à faire ; pour un client (« + Rappel » sur la fiche, accès D60, journalisé en refus) ou pour un segment (super admin, responsable parmi les utilisateurs qui ont accès aux segments). Chacun voit les rappels qui lui sont assignés ou qu'il a créés, le super admin tous (`CustomerFollowUpPolicy`, pas d'agence sur un rappel) ; case à cocher et décocher par le responsable, l'auteur ou le super admin. À faire par date, puis ceux cochés depuis 7 jours (« fait »). **Aucune notification** ni rappel automatique (pas de tâche planifiée) ; texte absent du journal d'audit (RG-20).
- Le bouton « + Rappel » s'ajoute à l'en-tête de la fiche, après « + Recommandation » (absent de la maquette, qui ne prévoit pas où créer un rappel).
- Tuiles d'indicateurs, meilleurs clients et répartition de la maquette (I-18, I-19) : phase 9, statistiques.
- Rendu comparé à la capture `BO-CRM` à 1 440 et 390 px (compte local `qa.ui.sa`) : segments, réclamations et rappels ; carnet filtré par segment.

### Écarts du lot L10

- **Matrice des droits** (`tests/Feature/Rights/Phase7AccessMatrixTest.php`) : 9 écrans × 3 profils (super admin, admin, agent de Sfax) ; capacités réservées au super admin (carnet, export, segments, import, décision d'approbation, réglages) ; réclamation, interaction et rappel de Sousse refusés à l'agent de Sfax par la policy et par 6 actions du domaine, sans écriture ; refus de fiche journalisé ; page « Suivi clients » sans les documents de l'autre agence.
- **Parcours au navigateur** des 7 écrans de la phase avec `qa.ui.agence` et `qa.ui.sa` : statuts conformes, aucune erreur de console, aucun débordement à 390 px. L'admin du siège n'a pas de compte local : couvert par la matrice.
- `docs/modele_donnees.md` : types d'interaction corrigés (`call_in`, `call_out` au lieu de `call`).
- **Revue de la branche** : aucun défaut bloquant (rapport, §10). Erreur 500 de la page de connexion pour un utilisateur déjà connecté (relevée au lot L7) : antérieure à la phase, non corrigée, signalée.
