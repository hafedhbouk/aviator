# Aviator Rent Car · Dossier de spécifications UI/UX pour Claude Code

Version 1.0 · 29/11/2026 · issu du projet de design validé (étapes 1 à 7).

Ce dossier permet d'implémenter fidèlement les interfaces validées d'Aviator (Laravel 13, Filament 5, Livewire, Tailwind CSS v4) **sans interpréter ni inventer de choix graphiques ou de règles métier**. La référence fonctionnelle reste le cahier des charges (`cahier_des_charges_aviator.md`) ; ce dossier en est la traduction visuelle et ergonomique.

## Source de vérité

| Quoi | Où |
| --- | --- |
| **Captures des écrans** | `docs/ui/captures/<ID>.png` : rendu exact de chaque écran à sa taille réelle (1 440, 1 024, 768 ou 390 px) ; planches du design system et des règles responsive dans `docs/ui/captures/design-system/` |
| Code source des maquettes | `reference/maquettes/<ID>.dc.html` : pour vérifier une valeur précise ; **pas du code à copier** (mode d'emploi : `reference/README.md`) |
| Maquettes interactives | Projet de design Claude `https://claude.ai/artifact/GwkVCtsiib6Ab2TTFTKi6m` (accès privé, réservé à l'équipe Aviator ; inutile pour Claude Code, qui dispose des captures et du code) |
| Tokens (code) | `tokens/aviator-theme.css` (Tailwind v4 `@theme`) · `tokens/aviator-tokens.json` (valeurs + dictionnaire des statuts) |
| Règles transverses | `docs/ui/01` à `06` |
| Fiches écran | `docs/ui/ecrans/` |
| Décisions ouvertes | `docs/ui/90-decisions-ouvertes.md` |
| Liste de contrôle des libellés | `docs/ui/annexes/elements-releves.md` |
| Logo et illustrations | `assets/logo-transparent.svg` (sur `marine-900`), `assets/logo-fond-noir.svg`, `assets/illustrations/*.svg` (repli par catégorie), `assets/vehicle-image.blade.php` (composant `x-av.vehicle-image` prêt à l'emploi) |

Le dossier est **autonome** : Claude Code n'a besoin de rien d'autre que ce dossier et le cahier des charges.

En cas de divergence : **cahier des charges > textes de `docs/ui/` > captures > code de référence**. Une divergence se signale, elle ne se tranche pas dans le code.

## Ordre de lecture

1. `docs/ui/01-fondations.md` : couleurs, typographie, espacements, dimensions, icônes.
2. `docs/ui/02-composants.md` : composants Blade `x-av.*`, variantes, états, équivalents Filament.
3. `docs/ui/03-navigation.md` : coques, menus par profil (normatifs), en-tête, routes, parcours.
4. `docs/ui/04-tableaux-graphiques.md` : tableaux, graphiques, planning.
5. `docs/ui/05-accessibilite.md` : WCAG 2.2 AA, rôles ARIA, contrôle en recette.
6. `docs/ui/06-responsive.md` : tailles, transformations, tactile, écrans par appareil.
7. `docs/ui/ecrans/*.md` + `docs/ui/captures/<ID>.png` : une fiche par écran, à lire avec sa capture (module, objectif, profils, zones, composants, champs, actions, états, responsive, dépendances).
8. `docs/ui/90-decisions-ouvertes.md`.

## Consignes pour Claude Code (à copier dans `CLAUDE.md`)

```markdown
## Interface (Aviator)
- Référence UI : docs/ui/. Lire 01 à 06 avant toute vue, puis la fiche de l'écran dans docs/ui/ecrans/.
- Avant de coder un écran, ouvrir sa capture docs/ui/captures/<ID>.png et reproduire la disposition ; après, comparer le rendu à la capture.
- Valeur absente des textes (marge, largeur, ordre) : la lire dans reference/maquettes/<ID>.dc.html, sans copier ce code.
- Aucune couleur, taille, rayon ou ombre en dur : uniquement les tokens de tokens/aviator-theme.css.
- Composants : réutiliser x-av.* (docs/ui/02-composants.md) ; habiller Filament plutôt que recréer.
- Statuts : enums PHP exposant label(), glyph(), tone() ; affichage par <x-av.badge>, toujours glyphe + libellé.
- Menus : ordre et libellés de docs/ui/03-navigation.md, section 2 ; entrée non autorisée = absente ET protégée par policy.
- Montants : DECIMAL(15,3), affichés « 1 250,500 DT » via un helper unique ; chiffres tabulaires.
- Aucune disponibilité ni aucun prix calculé dans une vue : services métier côté serveur (RG-01, RG-02, RG-18).
- Ne pas implémenter les contrôles « Démo » ou « Démonstration » des maquettes.
- Points ouverts (Q…, P…) : comportement de la maquette derrière un paramètre isolé + TODO(Q…) ; ne rien inventer.
- Libellés en français dans lang/fr, à l'identique des maquettes (annexe elements-releves.md).
```

## Intégration technique

- **Back-office** : un panneau Filament (`/admin`), thème personnalisé qui importe `aviator-theme.css` ; couleurs du panneau : `primary` = `lagon`, `success`, `warning`, `danger` = tokens sémantiques, gris = neutres Aviator ; police Inter (titres Manrope via le thème) ; logo `logo-transparent.svg` sur `marine-900`.
- **Espace client** : routes web séparées, garde `customer`, layout Blade dédié, même fichier de tokens.
- **Composants** : `resources/views/components/av/*.blade.php` (anonymes) ; composants Livewire pour le planning, l'assistant de contrat, l'état des lieux, la signature, le devis client.
- **Icônes** : SVG en trait 24 px (`x-av.icon`), Heroicons outline quand l'équivalent existe.
- **Polices** : Inter et Manrope auto-hébergées (WOFF2).
- **PWA** : manifeste et service worker (J-11) ; couleur de thème `#0C2238`.

## Profils

**SA** super admin (1) · **AS** admin siège, Djerba (1) · **AG** utilisateur d'agence (4 : Djerba, Sfax, Sousse, Tunis) · **Client** (lot 2, authentification séparée). Matrice : cahier 3.1 et `03-navigation.md`.

## Inventaire des écrans

Tailles : **D** 1 440 · **T** 768 ou 1 024 · **M** 390. Lot 1 sauf mention. Chaque ID a sa capture `docs/ui/captures/<ID>.png` et son code `reference/maquettes/<ID>.dc.html`.

| ID | Écran | Module | Profils | Maquette | Filament ou route | Fiche |
| --- | --- | --- | --- | --- | --- | --- |
| BO-Dashboard-SA | Tableau de bord du super admin | I, J-09 | SA | D | `Dashboard` | ecrans/10 |
| BO-Dashboard-SA-Mobile | Tableau de bord sur smartphone | I, J-09 | SA | M | idem, responsive | ecrans/10 |
| BO-Dashboard-Admin | Tableau de bord de l'admin siège | I | AS | D | `Dashboard` | ecrans/10 |
| BO-Dashboard-Agence | Aujourd'hui | I, C, D | AG | D | `TodayPage` | ecrans/10 |
| R-Agence-Tablette | Aujourd'hui sur tablette | J-10 | AG | T (1 024) | `TodayPage`, responsive | ecrans/10 |
| BO-Parc-Liste | Véhicules | B | SA, AS, AG (lecture) | D | `VehicleResource` · List | ecrans/11 |
| BO-Vehicule-Fiche | Fiche véhicule | B, I | SA, AS, AG (partielle) | D | `VehicleResource` · View | ecrans/11 |
| BO-Vehicule-Fiche-Mobile | Fiche véhicule sur smartphone | B | SA, AS | M | idem, responsive | ecrans/11 |
| BO-Vehicule-Form | Ajouter un véhicule | B | SA, AS | D | `VehicleResource` · Create/Edit | ecrans/11 |
| BO-Leasing | Contrat de leasing | B-11 à B-14 | SA, AS | D | `VehicleFinancingResource` · View | ecrans/11 |
| BO-Planning | Planning | C-02 | SA, AS, AG | D | `PlanningPage` | ecrans/12 |
| R-Planning-Mobile | Planning sur smartphone | C-02 | SA, AS, AG | M | idem, responsive | ecrans/12 |
| BO-Resa-Liste | Réservations | C | SA, AS, AG | D | `ReservationResource` · List | ecrans/12 |
| R-Resa-Mobile | Réservations sur smartphone | C | SA, AS, AG | M | idem, responsive | ecrans/12 |
| BO-Resa-Creation | Nouvelle réservation | C | SA, AS, AG | D | `ReservationResource` · Create | ecrans/12 |
| BO-Resa-Detail | Réservation | C | SA, AS, AG | D | `ReservationResource` · View | ecrans/12 |
| BO-Contrat-Liste | Contrats | D | SA, AS, AG | D | `ContractResource` · List | ecrans/13 |
| BO-Contrat-Wizard | Création de contrat (7 étapes) | D | SA, AS, AG | D | `ContractResource` · Create (Wizard) | ecrans/13 |
| R-Contrat-Mobile | Contrat sur smartphone (étape 2) | D | AG | M | idem, responsive | ecrans/13 |
| BO-EDL-Tablette | État des lieux | D-06 | AG, SA, AS | T (768) | `InspectionPage` | ecrans/13 |
| BO-Contrat-Detail | Contrat en cours | D | SA, AS, AG | D | `ContractResource` · View | ecrans/13 |
| BO-Restitution | Restitution | D-09, F | SA, AS, AG | D | `ReturnContract` | ecrans/13 |
| R-Restitution-Mobile | Restitution sur smartphone | D-09, F | AG | M | idem, responsive | ecrans/13 |
| BO-Factures | Factures et avoirs | E | SA, AS, AG | D | `InvoiceResource` · List | ecrans/14 |
| BO-Facture-Detail | Facture | E | SA, AS, AG | D | `InvoiceResource` · View | ecrans/14 |
| BO-Avoir | Nouvel avoir | E-04 | SA, AS | D | `CreateCreditNote` | ecrans/14 |
| BO-Caisse | Encaissements et caisse | E-06, E-09 | AG, SA, AS | D | `CashRegisterPage` | ecrans/14 |
| BO-Cautions | Cautions | F | SA, AS, AG | D | `DepositResource` · List | ecrans/14 |
| BO-Caution-Detail | Caution | F | SA (approbation), AS, AG | D | `DepositResource` · View | ecrans/14 |
| BO-CRM-Recherche | Rechercher un client | K-04 | SA, AS, AG | D | `CustomerSearchPage` | ecrans/15 |
| BO-Carnet | Carnet d'adresses | K-03 | **SA** | D | `CustomerResource` · List | ecrans/15 |
| BO-Client-Fiche | Fiche client | K | SA, AS, AG (limitée) | D | `CustomerResource` · View | ecrans/15 |
| BO-Recos | Recommandations et liste noire | K-08 à K-11 | SA (décision), AS, AG | D | `CustomerRecommendationResource` | ecrans/15 |
| BO-CRM | Suivi clients | K-14 à K-18 | SA, AS, AG (partiel) | D | `CustomerFollowUpPage` | ecrans/15 |
| BO-Maintenance | Maintenance et sinistres | G | SA, AS, AG (son agence) | D | `MaintenanceOrderResource` · List | ecrans/16 |
| BO-Intervention | Ordre de réparation | G-02, G-03 | SA, AS, AG | D | `MaintenanceOrderResource` · Create/View | ecrans/16 |
| BO-Sinistre | Déclarer un sinistre | G-06 | AG, SA, AS | D | `IncidentResource` · Create | ecrans/16 |
| BO-Depenses | Dépenses et fournisseurs | G-04, G-05, G-08 | SA, AS | D | `ExpenseResource`, `SupplierResource` | ecrans/16 |
| BO-Exports | Exports comptables | H | SA, AS | D | `AccountingExportPage` | ecrans/16 |
| BO-Stats-Renta | Statistiques · Rentabilité | I-06 à I-10 | SA, AS | D | `StatisticsPage` | ecrans/17 |
| BO-Stats-Activite | Statistiques · Activité et agences | I-11 à I-17 | SA, AS, AG (son agence) | D | `StatisticsPage` | ecrans/17 |
| BO-Stats-Charges | Statistiques · Charges et leasing | I-01 à I-05 | SA, AS | D | `StatisticsPage` | ecrans/17 |
| BO-Users | Utilisateurs et droits | J-01 à J-03 | **SA** | D | `UserResource` | ecrans/17 |
| BO-Audit | Journal d'audit | J-04, J-05 | SA | D | `AuditLogPage` | ecrans/17 |
| BO-Parametres | Paramétrage | A | SA, AS | D | `SettingsPage` | ecrans/17 |
| BO-Outils | Import et sauvegarde | J-07, J-08, J-13 | SA | D | `ToolsPage` | ecrans/17 |
| C-Accueil | Accueil et recherche | L-06, L-07 | Visiteur, client | M | `/` | ecrans/18 |
| C-Resultats | Catégories disponibles | L-07, L-08 | Visiteur, client | M | `/vehicules` | ecrans/18 |
| C-Devis | Devis et réservation | L-08, L-09, L-12 | Client | M | `/devis` | ecrans/18 |
| C-Connexion | Création de compte | L-01, L-02 | Visiteur | M | `/inscription` | ecrans/18 |
| C-Locations | Mes locations | L-13 à L-15 | Client | M | `/compte/locations` | ecrans/18 |
| C-Factures | Factures et cautions | L-16, L-17 | Client | M | `/compte/factures` | ecrans/18 |
| C-Messages | Messages et avis | L-18, L-19 | Client | M | `/compte/messages` | ecrans/18 |
| C-Compte | Mon compte | L-03 à L-05, L-20 | Client | M | `/compte` | ecrans/18 |

Planches de référence (non implémentées telles quelles), avec capture dans `docs/ui/captures/design-system/` : `DS-Fondations`, `DS-Actions`, `DS-Formulaires`, `DS-Donnees`, `DS-Navigation`, `DS-Images` (design system), `R-Regles` (responsive). Le composant `CarIllu` (illustrations de repli) est dans `reference/maquettes/` et réalisé par `assets/vehicle-image.blade.php`. Les planches d'analyse, de direction artistique et de vérification restent dans le projet de design.

## Écrans non maquettés à construire avec les mêmes gabarits

Pages publiques de l'espace client (conditions, confidentialité, agences et horaires, contact : L-23) ; connexion et double authentification du back-office (J-03) ; centre de notifications plein écran ; onglet « Clients et risques » des statistiques ; sections du paramétrage non détaillées (société, catégories, options, numérotation) ; liste des fournisseurs, des sinistres et des interventions en pleine page ; profil utilisateur. Pour chacun : composer avec les composants de `02-composants.md`, sans nouveau style.
