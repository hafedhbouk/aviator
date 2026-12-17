# Mise en ligne de l'espace client (lot 2) — liste de contrôle

> Phase 11, lot L20. Complète `docs/mise_en_production.md` (lot 1), qui reste la référence pour l'installation, la sauvegarde et le retour arrière.
> Règle (§6.5 du cahier) : **aucune mise en ligne sans sauvegarde vérifiée, tests réussis et autorisation explicite.** Claude Code prépare les commandes ; Hafedh les exécute.

L'espace client est **fermé** après l'installation : toutes ses pages répondent « page introuvable » tant que la case « Espace client ouvert au public » n'est pas cochée. Installer la version ne l'ouvre donc pas.

## 1. Préalables

| # | Préalable | Porteur | Bloquant | Preuve attendue | ☐ |
| --- | --- | --- | --- | --- | --- |
| 1 | Lot 1 en production, recette du lot 1 signée (D108) | Hafedh, super admin | Oui | `docs/recette/pv_recette_lot1.md` signé | ☐ |
| 2 | Phase 11 validée | Hafedh | Oui | `docs/projet.md` §5 | ☐ |
| 3 | Conditions de réservation en ligne et politique de confidentialité validées (Q23) | Conseil juridique | **Oui** | Avis écrit | ☐ |
| 4 | Déclaration INPDP couvrant les comptes, les pièces envoyées et les avis (Q67) | Direction | **Oui** | Récépissé | ☐ |
| 5 | Adresse publique : `www.aviator.tn` (Q115, répondue le 16/12/2026) | Direction | Oui | DNS, certificat | ☐ |
| 6 | Recette du lot 2 (`docs/recette/cahier_de_recette_lot2.md`) sans anomalie bloquante | Agences, Hafedh | Oui | Cahier rempli | ☐ |
| 7 | Décisions de fonctionnement (Q22, Q117, Q118, Q122) et contenu de l'export (Q123) | Direction, conseil juridique | Non (valeurs par défaut réglables) | Réponses écrites | ☐ |
| 8 | Photos, équipements et modèles des catégories (Q116), logo (Q6) | Direction | Non | Catalogue rempli | ☐ |
| 9 | Durée de conservation des pièces envoyées et des comptes fermés (Q20, Q118) | Conseil juridique | Non ; à obtenir avant que des pièces anciennes s'accumulent : aucune purge n'existe | Réponse écrite | ☐ |

## 2. Recette : installer et ouvrir aux testeurs

1. **Sous-domaine.** *cPanel → Domaines* : créer `reservation-recette.aviator.tn` (nom proposé). Racine du document : **la même que celle de la recette**, `/home/<cpaneluser>/apps/recette/current/public`. Attendre le certificat (AutoSSL).
2. **Archive et installation** : comme toute mise à jour (`docs/installation_hebergement_oxahost.md`, annexe A).
   ```bash
   cd ~/deploiement
   bash scripts/install-release.sh recette ~/deploiement/aviator-<version>.tar.gz
   ```
   Elle sauvegarde la base, puis lance les migrations propres au lot 2 (15, et 4 de réglages). Elles ajoutent des tables et des colonnes, et donnent un identifiant public aux contrats, factures, conducteurs et réservations déjà saisis.
3. **Domaine de l'espace client**, dans `~/apps/recette/shared/.env`, sans `https://`, sans port :
   ```text
   AVIATOR_CLIENT_DOMAIN=reservation-recette.aviator.tn
   ```
   Ne pas ajouter `AVIATOR_SITE_INDEXABLE` en recette : sans ce réglage, aucun moteur de recherche n'indexe l'adresse (D130).

   Puis, car la configuration **et les routes** sont en cache :
   ```bash
   cd ~/apps/recette/current && php artisan optimize
   ```
4. **Contrôle** :
   ```bash
   php artisan aviator:check-environment
   ```
   Ligne « Espace client » attendue : OK, « Fermé, domaine reservation-recette.aviator.tn ». ERREUR si le domaine est mal écrit ou s'il est celui du back-office.
5. **Réglages**, en super admin : *Paramétrage → Espace client*. Saisir les textes provisoires, cocher « Conditions et politique de confidentialité publiées » (recette seulement, protégée par mot de passe), puis « Espace client ouvert au public ».
   Vérifier aussi la compression : `curl -sI -H 'Accept-Encoding: gzip' https://<adresse>/build/assets/<fichier>.css` doit répondre `Cache-Control: …immutable` et `Content-Encoding`.
6. **Vérifier la séparation des deux domaines** :

   | Adresse | Attendu |
   | --- | --- |
   | `https://reservation-recette.aviator.tn/` | Accueil de l'espace client |
   | `https://reservation-recette.aviator.tn/admin/login` | 404 |
   | `https://recette.aviator.tn/admin/login` | Connexion du back-office |
   | `https://recette.aviator.tn/compte` | 404 |

7. **Protection par mot de passe** (étape 10 de l'installation) : elle porte sur le dossier, donc aussi sur ce sous-domaine. Elle peut gêner l'installation sur l'écran d'accueil, car le navigateur lit le manifeste sans le mot de passe. Si c'est le cas, noter le point : ne jamais ouvrir la recette au public avec des données réelles pour contourner le problème.

## 3. Essais sur la recette

À noter dans `docs/recette/cahier_de_recette_lot2.md` : téléphones, notifications, lecteur d'écran, scénarios 17, 18 et 20, parcours des agences.

**Temps de réponse.** Objectif du cahier (§6.4) : une page de l'espace client affichée en moins de **3 secondes** en 4G. Sur un téléphone en 4G, chronométrer l'accueil, les résultats et « Mes locations ». Depuis le poste, pour la part du serveur (le mot de passe est demandé) :

```bash
for i in 1 2 3 4 5; do curl -s -u <utilisateur> -o /dev/null -w '%{time_starttransfer} s\n' https://reservation-recette.aviator.tn/; done
```

**Courriel envoyé après la réponse** (`docs/securite/revue_phase_11.md` §6). La durée de « Mot de passe oublié » ne doit pas révéler si une adresse est inscrite. Outils de développement du navigateur, onglet Réseau : envoyer le formulaire 4 fois avec une adresse inscrite, puis 4 fois avec une adresse inconnue, et comparer les durées. Attendre quelques secondes avant chaque envoi (durée minimale de saisie) ; rester sous 5 envois par heure pour la même adresse, sinon aucun courriel ne part et la mesure est fausse. Écart net et répété : le signaler, le serveur envoie alors le courriel avant de répondre.

## 4. Production : mise en ligne

Après l'**autorisation** du §6.

1. **Sauvegarde vérifiée** : `bash ~/apps/prod/current/scripts/backup.sh prod`, puis lire son résultat.
2. **Sous-domaine** public, racine `/home/<cpaneluser>/apps/prod/current/public`, certificat.
3. **Installation** de la version étiquetée par Hafedh : `bash scripts/install-release.sh prod ~/deploiement/aviator-<version>.tar.gz`.
4. `AVIATOR_CLIENT_DOMAIN=<adresse publique>` dans `~/apps/prod/shared/.env`, puis `cd ~/apps/prod/current && php artisan optimize`.
5. **Réglages** : textes validés (Q23) saisis et publiés, délais, catalogue. L'espace reste fermé.
6. **Agences prévenues** : guide, §18, lu ; notifications activées sur leurs postes.
7. **Ouvrir** : cocher « Espace client ouvert au public ».
8. **Contrôle juste après l'ouverture** :
   ```bash
   php artisan aviator:check-environment --go-live
   ```
   « 0 erreur(s) » attendu. Ligne « Espace client » : ERREUR si l'espace est ouvert sans domaine propre ou sans textes publiés.
9. **Essai réel** : créer un compte, réserver, refuser la demande depuis l'agence, supprimer le compte.

10. **Moteurs de recherche** (D130), une fois le **site public** ouvert et ses textes publiés : `AVIATOR_SITE_INDEXABLE=true` dans `~/apps/prod/shared/.env`, puis `cd ~/apps/prod/current && php artisan optimize`. Ouvrir ensuite `https://<adresse publique>/robots.txt` : il cite le plan du site, et `/sitemap.xml` liste les pages. Pour retirer le site des moteurs, remettre `false` et relancer `php artisan optimize`.

**Les premiers jours**, chaque matin : demandes expirées sans réponse (liste des réservations, filtre Canal « En ligne »), messages sans réponse, connexions bloquées au journal d'audit.

## 4 bis. Ouvrir le site public seul

Le site de présentation peut ouvrir avant l'espace client (D126). Étapes 1 à 4 du §4, puis :

1. **Contenus** saisis et publiés par le super admin (Q119), mentions légales comprises (Q23).
2. **Montants publics validés par la direction** : caution, kilométrage, franchise, prix « à partir de » (Q14, Q43, Q45). Téléphones et horaires des agences vérifiés.
3. **Ouvrir** : cocher « Site public ouvert ». Laisser « Espace client ouvert au public » décoché.
4. **Formulaire de contact** : seulement après la déclaration INPDP (Q67) et la publication de la politique de confidentialité (Q23).
5. **Contrôle** : `php artisan aviator:check-environment`. Ligne « Espace client » : « Fermé ; site public ouvert ». Un AVERTISSEMENT signale un formulaire ouvert sans politique de confidentialité publiée.
6. **Compression** : dans les outils de développement du navigateur, onglet Réseau, les fichiers CSS et JavaScript portent `content-encoding` (`gzip` ou `br`). Sinon, le signaler : le site fonctionne, plus lentement.
7. **Moteurs de recherche** : étape 10 du §4.

## 5. Retour arrière

| Besoin | Geste | Effet |
| --- | --- | --- |
| Fermer l'espace client | Décocher « Espace client ouvert au public » | Immédiat. Le back-office continue. Les demandes en attente restent à traiter ; les clients ne reçoivent plus les rappels de la veille |
| Revenir à la version précédente | `bash ~/apps/prod/current/scripts/rollback-release.sh prod` | Les migrations ne sont pas annulées. Fermer l'espace d'abord |
| Restaurer les données | `docs/sauvegarde.md` §6 | Dernier recours : les réservations faites depuis la sauvegarde sont perdues |

## 6. Autorisation

| Rôle | Nom | Date | Signature |
| --- | --- | --- | --- |
| Super admin (direction d'Aviator) | [À COMPLÉTER — Q2] | | |
| Responsable technique | Hafedh | | |
