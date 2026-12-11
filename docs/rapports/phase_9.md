# Rapport de fin de phase 9 — Statistiques, mobile et sécurité

| Élément | Valeur |
| --- | --- |
| Phase | 9. Statistiques, mobile et sécurité (lot 1) |
| Branche | `phase/09-stats-mobile-securite`, créée le 06/12/2026 depuis `main` (`3308758`, fusion de la pull request n° 14) |
| Dates | 06/12/2026 au 11/12/2026 |
| Statut | **Validée avec réserves** par le responsable technique le 11/12/2026 (réserves du §9) |
| Critère d'acceptation (plan, en-tête) | **Scénarios 11, 12, 16, 19 et 21** : **verts en test automatisé** ; 19 et 21 vérifiés au navigateur à 390 px. **PWA installable** : manifeste, service worker et page hors connexion testés, worker actif au navigateur. **Push sur Android et sur iPhone** : **non démontré sur appareil** ; envoi testé jusqu'au message chiffré remis au canal webpush, montage prêt, essai à faire (§9). **Revue de sécurité** : écrite (`docs/securite/revue_phase_9.md`), aucun défaut bloquant ouvert |
| Valideur | Responsable technique |
| Plan | `docs/plans/phase_9.md` (validé le 06/12/2026 ; écarts par lot et suivi de la charge au §8) |

**En bref** :
- **Livré et testé** :
  - agrégat mensuel par véhicule (CA net des avoirs, 12 natures de charges, apport et achat répartis, jours, kilomètres), marqué « à recalculer » par chaque événement du domaine, recalcul la nuit et à la demande ;
  - quatre onglets de statistiques (rentabilité, activité et agences, charges et leasing, clients et risques), avec export Excel ; tableaux de bord du siège et de l'agence ;
  - application installable (PWA), notifications push par événement, préférences et appareils de chaque utilisateur, approbation au smartphone ;
  - préparation à la clôture mensuelle (12 contrôles du référentiel du cabinet), écran de numérotation des factures, purge des journaux, alerte d'espace de stockage ;
  - écrans des utilisateurs et du journal d'audit ;
  - revue de sécurité (en-têtes, cookie, ressources tierces, parcours des routes, CSRF), matrice des droits de la phase.
- **Tests** : 1 776 tests, dont 1 774 réussis et 2 ignorés (les mêmes que depuis la phase 2), soit 196 de plus qu'à la fin de la phase 8. `composer check` est vert sur le poste ; `npm audit` y est ajouté depuis L17.
- **Revue** : 9 défauts trouvés pendant la phase et corrigés avec un test (§4).
- **Charge** : 26,25 j estimés pour un budget de 43 j (seuil d'alerte 45,6 j).
- **Une question nouvelle** : Q108, quota d'espace de l'hébergement. Q105 à Q107 restent ouvertes, avec leur valeur par défaut.

---

## 1. Exigences traitées

| Lot | Exigences | Statut | Où |
| --- | --- | --- | --- |
| L0. Prototype push et PWA | J-11, J-12, D85, D86 | **Fait** ; essai sur appareils à faire | `PwaController`, `PushSubscriptionController`, `PushEndpoints`, `aviator:push:keys`, `docs/essai_push_appareils.md` |
| L1. Données, droits, navigation | D83, D90, D92 | **Fait** | Tables `kpi_monthly_vehicle`, `notification_preferences`, `closing_check_acknowledgements` ; permissions `statistics.*` ; réglages `stats`, `log_retention` |
| L2. Agrégat des indicateurs | D79 à D82, Q19, Q58 | **Fait** | `MonthlyVehicleKpis`, `KpiDirtyMarker`, `RecomputeKpiMonth`, `aviator:stats:rebuild` |
| L3. Rentabilité | **I-06** à **I-10**, **scénario 16** | **Fait** | `Profitability`, `Ratios`, `StatisticsFilter` |
| L4. Charges et leasing | **I-01** à **I-05** | **Fait** | `ChargesReport` |
| L5. Activité et agences | **I-11** à **I-17**, Q62 | **Fait** | `ActivityReport` |
| L6. Clients et risques | **I-18** à **I-22**, RG-14, D13 | **Fait** | `CustomersReport` (export nominatif super admin seul, journalisé) |
| L7. Page « Statistiques » | D84, fiche UI 17 | **Fait** | `StatisticsPage`, `StatisticsExport`, `x-av.chart` |
| L8. Tableaux de bord | fiche UI 10 | **Fait** | `Dashboard`, `DashboardIndicators` |
| L9. PWA et mobile | **J-09**, **J-11** | **Fait** | Barre d'onglets mobile, listes à 390 px |
| L10. Push | **J-12**, **J-14**, D86, D88 | **Fait** | `AviatorNotification` et une classe par événement |
| L11. Préférences et appareils | **J-13**, D87 | **Fait** | `MyNotificationsPanel`, `MyNotifications` |
| L12. Approbation sur smartphone | **scénario 19** | **Fait** (test et navigateur) | `MobileApprovalTest` |
| L13. Clôture mensuelle | E26, D89, référentiel §11 | **Fait** | `ClosingChecks`, `AcknowledgeClosingCheck` |
| L14. Écran de numérotation | D27, D90, N13 | **Fait** | `NumberingSettingsPage`, `ChangeSeriesFormat` |
| L15. Purge des journaux, alerte d'espace | Q77, D91, Q68, D94 | **Fait** ; quota à saisir (Q108) | `LogPurge`, `StorageSpaceAlert` |
| L16. Utilisateurs et audit | **J-01** à **J-05**, D92, Q107 | **Fait** | `UserResource`, `ActivityLogResource`, `AuditTrail` |
| L17. Revue de sécurité | D93, **scénarios 11 et 12** | **Fait** | `docs/securite/revue_phase_9.md`, `SecurityHeaders`, `RouteSweepTest`, `CsrfTest` |
| L18. Scénario 21, matrice des droits | **scénario 21**, §3.1 | **Fait** (test et navigateur émulé) | `Phase9AccessMatrixTest` |
| L19. Revue, navigateur, rapport | Revue de la branche | **Fait** | Ce rapport, §3 et §10 |

## 2. Fichiers créés ou modifiés

222 fichiers depuis `3308758` (16 683 lignes ajoutées, 427 supprimées), en 40 commits environ.

| Domaine | Principaux fichiers |
| --- | --- |
| Domaine | `app/Domain/Statistics/` (agrégat, marquage, quatre rapports, tableau de bord, export), `app/Domain/Notifications/` (préférences, appareils, alertes), `app/Domain/Administration/` (purge, espace, utilisateurs, audit), `app/Domain/AccountingExport/ClosingChecks.php` et la case « Vérifié », `app/Domain/Billing/Numbering/ChangeSeriesFormat.php` |
| Interface | Pilotage › Statistiques, tableaux de bord, « Mes notifications » (profil et BO-Outils), Paramétrage › réglages des statistiques, numérotation, conservation des journaux, espace de stockage ; Administration › Utilisateurs et droits, Journal d'audit |
| Mobile | Manifeste, service worker, page hors connexion, icônes provisoires, `resources/js/push.js` |
| Sécurité | `SecurityHeaders` (CSP, `X-Frame-Options`, `Permissions-Policy`), `InitialsAvatarProvider`, cookie `Secure` en production |
| Base | Migrations des tables de la phase ; réglages `stats`, `log_retention`, `storage` |
| Commandes | `aviator:push:keys`, `aviator:stats:rebuild` ; tâches `stats-kpis` (02:30), `logs-purge` (03:15), alerte d'espace (03:20) |
| Documentation | Plan, `docs/securite/revue_phase_9.md`, `docs/essai_push_appareils.md`, `docs/questions_ouvertes.md` (Q105 à Q108), ce rapport |

## 3. Tests

**Commande** : `composer check`, le 11/12/2026 au lot L18.

| Outil | Résultat |
| --- | --- |
| Pint | conforme |
| Larastan | 0 erreur |
| Pest sur MariaDB | 1 776 tests : 1 774 réussis, 2 ignorés (26 min) |
| `composer audit` | aucun avis de sécurité |
| `npm audit` | 0 vulnérabilité |
| `npm run build` | réussi |

La CI GitHub est verte sur les envois des lots L16, L17 et L18. Celle du lot L15 avait échoué sur `composer audit` (avis publiés le 09/12/2026 pour Laravel et Guzzle) ; corrigé par la mise à jour de sécurité du commit `9eb53aa`.

**Scénarios** :

| Scénario | Preuve |
| --- | --- |
| 11. Aucune route d'administration accessible sans droit | `tests/Feature/Rights/RouteSweepTest.php` : liste explicite des routes publiques ; un invité est renvoyé à la connexion sur chaque route authentifiée ; 68 écrans sans paramètre × 3 profils comparés à une table de codes attendus |
| 12. Agence étrangère refusée à trois niveaux | `CrossAgencyExpensesTest.php` (policy, action du domaine, HTTP et requête Livewire rejouée) ; caution d'une autre agence dans `Phase6AccessMatrixTest.php` ; matrices des phases 4 à 7 |
| 16. Rentabilité d'un véhicule sur un mois | `tests/Feature/Statistics/ProfitabilityTest.php` : marge recalculée à la main dans le test |
| 19. Approbation sur smartphone | `tests/Feature/Approvals/MobileApprovalTest.php` : push sans montant ni client lu sur le message remis au canal, lien vers la demande, décision, push à l'agence ; rendu à 390 px au navigateur |
| 21. Rentabilité d'un véhicule sur Android et iPhone | `Phase9AccessMatrixTest.php` ; navigateur, Android et iPhone émulés à 390 px (§10) |

**Navigateur** : voir §10.

**Non vérifié** :
- le push et l'installation sur de vrais téléphones (§9) ;
- Safari : l'émulation de l'iPhone passe par Chromium ;
- le temps de réponse sur l'hébergement mutualisé (recette non installée) ; la lecture de 50 véhicules × 36 mois sous 3 s est testée sur le poste.

## 4. Défauts trouvés pendant la phase et corrigés

| Défaut | Comment il a été trouvé | Correction |
| --- | --- | --- |
| 1. **Validation d'une facture impossible** quand deux lignes au même taux de TVA avaient des montants non ronds ; brouillon de facture de contrat de même avec une remise répartie | Scénario 16 (L3) | Calcul corrigé (antérieur à la phase) ; deux tests de non-régression qui échouent sans la correction |
| 2. **Fuite vers un service étranger** : l'avatar par défaut de Filament était demandé à `ui-avatars.com` avec les initiales de l'utilisateur, à chaque page | Navigateur, grâce à la nouvelle politique de sécurité du contenu (L17) | `InitialsAvatarProvider` : SVG en ligne aux couleurs des tokens ; test sur trois écrans et deux profils |
| 3. Cookie de session sans `Secure` en production derrière un mandataire HTTP | Revue L17 | `session.secure` forcé hors poste local et tests ; test en production simulée, qui échoue sans la correction |
| 4. Pages de l'application affichables dans un cadre d'un autre site ; caméra autorisée partout | Revue L17 | `X-Frame-Options: DENY`, `frame-ancestors 'none'`, caméra sur l'état des lieux seulement |
| 5. **Politique plus stricte des fichiers servis écrasée** (`sandbox` des documents privés et du logo) par le nouvel en-tête | Test existant `VehicleDocumentFileTest`, au contrôle complet (L17) | L'en-tête ne remplace jamais une politique déjà posée ; test ajouté |
| 6. Statut d'un véhicule hors de l'écran au smartphone | Navigateur à 390 px (L9) | Statut sous l'immatriculation, colonne et boutons d'icône masqués |
| 7. Abonnement push falsifié : le serveur aurait appelé n'importe quelle adresse | Revue L0 | `PushEndpoints` : services de push connus seulement, refus journalisé |
| 8. Export du journal d'audit absent de la liste des téléchargements surveillés | Test de fuite `CustomerLeakAuditTest` (L16) | Ajouté avec sa justification (aucune donnée de fiche client) |
| 9. Avis de sécurité Laravel et Guzzle | CI du lot L15 | Mise à jour (`9eb53aa`) ; `npm audit` ajouté à `composer check` |

## 5. Écarts au plan et décisions

Le détail de chaque lot est dans `docs/plans/phase_9.md`, §8.

| Sujet | Écart ou décision | Statut |
| --- | --- | --- |
| D79 à D93 | Appliquées comme validées le 06/12/2026 | Validées |
| Natures de charges (L1) | Pas de colonne « pneus » (aucune nature de dépense) ; `charge_fuel` ajoutée | À valider |
| Prorata d'un changement de véhicule (L2, D80) | Sans objet : un contrat ne change pas de véhicule | À reprendre si la fonction arrive |
| Page « Statistiques » (L7) | « Calculé le … » sous les filtres ; filtres sur deux lignes à 1 440 px | À valider |
| Tableaux de bord (L8) | Filtres sous le titre ; trois colonnes au smartphone | À valider |
| Préférences (L11) | Deux groupes ajoutés à la maquette, pour que tout push reçu puisse être coupé | Validé le 09/12/2026 |
| Numérotation (L14) | Pas de réglage `billing.year_format_confirmation` : la confirmation est la version du référentiel fiscal confirmée par le cabinet | À valider |
| Alerte d'espace de stockage (L15, D94) | Ajoutée au plan (+0,5 j) | Validé le 09/12/2026 |
| `npm audit` dans `composer check` (L17) | Ajouté | Validé le 10/12/2026 |
| Politique de sécurité du contenu (L17) | `'unsafe-inline'` et `'unsafe-eval'` pour les scripts, exigés par Livewire et Alpine | Limite documentée |

## 6. Charge consommée

Budget 43 j, seuil d'alerte 45,6 j. Détail au plan §8.

| Bloc | Prévu (j) | Réel estimé (j) |
| --- | ---: | ---: |
| Plan | — | 0,25 |
| L0 à L1. Prototype, données, droits | 2,25 | 1,75 |
| L2 à L8. Statistiques et tableaux de bord | 18 | 13,25 |
| L9 à L12. Mobile et push | 7 | 4 |
| L13 à L16. Administration | 6,5 | 4 |
| L17 à L18. Sécurité, droits | 4 | 2 |
| L19. Revue, rapport | 1,5 | 1 |
| **Total** | **39,25** | **26,25** |

## 7. Risques nouveaux

| Risque | Effet | Parade |
| --- | --- | --- |
| Push non essayé sur un vrai iPhone | Critère « push iPhone » non démontré | Montage prêt (`docs/essai_push_appareils.md`) ; à défaut, réserve levée en recette |
| Agrégat vide à la mise en service | Statistiques à zéro jusqu'à la nuit suivante | `php artisan aviator:stats:rebuild` une fois à l'installation de la phase 9 |
| Politique de sécurité du contenu permissive pour les scripts | Une injection HTML ne serait pas bloquée par l'en-tête | Échappement Blade, test d'architecture des sorties brutes (`RawOutputTest`) |
| Poste de développement lent au premier chargement | Parcours au navigateur longs | Sans effet sur la production ; aucun cache ajouté (il fausserait les tests isolés) |

## 8. Questions pour le cabinet et la direction

| N° | Question | Valeur par défaut |
| --- | --- | --- |
| Q105 | Chiffre d'affaires au mois de la facture ou réparti sur les jours de location ? | Mois de la facture (D80) |
| Q106 | Push par les services de Google, Apple ou Mozilla, contenu chiffré et générique : acceptable (loi 2004-63, INPDP) ? | Oui, push désactivable globalement |
| Q107 | Journal d'audit pour l'admin du siège ? | Non, super admin seul |
| **Q108** | Quota d'espace du compte Oxahost (fichiers et bases) ? | Vide : alerte inactive jusqu'à la saisie |

Q19, Q57 à Q60, Q62, Q76 et Q77 restent appliquées avec leur valeur par défaut.

## 9. Réserves

1. **Push et installation sur de vrais téléphones** (Android et iPhone) : à faire par le responsable technique avec `docs/essai_push_appareils.md` ; sinon levée en recette.
2. **Mise en service** :
   - `php artisan aviator:stats:rebuild` une fois ;
   - clés VAPID de production (`aviator:push:keys`), contrôlées par `aviator:check-environment` ;
   - quota d'espace (Q108).
3. **Poste Windows** : `setx OPENSSL_CONF` pour Apache (`docs/installation_poste_dev.md`), sans quoi aucune clé de push ne se crée.
4. **Logo et charte** : icônes de la PWA provisoires.
5. **Réserves héritées** : installation de la recette (phase 2) ; saisie du paramétrage (phase 3) ; atelier avec les agences (phase 4) ; vraie tablette (phase 5) ; mentions légales des factures (phase 6) ; cadre juridique de la liste noire et fichier réel des clients (phase 7) ; acceptation des exports par le cabinet (phase 8).

## 10. Revue de la branche et parcours au navigateur (11/12/2026)

**Revue** : relecture des parties à risque de la branche.

| Point relu | Constat |
| --- | --- |
| Portée d'agence des statistiques | Agrégat limité par `BelongsToAgency` ; les lectures sans portée (`withoutGlobalScopes`) ne portent que sur des identifiants déjà tirés de l'agrégat limité, ou sur des onglets fermés à l'agence ; agence et véhicule hors portée retirés du filtre (test L18) |
| Exports des statistiques | Permission vérifiée dans le domaine, pas seulement par le bouton ; export nominatif refusé et journalisé hors super admin |
| Purge des journaux | Date limite à l'heure de Tunis, suppression par lots, synthèse sans contenu ; aucune purge sans durée saisie |
| Activation des comptes | Super admin seul ; ni soi-même ni un super admin ; sessions coupées à la désactivation ; journalisé |
| Case « Vérifié » de la clôture | Période verrouillée, droit de clôturer, contrôle réellement en défaut ; période close refusée |
| Changement de numérotation | Permission `fiscal.manage` ; mêmes contrôles que la commande |

Aucun défaut nouveau.

**Parcours au navigateur** (poste local, assets compilés) :

| Profil | Écrans | Résultat |
| --- | --- | --- |
| Super admin | Tableau de bord, Statistiques et ses quatre onglets, rentabilité d'un véhicule, réglages des statistiques, numérotation des factures, conservation des journaux, espace de stockage, utilisateurs, journal d'audit, exports comptables, profil | 200 partout, aucun débordement, aucune erreur de console hors l'incident du poste ci-dessous |
| Agent (Sousse) | Tableau de bord, Statistiques (onglet « Activité et agences » seul, sans export), onglet Rentabilité, utilisateurs, journal d'audit, numérotation, profil | 200 sur ses écrans ; 403 « Accès non autorisé » sur les autres ; une autre agence passée dans l'adresse est retirée du filtre |
| Scénario 21 (L18) | Rentabilité d'un véhicule, Android et iPhone émulés à 390 px | Aucun débordement, barre d'onglets mobile, aucune erreur |

L'admin n'a pas été parcouru au navigateur : son compte local exige la 2FA ; ses droits sont prouvés par requêtes réelles (`Phase9AccessMatrixTest`, `RouteSweepTest`).

**Incident du poste, sans lien avec le code** : une erreur 500 sur « Espace de stockage » pendant le premier parcours. Le journal montre `production.ERROR: No application encryption key` à la même seconde, et une fois déjà dans la nuit : sous des requêtes simultanées, PHP en mode multithread sur Windows lit parfois l'environnement sans `.env`. La page rechargée seule répond 200 ; les tests la couvrent (`RouteSweepTest`). Sans effet attendu sur le mutualisé (PHP en processus séparés), à surveiller en recette.
