# Écrans · Statistiques (module I) et administration (modules A et J)

Profils : **SA** · **AS** · **AG**. Statistiques : SA et AS toutes ; AG **activité de son agence** seulement (3.1). Paramétrage : SA, AS. Utilisateurs, journal d'audit, import et sauvegarde : SA.

Règles communes aux statistiques (module I) : chaque indicateur est filtrable par **mois, année, agence, catégorie et véhicule**, comparable à N-1, exportable en Excel ; sa **formule, sa source et ses limites** s'affichent au survol (ou au toucher) de ⓘ ; la rentabilité est une **estimation de gestion, pas un résultat comptable**. Les indicateurs sont lus dans les agrégats `kpi_monthly_vehicle` (5.3), pas recalculés dans la vue (< 3 s, 6.4).

---

## Coque commune des statistiques

H1 « Statistiques » + sous-titre de l'onglet ; « Exporter en Excel » ; **onglets** : Rentabilité · Activité et agences · Charges et leasing · Clients et risques ; barre de filtres (Période ▾, Agence ▾, Catégorie ▾, Véhicule ▾, Financement ▾, interrupteur « Comparer à N-1 ») ; rangée de 4 tuiles avec ⓘ.

Pour un utilisateur d'agence : seul l'onglet **Activité et agences** est disponible, restreint à son agence ; les onglets Rentabilité et Charges et leasing sont absents (3.1).

> L'onglet **Clients et risques** (I-18 à I-21) n'a pas de maquette dédiée : réutiliser les blocs « Meilleurs clients » et « Répartition » de BO-CRM, les impayés par ancienneté de BO-Factures et une liste des retenues et sinistres (même gabarit que les autres onglets).

---

## BO-Stats-Renta · Rentabilité

| | |
| --- | --- |
| Maquette | `BO-Stats-Renta` · 1 440 px · capture : [BO-Stats-Renta.png](../captures/BO-Stats-Renta.png) |
| Profils | SA, AS |
| Filament | Page `StatisticsPage`, onglet `profitability` |
| Exigences | I-06 à I-10, Q19 |

**Structure.** Tuiles : Chiffre d'affaires HT · 12 mois, Charges des véhicules, Marge estimée, Véhicules à revoir (I-10). **Classement des véhicules · 12 mois (I-08)** : « Trier par » en contrôle segmenté (Rentabilité · Marge · Chiffre d'affaires) ; tableau Rang · Véhicule (vignette, modèle, immatriculation, agence) · CA HT · Charges · Marge · Rentabilité (barre divergente + %) · Point mort (« 13 j/mois ») · Alerte I-10 (« ▲ réparations > seuil », « ▲ marge négative »). Pied : formules (« Rentabilité = marge ÷ coût total engagé… Point mort = jours de location par mois pour couvrir les charges (I-09). Répartition de l'apport : méthode à valider (Q19) »), nombre de véhicules affichés.

**Interactions.** Tri par en-tête ou par le contrôle ; ligne → BO-Vehicule-Fiche (onglet Charges et rentabilité).

---

## BO-Stats-Activite · Activité et agences

| | |
| --- | --- |
| Maquette | `BO-Stats-Activite` · 1 440 px · capture : [BO-Stats-Activite.png](../captures/BO-Stats-Activite.png) |
| Profils | SA, AS (4 agences) · AG (son agence) |
| Exigences | I-11 à I-15, I-17 |

**Structure.** Tuiles : Taux d'utilisation, Revenu par jour disponible, Prix moyen par jour, Durée moyenne, Jours d'immobilisation (variations N-1). **Comparaison des 4 agences (I-14)** : « Indicateur » en contrôle segmenté (Taux d'utilisation · CA HT · Revenu par jour disponible · Contrats) ; barres horizontales par agence dans leur couleur, valeur et variation à droite, **trait noir = même mois N-1** ; légende. **Prix moyen et durée par catégorie (I-13)** : Catégorie · Prix/jour · Durée moyenne · Utilisation · Revenu/j dispo. **Réservations (I-17)** : barre de répartition (Converties, Annulées, Expirées, À venir) + délai moyen + volume. **Immobilisations (I-15)** : barres par motif (réparation, sinistre, entretien) en jours.

---

## BO-Stats-Charges · Charges et leasing

| | |
| --- | --- |
| Maquette | `BO-Stats-Charges` · 1 440 px · capture : [BO-Stats-Charges.png](../captures/BO-Stats-Charges.png) |
| Profils | SA, AS |
| Exigences | I-01 à I-05, RG-17, Q19 |

**Structure.** Tuiles : Charges · 12 mois, Engagements restants, Fins de leasing sous 6 mois, Coût moyen au km. **Engagements de leasing et de crédit à venir, par mois (I-03)** : 12 barres verticales (HT), chaque barre est un bouton qui affiche le détail (« déc. 2026 : 21 090,000 DT · 23 loyers de leasing et 6 mensualités de crédit ») ; note explicative sous le graphique (fins de leasing, levée d'option non comptée tant qu'elle n'est pas décidée). **Charges par nature · 12 mois (I-01)** : barres horizontales. **Coût au kilomètre et entretiens (I-04, I-05)** : Catégorie · Coût/km · Entretiens · Intervalle moyen. **Apports initiaux (I-02)** : montant versé, part répartie sur 12 mois, méthode provisoire (Q19).

---

## BO-Users · Utilisateurs et droits

| | |
| --- | --- |
| Maquette | `BO-Users` · 1 440 px · capture : [BO-Users.png](../captures/BO-Users.png) |
| Profils | **SA uniquement** |
| Filament | `UserResource` + vue des rôles (spatie/laravel-permission) |
| Exigences | J-01, J-02, J-03, 3.1, Q2 |

**Structure.** H1 « Utilisateurs et droits », sous-titre « Gérés par le super admin uniquement (J-01, J-02) · les droits sont contrôlés côté serveur sur chaque action » ; « + Nouvel utilisateur ».

1. Tableau : Utilisateur (initiales, nom, e-mail) · Profil (badge : Super admin `marine`, Admin siège, Utilisateur d'agence) · Agence · 2FA (J-03 : « ● activée » obligatoire pour SA et AS, « facultative » pour les agences) · Dernière connexion · Statut (● Actif / ○ Désactivé) · Actions « Réinitialiser » (mot de passe) et « Désactiver » / « Réactiver ». Pied : « Un utilisateur est désactivé, jamais supprimé : son historique reste dans le journal d'audit · compte de secours du super admin : à décider (Q2) ».
2. **Rôles et permissions (section 3.1)** : matrice Permission × Super admin / Admin siège / Agence, en lecture (« profils fixés par le cahier des charges ; seuil de remise paramétrable ») : valeurs « ● oui », « journalisé », « validation », « proposition », « toutes agences », « son agence », « sur approbation », « non ».

**Nouvel utilisateur (modale).** Nom *, E-mail *, Profil * (`radio-card`), Agence de rattachement * (obligatoire pour un utilisateur d'agence) ; « Un e-mail de création du mot de passe est envoyé ; aucun mot de passe n'est saisi ici. » ; « Annuler » / « Créer l'utilisateur ». La 2FA est imposée à la première connexion pour SA et AS.

**Dépendances.** BO-Audit.

---

## BO-Audit · Journal d'audit

| | |
| --- | --- |
| Maquette | `BO-Audit` · 1 440 px · capture : [BO-Audit.png](../captures/BO-Audit.png) |
| Profils | SA (AS : à valider) |
| Filament | Page `AuditLogPage` sur `activity_log` (spatie/laravel-activitylog) |
| Exigences | J-04, J-05, RG-14 |

**Structure.** H1 « Journal d'audit », sous-titre « Opérations sensibles et historique des modifications (J-04, J-05) · en lecture seule, rien ne peut y être effacé » ; « Exporter ». Filtres par type en pastilles : Tout · Données clients · Approbation · Accès refusé · Modification · Finance · Droits ; utilisateur, agence, date. Deux colonnes : **liste** (Heure · Utilisateur · Opération + objet · Type en pastille colorée), chaque ligne est un bouton ; **détail** de la ligne choisie : titre, méta (qui, quand, objet), `x-av.diff-table` Champ / Avant / Après si modification, note explicative, adresse IP et appareil.

**Types tracés (au minimum).** Consultation et export du carnet d'adresses, tentatives d'accès refusées, approbations et refus, remises, retenues, annulations, modifications de tarifs et de paramètres, droits, corrections de kilométrage, clôtures de caisse et de période.

---

## BO-Parametres · Paramétrage

| | |
| --- | --- |
| Maquette | `BO-Parametres` · 1 440 px · capture : [BO-Parametres.png](../captures/BO-Parametres.png) |
| Profils | SA, AS |
| Filament | Page `SettingsPage` à sections (ou clusters Filament) |
| Exigences | A-01 à A-09 |

**Principe.** « Toute règle susceptible d'évoluer se règle ici, jamais dans le code (module A) · chaque modification est journalisée. »

**Structure.** Navigation de sections à gauche (A-01 à A-09, référence en `muted`) : Société et mentions · Agences et horaires · Catégories · Grilles tarifaires · Options facturables · Règles de réservation · Numérotation des factures · Taxes · Notifications. Contenu à droite : titre de section, aide, « Enregistrer » ; confirmation `success` « Modifications enregistrées et inscrites au journal d'audit. »

| Section | Contenu dessiné |
| --- | --- |
| Grilles tarifaires (A-04) | Tableau éditable Catégorie (vignette) × **Jour · basse / Jour · haute / Semaine · basse / Semaine · haute / Mois · basse / Mois · haute** ; saisons (« Haute saison : du 15/06 au 15/09 et du 20/12 au 05/01 ») ; montants HT de démonstration (Q10). La catégorie « Citadine confort » est une proposition pour la Peugeot 208 (Q10) |
| Règles de réservation (A-06) | Lignes libellé + aide + valeur : durée minimale, préavis, tolérance de retard, unité de facturation du retard, expiration des réservations non confirmées, délai de préparation, **ancienneté minimale du permis [À DÉFINIR]**, **seuil de remise des agences [À DÉFINIR · Q10]** (valeurs à définir en `todo-bg` / `todo-line`) |
| Taxes (A-08) | Alerte : seules les règles validées par l'expert-comptable sont saisies ; tableau Taxe · Taux / montant · Date d'effet · Fin · Statut ; « Une nouvelle valeur s'ajoute avec sa date d'effet ; l'ancienne reste appliquée aux factures antérieures » |
| Notifications (A-09) | Une ligne par événement : interrupteur, destinataires, délai (échéances, entretien, fin de leasing, retard, réservations du jour, approbations, recommandations, messages aux clients d'un segment « désactivé jusqu'au lot 2 ») ; « Notifications push uniquement, aucun SMS (A-09, J-12) · texte générique, sans montant ni motif (J-14) » |
| Agences (A-02) | Cartes par agence (couleur, nombre de véhicules, adresse, horaires, lieux de prise en charge) + « + Ajouter une agence » |
| Autres sections | Même gabarit (champs, tableaux éditables, journalisation) |

---

## BO-Outils · Import et sauvegarde

| | |
| --- | --- |
| Maquette | `BO-Outils` · 1 440 px · capture : [BO-Outils.png](../captures/BO-Outils.png) |
| Profils | SA |
| Filament | Page `ToolsPage` |
| Exigences | J-07, J-08, J-13, K-06, Q18, Q21 |

**Structure.**

1. **Import des clients depuis Excel** : étapes en pastilles (1. Fichier · 2. Colonnes · 3. Contrôle · 4. Import) ; fichier chargé (lignes, colonnes reconnues, colonne ignorée) ; **rapport** en 4 tuiles (prêts à importer, doublons fusionnés, à compléter en agence, rejetés) ; tableau des anomalies (Ligne · Client · Anomalie · Traitement proposé) ; « Aucune donnée n'est écrite avant de lancer l'import » ; « Importer 1 012 clients » ; succès : « 1 012 clients importés ; rapport téléchargeable et import inscrit au journal d'audit ». Même gabarit pour les véhicules et les contrats en cours (J-07, Q21).
2. **Sauvegardes (J-08)** : liste (type, date, contenu, lieu, résultat) ; « Sauvegarder maintenant » ; rappel de la politique (quotidienne chez l'hébergeur en Tunisie, conservation, test de restauration).
3. **Mes notifications (J-13)** : interrupteurs par type d'alerte (pour l'utilisateur connecté ; même bloc dans le profil de chaque utilisateur), appareils abonnés, rappel iOS 16.4.
