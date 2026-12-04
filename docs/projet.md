# Fiche projet — Aviator (Laravel)

> Lue par Claude Code au début de chaque session. Mettez-la à jour à chaque validation de phase.
> Les valeurs `[À COMPLÉTER]` sont demandées au moment de la phase qui en a besoin.

Dernière mise à jour : 04/12/2026 (validation de la mise à niveau de l'interface)

## 1. Projet

| Élément | Valeur |
| --- | --- |
| Client | Aviator, location de voitures |
| Agences | Djerba (siège), Sfax, Sousse, Tunis |
| Utilisateurs | 1 super admin, 1 admin (siège), 4 utilisateurs d'agence |
| Clients existants | ~1 000, à reprendre dans le CRM |
| Lots | Lot 1 : application de gestion (phases 1 à 10) ; lot 2 : espace client (phase 11) |
| Hors périmètre | Comptabilité générale, paiement en ligne, SMS, application native |
| Cahier des charges | `docs/reference/cahier_des_charges_aviator.md` |
| Chiffrage | `docs/reference/chiffrage_aviator.xlsx` |

## 2. Technique

| Élément | Valeur |
| --- | --- |
| Framework | Laravel 13, Filament v5 |
| PHP | 8.3 (maximum disponible chez Oxahost) |
| Base de données | MariaDB 10.11.19 en production (confirmé par Oxahost le 17/11/2026) ; MariaDB 10.11 en local |
| Poste de développement | Windows 11 + Laragon (PHP 8.3.16, MariaDB 10.11) ; dépôt dans `D:\aviator`, jonction `C:\laragon\www\aviator` → `D:\aviator` pour Laragon ; `https://aviator.test` — `docs/installation_poste_dev.md` |
| Dépôt Git | https://github.com/hafedhbouk/aviator (privé) ; `main` protégée, fusion par pull request après revue |
| Hébergement | Oxahost Ultimate (mutualisé cPanel), Tunis — `docs/installation_hebergement_oxahost.md` |
| Domaine | **`aviator.tn`** (Q6, réponse de la direction transmise le 25/11/2026) ; logo et charte graphique toujours attendus |
| Recette | `https://recette.aviator.tn/admin`, protégée par mot de passe (`docs/installation_recette.md`) ; **non installée au 25/11/2026** |
| Production | [À COMPLÉTER — par exemple `gestion.aviator.tn`, à confirmer] ; espace client au lot 2 |
| Accès de Claude Code | Poste local uniquement ; **aucun** accès à la recette ni à la production |

## 3. Personnes

| Rôle | Nom | Valide |
| --- | --- | --- |
| Responsable technique et développeur | Hafedh | Toutes les phases ; déploiements |
| Super admin (direction d'Aviator) | [À COMPLÉTER — Q2] | Phases 1, 7, 9, 10, 11 ; approbations |
| Admin du siège (Djerba) | [À COMPLÉTER] | Phases 3, 4, 6 |
| Expert-comptable | [À COMPLÉTER] | Taxes des factures (phase 6), format des exports (phase 8) |
| Conseil juridique | [À COMPLÉTER] | Contrat, recommandations, conditions en ligne |

## 4. Budget de référence (scénario médian, HT)

| Élément | Valeur |
| --- | --- |
| Lot 1 | 245 j de réalisation ; 123 329 DT avec aléas, hébergement et validations externes |
| Lot 2 | 45 j de réalisation ; 22 390 DT |
| Exploitation annuelle | 13 019 DT |
| Seuil d'alerte | Phase dépassant sa charge de plus de 20 % |

## 5. Suivi des phases

| Phase | Lot | Charge prévue (j) | Charge réelle (j) | Statut | Validée par | Date | Réserves |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1. Analyse et maquettes | 1 | 12 | | Validée avec réserves | Hafedh | 17/11/2026 | 1) Ateliers avec les 4 agences, à tenir pendant la phase 2 et avant la phase 4 ; 2) Q27 (carnet d'adresses) appliquée par défaut, à confirmer par la direction ; 3) Q70 : bascule du poste et des tests en MariaDB 10.11, à vérifier en phase 2. Rapport : `docs/rapports/phase_1.md` |
| 2. Architecture et socle | 1 | 19 | 22,2 | **Validée avec réserves** | Hafedh | 18/11/2026 | Rapport : `docs/rapports/phase_2.md`. **Réserve n° 1** : installation en recette (domaine, Q6) et résultat d'`aviator:check-environment` joint, au plus tard avant la fin de la phase 3. Charge réelle : 20,25 j (lots 1 à 11) + **1,5 j de dette corrigée après revue** (lot correctif `fix/02-dette`, imputé à la phase 2, rapport §11), soit +14,5 % sur la référence, au-delà du plafond de 20,25 j. Prévu en plus : 0,25 j pour lever la réserve (non consommés). **Construction de l'archive par GitHub Actions** (branche `fix/02-build-ci`, réserve n° 1, limite 0,5 j) : **0,45 j**, rapport §12 ; phase 2 : 22,2 j réalisés (+16,8 %), 22,45 j avec la réserve (+18,2 %, sous le seuil d'alerte de 22,8 j) |
| 3. Paramétrage et référentiels | 1 | 16 | 15 | **Validée avec réserves** | Hafedh | 19/11/2026 | Rapport : `docs/rapports/phase_3.md` ; pull request n° 4 fusionnée dans `main` (revue de la branche : aucun défaut bloquant, §10). **Réserve n° 1 de la phase 3** : saisie du paramétrage complet par l'admin du siège en recette, selon `docs/guide_saisie_parametrage.md`. Rappel : la **réserve n° 1 de la phase 2** (installation de la recette) n'est pas levée et devient **prioritaire** ; les deux réserves sont à lever avant les ateliers avec les agences (fin de la phase 4). Charge réelle : **15 j** (L1 à L12, revue comprise) pour 19 j de budget (référence 16 j) ; 0,25 j prévus pour l'appui à la saisie (15,25 j) |
| 4. Parc, leasing et réservations | 1 | 39 | 29,1 (estimé) | **Validée avec réserves** | Hafedh | 26/11/2026 | Rapport : `docs/rapports/phase_4.md` (revue : aucun défaut bloquant) ; pull requests n° 5 (correctifs de sécurité) et n° 6 fusionnées dans `main`. **Réserve n° 1** : atelier avec les agences reporté (`docs/rapports/atelier_phase_4_preparation.md`) ; **réserve n° 2** : planning remesuré en recette (D35, condition 3). Reste dû : environ 1 j. Branche `phase/04-parc-leasing-reservations`, créée le 19/11/2026. Budget 41,75 j (référence 39 j + reports de la phase 2), seuil d'alerte 46,8 j (`docs/plans/phase_4.md`). Ateliers avec les agences en fin de phase, après la levée des deux réserves : recette installée avant la fin du lot L9, saisie du paramétrage avant le lot L15 |
| 5. Contrats et états des lieux | 1 | 30 | 24 (estimé) | **Validée avec réserves** | Hafedh | 27/11/2026 | Rapport : `docs/rapports/phase_5.md` (revue : aucun défaut bloquant) ; scénarios 3, 4, 10 et 12 verts ; PDF ; CI verte (`bc961f7`). **Réserve n° 1** : essai de la saisie sur une vraie tablette en recette (Q72 : appareil photo, signature au doigt). Reste dû : environ 0,5 j (tablette, partie phase 5 de l'atelier, `docs/rapports/atelier_phase_4_preparation.md` §6). Branche `phase/05-contrats-etats-des-lieux`, créée le 26/11/2026 depuis `main` (`8fb17aa`) ; plan `docs/plans/phase_5.md` |
| 6. Facturation, encaissements, cautions | 1 | 31 (budget 37) | 28,5 (estimé) | **Rapport remis, en attente de validation** | | | Rapport : `docs/rapports/phase_6.md` (statut proposé « Validée avec réserves », revue sans défaut bloquant). Branche `phase/06-facturation-cautions`, créée le 27/11/2026 depuis `main` (`7262eeb`) ; **plan validé le 27/11/2026** : 32 j prévus, décisions D52 à D59 validées ; suivi de la charge : `docs/plans/phase_6.md` §7. Budget **37 j** (+19,4 %, seuil d'alerte 37,2 j) : demande d'évolution du cabinet, part indispensable (5 j) et numérotation D27 (1 j : modèle de format et compteur par série, verrous, commande Artisan) (`docs/plans/phase_6.md`) |
| 7. CRM et recommandations | 1 | 21 | | | | | Projeté 20,75 j : table des recommandations créée en phase 4 |
| 8. Maintenance, dépenses, exports | 1 | 20 | | | | | Projeté **22,75 j** (+13,75 %) : demande d'évolution du cabinet, part indispensable (2,75 j) (`docs/plans/phase_8.md`) |
| 9. Statistiques, mobile et sécurité | 1 | 38 | | | | | Projeté **43 j** (+13,2 %) : purge des journaux (Q77, 0,5 j), clôture mensuelle exigée par le référentiel du cabinet (3,5 j), écran de numérotation D27 (1 j) (`docs/plans/phase_9.md`) |
| 10. Recette et mise en production du lot 1 | 1 | 19 | | | | | |
| 11. Espace client | 2 | 45 | | | | | |
| **Total** | | **290** | | | | | |
| **Écart cumulé du lot 1** (au 27/11/2026) | 1 | **245** prévus | **248,05** projetés | **+3,05 j (+1,2 %)** | | | Phase 5 : 24 j estimés + environ 0,5 j dû (vraie tablette, atelier), soit 24,5 j au lieu de 30 j projetés (−5,5 j) ; phase 4 : 29,1 j estimés + environ 1 j dû aux réserves ; phase 3 : 15 j + 0,25 j ; phase 2 : 22,2 j + 0,25 j ; phase 1 à sa référence (12 j) ; phases 6 à 10 : références corrigées des reports chiffrés (demande d'évolution du cabinet et de la direction, numérotation D27). Sans multidevise (D26). Facturation électronique TTN : avenant séparé, hors lot 1. Mise à jour à chaque fin de phase |

Statuts : À démarrer · En cours · En attente de validation · Validée · Validée avec réserves.

## 6. Décisions

| Date | Décision | Prise par |
| --- | --- | --- |
| 17/11/2026 | Laravel plutôt qu'ERPNext (expertise du développeur, hébergement mutualisé, interface mobile, espace client) | Responsable technique |
| 17/11/2026 | Comptabilité tenue par l'expert-comptable à partir des exports | [À confirmer par la direction] |
| 17/11/2026 | Hébergement Oxahost Ultimate (mutualisé), recette en sous-domaine | Responsable technique |
| 17/11/2026 | Espace client en lot 2 ; pas de paiement en ligne ni de SMS ; notifications push uniquement | Direction |
| 17/11/2026 | Base MariaDB 10.11 en local, en test et en production ; connexion Laravel `mariadb` (production Oxahost en MariaDB 10.11.19, confirmé par Oxahost) | Responsable technique |
| 17/11/2026 | Validation de la phase 1 avec réserves ; décisions techniques D1 à D13 (`docs/decisions.md`) | [À COMPLÉTER] |
| 17/11/2026 | D6 : `config.platform.php = 8.3.16` dans `composer.json` ; versions majeures compatibles PHP 8.3 (Pest 4, laravel-activitylog 4, laravel-backup `~10.3.0`) | Responsable technique |
| 17/11/2026 | D5 : planning sur `guava/calendar`, prototype obligatoire au début de la phase 4 ; repli : frise Livewire maison | Responsable technique |
| 17/11/2026 | D13 (RG-14, Q27) : le carnet d'adresses = coordonnées des clients en liste et tout export de fichier clients, réservés au super admin ; l'admin voit les noms dans les listes métier ; exports comptables limités au nom et au matricule fiscal ; envois groupés aux clients : super admin | Responsable technique ; **à confirmer par la direction** |
| 17/11/2026 | Dépôt dans `D:\aviator`, jonction `C:\laragon\www\aviator` pour Laragon | Responsable technique |
| 17/11/2026 | Q11, Q30 et Q16 envoyées à l'expert-comptable ; la phase 3 reste bloquée sur les taxes, mentions et numérotation | Responsable technique |
| 17/11/2026 | Ateliers avec les agences pendant la phase 2, avant la phase 4 ; maquettes publiées sur une page privée pour ces ateliers | Responsable technique |
| 18/11/2026 | D25 : déploiement par archive construite sur le poste (`build-release.sh`), envoyée par FTPS ou par le gestionnaire de fichiers et installée dans le terminal web de cPanel (`install-release.sh`, `rollback-release.sh`) ; racine web `~/apps/<env>/current/public` ; 2FA sur le compte cPanel ; remplace `scripts/deploy.sh` et D22. Cahier des charges §6.5 et §2.2 mis à jour en conséquence le 18/11/2026 | Responsable technique |
| 18/11/2026 | Plafond de la phase 2 relevé de 19,5 à 20,25 j pour D25 (contrainte de l'hébergeur), **confirmé** ; écart cumulé du lot 1 projeté à +4 j (+1,6 %). Lot 10 validé | Responsable technique |
| 18/11/2026 | Spécifications du cabinet comptable reçues (`docs/reference/cabinet/`), **sans valeur de validation** : chaque règle fiscale porte un statut CONFIRMED, PROPOSED ou PENDING_ACCOUNTANT_VALIDATION (§8) ; seules les règles CONFIRMED servent en production (garde-fou dans `aviator:check-environment` en phase 3 et dans la liste de mise en production en phase 10). Phase 3 non bloquée sur le principe ; elle démarre après la validation du rapport de la phase 2 et de l'analyse d'écarts (`docs/analyse_ecarts_cabinet.md`) | Responsable technique |
| 18/11/2026 | **Demande d'évolution du cabinet** (`docs/analyse_ecarts_cabinet.md`, validée avec décisions provisoires) : part indispensable (8,75 j) intégrée au lot 1, phases 3 (+2,25 j), 6 (+3,75 j) et 8 (+2,75 j) ; écart cumulé du lot 1 : +12,75 j (+5,2 %). En attente de la direction : clôture mensuelle déplacée en phase 9 (+3,5 j) ; multidevise minimale, option chiffrée à part (+1,75 j) selon Q78 ; exports quotidiens automatiques reportés (export manuel par période dans le lot 1). Facturation électronique TEIF / TTN : avenant séparé, hors lot 1 ; interface `ElectronicInvoicingProvider` (0,75 j) dans le lot 1. Synthèse pour la direction : `docs/demande_evolution_cabinet.md` | Responsable technique ; **à confirmer par la direction** |
| 18/11/2026 | **Référentiel fiscal v1.0 du cabinet** : remplace les spécifications du 18/11 pour la conception ; statuts CONFIRMED / CONDITIONAL / PENDING_DOCUMENTATION (§8) ; 15 codes fiscaux, qualification selon la nature réelle avec justificatif pour l'exonéré et le hors champ, table `stamp_duty_rules`, numérotation `AVI-000001` sans remise à zéro, clôture mensuelle devenue exigence du cabinet. Part indispensable portée à 14,5 j ; écart cumulé du lot 1 : +18,5 j (+7,6 %). Confirmation PDF du 18/11 **non retenue** (modèle non rempli, sans nom ni signature) : aucune règle applicable en production en attendant la confirmation nominative | Responsable technique ; **à confirmer par la direction** |
| 18/11/2026 | **Référentiel fiscal v1.0 validé** : confirmation du cabinet conservée par Aviator, attestée par Faouzi Bannour, directeur général, le 18/11/2026 (`docs/reference/regles_fiscales_validees/`). Référentiel copié sans modification dans `regles_fiscales_validees/`, avec un README (source, fichiers, SHA-256). Règles du référentiel notées CONFIRMED : applicables ; CONDITIONAL et PENDING_DOCUMENTATION inchangées. Règle 3 de `CLAUDE.md` : validation par confirmation écrite du cabinet ou attestation écrite de la direction. Rapport de configuration fiscale à signer par la direction avant la mise en production (phase 10) | Direction ; responsable technique |
| 19/11/2026 | **Dette de la phase 2 corrigée après revue** (branche `fix/02-dette`, imputée à la phase 2 : 1,5 j) : règle D19 appliquée aux pages de réinitialisation et de profil ; blocages de connexion journalisés ; test d'architecture du SQL brut étendu ; route `/` redirigée ; migrations `agency_user` fusionnées ; `build-release.sh` exécuté de bout en bout. Règle ajoutée à `CLAUDE.md` : aucune affirmation « appliqué » ou « testé » sans un test du comportement réel. Lot 1 : 268,5 j (+9,6 %) | Hafedh (responsable technique) |
| 19/11/2026 | **Contrôles indépendants de l'environnement et archive construite par GitHub Actions** (branche `fix/02-build-ci`, réserve n° 1, imputée à la phase 2 : 0,45 j pour une limite de 0,5 j) : `scripts/clean-env.sh` (les variables de `.env` chargées par Claude Code primaient sur `.env.testing`) ; `composer check`, `composer test` et `build-release.sh` passent par ce script ; workflow « Release » (manuel ou étiquette `vX.Y.Z`, artefact de 30 jours, GitHub Release pour les étiquettes) ; `build-release.sh` sur le poste en secours. Règle ajoutée à `CLAUDE.md` : tests par `composer check` ou `scripts/clean-env.sh php artisan test`, jamais directement. Lot 1 : 268,95 j (+9,8 %) | Hafedh (responsable technique) |
| 19/11/2026 | **Rapport de la phase 3** (option (a)) : statut proposé « Validée avec réserves » (réserve n° 1 : saisie en recette ; réserve n° 1 de la phase 2 prioritaire, les deux levées avant les ateliers avec les agences, fin de la phase 4). Q88, Q89, Q90 : valeurs par défaut acceptées, à confirmer par la direction au prochain point hebdomadaire. D32 validée (codes non modifiables, siège et agences avec utilisateurs actifs non désactivables). Écrans vérifiés dans le navigateur. Charge réelle 15 j ; lot 1 : 265,2 j (+8,2 %) | Hafedh (responsable technique) |
| 25/11/2026 | **Recette toujours non installée à la fin du lot L11** : la phase 4 sera **clôturée avec réserve** et l'**atelier avec les agences reporté** après l'installation de la recette et la saisie du paramétrage (plan de la phase 4, §0 et §10). Les lots indépendants de la recette continuent | Hafedh (responsable technique) |
| 25/11/2026 | **Q6 répondue : domaine `aviator.tn`** ; recette sur `recette.aviator.tn`. Recette **non installée** à la fin du lot L9 (échéance dépassée) ; nouvelle échéance proposée : avant la fin du lot L11 (`docs/plans/phase_4.md` §0). Logo et charte graphique toujours attendus | Direction (domaine) ; Hafedh (responsable technique) |
| 26/11/2026 | **Rapport de la phase 4** (`docs/rapports/phase_4.md`) : statut proposé « Validée avec réserves » (réserve n° 1 : atelier reporté ; réserve n° 2 : planning remesuré en recette) ; charge estimée 29,1 j sur 41,75 j ; revue sans défaut bloquant. Correctifs de sécurité Symfony 7.4.24 sur la branche et dans `fix/symfony-7.4.24` (posée sur `fix/league-csv`) pour `main` | Claude Code, validation attendue de Hafedh |
| 27/11/2026 | **Phase 5 validée avec réserves** ; réserve n° 1 : essai sur une vraie tablette en recette ; revue sans défaut bloquant acceptée. Réserves héritées toujours prioritaires : installation de la recette (phase 2), saisie du paramétrage (phase 3), atelier avec les agences et remesure du planning (phase 4). Pull request `phase/05-contrats-etats-des-lieux` vers `main` à ouvrir et fusionner par Hafedh ; la phase 6 démarre ensuite sur `phase/06-facturation-cautions`, plan à valider avant le code | Hafedh (responsable technique) |
| 27/11/2026 | **Rapport de la phase 5** (`docs/rapports/phase_5.md`) : statut proposé « Validée avec réserves » (réserve n° 1 : essai sur une vraie tablette en recette) ; charge estimée 24 j sur 30 j ; revue sans défaut bloquant. Défauts trouvés et corrigés pendant la phase : interblocage prolongation contre réservation (ordre des verrous), CI rouge pendant trois envois sans signe sur le poste (`withoutVite()`), départ en avance non protégé. Question Q94 ouverte. Lot 1 : 248,05 j projetés (+1,2 %) | Claude Code, validation attendue de Hafedh |
| 27/11/2026 | **Plan de la phase 6 validé** (`docs/plans/phase_6.md`) : 17 lots, 32 j prévus pour 37 j (seuil d'alerte 37,2 j) ; D52 à D59 validées (moment de la facture, scénario 8 en deux temps, codes fiscaux choisis sans proposition pour les frais, justificatifs, statuts, encaissements, cautions, mentions) ; questions Q50 à Q56, Q79, Q81, Q87 et Q89 appliquées avec leur valeur par défaut | Hafedh (responsable technique) |
| 27/11/2026 | **Pull request n° 7 fusionnée** ; liste des règles fiscales applicables en phase 6 confirmée par Hafedh (CONFIRMED applicables ; CONDITIONAL opération par opération avec justificatif ; PENDING_DOCUMENTATION inutilisables). **Plan de la phase 6 soumis** (`docs/plans/phase_6.md`) : 17 lots, 32 j prévus pour 37 j de budget (seuil 37,2 j) ; décisions D52 à D59 à valider | Claude Code, validation attendue de Hafedh |
| 26/11/2026 | **Plan de la phase 5 validé** (`docs/plans/phase_5.md`) : 15 lots, 28,25 j prévus pour 30 j (seuil d'alerte 36 j) ; D43 à D51 validées (PDF dompdf, photos, signature, approbations génériques qui remplacent le refus de D36, retour avec dommage, prolongation, statuts du contrat, carburant, retard à l'heure) ; Q91 à Q93 ouvertes avec leurs valeurs par défaut. Jeu de données de développement `DevSampleDataSeeder` (poste local, 0,5 j imputé à la phase 5) | Hafedh (responsable technique) |
| 26/11/2026 | **Phase 4 validée avec réserves** ; pull requests n° 5 (correctifs de sécurité `league/csv` 9.29.1 et Symfony 7.4.24) et n° 6 fusionnées dans `main`, CI verte sur `main` (`8fb17aa`). Réserves non levées : **n° 1** atelier avec les agences reporté (`docs/rapports/atelier_phase_4_preparation.md`), **n° 2** planning remesuré en recette (D35, condition 3, signalement au-delà de 300 ms) ; elles dépendent des réserves héritées, toujours prioritaires : installation de la recette (phase 2) et saisie du paramétrage (phase 3). Reste dû à la phase 4 : environ 1 j. Lot 1 : 253,55 j projetés (+3,5 %). Phase 5 démarrée sur `phase/05-contrats-etats-des-lieux` ; son plan est à valider avant le code | Hafedh (responsable technique) |
| 19/11/2026 | **D35 validée avec conditions** (lot L0) : planning sur `guava/calendar` **3.2.2, version figée** ; contournements du paquet gardés par des tests, tickets pour le mainteneur (`docs/rapports/tickets_guava_calendar.md`, publiés par Hafedh) ; affichage toujours à l'heure de Tunis ; requête des données sous 200 ms en local, remesurée en recette, signalement avant L15 si 300 ms n'y sont pas tenus. Conditions intégrées au lot L12 | Hafedh (responsable technique) |
| 19/11/2026 | **Plan de la phase 4 validé** (`docs/plans/phase_4.md`) : D1 validée (`vehicle_blocks`) ; D36 à D39 validées (dérogation et remise au-delà du seuil refusées jusqu'aux approbations de la phase 5, acompte en phase 6, verrous en base, planning en lecture seule avec glisser-déposer à discuter à l'atelier) ; D40 validée avec condition (pièce ou permis obligatoire, doublons et liste noire dès la création au comptoir). Réserves : recette installée avant la fin du lot L9, saisie du paramétrage avant L15. Prochaine validation : D35 (planning), à la fin du lot L0 | Hafedh (responsable technique) |
| 19/11/2026 | **Phase 3 validée avec réserves** ; pull request n° 4 fusionnée dans `main`. **D33** (valeurs fiscales initiales, qui reprennent le référentiel v1.0 validé) et **D34** (traductions françaises) validées. Réserves non levées, à lever avant les ateliers avec les agences (fin de la phase 4) : installation de la recette (réserve n° 1 de la phase 2, prioritaire), saisie du paramétrage en recette (réserve n° 1 de la phase 3). Phase 4 démarrée sur `phase/04-parc-leasing-reservations` | Hafedh (responsable technique) |
| 19/11/2026 | **Lot L1 de la phase 3 validé** (fiche société, route publique du logo), page et aperçu du logo vérifiés dans le navigateur. Mentions des factures : paramètre fiscal vide par défaut, super admin seulement ; pas de production si elles sont vides (garde-fou de `aviator:check-environment`, plan de la phase 3 §3.5 ; phase 10). Matricule fiscal sans format imposé ; avertissement non bloquant sur le format en option, à décider (plan de la phase 9) | Hafedh (responsable technique) |
| 18/11/2026 | **Phase 2 validée avec réserves** (réserve n° 1 : installation en recette avant la fin de la phase 3) ; **plan de la phase 3 validé** ; 1,25 j hors lots imputés à la demande d'évolution du cabinet et de la direction ; 0,25 j accordés au-delà du plafond pour lever la réserve ; cahier des charges aligné (A-07, RG-07, Q11). Lot 1 : 267 j (+9,0 %) | Hafedh (responsable technique) |
| 18/11/2026 | **Arbitrages D27** : réglage initial au format du référentiel validé (`AVI-{SEQUENCE}`, `AV-{SEQUENCE}`) ; format avec l'année prévu mais désactivé jusqu'à une confirmation écrite du cabinet (sinon, la production démarre avec le format validé) ; courriel de la direction à confirmer jusqu'à la confirmation nominative de Faouzi Bannour ; écran de numérotation en phase 9, commande Artisan en phase 6 ; factures complémentaires en série `AVI-` par défaut. Phase 6 : 37 j (+19,4 %) ; phase 9 : 43 j (+13,2 %) ; lot 1 : 265,5 j (+8,4 %) | Responsable technique |
| 18/11/2026 | **D27 : numérotation des factures et des avoirs** (Q30) : séries distinctes `AVI-{YEAR}-{SEQUENCE}` et `AV-{YEAR}-{SEQUENCE}`, compteurs continus et indépendants, remise à zéro verrouillée, format modifiable par le super admin. Phase 6 : +1,75 j, soit +21,8 % (au-delà du seuil) ; lot 1 : 265,25 j (+8,3 %). **À arbitrer** : (1) le format avec l'année diffère du format recommandé par le référentiel validé (`AVI-000001`, §4.1), et le référentiel (§4.2) comme le courriel exigent la confirmation du cabinet pour les modalités de séquencement avant la mise en production ; (2) le courriel est signé « La Direction », sans nom ni fonction | Direction ; responsable technique |
| 18/11/2026 | **D26 : dinar tunisien uniquement** (Q78) : multidevise retirée ; colonne « Devise » des exports toujours à TND ; toute autre devise refusée (test en phase 6) ; contrôle « opérations en devises » de la clôture sans objet | Direction |
| 18/11/2026 | **TTN, situation B** (Q84) : demande d'adhésion déposée ; factures papier conformes autorisées pendant la finalisation, sous réserve de conserver la preuve du dépôt. Interface `ElectronicInvoicingProvider` dans le lot 1 ; connecteur TTN en avenant séparé, **pas préalable** à la mise en production du lot 1, à livrer dès la finalisation de l'adhésion. Écart cumulé du lot 1 sans devises : 263,5 j (+18,5 j, +7,6 %) | Direction |
| 29/11/2026 | **Mise à niveau de l'interface des phases 2 à 6** (dossier UI v1.0, `docs/ui/`) : plan et contradictions C1 à C27 validés avec leurs propositions par défaut (`docs/ui/ecarts-phases-2-6.md`) ; branche `ui/mise-a-niveau-phases-2-6` depuis `main` (`363600d`). Charge estimée 48,75 j (+21 % sur le lot 1) ; lots UI-0 à UI-3 (partie 1) réalisés, ≈ 6,75 j. **Les 42 j restants vont sur un avenant, sur la marge du lot 1** (réponse de Hafedh). Captures et code des maquettes versionnés dans Git. Comptes de recette visuelle locaux `qa.ui.*@aviator.test` autorisés dans la base de développement (jamais en recette ni en production) | Hafedh (responsable technique) |
| 29/11/2026 | **Rapport de la phase 6** (`docs/rapports/phase_6.md`) : statut proposé « Validée avec réserves » ; scénarios 5, 6, 7 et la première moitié du scénario 8 verts, tests de référence du référentiel verts, scénario 12 par type de document ; charge estimée 28,5 j pour 37 j ; revue sans défaut bloquant ; questions Q95 à Q97 pour le cabinet. En attente de validation | Claude Code (proposé) |
| 04/12/2026 | **Mise à niveau de l'interface des phases 2 à 6 validée** (`docs/ui/rapport-mise-a-niveau-phases-2-6.md`) : 37 j réalisés pour 48,75 j estimés, aucun travail restant ; pull request vers `main`, ainsi que celle du correctif de sécurité Filament 5.12.4 (`fix/filament-5.12.1`). Décisions sur les points ouverts du rapport : **C36** position sur le schéma facultative pour les dommages « Jantes » et « Intérieur » ; **C37** affichage de l'approbation sur smartphone à revoir librement par le développeur ; **C38** codes fiscaux des lignes affichés en français ; **C39** « Annuler sans avoir » sur une facture payée non émise à vérifier dans les règles métier (jugé contradictoire). Travaux sur la branche `fix/ui-decisions-c36-c39` | Hafedh (responsable technique) |
| 04/12/2026 | **Décisions sur C15 et C32 à C35** (`docs/ui/rapport-mise-a-niveau-phases-2-6.md` §9) : **C15** barre d'étapes du contrat conservée, pas d'assistant en pages ; **C32** fenêtre « Avoir rapide » supprimée, la page « Créer un avoir » reste seule ; **C33** création d'un avoir réservée au super admin et à l'admin du siège (`InvoicePolicy::creditNote`, permission « toutes agences ») : restriction par rapport au cahier des charges §3.1 (« factures : son agence » pour l'utilisateur d'agence), **à faire confirmer par la direction** ; **C34** formulaire du véhicule en plusieurs saisies conservé ; **C35** tokens UI v1.1, points de rupture en rem (`docs/ui/tokens/`, copie dans `resources/css/aviator-theme.css`). Branche `fix/ui-decisions-c15-c35` | Hafedh (responsable technique) |

## 7. Points à confirmer avec Oxahost avant commande

| Point | Statut |
| --- | --- |
| Version de PHP | Confirmé (17/11/2026) : PHP 8.3 avec PHP Selector (CloudLinux) ; certaines extensions peuvent être restreintes |
| Calendrier de disponibilité de PHP 8.4 | « Prochainement », sans date : le projet reste en PHP 8.3 |
| Ligne de commande | Confirmé (18/11/2026) : **uniquement le terminal web de cPanel**, sans SSH depuis le poste ni clé ; `mysqldump` et `tar` disponibles. Déploiement par archive (D25), `scripts/deploy.sh` et D22 supprimés (Q8) |
| Cron toutes les minutes | Confirmé (18/11/2026) : autorisé ; D20 (toutes les 5 minutes) reste en mode de secours |
| Fonctions `exec`, `proc_open`, `shell_exec`, `system`, `passthru` | Confirmé (18/11/2026) : **désactivées** ; D14 et D15 confirmées ; aucun `composer install` sur le serveur (Q71) |
| Fonction `symlink` | Confirmé (18/11/2026) : activée ; D21 maintenue par choix de sécurité (pas de `storage:link`) |
| Extensions PHP | Confirmé (18/11/2026) : toutes disponibles ; contrôlées par `aviator:check-environment` |
| Lieu de stockage des sauvegardes (Tunisie) | Confirmé (17/11/2026) : JetBackup stocké en Tunisie |
| Sous-domaines avec racine web hors de `public_html`, SSL gratuit | Confirmé (17/11/2026) |
| Prix annuel exact (358,80 ou 418,68 DT HT) | À confirmer |
| Version exacte de la base de données | Confirmé : MariaDB 10.11.19 |

Seul le prix annuel reste à confirmer. Les réponses d'Oxahost sont vérifiées sur le serveur par le responsable technique pendant la garantie de 30 jours, avec les premiers essais du terminal web et `aviator:check-environment` (`docs/installation_recette.md`, étapes 2 et 12).

## 8. Règles fiscales

**Référentiel en vigueur pour la conception** : référentiel fiscal et comptable v1.0 du cabinet (`docs/reference/cabinet/referentiel_fiscal_aviator_v1.0_2026-11.md`, SHA-256 `43b2de817cb6590f2e90875afbff9c29c795f50599073fe3ecd7cbb98158e887`). Il remplace les spécifications du 18/11 (`docs/reference/cabinet/specifications_facturation_2026-11-18.md`). Analyse : `docs/analyse_ecarts_cabinet.md`, version 2.

Statuts (référentiel, §14) : **CONFIRMED** (règle validée et documentée) ; **CONDITIONAL** (applicable selon la nature réelle de l'opération, avec ses justificatifs) ; **PENDING_DOCUMENTATION** (pièce ou confirmation nécessaire avant activation).

**Référentiel v1.0 validé** : confirmation du cabinet conservée par Aviator, attestée par Faouzi Bannour, directeur général, le 18/11/2026 (`docs/reference/regles_fiscales_validees/`). Le référentiel y est copié sans modification (SHA-256 `43b2de81…e887`), avec l'attestation `attestation_direction_2026-11-18.pdf`. Validation donnée « sous réserve de la conformité des opérations effectivement réalisées, des contrats applicables et des justificatifs » : les règles CONDITIONAL et PENDING_DOCUMENTATION gardent leur statut. La lettre sans noms reçue plus tôt a été supprimée par le responsable technique ; elle n'a jamais été versée.

| Règle | Valeur ou traitement | Référentiel | Statut |
| --- | --- | --- | --- |
| TVA : `RENTAL`, `CHILD_SEAT`, `GPS`, `EXTRA_DRIVER`, `EXTRA_RENTAL_PERIOD`, `FUEL_RECHARGE` | 19 % | §2.1, §2.3, §2.4 A | CONFIRMED |
| Assurance : `INSURANCE_PREMIUM` (exonérée, prime véritable), `ADDITIONAL_PROTECTION_SERVICE` et `EXCESS_REDUCTION_OPTION` (19 % en principe) | Selon la nature réelle ; jamais d'exonération déduite du libellé | §2.2 | CONDITIONAL |
| Retard : `LATE_RETURN_PENALTY` | Hors champ si la nature indemnitaire est démontrée | §2.4 B | CONDITIONAL |
| Dégâts : `VEHICLE_DAMAGE_COMPENSATION` (hors champ si indemnitaire), `REPAIR_SERVICE` (normalement 19 %), `DAMAGE_ADMIN_FEE` (19 % en principe) | Selon la nature réelle, justificatifs conservés | §2.5 | CONDITIONAL |
| Franchise : `INSURANCE_EXCESS_COMPENSATION` (hors champ si indemnitaire), `EXCESS_REDUCTION_OPTION`, `CLAIM_ADMIN_FEE` (19 % en principe) | Selon la nature réelle, justificatifs du sinistre | §2.6 | CONDITIONAL |
| Timbre fiscal | 1,000 DT par facture ordinaire concernée, ligne distincte, ajouté au TTC (art. 117 du Code des droits d'enregistrement et de timbre) | §3.1, §3.2 | CONFIRMED |
| Numérotation des factures | Série centralisée et **continue** pour les 4 agences, **sans remise à zéro annuelle** ; année et agence dans des champs distincts | §4 | CONFIRMED |
| Format des numéros (D27) | **Réglage initial** : factures `AVI-{SEQUENCE}`, avoirs `AV-{SEQUENCE}` (6 chiffres), compteurs continus. Format `AVI-{YEAR}-{SEQUENCE}` **prévu mais désactivé**, activable seulement après une confirmation écrite du cabinet (Q87) | §4.1 ; D27 | Réglage initial : CONFIRMED (format du référentiel validé). Format avec l'année : désactivé, en attente du cabinet |
| Méthode d'arrondi | 3 décimales ; TVA sur la base agrégée par taux, arrondie à 3 décimales ; timbre après le TTC ; exemple : 115,000 HT, 21,850 TVA, 136,850 TTC, 137,850 net à payer | §5 | CONFIRMED |
| Annulation et avoirs | Aucune suppression ; avoir avec son propre numéro, lié obligatoirement à la facture initiale ; avoirs partiels et totaux ; total des avoirs ≤ montant de la facture ; facture corrigée éventuelle | §6 | CONFIRMED |
| Série des avoirs (Q30, D27) | **Série distincte** des factures, compteur indépendant ; avoir lié à sa facture d'origine ; total des avoirs ≤ montant de la facture | courriel de la direction du 18/11/2026 (`docs/reference/regles_fiscales_validees/reponse_q30_numerotation.pdf`) ; référentiel §6 | Planifiée (ne contredit pas le référentiel) ; courriel **à confirmer** jusqu'au dépôt de la confirmation nominative de Faouzi Bannour |
| Factures complémentaires (Q30, Q87) | Série `AVI-` par défaut, paramétrable | D27 | Valeur par défaut ; question au cabinet (Q87) |
| Format des exports (Q1) | XLSX et CSV UTF-8 ; journaux §9.1 à §9.5 (dont le code fiscal) ; identifiants stables | §9 | Référentiel (logiciel du cabinet, séparateur et codes comptables non fournis) |
| Devise (Q78, D26) | **Dinar tunisien uniquement** ; colonne « Devise » des exports toujours à `TND` ; toute autre devise refusée | §9.2, §11 | Décision de la direction (D26, 18/11/2026) |
| 1. Nature juridique des options d'assurance, contrats avec les assureurs | Pièces à fournir | §14 | PENDING_DOCUMENTATION |
| 2. Clauses contractuelles relatives aux retards | Pièces à fournir | §14 | PENDING_DOCUMENTATION |
| 3. Conditions de retenue des franchises | Pièces à fournir | §14 | PENDING_DOCUMENTATION |
| 4. Justification des indemnités pour dégâts | Pièces à fournir | §14 | PENDING_DOCUMENTATION |
| 5. Situation exacte de l'adhésion TTN (Q84) | **Situation B déclarée** (demande d'adhésion déposée) ; **preuve du dépôt à fournir** (date et copie) ; factures papier conformes autorisées pendant la finalisation | §7.2, §7.3, §14 | PENDING_DOCUMENTATION |
| 6. Identité juridique et matricule fiscal communs aux 4 agences | Pièces à fournir | §10, §14 | PENDING_DOCUMENTATION |
| 7. Conditions d'application des exonérations de timbre (art. 118) | Pièces à fournir ; jamais d'exonération automatique d'une facture « impayée » | §3.3, §14 | PENDING_DOCUMENTATION |

**Au 18/11/2026** : les règles CONFIRMED sont applicables ; les règles CONDITIONAL s'appliquent opération par opération, avec leurs justificatifs ; les sept points PENDING_DOCUMENTATION restent inactifs tant que leur pièce manque.
