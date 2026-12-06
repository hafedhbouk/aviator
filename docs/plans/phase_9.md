# Plan de la phase 9 — Statistiques, mobile et sécurité

| Élément | Valeur |
| --- | --- |
| Phase | 9. Statistiques, mobile et sécurité (lot 1) |
| Branche | `phase/09-stats-mobile-securite`, créée le 06/12/2026 depuis `main` (`3308758`, fusion de la pull request n° 14) |
| Budget | **38 j** de référence + **5 j** d'ajouts décidés (purge des journaux 0,5 j, clôture mensuelle 3,5 j, écran de numérotation 1 j ; annexe) = **43 j**. **Seuil d'alerte : 45,6 j** (référence + 20 %). Le plan prévoit **38,75 j** (§4), soit 4,25 j de marge |
| Statut | **Plan validé le 06/12/2026** (lots L0 à L19, décisions D79 à D93, questions Q105 à Q107, application par défaut de Q19, Q57 à Q60, Q62, Q76, Q77) ; mode de preuve du push sur iPhone décidé à la fin du lot L0 |
| Critère d'acceptation | **Scénarios 11, 12, 16, 19 et 21** verts ; **PWA** installable ; **push sur Android et sur iPhone** ; **revue de sécurité** écrite, sans défaut bloquant ouvert |
| Sources | Cahier, modules I (I-01 à I-22) et J (J-01 à J-14), §3.1, §4.9, §6.2 à §6.4, RG-14, RG-17, RG-20 ; référentiel v1.0 §4 et §11 ; `docs/analyse_ecarts_cabinet.md` (E26, E27, N13) ; D13, D14, D27, D57, D67, D78 ; Q2, Q19, Q57 à Q60, Q62, Q76, Q77 ; fiches UI `10-tableaux-de-bord.md` (BO-Dashboard-SA, -SA-Mobile, -Admin, -Agence) et `17-statistiques-administration.md` (BO-Stats-Renta, -Activite, -Charges, BO-Users, BO-Audit, BO-Outils, BO-Parametres) ; `docs/modele_donnees.md` (`push_subscriptions`, `notification_preferences`, `kpi_monthly_vehicle`) ; `docs/compatibilite_paquets.md` (webpush 13.0.1 compatible) |

## 0. Préalables et réserves héritées

**Préalables propres à cette phase**, signalés et non bloquants pour le développement :

1. **Essais sur de vrais téléphones (scénarios 19 et 21, push Android et iPhone).** Le push exige HTTPS avec un certificat **reconnu par le téléphone**, et sur iPhone l'application ajoutée à l'écran d'accueil (iOS 16.4 ou plus). La recette n'est toujours pas installée. Proposition (D85) : essai sur le **réseau local** du poste, en installant l'autorité de certification de Laragon sur un Android et un iPhone de Hafedh, au lot L0 ; données de développement uniquement, aucun service de tunnel étranger. Si l'iPhone refuse ce montage, les scénarios 19 et 21 sont rendus verts en test automatisé et **l'essai sur appareil devient une réserve**, levée en recette (comme la tablette en phase 5).
2. **Historique pour la comparaison N-1.** Aucune reprise d'historique (Q60 par défaut) : la comparaison s'affiche « — · pas de données N-1 » jusqu'à un an d'exploitation. Les tests la vérifient sur un jeu de deux années fictives.
3. **Logo et charte** toujours attendus : les icônes de la PWA sont provisoires (monogramme « A » aux couleurs des tokens), remplaçables sans code.

**Réserves héritées**, toujours prioritaires de ton côté : installation de la recette (phase 2) ; saisie du paramétrage (phase 3) ; atelier avec les agences et remesure du planning (phase 4) ; essai sur une vraie tablette (phase 5) ; mentions légales des factures (phase 6) ; cadre juridique de la liste noire et fichier réel des clients (phase 7) ; acceptation des exports par le cabinet (phase 8).

## 1. Périmètre

### Déjà en place

- **Charges** : `expenses` (HT, mois d'imputation, D67), `Fleet\Financing\FinancingCharges` (leasing HT, intérêts de crédit, une fois au mois de l'échéance, scénario 15), `Expenses\CostReport` (G-08).
- **Immobilisations** : `Maintenance\Immobilisations` (jours par motif, D78).
- **Kilométrage** : `Fleet\MileageLedger` ; **véhicule** : `acquired_on`, `purchase_amount`, `planned_holding_months` ; **financements** : apport, loyers, valeur résiduelle.
- **Facturation** : factures, avoirs, encaissements, impayés (`Billing\Payments\UnpaidInvoices`), cautions et retenues.
- **Tableaux de bord** : cartes sans statistiques (`Dashboard\DashboardBoard` : retards et échéances, loyers du mois, impayés à relancer, décision C5) ; page « Aujourd'hui » de l'agence (`TodayBoard`).
- **Notifications** : centre de notifications Filament (canal `database`) ; approbations (`ApprovalNotifier`), alertes datées (`DueDateAlerts`), retards (`LateReturnAlerts`), fréquence des recherches de clients ; réglages A-09 (`NotificationSettings`), dont `send_urgent_in_request`.
- **Administration** : `UserResource` (création, désactivation, réinitialisation par e-mail, agences), 2FA obligatoire SA et AS, réglage `security.require_2fa_for_agency_users` (Q76), `ActivityLogResource`, `SecurityHeaders`, fichiers privés par route contrôlée, test d'architecture du SQL brut.
- **Clôture d'une période exportée** (phase 8) : `ClosingChecks` (5 contrôles bloquants), `ClosePeriod`, et **`ReopenPeriod`** (super admin, motif, journalisé, nouvelle version de référence) : **E27 est déjà réalisé**.
- **Numérotation** : commande Artisan de la phase 6 (D27), avec ses contrôles.

### Dans la phase

| Exigence | Contenu |
| --- | --- |
| I-01 à I-22, §4.9, D79 à D84 | **Statistiques** (BO-Stats-Renta, -Activite, -Charges, onglet « Clients et risques ») : indicateurs lus dans l'agrégat `kpi_monthly_vehicle` et dans des requêtes de `App\Domain\Statistics` ; filtres mois, année, agence, catégorie, véhicule, financement ; comparaison N-1 ; export Excel ; formule, source et limites au survol de ⓘ ; mention « estimation de gestion, pas un résultat comptable » |
| §4.9 (fin), J-09 | **Tableaux de bord** complétés : tuiles, courbe du CA HT 12 mois, comparaison des 4 agences, parc aujourd'hui, rentabilité (SA, AS) ; activité de l'agence sur « Aujourd'hui » (AG) ; **BO-Dashboard-SA-Mobile** |
| J-09, J-11, D85 | **Mobile** : PWA installable (manifeste, service worker, icônes, page hors connexion), barre d'onglets mobile du super admin, approbations, recherche de clients et de véhicules et statistiques utilisables à 390 px |
| J-12 à J-14, D86 à D88 | **Notifications push** (Web Push, VAPID) sur toutes les notifications existantes, plus « réservations du jour » et « alertes de recommandation » aux agences ; préférences par utilisateur ; appareils abonnés ; ouverture d'une notification → page concernée ; aucun montant, nom, motif ni immatriculation dans le texte |
| J-01 à J-05, D92 | **BO-Users** (dernière connexion, 2FA, matrice des droits en lecture tirée des permissions réelles) et **BO-Audit** (filtres par type, détail avant / après, adresse IP et appareil, export) |
| E26, référentiel §11, D89 | **Clôture mensuelle** : les 12 contrôles du référentiel sur BO-Exports, état « OK », « À vérifier » ou « Bloquant », lien vers chaque anomalie |
| D27, N13, D90 | **Écran de numérotation** (super admin) |
| Q77, D91 | **Purge des journaux**, désactivée tant que les durées ne sont pas validées |
| §6.2, §8 du prompt, D93 | **Revue de sécurité** de l'application (document + corrections + tests) ; **scénarios 11 et 12** consolidés |
| Scénarios 16, 19, 21 | Rentabilité recalculée à la main ; approbation d'une remise depuis le téléphone ; rentabilité consultée sur Android et iPhone, application installée |

### Hors phase

| Exigence | Raison |
| --- | --- |
| J-07 (véhicules, contrats en cours) | Phase 10, avec la reprise des données (Q21). L'import des clients est fait (phase 7) |
| J-08 (sauvegarde déclenchable) | Phase 10 (« sauvegarde et restauration testées ») : `spatie/laravel-backup` retiré (D14), sauvegarde par `install-release.sh` et JetBackup. Le bloc « Sauvegardes » de BO-Outils reste masqué |
| J-06 (documents en arabe) | À confirmer (cahier) ; non chiffré |
| J-10 | Fait en phase 5 ; essai sur tablette en réserve |
| K-12 (Q98) | Aucune règle fixée par la direction ; proposition chiffrée à 1,5 j, développée seulement sur décision (hors charge du plan) |
| P2 (brouillon hors connexion) | Proposition UI non validée : la page hors connexion informe, rien n'est conservé sur l'appareil (D85) |
| Purge des pièces d'identité (Q20) et de la liste noire (Q17) | Durées non fixées par le conseil juridique : aucune purge |
| Compte de secours du super admin (Q2) | En attente de la direction ; non développé |
| Format du matricule fiscal (option du 19/11/2026) | Non retenue à ce jour |

## 2. Décisions proposées (à valider)

| N° | Décision proposée | Raison |
| --- | --- | --- |
| **D79** | **Agrégat `kpi_monthly_vehicle`**, une ligne par véhicule et par mois (heure de Tunis) : CA HT net, charges par nature, apport réparti, jours loués, jours disponibles, kilomètres. Calcul dans `App\Domain\Statistics` (seul dossier autorisé au SQL d'agrégation, portée appliquée explicitement). **Recalcul** : une ligne est marquée `is_dirty` par les événements qui la touchent (facture validée ou annulée, avoir, dépense saisie ou annulée, échéance de financement, contrat démarré ou restitué, changement de statut, relevé de kilométrage) ; tâche planifiée à **02:30** (D15, D20) qui recalcule les lignes marquées, plus le mois en cours et le précédent ; bouton « Recalculer » (SA, AS) sur un mois, traité par la file. Chaque écran affiche « Calculé le … ». Les indicateurs hors véhicule (clients, réservations, impayés, cautions) sont lus directement, avec index | §6.4 (< 3 s pour 50 véhicules et 3 ans) ; fiche UI 17 ; aucun calcul dans une vue |
| **D80** | **CA HT d'un véhicule (I-06)** : lignes des factures validées non annulées, hors timbre, **au mois de la date d'émission**, moins les avoirs au mois de leur date ; véhicule = celui du contrat de la facture. Facture sans contrat (frais divers) : CA de l'agence, hors véhicule, compté dans les totaux d'agence. Changement de véhicule en cours de contrat : CA réparti au prorata des jours sur chaque véhicule. Même base que le journal des ventes, pour que le scénario 16 se recalcule depuis les factures | Q105 (alternative : prorata des jours de location sur les mois) |
| **D81** | **Charges d'un véhicule (I-01, I-02)** : dépenses HT (Q57) au mois d'imputation ; assurance et vignette réparties sur leur période de couverture (Q58, `stats.spread_annual_costs`) ; financements par `FinancingCharges` (leasing HT, crédit en intérêts seulement, Q59) ; **apport** réparti linéairement sur la durée du leasing ; **prix d'achat comptant** réparti sur `planned_holding_months`, sinon `fleet.default_holding_months = 48` (Q19). Ces deux dernières charges sont une **estimation de gestion**, affichées séparément et jamais dans G-08 ni dans les exports | RG-17 : une charge comptée une fois ; Q19, Q57 à Q59 par défaut |
| **D82** | **Jours et ratios** : jours **disponibles** = jours du mois où le véhicule est au parc (après `acquired_on`, avant sa sortie), hors jours d'immobilisation (D78) ; jours **loués** = jours calendaires entamés d'un contrat en cours ou restitué. **Utilisation** = loués ÷ disponibles (I-11) ; **revenu par jour disponible** = CA HT ÷ jours disponibles (I-12) ; **marge** = CA HT − charges (I-07) ; **rentabilité** = marge ÷ coût total engagé de la période (I-08) ; **point mort** = charges du mois ÷ CA HT moyen par jour loué sur 12 mois, arrondi au jour supérieur, « — » sans location sur 12 mois (I-09) ; **coût au km** = charges ÷ km parcourus, « — » sous 1 km (I-05) ; **à revoir** (I-10) : marge 12 mois négative, ou réparations 12 mois au-delà du seuil (vide par défaut, Q62 : critère désactivé). Toutes les divisions en `brick/math`, 3 décimales, % à 1 décimale | Formules du cahier ; affichées sous ⓘ |
| **D83** | **Droits** : statistiques complètes et export Excel pour **SA et AS** ; **AG** : onglet « Activité et agences » seul, limité à son agence (portée appliquée dans `Statistics`, pas dans la vue), sans export. Onglet **« Clients et risques »** : agrégats pour SA et AS ; le **classement nominatif des meilleurs clients** (I-19) affiche le nom et le code (jamais de coordonnées) ; son **export Excel est réservé au super admin** et journalisé (D13 : un fichier nominatif de clients est un export de clients). Permissions `statistics.view`, `statistics.agency`, `statistics.export`, `statistics.export_customers` | Cahier §3.1 ; RG-14, D13 |
| **D84** | **Graphiques** : composant `x-av.chart` rendu **côté serveur en SVG** (barres, barres horizontales, courbe N et N-1, barre de répartition), avec « Voir en tableau » ; aucun nouveau paquet JavaScript ; couleurs des tokens uniquement. Lisibles à 390 px (barres horizontales, étiquettes sous la barre) | J-09 ; règle des tokens ; pas de calcul dans la vue (le composant reçoit des valeurs déjà calculées) |
| **D85** | **PWA** : manifeste et service worker écrits à la main (aucun paquet) ; le service worker ne met en cache que les ressources statiques (build, polices, icônes) et une page « Hors connexion » : **jamais une page de l'application ni une réponse de données** (aucune donnée personnelle sur l'appareil) ; portée `/admin` ; mise à jour à chaque version (nom de cache lié au manifeste Vite). iPhone : bandeau d'aide « Partager › Sur l'écran d'accueil » quand l'application n'est pas installée. Essais sur appareils : §0, point 1 | J-11 ; §8 (données personnelles) ; mutualisé : fichiers statiques seulement |
| **D86** | **Push** : `laravel-notification-channels/webpush` `^13.0` (compatible PHP 8.3 et Laravel 13, `docs/compatibilite_paquets.md`) ; clés VAPID créées par une commande en PHP (`aviator:push:keys`, sans `exec`), à ajouter à `shared/.env` par Hafedh ; procédure de rotation dans `docs/gestion_des_cles.md`. Une **classe de notification par événement** (canaux `database` et `webpush`), envoyée par la file `database` (traitée par le planificateur), sauf les urgentes si `send_urgent_in_request`. Texte **générique**, défini dans la classe, et lien relatif vers la page concernée ; abonnements expirés (404, 410) supprimés. **Test d'architecture** : chaque notification passe un contrôle de son texte (aucun montant, aucun chiffre suivi de « DT », aucun nom de client, aucune immatriculation, aucun motif). Les services de push (Google, Apple, Mozilla) sont à l'étranger : contenu chiffré de bout en bout (RFC 8291) et sans donnée personnelle, voir Q106 | J-12, J-14, RG-20 ; D14, D15 |
| **D87** | **Préférences (J-13)** : par utilisateur et par type d'alerte, **pour le push seulement** ; le centre de notifications reçoit toujours tout, pour retrouver une notification manquée. Par défaut tout est activé ; « Demande d'approbation » ne peut pas être coupée pour un utilisateur qui décide les approbations (sinon une remise reste bloquée sans que personne le sache). Bloc « Mes notifications » dans le profil et dans BO-Outils : interrupteurs, appareils abonnés (navigateur, date, « Retirer »), « Envoyer une notification d'essai », rappel iOS 16.4 | J-13 ; fiche BO-Outils |
| **D88** | **Nouveaux événements** (A-09, J-12) : `daily_reservations` (chaque jour à 07:00, aux utilisateurs de chaque agence : « Départs et retours du jour à préparer » avec le seul nombre) ; `recommendation_alert` (un client ayant une réservation à venir dans une agence passe en vigilance ou sur liste noire, ou y est proposé : push aux utilisateurs de cette agence, « Un client d'une réservation à venir demande votre attention », sans nom ni niveau ni motif). Réglables comme les autres dans les réglages des notifications | J-12 ; RG-20 |
| **D89** | **Clôture mensuelle (E26)** : les **12 contrôles** du référentiel §11 sur BO-Exports, chacun « ✓ OK », « ◆ À vérifier » ou « ✕ Bloquant », avec lien vers les pièces. **Bloquants** (déjà en place ou ajoutés) : factures en brouillon, caisses non clôturées, trous de numérotation (factures, avoirs), dépense sans mois, **TVA collectée** du journal des ventes différente de la somme des factures du mois, **imputation supérieure au reste dû**, **code fiscal CONDITIONAL sans justificatif**. **À vérifier** (case « Vérifié » obligatoire avant la clôture, journalisée avec l'auteur) : impayés du mois, cautions non restituées des contrats restitués, dépenses sans justificatif, écarts de caisse, régularisations en attente (retenues et avoirs en attente d'approbation, factures complémentaires non émises), cohérence contrats / factures / encaissements (contrat restitué sans facture, facture d'un contrat annulé, encaissement non imputé de plus de 30 jours). **Opérations en devises** : affiché « Sans objet (dinar uniquement, D26) », sans calcul. La réouverture (E27) reste celle de la phase 8 | Référentiel §11 ; analyse E26 ; un contrôle d'appréciation ne doit pas bloquer mécaniquement |
| **D90** | **Écran de numérotation** (Paramétrage › Numérotation des factures, **SA seul**) : préfixe et format des séries factures et avoirs, aperçu du prochain numéro, compteurs en lecture ; il appelle les **mêmes contrôles** que la commande de la phase 6 (un seul service) : `{SEQUENCE}` obligatoire, aucun numéro déjà attribué reproductible dans l'une ou l'autre série, prochains numéros seulement, compteur jamais remis à zéro ; changement journalisé (avant, après). Format avec l'année **grisé** tant que la confirmation écrite du cabinet n'est pas enregistrée (référence et pièce déposée sur le disque privé, Q87) | D27 ; référentiel §4.2 |
| **D91** | **Purge des journaux (Q77)** : comme prévu en annexe (tâche quotidienne à 03:15, durées par journal, purge désactivée tant que les durées sont vides, suppression par lots, synthèse dans `security`) | Q77 |
| **D92** | **Utilisateurs et audit** : BO-Users selon la fiche (dernière connexion, 2FA, statut, réinitialiser, désactiver, jamais supprimer) ; **matrice des droits tirée des permissions réellement attribuées aux rôles** (pas un tableau écrit à la main), test qu'elle reflète `Permission` ; BO-Audit en lecture seule pour le **super admin seul** (fiche : AS « à valider », Q107), filtres par type, détail `x-av.diff-table`, adresse IP et appareil, export journalisé (SA) | J-01 à J-05 ; fiche UI 17 |
| **D93** | **Revue de sécurité** : document `docs/securite/revue_phase_9.md`, grille par thème (authentification et 2FA, sessions et cookies, autorisations et portée par agence, RG-14 et fuites indirectes, injection et SQL brut, XSS dans les vues Blade et les notifications, CSRF, fichiers déposés, fichiers privés et liens signés, en-têtes et HTTPS, limitation des tentatives, secrets et journaux, dépendances `composer audit` et `npm audit`, service worker et push). Chaque point : constat, preuve (test ou commande), correction. **Tests ajoutés** : chaque route et chaque action Filament de l'application refusée sans droit (scénario 11, par parcours automatique des ressources et des pages), contrats, réservations, factures, cautions et dépenses d'une autre agence refusés en lecture et en écriture, y compris par requête Livewire falsifiée (scénario 12). En-têtes : HSTS, `frame-ancestors 'none'`, `object-src 'none'`, `base-uri 'self'`, `Permissions-Policy` (caméra pour les états des lieux seulement) ; la politique de scripts garde `'unsafe-inline'` et `'unsafe-eval'` exigés par Livewire et Alpine, limite documentée | Critère « revue de sécurité » ; §6.2 |

## 3. Modèle de données

Tables prévues par `docs/modele_donnees.md` pour la phase 9, avec les ajouts signalés :

| Table | Contenu |
| --- | --- |
| `push_subscriptions` | Table du paquet : `subscribable_type`/`subscribable_id`, `endpoint` U, `public_key`, `auth_token`, `content_encoding` ; **[ajout]** `user_agent` N (libellé de l'appareil), `last_used_at` N |
| `notification_preferences` | `user_id` FK CASCADE, `type` VARCHAR(64), `enabled` BOOLEAN ; U (`user_id`, `type`) |
| `kpi_monthly_vehicle` | `vehicle_id` FK, `agency_id` FK, **`category_id` FK [ajout, filtre]**, `month` DATE, CA HT net, charges par nature (**[ajout]** colonnes `charge_leasing`, `charge_credit_interest`, `charge_maintenance`, `charge_repair`, `charge_tyres`, `charge_insurance`, `charge_road_tax`, `charge_inspection`, `charge_uninsured_claim`, `charge_other`, `charge_initial_payment`, `charge_purchase` ; DECIMAL(15,3)), `rented_days`, `available_days`, **`immobilised_days` [ajout]**, `km_driven`, `is_dirty`, `computed_at` ; U (`vehicle_id`, `month`), I (`agency_id`, `month`), I (`is_dirty`) |
| `closing_check_acknowledgements` **[ajout, D89]** | `export_period_id` FK, `check` VARCHAR(64), `acknowledged_by` FK, `acknowledged_at`, `note` N ; U (`export_period_id`, `check`) ; effacée à la réouverture (la nouvelle clôture exige une nouvelle vérification) |
| Réglages | `stats.*` (`spread_annual_costs`, `default_holding_months`, `repair_alert_threshold`, `renewal_age_months`, `renewal_mileage`), `log_retention.*` (Q77), `billing.year_format_confirmation` (D90), événements `daily_reservations` et `recommendation_alert` dans `notifications.alerts` |

Montants en `DECIMAL(15,3)`, calculs avec `brick/math`. L'agrégat se reconstruit entièrement à partir des documents : il n'est jamais une source.

## 4. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | --- |
| **L0. Prototype push et PWA** | Paquet webpush, clés VAPID, manifeste et service worker minimal, abonnement et notification d'essai ; essai sur Android et iPhone par le réseau local (§0) ; **décision à ta validation** : appareils au poste, ou réserve jusqu'à la recette | Envoi signé (VAPID) vers un faux service de push ; abonnement enregistré ; commande sans `exec` | 0,75 j |
| **L1. Données, droits, navigation** | Migrations du §3 ; réglages ; permissions et policies (D83, D90, D92) ; entrée « Statistiques » de `MainNavigation` (ordre de `03-navigation.md`) | Policies par profil ; entrée absente et protégée ; migrations sur MariaDB | 1,5 j |
| **L2. Agrégat des indicateurs** | `Statistics\MonthlyVehicleKpis` (D79 à D82) : CA, charges par nature, apport et achat répartis, jours, km ; marquage `is_dirty` par les actions du domaine ; tâche de 02:30 ; recalcul d'un mois par la file | Chaque colonne sur un jeu connu ; leasing compté une fois (scénario 15) ; changement de véhicule au prorata ; marquage par chaque événement ; reconstruction identique ; **50 véhicules × 36 mois sous 3 s** pour la lecture | 4 j |
| **L3. Rentabilité (I-06 à I-10), scénario 16** | Lecteurs `Profitability`, classement, point mort, « à revoir » ; **scénario 16** : un véhicule, un mois, factures, avoir, dépenses, loyer de leasing ; marge recalculée à la main dans le test, ligne à ligne, depuis les documents | Scénario 16 au millime ; I-10 désactivé sans seuil ; point mort « — » sans location | 2,5 j |
| **L4. Charges et leasing (I-01 à I-05)** | Charges par nature, engagements à venir par mois (12 barres et détail), fins de leasing sous 6 mois, coût au km, entretiens (nombre, coût, intervalle moyen, en retard), apports | Engagements = échéances non échues ; levée d'option non comptée ; coût au km sans km | 2 j |
| **L5. Activité et agences (I-11 à I-17)** | Utilisation, revenu par jour disponible, prix moyen et durée par catégorie et saison, comparaison des 4 agences, immobilisations par motif, âge et kilométrage du parc (seuils Q62 vides), réservations (conversion, annulation, expiration, délai moyen) | Portée AG : son agence seulement ; ratios sur un jeu connu ; saisons de la grille tarifaire | 2,5 j |
| **L6. Clients et risques (I-18 à I-22)** | Nouveaux et actifs, taux de retour, particuliers / entreprises, meilleurs clients 12 mois, impayés par ancienneté et agence, retenues et sinistres (coût, part non couverte), retards et échéances | Aucune coordonnée ; export nominatif refusé à l'AS, journalisé pour le SA (D83) | 1,5 j |
| **L7. Page « Statistiques »** | Coque commune (onglets, filtres, N-1, tuiles avec ⓘ), quatre onglets selon les captures, `x-av.chart` (D84), export Excel par onglet (`openspout`, montants en texte), « Calculé le … », « Recalculer » | Rendu comparé aux captures à 1 440 et 390 px ; export identique à l'écran ; onglets absents et refusés pour AG ; N-1 « — » sans historique | 3 j |
| **L8. Tableaux de bord** | BO-Dashboard-SA et -Admin complétés (tuiles, courbe 12 mois, comparaison des agences, parc aujourd'hui, rentabilité) ; « Activité de l'agence » sur « Aujourd'hui » ; **BO-Dashboard-SA-Mobile** (cartes d'approbation empilées, boutons de 48 px, barre d'onglets) | Rendu comparé aux captures ; chaque carte en erreur isolée ; portée AG | 2,5 j |
| **L9. PWA et mobile (J-09, J-11)** | Manifeste, service worker (D85), icônes provisoires, page hors connexion, aide iPhone ; barre d'onglets mobile ; passage à 390 px de la recherche de clients et de véhicules, des approbations et des statistiques | Le service worker ne met en cache aucune page de l'application ; manifeste valide ; parcours à 390 px au navigateur | 2 j |
| **L10. Push (J-12, J-14)** | Classes de notification par événement (D86) ; branchement de tous les envois existants ; `daily_reservations` et `recommendation_alert` (D88) ; lien vers la page concernée ; nettoyage des abonnements expirés ; rotation des clés documentée | **Test d'architecture des textes** ; un push par appareil abonné ; préférence coupée → centre seulement ; utilisateur désactivé → rien ; file `database` traitée par le planificateur | 3 j |
| **L11. Préférences et appareils (J-13)** | « Mes notifications » dans le profil et BO-Outils (D87) ; notification d'essai ; réglages A-09 avec les nouveaux événements | Approbation non coupable pour un décideur ; retrait d'un appareil | 1 j |
| **L12. Approbation sur smartphone, scénario 19** | Notification → demande ; confirmation en panneau du bas ; motif de refus obligatoire ; conflit « déjà traitée » | **Scénario 19** : remise demandée → push au SA sans montant → approbation à 390 px → push à l'agence | 1 j |
| **L13. Clôture mensuelle (E26)** | 12 contrôles (D89), vérifications « À vérifier » journalisées, cohérence contrats / factures / encaissements ; bloc de BO-Exports étendu | Chaque contrôle sur un cas positif et un cas négatif ; clôture refusée sans vérification ; vérifications effacées à la réouverture | 2,5 j |
| **L14. Écran de numérotation (D27)** | D90 ; service commun avec la commande de la phase 6 | Format sans `{SEQUENCE}` refusé ; collision avec un numéro attribué refusée ; format avec l'année grisé sans confirmation ; journalisation ; refus pour AS et AG | 1 j |
| **L15. Purge des journaux (Q77)** | D91 | Tests prévus en annexe | 0,5 j |
| **L16. Utilisateurs et audit (J-01 à J-05)** | BO-Users et BO-Audit selon les captures (D92) | Matrice = permissions réelles ; audit en lecture seule ; export journalisé ; refus AS et AG | 2 j |
| **L17. Revue de sécurité, scénarios 11 et 12** | D93 : grille, corrections, en-têtes, parcours automatique des routes et actions | **Scénarios 11 et 12** ; en-têtes présents ; aucune route d'administration accessible sans droit | 3 j |
| **L18. Scénario 21, matrice des droits** | Scénario 21 au navigateur à 390 px (Android et iPhone émulés), puis sur appareils si L0 le permet ; matrice des droits de la phase | Scénario 21 ; matrice par requête réelle des trois profils | 1 j |
| **L19. Revue, rapport** | Revue de la branche ; parcours au navigateur ; rapport `docs/rapports/phase_9.md` | `composer check` | 1,5 j |
| **Total** | | | **38,75 j** |

Ordre : L0 et L1 d'abord (le prototype conditionne le reste du mobile), puis les statistiques (L2 à L8), le mobile et le push (L9 à L12), l'administration (L13 à L16), la sécurité et la clôture (L17 à L19).

## 5. Risques

| Risque | Effet | Parade |
| --- | --- | --- |
| Push refusé sur iPhone sans recette (certificat, installation) | Critère « push iPhone » non démontré | L0 en tout début de phase ; à défaut, réserve levée en recette (§0) |
| Règles de rentabilité contestées (Q19, Q58, Q59, Q105) | Classement et marges à reprendre | Règles isolées et réglables (D80, D81) ; formule affichée sous ⓘ ; mention « estimation de gestion » |
| Agrégat périmé après une correction | Statistiques fausses sans signe | Marquage par chaque action (testé), recalcul nocturne, « Calculé le … » affiché, reconstruction complète possible |
| Temps de réponse sur le mutualisé | > 3 s (§6.4) | Agrégat mensuel ; index ; test de charge sur 50 véhicules × 36 mois ; remesure en recette |
| Fuite de données clients par les statistiques ou les notifications | RG-14, J-14 | D83 ; test d'architecture des textes ; aucune coordonnée dans les exports de statistiques |
| Données sur l'appareil (service worker) | Données personnelles sur un téléphone perdu | Cache des ressources statiques seulement (D85, test) |
| Durée de la phase (38 j de référence, 19 lots) | Dépassement | Suivi lot par lot (§8) ; signalement dès 43 j projetés |

## 6. Questions nouvelles

| N° | Question | Destinataire | Valeur par défaut |
| --- | --- | --- | --- |
| **Q105** | Dans les statistiques, le chiffre d'affaires d'une location est-il compté au **mois de la facture** ou réparti sur les **jours de location** de chaque mois (location à cheval sur deux mois) ? | Direction | Mois de la date d'émission de la facture (D80), cohérent avec le journal des ventes |
| **Q106** | Les notifications push transitent par les services de Google, Apple ou Mozilla, hors de Tunisie. Le contenu est chiffré et ne porte aucune donnée personnelle (texte générique, lien vers l'application). Ce fonctionnement est-il acceptable au regard de la loi 2004-63 et de la déclaration à l'INPDP ? | Direction, conseil juridique | Oui, sous ces conditions (D86) ; push désactivable globalement par un réglage |
| **Q107** | L'admin du siège doit-il consulter le journal d'audit (fiche UI : « à valider ») ? | Direction | Non : super admin seul (D92) |

Q19, Q57, Q58, Q59, Q60, Q62, Q76 et Q77 restent ouvertes et sont appliquées avec leur valeur par défaut.

## 7. À valider

1. Les lots L0 à L19 (38,75 j pour 43 j de budget, seuil 45,6 j).
2. Les décisions D79 à D93.
3. Les questions Q105 à Q107, et l'application par défaut de Q19, Q57 à Q60, Q62, Q76, Q77.
4. Le mode de preuve des scénarios 19 et 21 et du push sur iPhone : appareils sur le réseau local du poste (L0), sinon réserve levée en recette.
5. Les éléments hors phase (§1), en particulier J-07 et J-08 en phase 10, et K-12 seulement sur décision de la direction.

## 8. Suivi de la charge

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) | Commentaire |
| --- | ---: | ---: | ---: | --- |
| Plan | — | 0,25 | 0,25 | Inclus dans L19 |
| L0. Prototype push et PWA | 0,75 | 0,75 | 1,0 | `laravel-notification-channels/webpush` 13.0.1 (dépendances MIT, PHP 8.3) ; table `push_subscriptions` (ajouts `user_agent`, `last_used_at`) ; `aviator:push:keys` (PHP pur, écriture refusée hors poste local) et contrôle des clés dans `aviator:check-environment` (ERREUR en production si absentes) ; manifeste, service worker (cache des seules ressources statiques et de la page « Hors connexion », D85), page « Hors connexion » aux tokens, icônes provisoires générées depuis les tokens (`scripts/generate-pwa-icons.php`) ; abonnement de l'appareil, retrait, notification d'essai (profil) ; **adresses de push limitées aux services connus** (`PushEndpoints`, refus journalisé) : sans ce contrôle, un abonnement falsifié ferait appeler au serveur n'importe quelle adresse ; 21 tests (envoi simulé : contenu chiffré aes128gcm, signature VAPID, abonnement expiré supprimé). Navigateur : worker actif sur `/admin`, hors connexion la page d'information et jamais une copie. **Poste Windows** : PHP n'y trouve pas `openssl.cnf`, sans lequel aucune clé de courbe elliptique ne se crée ; `scripts/clean-env.sh` le désigne, `setx OPENSSL_CONF` pour Apache (`docs/installation_poste_dev.md`). **Essai sur appareils** : montage prêt (`scripts/dev-lan-https.sh`, `docs/essai_push_appareils.md`), à faire par Hafedh |
| L1. Données, droits, navigation | 1,5 | 1 | 2,0 | Tables `notification_preferences`, `kpi_monthly_vehicle`, `closing_check_acknowledgements` ; réglages `stats` (répartition des charges annuelles, détention par défaut 48 mois, seuils de réparations et de renouvellement vides) et `log_retention` (durées vides : purge désactivée, journal d'audit au moins 12 mois), avec leurs deux pages de réglages journalisées ; quatre permissions des statistiques (D83). Écarts : la colonne « pneus » du plan n'existe pas (aucune nature de dépense « pneus ») et `charge_fuel` est ajoutée (nature « carburant ») ; le seuil d'alerte des réparations passe de `config/aviator.php` aux réglages ; l'entrée de menu des statistiques arrive avec ses écrans (L7), comme en C24, et les policies de la numérotation, des utilisateurs et du journal (D90, D92) avec leurs pages (L13 à L15) |
| L2. Agrégat des indicateurs | 4 | 3 | 5,0 | `Statistics\MonthlyVehicleKpis` (CA net des avoirs, 12 charges, apport et achat répartis sans perte au millime, jours au parc, immobilisés, disponibles et loués, km) ; `KpiDirtyMarker` sur les événements des modèles (facture, avoir, dépense, document, échéance, financement, contrat, véhicule, statut, kilométrage) ; tâche `stats-kpis` à 02:30 ; `RecomputeKpiMonth` par la file ; `aviator:stats:rebuild` (**à lancer une fois à la mise en service de la phase 9**, L19). 18 tests : chaque colonne sur un jeu connu, leasing compté une fois, répartitions exactes, réglages Q19 et Q58, marquage par chaque événement, reconstruction identique, lecture de 50 véhicules × 36 mois sous 3 s. **Écart** : le prorata d'un changement de véhicule en cours de contrat (D80) est sans objet, l'application ne permet pas de changer le véhicule d'un contrat (l'avenant ne porte que la note et le conducteur additionnel) ; à reprendre si cette fonction arrive |
| L3. Rentabilité (I-06 à I-10), scénario 16 | 2,5 | 2 | 7,0 | `StatisticsFilter` (période, agence, catégorie, véhicule, financement, N-1, 12 mois glissants ; portée de l'utilisateur par `AgencyScope`), `Ratios` (`brick/math`), `Profitability` : classement par rentabilité, marge ou CA, totaux des tuiles, point mort, alerte « à revoir » (désactivée sans seuil, Q62). **Scénario 16** : factures, facture complémentaire, avoir, trois dépenses et loyer de leasing ; marge refaite à la main ligne à ligne dans le test : −866,368 des deux côtés. **Défaut antérieur corrigé**, trouvé par le scénario 16 : la validation d'une facture plantait quand deux lignes au même taux de TVA avaient des montants non ronds (588,235 et 35,294), et le brouillon d'une facture de contrat plantait de même quand une remise se répartissait sur de tels montants (`InvoiceTaxWriter`, `ContractBillingPlan` : produit intermédiaire arrondi au millime en mode « sans arrondi »). Même formule, un seul arrondi au millime à la fin ; total de TVA par taux inchangé ; deux tests de non-régression, qui échouent sans la correction |
| L4. Charges et leasing (I-01 à I-05) | 2 | 1,5 | 8,5 | `ChargesReport` : charges par nature (12 natures, estimations séparées) et par mois ; engagements à venir sur 12 mois = échéances non échues des financements sans issue (levée d'option, restitution ou remboursement anticipé : plus d'engagement ; valeur résiduelle jamais comptée), avec le nombre de loyers et de mensualités ; suivi des leasings (payés, restants, fin, valeur résiduelle) et fins sous 6 mois ; coût au km par catégorie (« — » sous 1 km), entretiens préventifs terminés, coût, intervalle moyen (en km, relevés de fin d'intervention, comme la maquette) et plans en retard ; apports versés et part répartie (leasing seulement ; pour un achat, l'apport est dans le prix d'achat réparti). 5 tests |
| L5. Activité et agences (I-11 à I-17) | 2,5 | 1,5 | 10,0 | `ActivityReport` : utilisation et revenu par jour disponible (agrégat) ; prix moyen par jour et durée moyenne lus dans le devis des contrats partis (prix de la grille appliqué à chaque jour, avant remise), par catégorie et par saison du jour ; comparaison des agences (CA, marge, utilisation, contrats, impayés du jour par `UnpaidInvoices`) ; jours d'immobilisation par motif ; âge et kilométrage du parc, véhicules au seuil de renouvellement (aucun tant que les seuils sont vides, Q62) ; réservations créées dans la période hors brouillons (conversion, annulation, expiration avec les « non présentés », à venir, délai moyen). Portée de l'utilisateur d'agence vérifiée. 5 tests |
| L6. Clients et risques (I-18 à I-22) | 1,5 | 1,25 | 11,25 | `CustomersReport` : nouveaux clients, actifs, clients qui reviennent, particuliers et entreprises ; meilleurs clients par CA net des avoirs (règle unique de la fiche client : `CustomerRevenue::between`, ajoutée) et locations, **nom seulement** (aucune colonne de coordonnées lue) ; **export nominatif réservé au super admin**, refus et export inscrits au journal `customer_access` (D83, D13) ; impayés par ancienneté et par agence ; retenues sur caution, sinistres (estimé, indemnisé, part non couverte jamais négative) ; retards de restitution et échéances à 30 jours (assurance, visite, entretien en retard, fin de leasing). 6 tests |
| L7. Page « Statistiques » | 3 | 2 | 13,25 | `StatisticsPage` (`/admin/statistiques`, menu Pilotage après Approbations, les trois profils) : quatre onglets selon les captures, filtres Période (12 mois glissants, mois, année ; clé dans l'adresse, illisible ou future → 12 derniers mois complets), Agence, Catégorie, Véhicule, Financement, « Comparer à N-1 » ; tuiles avec ⓘ (`Indicators` : formule, source, limites) ; variations colorées selon le sens métier, « — vs N-1 » sans historique (`StatisticsBoard` ne compare que si l'agrégat a des lignes l'année précédente) ; « Calculé le … » et « Recalculer » (SA, AS : un `RecomputeKpiMonth` par mois de la période) ; `x-av.chart` en SVG (barres horizontales avec trait N-1, colonnes-boutons avec détail, répartition, « Voir en tableau ») ; export Excel par onglet (`StatisticsExport`, montants en texte, mêmes valeurs que l'écran par `StatisticsBoard`), export nominatif des meilleurs clients au super admin seul. **Utilisateur d'agence** : « Activité et agences » seul, autres onglets absents et refusés (403, aussi par Livewire), agence hors portée retirée du filtre, ni export ni recalcul. Rendu comparé aux captures à 1 440 px et vérifié à 390 px (compte local `qa.ui.sa`) : classement en cartes sur smartphone (04 §1), filtres en pleine largeur ; écarts : « Calculé le … » sous la barre de filtres (absent des maquettes), barre de filtres sur deux lignes à 1 440 px (listes natives, libellé hors de la liste). 9 tests |

## Annexe — Éléments reportés en phase 9 avant son démarrage

### Ajouts décidés pendant la phase 2

| Élément | Charge (j) | Contenu |
| --- | ---: | --- |
| **Purge des journaux (Q77)** | 0,5 | Tâche planifiée **quotidienne**, à une minute multiple de 5 (D20), par exemple **03:15**, exécutée dans le processus du planificateur (D15). Durées de conservation paramétrables par journal, dans un groupe de réglages : `audit` 5 ans, `security` 1 an, `customer_access` (dont les recherches de clients, D24) 1 an, en attendant la réponse à Q77. Purge **désactivée** tant que les durées ne sont pas validées. Suppression par lots (pour ne pas bloquer la base), puis une entrée de synthèse dans le journal `security` (nombre d'entrées supprimées par journal, sans contenu). **Tests** : entrées plus anciennes que la durée supprimées, plus récentes conservées, bornes à la date près (fuseau Africa/Tunis), durée vide = aucune purge, journal non paramétré jamais purgé, planification à une minute multiple de 5, synthèse journalisée |

### Demande d'évolution du cabinet : clôture mensuelle (18/11/2026)

**Indispensable depuis le référentiel fiscal v1.0 du cabinet (§11), qui l'exige** (18/11/2026). Analyse : `docs/analyse_ecarts_cabinet.md`, E26, E27 et N6. Placée en phase 9 pour que la phase 8 reste sous le seuil d'alerte.

| Élément | Charge (j) | Contenu |
| --- | ---: | --- |
| E26. Préparation à la clôture mensuelle | 3 | Écran qui réunit les 12 contrôles du cabinet (factures, avoirs, encaissements, impayés, cautions non restituées, dépenses, justificatifs manquants, écarts de caisse, TVA collectée, devises, régularisations, cohérence contrats / factures / encaissements), avec un état et un lien vers chaque anomalie |
| E27. Réouverture exceptionnelle d'une période close | 0,5 | Super admin, motif obligatoire, journalisée, nouvelle version des exports (selon Q83) |
| **Total** | **3,5** | |

Le contrôle « opérations en devises » est **sans objet** (D26 : dinar uniquement) ; il est affiché comme tel, sans calcul.

**Au démarrage de la phase 9** : E27 a été réalisé en phase 8 (`ReopenPeriod`, lot L9) et une partie de l'écran E26 aussi (5 contrôles bloquants sur BO-Exports). Reste prévu au lot L13 : 2,5 j sur les 3,5 j.

### Écran de numérotation (D27, arbitrage du 18/11/2026)

| Élément | Charge (j) | Contenu |
| --- | ---: | --- |
| Écran de numérotation | 1 | Déplacé de la phase 6. Préfixe et format modifiables par le **super admin seulement**, depuis l'administration ; changement journalisé (avant, après, qui, quand), appliqué aux **prochains numéros** seulement ; refus d'un format sans `{SEQUENCE}` ou pouvant produire un numéro déjà attribué, dans sa série ou dans l'autre ; format avec l'année proposé seulement si la confirmation écrite du cabinet est enregistrée. Il reprend les contrôles de la commande Artisan de la phase 6 |

| Phase 9 | Charge (j) |
| --- | ---: |
| Référence | 38 |
| Purge des journaux | +0,5 |
| Clôture mensuelle (exigence du cabinet) | +3,5 |
| Écran de numérotation (D27) | +1 |
| **Total** | **43** |
| **Écart** | **+5 j (+13,2 %)** |

### Option à décider : format du matricule fiscal (19/11/2026)

Décision du 19/11/2026, à la validation du lot L1 de la phase 3 : la fiche société n'impose **aucun format** au matricule fiscal (il est seulement mis en majuscules), pour ne pas inventer de règle. **Option**, à décider plus tard : un **avertissement non bloquant** quand le matricule ne suit pas le format attendu (fiche société, puis fiches des clients entreprises et des fournisseurs). Le format de référence devra venir d'un document validé (`docs/reference/regles_fiscales_validees/`). Non chiffrée, hors charge de la phase 9 tant qu'elle n'est pas retenue.
