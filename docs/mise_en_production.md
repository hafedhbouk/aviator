# Mise en production du lot 1 — liste de contrôle

> Phase 10 (D103). **Lot L0 : inventaire des préalables et de leur état au 11/12/2026.** La partie « contrôles techniques » et les commandes de déploiement sont complétées au lot L8.
> Règle (§6.5 du cahier) : **aucun déploiement en production sans sauvegarde vérifiée, tests réussis et autorisation explicite.** Claude Code ne déploie pas : Hafedh exécute les commandes.

## 1. Préalables hors développement

**Bloquant** : la mise en production est refusée tant que la case n'est pas cochée, preuve à l'appui.

| # | Préalable | Porteur | Bloquant | Preuve attendue | État au 11/12/2026 | ☐ |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Recette installée, `aviator:check-environment` joint | Hafedh | Oui | Sortie de la commande sur la recette | **Non installée** (réserve de la phase 2) ; échéance : fin du lot L5 | ☐ |
| 2 | Paramétrage complet saisi en recette, puis en production | Admin du siège | Oui | `docs/guide_saisie_parametrage.md` suivi ; relecture par Hafedh | Non commencé (dépend de 1) | ☐ |
| 3 | Mentions obligatoires des factures saisies sur la base de production | Super admin | Oui | Ligne « Règles fiscales » sans ERREUR | Non saisies (réserve de la phase 6) | ☐ |
| 4 | Rapport de configuration fiscale produit sur la base de production, **signé par la direction**, copie versée dans `docs/reference/regles_fiscales_validees/` (fichier nouveau) | Direction | Oui | PDF signé | Non produit (dépend de 3) | ☐ |
| 5 | Aucune règle fiscale non `CONFIRMED` sans justificatif ; chaque règle `CONFIRMED` renvoie à un document validé | Hafedh | Oui | `check-environment` ; rapport n° 4 | Contrôle en place depuis la phase 3 | ☐ |
| 6 | Numérotation au format validé `AVI-{SEQUENCE}` / `AV-{SEQUENCE}`, sauf confirmation du cabinet versée (Q87) | Hafedh | Oui | Écran de numérotation | Format validé en place ; Q87 sans réponse | ☐ |
| 7 | Courriel de la direction sur la série des avoirs (Q30) confirmé nominativement (Faouzi Bannour) | Direction | Oui | Confirmation versée dans `regles_fiscales_validees/` | À vérifier | ☐ |
| 8 | Déclaration du traitement à l'INPDP (Q67) | Direction | **Oui** | Récépissé | Ouverte | ☐ |
| 9 | Cadre juridique de la liste noire : motifs et durée de conservation (Q17) | Conseil juridique | Oui | Avis écrit | Ouverte (réserve de la phase 7) | ☐ |
| 10 | Modèle de contrat et conditions générales validés (Q15) ; à défaut, décision Q113 | Conseil juridique, direction | Oui (Q113 par défaut) | Avis écrit ; `contracts.template_validated` | Ouverte | ☐ |
| 11 | Titulaire du compte super admin et signataire du procès-verbal de recette (Q2) | Direction | Oui | Nom, fonction | Ouverte | ☐ |
| 12 | Sous-domaine de production (Q114) et certificat | Direction, Hafedh | Oui | DNS, HTTPS | Ouverte (défaut `gestion.aviator.tn`) | ☐ |
| 13 | Fichiers réels de reprise (Q18, Q21) | Direction | Oui pour la reprise | Simulation sans anomalie bloquante | Modèles publiés (`docs/reprise/`) ; fichiers non reçus | ☐ |
| 14 | Traitement des sommes reprises par le cabinet (Q109 à Q111) | Cabinet | Non (valeurs par défaut réglables) | Réponse écrite | Ouvertes | ☐ |
| 15 | Date de bascule, gel de l'ancien système, garde de la copie mensuelle (Q112) | Direction | Oui | Réponse écrite | Ouverte | ☐ |
| 16 | Rapprochement de la reprise signé par la direction (D104) | Direction | Oui | État signé dans `docs/reprise/` | Après la répétition (L5) | ☐ |
| 17 | Recette signée : procès-verbal sans anomalie bloquante ouverte (D106) | Super admin | Oui | `docs/recette/pv_recette_lot1.md` signé | Après L13 | ☐ |
| 18 | Restauration testée sur la recette (D102) | Hafedh | Oui | Compte rendu de l'essai | Après L7 et 1 | ☐ |
| 19 | Exports acceptés par le cabinet (Q1, Q82, Q100, Q101, Q103, Q104) | Cabinet | Avant la 1ʳᵉ clôture mensuelle | Accord écrit | En attente (réserve de la phase 8) | ☐ |
| 20 | Preuve du dépôt de la demande d'adhésion TTN conservée (Q84) | Direction | Non | Copie datée | Pièce à fournir | ☐ |
| 21 | Push et installation sur de vrais téléphones Android et iPhone | Hafedh | Non | Compte rendu `docs/essai_push_appareils.md` | Réserve de la phase 9 | ☐ |
| 22 | Essai sur une vraie tablette, atelier avec les agences, remesure du planning (300 ms) | Hafedh, agences | Non | Comptes rendus | Réserves des phases 4 et 5 | ☐ |
| 23 | Quota d'espace de l'hébergement saisi (Q108) | Super admin | Oui (contrôle `--go-live`) | Réglage `storage.quota_mb` | Ouverte | ☐ |
| 24 | Logo et charte graphique (icônes de la PWA) | Direction | Non | Fichiers reçus | Attendus | ☐ |

## 2. Contrôles techniques

À compléter au lot L8 : `php artisan aviator:check-environment --go-live` sur la production, sans ERREUR (D103).

## 3. Commandes de déploiement

À compléter aux lots L8 et L12 (archive `v1.0.0`, installation, premier super admin, `aviator:stats:rebuild`, reprise, contrôle).

## 4. Autorisation

| Rôle | Nom | Date | Signature |
| --- | --- | --- | --- |
| Super admin (direction d'Aviator) | [À COMPLÉTER — Q2] | | |
| Responsable technique | Hafedh | | |
