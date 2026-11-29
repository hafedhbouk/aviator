# Écarts entre les écrans des phases 2 à 6 et le dossier UI validé

Étape 0 de la mise à niveau de l'interface (branche `ui/mise-a-niveau-phases-2-6`, créée le 29/11/2026 depuis `phase/06-facturation-cautions`, `3687e83`). **Aucun code n'est modifié avant la validation de ce document.**

## 0. Sources et méthode

- Dossier UI v1.0 du 29/11/2026, aujourd'hui dans `aviator-ui-spec/` à la racine du dépôt (non suivi par Git) : README, `docs/ui/01` à `06`, `90-decisions-ouvertes.md`, fiches `ecrans/10` à `14` et section BO-Parametres de `ecrans/17`.
- Captures consultées pour cet état des lieux : BO-Dashboard-Agence, BO-Restitution, BO-Contrat-Wizard, BO-Caisse. Les autres captures sont décrites précisément par leur fiche ; chaque capture sera relue avec sa fiche au moment de traiter l'écran (lot UI-4), et le rendu comparé à 1 440 px, sur tablette et sur smartphone.
- Code examiné : `app/Filament` (ressources, pages, actions), `resources/views/filament`, `resources/css`, `vite.config.js`, `app/Enums`, `app/Support/Money`, `AdminPanelProvider`.
- La comparaison porte sur le code et sur la structure des écrans. Le rendu réel n'a pas encore été capturé : il le sera au début du lot UI-4, écran par écran.

État : **conforme** (rien à faire) · **à ajuster** (même structure, habillage, libellés ou états à reprendre) · **à refaire** (disposition ou découpage différents de la maquette).

## 1. Constats transverses (valent pour tous les écrans)

| N° | Sujet | Existant | Attendu (dossier UI) |
| --- | --- | --- | --- |
| T1 | Thème | Panneau Filament sans thème : `primary` = `Color::Sky`, gris Filament, mode sombre actif | Thème Filament qui importe `aviator-theme.css` ; `primary` = `lagon`, tons sémantiques et neutres Aviator ; mode sombre non prévu |
| T2 | Polices | Police par défaut de Filament (Inter servie par `fonts.bunny.net`, appel externe) ; `app.css` en Instrument Sans (Bunny) | Inter et Manrope auto-hébergées en WOFF2, aucun appel externe |
| T3 | Logo | `brandName('Aviator')` en texte | `logo-transparent.svg` sur `marine-900` (D1) |
| T4 | Valeurs en dur | Styles en ligne et couleurs RGB en dur dans `daily-movements.blade.php`, `contracts/inspect.blade.php`, `planning.blade.php` | Uniquement les tokens |
| T5 | Composants | Aucun composant `x-av.*` ; vues personnalisées en HTML libre | Composants Blade anonymes `resources/views/components/av/*`, Filament habillé |
| T6 | Statuts | Enums avec `label()` et `color()` (couleurs Filament) ; pas de `glyph()` ni `tone()` ; `DepositStatus` et `RecommendationLevel` sans couleur ; badges Filament sans glyphe | `label()`, `glyph()`, `tone()` ; `<x-av.badge>` glyphe + libellé partout |
| T7 | Tons des statuts | Exemples : contrat « Clôturé » en vert, « En cours » en bleu info ; réservation « Expirée » en rouge ; facture « Validée » en bleu | Clôturé ▣ neutre, En cours ▶ brand (marine), Expirée ◌ warning, Validée ▣ brand (dictionnaire `aviator-tokens.json`) |
| T8 | Montants | `Money::format()` donne « 1 234,500 DT » (espace fine insécable) ; signe négatif « - » (tiret) ; pas de helper Blade | Même format ; négatif « − » (signe moins) ; helper unique `money()` ; chiffres tabulaires |
| T9 | Navigation | Groupes Comptoir, Facturation, Parc, Paramétrage, Paramètres fiscaux, Réglages, Administration ; menu clair Filament | Sections et libellés normatifs de `03-navigation.md` §2 (Pilotage, Opérations, Finances, Parc, Clients, Administration), menu sombre |
| T10 | Coques | Barre latérale Filament repliable ; aucune variante tablette ni smartphone | Menu 248 px (≥ 1 280), rail 88 px (768 à 1 279), en-tête `marine-900` + barre d'onglets (< 768) |
| T11 | En-tête | Fil d'Ariane Filament sur les pages de ressource ; recherche globale **désactivée** sur toutes les ressources (RG-14) ; pas de sélecteur d'agence (l'agence active d'un utilisateur multi-agences se change par le menu utilisateur, Q69) ; cloche (notifications `database`) ; menu utilisateur | Fil d'Ariane partout ; recherche Ctrl K groupée et filtrée par les droits ; sélecteur d'agence (SA, AS) ou agence fixe (AG) ; action rapide ; cloche ; profil |
| T12 | États | Pas de squelettes ; vides par défaut de Filament (« Aucun … ») ; erreurs par notification | `x-av.state` : chargement, vide, sans résultat, erreur, succès, verrouillé, en attente, accès refusé |
| T13 | Tableaux | Tables Filament par défaut : pas de pastilles de statut à compteur, pas de vignette véhicule, pagination Filament (10/25/50), pas de cartes sur smartphone | Anatomie de `04-tableaux-graphiques.md` §1, 25 lignes, cartes sous 768 px |
| T14 | Images de véhicules | Aucune photo de véhicule (les documents du véhicule sont assurance, visite, vignette, carte grise) ; la catégorie n'a pas de type d'illustration ; la couleur est un texte libre de 32 caractères | `x-av.vehicle-image` : photo ou illustration de la catégorie (citadine, berline, SUV, utilitaire) dans la couleur de la fiche |
| T15 | Zones tactiles | Boutons Filament de 36 px | 44 px (48 px au comptoir) sur tablette et smartphone |
| T16 | Accessibilité | Celle de Filament ; pas de lien d'évitement ; vues personnalisées sans rôles ARIA (jauge de carburant : boutons simples) | `05-accessibilite.md` : lien d'évitement, rôles de la maquette, axe sans erreur bloquante |
| T17 | Accès refusé | Page 403 par défaut ; **la tentative n'est pas journalisée** | État `forbidden` « … La tentative a été enregistrée dans le journal d'audit » (voir contradiction C14) |

## 2. Écrans existants, écran par écran

### 2.1 Phase 2 · socle (pas de maquette dédiée)

| Écran existant | Code | Référence | État | Écarts |
| --- | --- | --- | --- | --- |
| Connexion | `App\Filament\Auth\Login` | README « Écrans non maquettés » | À ajuster | Page simple Filament sans logo ni thème ; à composer : fond `marine-900` + logo, carte blanche `rounded-xl`, champs 40/48 px, bouton `primary` ; messages de blocage existants conservés |
| Réinitialisation du mot de passe | `ResetPassword` | idem | À ajuster | Même gabarit que la connexion |
| Double authentification (activation, saisie du code, codes de récupération) | Filament `AppAuthentication` | idem | À ajuster | Habillage seul ; champ de code `inputmode="numeric"` 16 px |
| Profil utilisateur | `EditProfile` (page complète) | idem ; J-13 du README | À ajuster | Sections titrées, libellé au-dessus, aide en dessous ; avatar aux initiales ; préférences de notification (J-13) **absentes** (phase 9) |
| Agence active | `SwitchAgency` (menu utilisateur) | `x-av.agency-selector` | À refaire | Voir C2 : la maquette n'a pas de changement d'agence par page ; à intégrer au sélecteur d'agence de l'en-tête |
| Accès non autorisé | 403 par défaut | `x-av.state forbidden` | À refaire | Page `forbidden` dans la coque, bouton « Retour au tableau de bord » ; journalisation : C14 |
| Journal d'audit | `ActivityLogResource` | BO-Audit (phase 9) | Hors périmètre de comparaison | Menu : entrée « Journal d'audit » en Administration (déjà) ; habillage par le thème seulement |
| Utilisateurs | `UserResource` | BO-Users (phase 9) | Hors périmètre de comparaison | Habillage par le thème seulement |

### 2.2 Phase 3 · paramétrage (BO-Parametres)

| Écran existant | Code | État | Écarts |
| --- | --- | --- | --- |
| Paramétrage (ensemble) | 9 ressources et 10 pages réparties dans 3 groupes de menu (Paramétrage, Paramètres fiscaux, Réglages) | À refaire | Maquette : **une seule entrée** « Paramétrage » ; page à navigation de sections à gauche (Société et mentions · Agences et horaires · Catégories · Grilles tarifaires · Options facturables · Règles de réservation · Numérotation des factures · Taxes · Notifications, avec la référence A-0x en `muted`) ; confirmation `success` « Modifications enregistrées et inscrites au journal d'audit. » au lieu de « Réglages enregistrés » |
| Société et mentions | `CompanyProfile` | À ajuster | Gabarit de section ; contenu conforme |
| Agences et horaires | `AgencyResource` (+ lieux de prise en charge) | À refaire | Maquette : cartes par agence (couleur, nombre de véhicules, adresse, horaires, lieux) + « + Ajouter une agence » ; existant : tableau. La couleur d'agence n'est pas une donnée (voir C11) |
| Catégories | `VehicleCategoryResource` | À ajuster | Section non détaillée par la maquette : même gabarit ; ajout de la vignette de catégorie (T14) |
| Grilles tarifaires | `RatePlanResource` + `SeasonResource` | À refaire | Maquette : **tableau éditable** Catégorie × Jour/Semaine/Mois × basse/haute saison, saisons en ligne de texte ; existant : grilles et lignes en formulaires séparés. La présentation en matrice dépend du modèle des lignes de grille (à vérifier ; voir C10) |
| Options facturables | `OptionResource` | À ajuster | Gabarit de section |
| Règles de réservation | `ReservationSettingsPage` (+ `ContractSettingsPage`, `InspectionSettingsPage`, `ApprovalSettingsPage`, `PricingSettingsPage`, `BillingSettingsPage`, `SecuritySettingsPage`) | À ajuster | Maquette : lignes libellé + aide + valeur ; valeurs non définies en `todo-bg`/`todo-line` « [À DÉFINIR] » ; les réglages existants hors maquette (sécurité, états des lieux, facturation, approbations, tarification) : voir §3 |
| Numérotation des factures | — (commande Artisan en phase 6 ; écran en phase 9, D27) | Non développé | Voir §4 |
| Taxes | `TaxCodeResource` (+ règles), `StampDutyRuleResource`, `FiscalConfigurationReportPage` | À ajuster | Maquette : alerte « seules les règles validées… », tableau Taxe · Taux/montant · Date d'effet · Fin · Statut. Le référentiel existant (codes fiscaux, statuts CONFIRMED/CONDITIONAL/PENDING, timbre, rapport) est plus riche que la maquette : on garde le contenu, on habille (voir C12) |
| Notifications | `NotificationSettingsPage` | À ajuster | Maquette : une ligne par événement (interrupteur, destinataires, délai) ; mention « Notifications push uniquement… » ; le push arrive en phase 9 |
| Moyens de paiement, fournisseurs | `PaymentMethodResource`, `SupplierResource` | Sans maquette | Voir §3 |

### 2.3 Phase 4 · tableaux de bord

| Maquette | Existant | État | Écarts |
| --- | --- | --- | --- |
| BO-Dashboard-SA | `Filament\Pages\Dashboard` avec `AccountWidget` seul | À refaire (partiel) | Tuiles (CA HT, marge, utilisation, impayés, cautions), courbe, comparaison des agences, rentabilité : **statistiques du module I, phase 9**, non développées. Faisable dans ce lot : en-tête, **file d'approbations** (zone 2, demandée par le lot), carte « Retards et échéances » à partir des alertes existantes (B-07, B-13, retards de contrat) — à confirmer (C5) |
| File d'approbation des retenues (dans BO-Dashboard-SA) | `ApprovalRequestResource` (liste + fiche, menu « Approbations » du groupe Comptoir) | À refaire | Maquette : `x-av.approval-card` dans le tableau de bord, « Refuser » (motif obligatoire) / « Approuver » avec confirmation, toast, conflit « Cette demande a déjà été traitée » ; entrée de menu « Approbations » avec compteur violet. Les actions existantes du domaine (`app/Domain/Approvals`) sont réutilisées telles quelles |
| BO-Dashboard-SA-Mobile | — | À refaire | Cartes d'approbation empilées, boutons 48 px, confirmation en panneau du bas ; le reste dépend de la phase 9 |
| BO-Dashboard-Admin | même `Dashboard` | À refaire (partiel) | Cartes « À traiter au siège » : exports (phase 8), loyers de leasing à pointer (données de la phase 4, faisable), impayés à relancer (données de la phase 6, faisable) |
| BO-Dashboard-Agence | `DailyMovements` « Départs et retours du jour » (groupe Comptoir) | À refaire | Titre « Aujourd'hui · samedi 28 novembre » + horaires de l'agence ; actions « Encaisser », « Nouveau contrat », « + Nouvelle réservation » ; bandeau de retard ; 4 tuiles ; deux colonnes avec vignette, badge et **action par ligne** (existant : ligne entière cliquable, badges textuels colorés en dur) ; cartes « Mes demandes au super admin », « Cautions à restituer », « Activité de l'agence » (phase 9), « Disponible ailleurs aujourd'hui ». Page d'accueil des utilisateurs d'agence : aujourd'hui le tableau de bord vide. Rafraîchissement 60 s : P7 |
| R-Agence-Tablette | même page | À refaire | Rail ; tuiles-filtres `role="tab"` ; liste unique triée (retards en tête) ; boutons 48 px (min. 170 px) ; grille « Véhicules de l'agence ». « Appeler le client » : Q4, le téléphone est déjà montré à la demande et journalisé (`customerPhone`, phase 5) |

### 2.4 Phase 4 · parc et leasing

| Maquette | Existant | État | Écarts |
| --- | --- | --- | --- |
| BO-Parc-Liste | `ListVehicles` | À ajuster | H1 + sous-titre à compteurs ; pastilles de statut à compteur ; filtres Financement et Échéances absents (les données existent) ; colonnes Assurance, Visite technique, Financement absentes ; vignette ; légende des échéances ; ⋯ (Ouvrir, Planifier un entretien → phase 8, Voir le planning) ; export (SA, AS) absent : C7 |
| BO-Vehicule-Fiche | `ViewVehicle` (infolist + 3 gestionnaires de relation : documents, statuts, kilométrage) + vue `vehicles/history` | À refaire | Bandeau avec image 4:3 ; **7 onglets** (Synthèse · Locations · Maintenance et dépenses · Charges et rentabilité · Financement · Documents et photos · Historique des statuts) ; existant : sections et relations empilées. Onglets Maintenance, Charges et rentabilité : phases 8 et 9 (états vides) ; « + Photos » : C9 |
| BO-Vehicule-Fiche-Mobile | — | À refaire | Sections repliables, actions en bas |
| BO-Vehicule-Form | `CreateVehicle` / `EditVehicle` (`VehicleForm` : 4 sections Identification, Agence, Acquisition, Historique) | À refaire | Maquette : 5 sections numérotées avec sommaire latéral collant et état (! ✓ ·), barre d'action en bas ; le **financement** (comptant, crédit, leasing) est saisi dans le même formulaire ; existant : financement dans une ressource séparée (`VehicleFinancingResource`). Assurance et visite : existant en documents du véhicule. Couleur : sélecteur de couleurs (T14). Voir C8 |
| BO-Leasing | `VehicleFinancingResource` (liste, fiche, création, modification, échéancier en gestionnaire de relation) | À ajuster | En-tête avec véhicule lié ; carte Conditions + barre « Loyers payés 34 / 36 » ; carte « Fin du leasing » en `radio-card` (la décision existe : `FinancingOutcome`) ; échéancier en tableau avec « Marquer comme payé » ; « Exporter l'échéancier » absent : C7 |

### 2.5 Phase 4 · réservations et planning

| Maquette | Existant | État | Écarts |
| --- | --- | --- | --- |
| BO-Planning | `Planning` + widget `PlanningCalendar` (guava/calendar 3.2.2 figé, vue frise par véhicule semaine/mois, lecture seule, D38) | À ajuster | Frise sur **14 jours** (7 sur tablette), groupes par agence avec pastille, vignette `planning` ; barres stylées selon la légende (8 types, glyphes) ; contrôle segmenté Frise · Calendrier ; pastilles d'agence ; encart « réservations par catégorie à affecter » avec « Affecter le … » (l'action d'affectation existe sur la réservation) ; panneau latéral au clic ; **glisser-déposer : non** (C3) ; squelettes |
| R-Planning-Mobile | même page | À refaire | Vues Agenda et Véhicules en consultation, mention « Pour déplacer une réservation… » |
| BO-Resa-Liste | `ListReservations` | À ajuster | Tuiles (Départs aujourd'hui, À affecter, Brouillon expirant, Taux de conversion → I-17, phase 9) ; pastilles de statut ; colonnes Période et Agences regroupées, précision sous le statut, badge de recommandation du client (K-10) ; ⋯ (Modifier, Convertir, Annuler…). Statuts « En attente » et « Non présenté » absents de la maquette : C4 |
| R-Resa-Mobile | même page | À refaire | Cartes, pastilles défilantes, bouton flottant « + Nouvelle » |
| BO-Resa-Creation | `CreateReservation` : assistant Filament en 5 étapes (Client · Période · Véhicule · Options et devis · Validation) | À refaire | Maquette : **page unique** à deux colonnes (sections 1. Période et agences, 2. Véhicules en cartes, 3. Client, 4. Options en `checkbox-card`) + **estimation collante** à droite ; boutons « Confirmer la réservation » / « Enregistrer en brouillon ». Ordre différent (client en 3ᵉ) ; agence de retour distincte (C1) ; contrôle segmenté « Un véhicule précis · Une catégorie » ; « Disponible ailleurs (lecture seule) » ; remise : présente dans l'existant, absente de la maquette de réservation (C6) |
| BO-Resa-Detail | `ViewReservation` (infolist `ReservationInfolist`) | À ajuster | En-tête avec badge et ligne de traçabilité ; actions « Annuler la réservation » (`danger-soft`), « Modifier », « Convertir en contrat → » ; existant : Acompte, Créer le contrat, Confirmer, Modifier les dates, Affecter un véhicule, Annuler, Client non présenté. Modale d'annulation : motif en `radio-card` + « Autre motif » (existant : texte libre obligatoire, longueur minimale) — C13 ; historique en `x-av.timeline` |

### 2.6 Phase 5 · contrats et états des lieux

| Maquette | Existant | État | Écarts |
| --- | --- | --- | --- |
| BO-Contrat-Liste | `ListContracts` | À ajuster | Libellé de menu « Contrats et états des lieux » ; pastilles (Tous · Brouillons · En cours · En retard · Clôturés) ; vignette ; **action de ligne** « Reprendre l'assistant », « Enregistrer le retour », « Voir le contrat » ; « + Nouveau contrat au comptoir » (voir C15). Statuts « Restitué » et « Annulé » existants, absents de la maquette ; « Retour en retard » et « Remise à approuver » sont des états dérivés (C4) |
| BO-Contrat-Wizard | **Aucun assistant.** Le contrat naît de l'action « Créer le contrat » de la réservation (modale : véhicule), puis se complète sur sa fiche par actions (conducteurs, caution, documents) et par l'état des lieux | À refaire | Maquette : assistant en 7 étapes avec brouillon à chaque étape, résumé collant, pied « ← … » / « Continuer : … → ». Recomposition de l'existant en étapes, **sans changer les actions du domaine** ; écart de parcours important : C15 |
| R-Contrat-Mobile | — | À refaire | « Étape 2 sur 7 », barre de 7 segments, tuiles photo 2 × 2 (P1) |
| BO-EDL-Tablette | `InspectContract` + vue `contracts/inspect.blade.php` (relevés, dommages sur schéma, photos, signature, frais du retour) | À refaire | Plein écran sans navigation ; jauge **8 segments** (existant : 9 boutons Vide à Plein, C16) avec `role="radiogroup"` ; `x-av.damage-map` ; tuiles photo par angle (Avant ¾, Arrière ¾, Côté gauche, Côté droit + libre ; existant : photos libres) ; **double signature client + agent** (existant : signature du client seule, C17) ; raison de la validation impossible ; styles en dur à retirer (T4) |
| BO-Contrat-Detail | `ViewContract` (infolist `ContractInfolist`) + `ContractBillingActions` | À ajuster | En-tête avec ligne de contexte ; actions principales « Restitution anticipée », « Prolonger », « Enregistrer le retour » ; existant : une dizaine d'actions d'en-tête (Imprimer, Téléphone, EDL départ/retour, Prolonger, Ajouter/Retirer un conducteur, Dossier de dommage, Facturer, Facture complémentaire, Recevoir/Restituer la caution, Retenue, Clôturer, Avenant, Annuler) à regrouper (principales + ⋯) ; cartes Véhicule, Conditions et montants, EDL de départ, Documents (`x-av.doc-link`), Historique ; bandeau de succès de prolongation. « Restitution anticipée » : règle P2 du cahier non paramétrée (C18) |
| BO-Restitution | Partie retour de `InspectContract` (« 5. Frais et validation du retour ») puis actions de la fiche (Facture complémentaire, Restituer la caution, Demander une retenue, Clôturer) | À refaire | Maquette : page dédiée après l'état des lieux de retour : comparaison départ/retour en tableau avec écarts colorés + glyphes ; frais calculés avec le calcul en clair ; carte Caution en `radio-card` ; **un seul bouton** « Générer la facture et clôturer le contrat », désactivé avec sa raison. Existant : étapes séparées. Enchaînement des actions existantes dans un seul geste : C19 |
| R-Restitution-Mobile | — | À refaire | Sections 1 à 4, barre collée |

### 2.7 Phase 6 · facturation, encaissements et cautions

| Maquette | Existant | État | Écarts |
| --- | --- | --- | --- |
| BO-Factures | `ListInvoices` (`InvoicesTable`) | À ajuster | Sous-titre sur la numérotation ; actions « Journal de caisse », « Exporter » (C7) ; 4 tuiles ; **barre des impayés par ancienneté** (< 15 j, 15-30, 30-60, > 60 j) ; pastilles (Toutes · Brouillons · À encaisser · Impayées > 30 j · Payées · Avoirs) ; colonnes Contrat, HT, TTC, Payé, Solde ; **un seul statut affiché** qui combine statut du document et état du paiement (existant : deux colonnes « Statut » et « Paiement ») — C4 ; pied « ▣ document validé… » ; menu « Impayés et relances » = cet écran filtré (filtre `unpaid` existant) |
| BO-Facture-Detail | `ViewInvoice` (infolist `InvoiceInfolist`) | À refaire | Bandeau `locked` ; **aperçu A4 réduit** à gauche (émetteur, client, lignes, taxes par taux, timbre, mentions) + colonne Règlement (barre de progression), Encaissements, Relances à droite ; actions principales « PDF », « Envoyer par e-mail » (E-10 : C20), « Créer un avoir », « Enregistrer un encaissement ». Existant : 16 actions d'en-tête (brouillon : code fiscal, ligne libre, justificatif, valider, abandonner ; validée : émettre, annuler sans avoir, avoir, encaisser, imputer un acompte, relance, rembourser, imputer un avoir) : à regrouper selon le statut. L'état brouillon et l'émission, absents de la maquette : C21 |
| BO-Avoir | Action « Avoir » en modale sur `ViewInvoice` (total ou partiel, motif texte) | À refaire | Page `CreateCreditNote` : tableau des lignes avec « Totalité / Partiel / non crédité » par ligne, motif en `radio-card` (4 motifs), aperçu collant, confirmation, bandeau de succès. Le crédit **par ligne** et les motifs fermés dépendent de l'action du domaine : C22 |
| BO-Caisse | `CashSessionResource` (liste des sessions « Journal de caisse » + action « Clôturer ») et `PaymentResource` (« Encaissements ») | À refaire | Page `CashRegisterPage` « Caisse du samedi 28/11/2026 » + badge ; jour précédent ; 5 tuiles par mode ; encaissements du jour ; mouvements de cautions ; carte de clôture avec « Espèces attendues », choix rapides « Conforme / Avec écart », écart affiché. Les données et la clôture existent ; deux entrées de menu deviennent une (« Encaissements et caisse ») : la liste des encaissements reste accessible (C23) |
| BO-Cautions | `ListDeposits` (pas de fiche) | À ajuster | Tuiles ; pastilles (dont « Retenue à approuver », état dérivé d'une demande en attente, C4) ; colonnes Mode, Âge ; lien vers la fiche |
| BO-Caution-Detail | **Aucune fiche** : les actions de caution sont sur la fiche du contrat | À refaire (nouvelle page de présentation) | `ViewDeposit` : barre empilée reçu/restitué/retenu + rappel RG-08 ; carte de retenue en attente avec justificatifs, « Refuser la retenue » / « Approuver la retenue de … » (SA seulement) ou `pending` pour l'agence ; restitution du solde ; mouvements. Lecture des modèles et appel des actions existantes (`app/Domain/Billing/Deposits`, `app/Domain/Approvals`), sans nouvelle règle |

## 3. Écrans développés sans maquette correspondante

| Écran | Phase | Proposition |
| --- | --- | --- |
| Connexion, réinitialisation, double authentification, profil, accès refusé | 2 | Composer avec les composants (README, « Écrans non maquettés ») |
| `SwitchAgency` (agence active, Q69) | 4 | Fondre dans `x-av.agency-selector` (C2) |
| `ApprovalRequestResource` (liste et fiche des demandes, toutes natures) | 5 | Garder comme cible du lien « Tout voir » de la file d'approbations ; entrée de menu « Approbations » (SA) |
| `PaymentResource` (liste des encaissements, imputation d'acompte, annulation) | 6 | Garder, accessible depuis BO-Caisse (C23) |
| Moyens de paiement, fournisseurs, saisons, codes fiscaux, timbre, rapport de configuration fiscale | 3 | Sections du Paramétrage (sous « Taxes » pour le fiscal) ; fournisseurs : en attendant BO-Depenses (phase 8) |
| Réglages Sécurité, États des lieux, Facturation, Approbations, Tarification, Contrats | 3 à 6 | Sections du Paramétrage, même gabarit « libellé + aide + valeur » |
| Factures électroniques (suivi, envois, fournisseur désactivé) | 6 | Bloc sur BO-Facture-Detail ; non représenté dans la maquette (Q16) : C21 |
| Dossiers de dommage (pièces, statut complet) | 5 | Action de BO-Contrat-Detail, en attendant BO-Sinistre (phase 8) |
| Avenants, ajout et retrait de conducteurs après départ, annulation de contrat | 5 | Menu ⋯ de BO-Contrat-Detail |
| Journal de caisse (historique des sessions clôturées) | 6 | « ‹ jour précédent » de BO-Caisse + liste des sessions |

## 4. Maquettes du périmètre des phases 2 à 6 non développées

| Maquette ou élément | Raison |
| --- | --- |
| Statistiques des tableaux de bord (tuiles, courbes, comparaison des agences, rentabilité, « Activité de l'agence ») | Module I, phase 9 |
| Carte « Exports pour l'expert-comptable » (BO-Dashboard-Admin) | Module H, phase 8 |
| Écran de numérotation des factures (section du Paramétrage) | D27 : écran prévu en phase 9 ; commande Artisan en phase 6 |
| Onglets « Maintenance et dépenses » et « Charges et rentabilité » de BO-Vehicule-Fiche ; « Planifier un entretien » | Phases 8 et 9 |
| Recherche de clients, fiche client, recommandations (liens depuis les réservations et contrats) | Module K, phase 7 |
| Notifications push et préférences (J-13) | Phase 9 |
| Exports Excel des listes (véhicules, factures, échéancier) | Voir C7 |
| Envoi de la facture par e-mail (E-10) | Voir C20 |

## 5. Contradictions et points à trancher

Aucun de ces points n'est tranché dans le code. Proposition par défaut entre parenthèses, appliquée derrière un paramètre isolé avec `TODO(UI-Cn)` si vous la validez.

| N° | Sujet | Existant | Maquette | Proposition |
| --- | --- | --- | --- | --- |
| C1 | Agence de retour | Une seule agence « de départ et de retour » | Agence de retour distincte (Q3) | Garder une seule agence ; champ masqué derrière un paramètre jusqu'à la réponse à Q3 |
| C2 | Sélecteur d'agence de l'en-tête | SA et AS voient toutes les agences sans filtre global ; l'utilisateur multi-agences change d'agence active (Q69) | Filtre global « Toutes agences / Djerba… » pour SA et AS ; agence fixe pour AG | Afficher l'agence (AG) et le choix d'agence active (multi-agences) ; **pas de filtre global SA/AS** dans ce lot (nouvelle règle de filtrage, hors présentation) |
| C3 | Glisser-déposer du planning | Lecture seule (D38, à discuter à l'atelier) | Glisser-déposer sur ordinateur et tablette | Rester en lecture seule ; alternatives par formulaire déjà présentes |
| C4 | Statuts affichés | Réservation : `pending`, `no_show` ; contrat : `returned`, `cancelled` ; facture : statut + état de paiement séparés ; caution sans « retenue à approuver » | Dictionnaire de `aviator-tokens.json`, avec des états dérivés (retard, remise à approuver, impayée > 30 j, retenue à approuver) | Enums inchangés ; ajouter `glyph()`/`tone()` ; états dérivés calculés par une classe de présentation à partir des données existantes ; glyphe et ton proposés pour les statuts sans équivalent (à valider) |
| C5 | Tableaux de bord SA et AS avant la phase 9 | Tableau de bord vide | Tuiles et graphiques | Livrer l'en-tête, la file d'approbations, « Retards et échéances », « Loyers à pointer », « Impayés à relancer » ; zones statistiques absentes (pas de chiffres factices) |
| C6 | Remise à la réservation | Remise HT + motif à la création | Pas de remise dans BO-Resa-Creation (remise à l'étape 4 du contrat) | Garder la remise existante dans la section Options |
| C7 | Exports de listes | Aucun (sauf le rapport fiscal) | « Exporter » sur véhicules, factures, échéancier | Boutons absents (nouvelle fonction, RG-14 pour les clients) |
| C8 | Financement dans le formulaire du véhicule | Ressource séparée | Section 3 du formulaire | Section 3 en lecture avec lien « Saisir le financement » vers la ressource existante, ou formulaire unique si vous acceptez d'appeler les deux actions de création à l'enregistrement |
| C9 | Photos du véhicule et type d'illustration | Aucune photo ; pas de type d'illustration par catégorie ; couleur en texte libre | Photo ou illustration par catégorie dans la couleur | Correspondance catégorie → illustration et couleur texte → teinte dans un fichier de configuration de présentation ; photos absentes (migration interdite dans ce lot) |
| C10 | Grilles tarifaires en matrice | Grilles et lignes en formulaires | Tableau éditable Catégorie × durée × saison | À vérifier sur le modèle `RatePlanLine` ; si la matrice ne correspond pas aux données, garder les formulaires habillés |
| C11 | Couleur d'agence | Pas de colonne couleur | Couleur fixe par agence (4 tokens) | Correspondance code d'agence → token dans la configuration ; 5ᵉ agence : neutre en attendant |
| C12 | Section Taxes | Référentiel complet (codes, statuts, timbre, rapport) | Tableau simple Taxe · Taux · dates · statut | Garder le contenu existant, habillé |
| C13 | Motif d'annulation de réservation | Texte libre obligatoire | 4 motifs en `radio-card` + « Autre » | Motifs en cartes qui pré-remplissent le texte, envoyé tel quel à l'action existante |
| C14 | Journalisation des accès refusés | Non journalisés | « La tentative a été enregistrée dans le journal d'audit » | Texte sans cette phrase tant que la journalisation n'existe pas (à ajouter dans une phase fonctionnelle) |
| C15 | Création du contrat | Action « Créer le contrat » sur la réservation, puis fiche du contrat ; pas de contrat sans réservation visible dans l'interface | Assistant 7 étapes, aussi « au comptoir » sans réservation (RG-03) | Assistant qui enchaîne les actions existantes (création depuis la réservation, conducteurs, caution, état des lieux) ; « Nouveau contrat au comptoir » = nouvelle réservation puis assistant, sauf si une création directe existe déjà dans le domaine (à vérifier) |
| C16 | Jauge de carburant | 9 niveaux (Vide à Plein, `fuel_eighths` 0 à 8) | 8 segments (1/8 à Plein) | Garder 9 niveaux (la donnée l'impose), habillage de la jauge |
| C17 | Double signature (D7) | Signature du client seule | Client **et** agent ; validation bloquée sans les deux | Hors présentation (migration, règle de validation) : à planifier dans une phase fonctionnelle ; interface actuelle habillée |
| C18 | Restitution anticipée | Règle P2 non paramétrée | Bouton « Restitution anticipée » | Bouton absent |
| C19 | Restitution en un geste | Étapes séparées (retour, facture complémentaire, caution, clôture) | « Générer la facture et clôturer le contrat » | Bouton unique qui appelle les actions existantes dans l'ordre, dans une transaction, si elles le permettent ; sinon étapes guidées sur la même page |
| C20 | Envoi de la facture par e-mail | Absent ; CLAUDE.md : e-mail réservé à la sécurité des comptes | « Envoyer par e-mail » (E-10) | Bouton absent ; à arbitrer avec la règle des notifications |
| C21 | Facture en brouillon, émission, facturation électronique | États et actions existants | Seule la facture validée est dessinée | Même gabarit pour le brouillon (bandeau neutre, actions de brouillon) ; bloc de facturation électronique sous les relances |
| C22 | Avoir par ligne et motifs fermés | Avoir total ou partiel (montant), motif libre | Crédit par ligne, 4 motifs | Aperçu par ligne si l'action du domaine accepte un détail par ligne (à vérifier) ; sinon montant partiel global ; motifs en cartes qui pré-remplissent le texte |
| C23 | Encaissements et caisse | Deux entrées (« Encaissements », « Journal de caisse ») | Une entrée « Encaissements et caisse » | Une entrée vers BO-Caisse, liste des encaissements en lien |
| C24 | Entrées de menu des modules non développés | — | Statistiques, Exports, Maintenance, Dépenses, Clients, Import et sauvegarde | Entrées absentes jusqu'à leur phase (pas de lien mort) |
| C25 | Numérotation dans la maquette | `AVI-000001`, `AV-…` (D27, référentiel validé) ; réservations `RES-AAAA-NNNNN` | `FA-000125`, `RS-00342`, `CT-00218` ; Q11 « série FA- continue » | Données de démonstration : numérotation existante inchangée |
| C26 | Mode sombre | Activé par défaut dans Filament | Non prévu | Désactiver |

## 6. Découpage proposé

| Lot | Contenu | Charge |
| --- | --- | --- |
| UI-0 | Déplacement du dossier UI dans `docs/ui/` (à confirmer, §7), consignes « Interface » ajoutées à `CLAUDE.md` | 0,25 j |
| UI-1 | Thème Filament (`make:filament-theme`, import de `aviator-theme.css`, couleurs du panneau), Inter et Manrope en WOFF2 dans le dépôt, logo sur `marine-900`, mode sombre désactivé, retrait de Bunny | 1,5 j |
| UI-2 | Coques : menu latéral habillé et menus par profil (§2 de `03-navigation`), rail 768-1 279 px, barre d'onglets < 768 px par *render hook*, en-tête (fil d'Ariane, agence, action rapide, cloche, profil), lien d'évitement. Recherche Ctrl K : C27 ci-dessous | 3 j |
| UI-3 | Composants `x-av.*` (bouton, icône, badge, alerte, toast, état, tuile, tableau en cartes, timeline, progression, doc-link, modale, panneau du bas, tiroir, carte d'approbation, champs habillés, jauge, photo-grid, wizard), `x-av.vehicle-image`, helper `money()` (signe « − »), `glyph()`/`tone()` des enums et présentation des états dérivés, page de démonstration des composants pour axe | 4,5 j |
| UI-4a | Socle : connexion, réinitialisation, 2FA, profil, accès refusé | 1 j |
| UI-4b | Paramétrage : page à sections, gabarits | 3 j |
| UI-4c | Aujourd'hui (+ tablette), tableaux de bord SA et AS partiels, file d'approbations (+ smartphone) | 4 j |
| UI-4d | Parc : liste, fiche (+ smartphone), formulaire, leasing | 4 j |
| UI-4e | Réservations : planning (+ smartphone), liste (+ smartphone), création, détail | 7 j |
| UI-4f | Contrats : liste, assistant 7 étapes (+ smartphone), état des lieux tablette, fiche, restitution (+ smartphone) | 10 j |
| UI-4g | Facturation : factures, fiche, avoir, caisse, cautions, fiche de caution | 8 j |
| UI-5 | Vérification finale : clavier, axe, parcours manuels (comptoir sur tablette, restitution, facture en deux paiements, approbation sur smartphone), comparaison aux captures, rapport | 2,5 j |
| | **Total** | **48,75 j** |

Chaque lot se termine par `composer check` et un commit ; les tests adaptés (libellés, affichage) sont listés au fil de l'eau pour le rapport.

C27 · **Recherche globale Ctrl K** : elle est désactivée sur toutes les ressources (RG-14). La réactiver demande une recherche filtrée par les droits (clients selon K-04, documents par agence) : c'est une fonction, pas un habillage. Proposition : champ affiché, recherche limitée aux numéros de document et aux immatriculations, dans le respect des policies et d'`AgencyScope` (+1 j), ou report en phase 9.

## 7. Questions avant de coder

1. **Budget** : ce lot n'est pas au plan du lot 1 (245 j ; 248,05 j projetés au 27/11). 48,75 j porteraient le lot 1 à environ 297 j (+21 %), au-delà du seuil de 20 %. Sur quel budget l'imputer (avenant, réduction du périmètre, report d'écrans en phases 7 à 10) ?
2. **Emplacement du dossier UI** : il est dans `aviator-ui-spec/` (non suivi, 15 Mo dont les captures). Faut-il le déplacer en `docs/ui/` (fiches et captures), `docs/ui/tokens/`, `docs/ui/assets/` et `docs/ui/reference/`, puis le versionner ?
3. **Phase 6** : elle est en attente de validation ; la branche part de `3687e83`. Faut-il attendre la fusion de la phase 6 dans `main` et repartir de `main` ?
4. **Contradictions C1 à C27** : les propositions vous conviennent-elles ?
