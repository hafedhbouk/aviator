# Écrans · Relation client (module K)

Règle structurante : **le carnet d'adresses complet et tout export de clients sont réservés au super admin** (K-03, RG-14). L'admin siège et les agences n'accèdent aux clients que par la **recherche exacte** (K-04). Les recommandations et la liste noire sont internes, factuelles, en ajout seul, et **jamais visibles par le client** (K-08 à K-11, RG-16, L-12).

---

## BO-CRM-Recherche · Rechercher un client

| | |
| --- | --- |
| Maquette | `BO-CRM-Recherche` · 1 440 px · capture : [BO-CRM-Recherche.png](../captures/BO-CRM-Recherche.png) |
| Profils | SA, AS, AG |
| Filament | Page libre `CustomerSearchPage` |
| Exigences | K-04, K-05, K-10, RG-14 |

**Objectif.** Retrouver **un** client précis pour une réservation ou un contrat, sans jamais exposer la liste des clients.

**Structure.**

1. H1 « Rechercher un client », sous-titre « Recherche exacte uniquement : aucune liste complète ni export pour les agences (K-04, RG-14) » ; « + Nouveau client ».
2. Formulaire : critère en contrôle segmenté **Pièce d'identité · Permis · Téléphone · Nom exact** (`role="radiogroup"`) ; champ unique adapté au critère ; « Rechercher ».
3. Zone de résultat :
   - Avant recherche : `x-av.state` « ⌕ Saisissez un numéro de pièce, de permis, un téléphone ou le nom exact · Les fiches s'affichent une par une, avec les seules informations nécessaires au contrat. »
   - Client trouvé : carte (initiales, nom, type, agence d'origine, nombre de locations, badge de recommandation, permis : fin du numéro et validité) ; actions « Nouvelle réservation » (principal), « Ouvrir la fiche » ; mention « Coordonnées complètes masquées : téléphone … » (selon la réponse à Q4).
   - Client en vigilance : même carte + alerte `warning` « ▲ Client en vigilance · motif factuel saisi par l'agence de Sfax le 12/10/2026… Alerte visible dans les 4 agences (K-10) ».
   - Aucun résultat : `no-result` + « + Créer ce client ».

**Règles.** Aucun résultat sans critère ; pas de recherche partielle sur le nom pour AS et AG ; résultats limités aux informations nécessaires au contrat. Les boutons « Démonstration : client trouvé · client en vigilance · aucun résultat » de la maquette **n'existent pas en production**.

**Responsive.** Smartphone : critère en pastilles, champ 48 px, carte résultat pleine largeur.

**Dépendances.** BO-Client-Fiche, BO-Resa-Creation, BO-Recos.

---

## BO-Carnet · Carnet d'adresses

| | |
| --- | --- |
| Maquette | `BO-Carnet` · 1 440 px (+ état « admin siège » refusé) · capture : [BO-Carnet.png](../captures/BO-Carnet.png) |
| Profils | **SA uniquement** ; tout autre profil voit l'état `forbidden` |
| Filament | `CustomerResource` · `ListCustomers` (policy SA) |
| Exigences | K-03, K-07, K-16, RG-14, J-04 |

**Structure.**

1. H1 « Carnet d'adresses », sous-titre « 1 012 clients · réservé au super admin (K-03) » ; « Exporter en Excel ».
2. Bandeau `info` : « ◉ Consultation journalisée. Chaque ouverture du carnet et chaque export sont inscrits au journal d'audit (RG-14). »
3. Filtres : recherche « Nom, téléphone, e-mail… », Segment ▾, Agence ▾, Type ▾, Recommandation ▾, Consentement ▾.
4. Tableau : Client · Type · Téléphone · E-mail · Agence · Locations · CA 12 mois · Recommandation · Consentement (K-07, avec date) ; pagination « 1–8 sur 1 012 clients ».

**Export.** Confirmation « Exporter 1 012 clients ? Le fichier contient des données personnelles… » ; l'export et ses filtres sont journalisés.

**Accès refusé (AS, AG).** `x-av.state forbidden` : « Le carnet d'adresses est réservé au super admin · Connecté en tant qu'admin siège. La tentative d'accès a été enregistrée dans le journal d'audit (scénario de recette 13). Pour trouver un client, utilisez la recherche exacte. » + « Rechercher un client ».

**Dépendances.** BO-Client-Fiche, BO-Audit, BO-CRM.

---

## BO-Client-Fiche · Fiche client

| | |
| --- | --- |
| Maquette | `BO-Client-Fiche` · 1 440 px (Nadia Chebbi, vue agence) · capture : [BO-Client-Fiche.png](../captures/BO-Client-Fiche.png) |
| Profils | SA (complète) · AS, AG (informations nécessaires au contrat, K-04) |
| Filament | `CustomerResource` · `ViewCustomer` |
| Exigences | K-01, K-02, K-07 à K-11, K-14, RG-16 |

**Structure.**

1. En-tête : initiales, H1 « Nadia Chebbi », badge de recommandation ; « Particulière · cliente depuis le 05/06/2025 · agence d'origine Sfax · source : bouche-à-oreille » ; actions « + Interaction », « + Recommandation », « Nouvelle réservation » (principal).
2. **Identité et permis** (étiquette « vue agence · K-04 ») : type, pièce (fin du numéro), permis (fin du numéro, délivrance, validité), conducteurs associés ; coordonnées selon les droits.
3. **Réservations, contrats et factures (K-02)** : liste chronologique avec statuts, impayés, cautions, sinistres.
4. **Recommandations** (« historique en ajout seul · RG-16 ») : niveau, motif factuel, date, auteur, contrat concerné.
5. **Interactions (K-14)** : appels, e-mails, visites, réclamations, litiges, avec suite donnée.

**Nouvelle recommandation (modale).** Niveau * (`radio-card` : Recommandé · Standard · Vigilance · Liste noire), Motif factuel * (liste **à valider, Q17**), Contrat concerné ; si « Liste noire » : alerte `approval` « La mise sur liste noire sera proposée au super admin, qui la valide ou la refuse (K-11). En attendant, le niveau actuel reste affiché. » ; aide « Uniquement des faits ».

**Dépendances.** BO-CRM-Recherche, BO-Recos, BO-Resa-Creation, BO-Contrat-Detail, BO-Facture-Detail.

---

## BO-Recos · Recommandations et liste noire

| | |
| --- | --- |
| Maquette | `BO-Recos` · 1 440 px (vue super admin) · capture : [BO-Recos.png](../captures/BO-Recos.png) |
| Profils | SA (décisions) · AS, AG (lecture et propositions) |
| Filament | `CustomerRecommendationResource` · `ListCustomerRecommendations` + widget de décisions |
| Exigences | K-08 à K-11, RG-15, RG-16, J-04 |

**Structure.**

1. H1 « Recommandations et liste noire », sous-titre « Partagées entre les 4 agences · motifs uniquement factuels · jamais visibles par le client ».
2. **Demandes en attente** (SA) : « ◷ 2 demandes attendent votre décision » ; carte par demande : type (proposition de liste noire, demande de dérogation pour une réservation), client, agence, motif, contrat ; « Refuser » + « Valider la liste noire » ou « Accorder la dérogation » ; mention « décision tracée au journal d'audit ». Après traitement : « Décisions de cette session » ; vide : « ● Aucune demande en attente ».
3. **Dernières recommandations · 4 agences** (« historique en ajout seul, RG-16 ») : client, niveau, motif, agence, auteur, date.

**Dépendances.** BO-Client-Fiche, BO-Resa-Creation (dérogation), BO-Dashboard-SA.

---

## BO-CRM · Suivi clients

| | |
| --- | --- |
| Maquette | `BO-CRM` · 1 440 px (vue super admin) · capture : [BO-CRM.png](../captures/BO-CRM.png) |
| Profils | SA (complet) · AS, AG (réclamations et rappels ; segments masqués, D15) |
| Filament | Page libre `CustomerFollowUpPage` |
| Exigences | K-14 à K-18, I-18, I-19 |

**Structure.**

1. H1 « Suivi clients », sous-titre « 1 012 clients · novembre 2026 · 4 agences » ; « Ouvrir le carnet d'adresses » (SA).
2. **Segments (K-16)** (« réservés au super admin en attendant la décision D15 ») : cartes Particuliers, Entreprises, Fidèles, Inactifs depuis 6 mois, Meilleurs clients, avec effectifs ; « Voir la liste · Notifier (lot 2) » (K-18, désactivé avant le lot 2).
3. **Réclamations (K-15)** (« délai moyen de traitement : 2,4 jours ») : client, objet, responsable, statut (● Ouverte, ◆ En cours, ● Traitée), délai.
4. **Rappels de suivi (K-17)** : cases à cocher (« Proposer le renouvellement annuel à Hannibal Tours SARL », « Relancer 38 clients inactifs depuis 6 mois · segment « Inactifs » · 05/12 »).
5. **Meilleurs clients · 12 mois (I-19)** et **Répartition (I-18)**.

**Dépendances.** BO-Carnet, BO-Client-Fiche, C-Messages (les messages clients alimentent les interactions, L-18).
