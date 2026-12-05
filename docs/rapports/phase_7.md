# Rapport de fin de phase 7 — CRM et recommandations

| Élément | Valeur |
| --- | --- |
| Phase | 7. CRM et recommandations (lot 1) |
| Branche | `phase/07-crm`, créée le 04/12/2026 depuis `main` (`b1f3fd9`, fusion de la pull request n° 12) |
| Dates | 04/12/2026 au 05/12/2026 |
| Statut proposé | **Validée avec réserves** : réserves héritées (recette, paramétrage, atelier, tablette, mentions des factures) et préalables propres à la phase (cadre juridique de la liste noire, fichier réel des clients) (§9) |
| Critère d'acceptation (plan, en-tête) | **Scénario 13** : **atteint** ; **scénario 14** : **atteint** ; **import des clients avec rapport des doublons et des anomalies** : **atteint** sur un fichier de test de 1 000 lignes, le fichier réel d'Aviator restant attendu (Q18) |
| Valideur | Responsable technique ; direction et conseil juridique pour les points du §8 |
| Plan | `docs/plans/phase_7.md` (validé le 04/12/2026 ; écarts par lot et suivi de la charge au §7) |

**En bref** :
- **Livré et testé** :
  - accès aux fiches par recherche exacte ou document actif (D60), refus en 404 journalisé ;
  - page « Rechercher un client » et création au comptoir avec doublons ;
  - fiche client complète, modification journalisée, consentement en ajout seul, vue d'ensemble limitée à l'agence (RG-13) ;
  - carnet d'adresses et export du super admin, audit des fuites indirectes ;
  - recommandations et liste noire : proposition, approbation, vigilance pendant l'attente, sortie par le super admin, alertes partout ;
  - import des clients : simulation, rapport, paquets de 200 lignes, reprise ;
  - interactions, réclamations, segments et rappels de suivi.
- **Tests** : 1 479 tests, dont 1 477 réussis et 2 ignorés (les mêmes que depuis la phase 2), soit 231 de plus qu'à la fin de la phase 6. `composer check` est vert sur le poste ; la CI est verte sur chaque envoi des lots L1 à L9.
- **Deux failles trouvées et corrigées pendant la phase** (§4) : le client deviné par son numéro à la réservation, et les coordonnées recopiées dans l'état Livewire de la fiche.
- **Charge** : 18 j estimés pour un budget de 21 j (seuil d'alerte 25,2 j).
- **Une nouvelle question pour la direction** : Q99, échéance des réclamations (§8). Q98 (K-12) reste ouverte, avec une proposition.
- **Revue de la branche** : aucun défaut bloquant (§10).

---

## 1. Exigences traitées

| Lot | Exigences | Statut | Où |
| --- | --- | --- | --- |
| L1. Données et accès aux fiches | **D11**, **D60**, Q64, RG-14 | **Fait** | `app/Domain/Crm/CustomerRecordAccess.php`, `CustomerPolicy`, table `customer_search_grants` |
| L2. Recherche et création au comptoir | **K-04**, **K-05**, K-10, D24, D40 | **Fait** | `app/Filament/Pages/CustomerSearchPage.php`, `app/Domain/Crm/CustomerCard.php`, `CustomerSearch.php` |
| L3. Fiche client | **K-01**, **K-07**, K-13, D66 | **Fait** | `Customers/Pages/ViewCustomer.php`, `app/Domain/Crm/CustomerProfile.php`, `Actions/UpdateCustomer.php`, `Actions/RecordConsent.php` |
| L4. Vue d'ensemble | **K-02**, RG-13 | **Fait** | `app/Domain/Crm/CustomerOverview.php`, `CustomerRevenue.php` |
| L5. Carnet d'adresses et fuites | **K-03**, **RG-14**, D13, **scénario 13** | **Fait** | `app/Domain/Crm/AddressBook.php`, `Customers/Pages/ListCustomers.php` |
| L6. Recommandations et liste noire | **K-08**, **K-09**, **K-10**, **K-11**, RG-15, RG-16, D61, D62, Q48, Q65, Q66, **scénario 14** | **Fait** | `Actions/AddRecommendation.php`, `CustomerRiskGate.php`, `ApprovalEffects`, `CustomerRecommendations/` |
| L7. Import des clients | **K-06**, D63, Q18 | **Fait** sur des données de test | `app/Domain/Crm/Import/`, `ToolsPage.php`, commande `aviator:import-customers` |
| L8. Interactions et réclamations | **K-14**, **K-15**, Q99 | **Fait** | `Actions/RecordInteraction.php`, `UpdateComplaint.php`, `RecordFollowUp.php`, `ComplaintBoard.php`, `CustomerFollowUpPage.php` |
| L9. Segments et rappels | **K-16**, **K-17**, D15, D64 | **Fait** | `app/Domain/Crm/CustomerSegments.php`, `Actions/ScheduleFollowUp.php`, `FollowUpBoard.php` |
| L10. Droits, revue, rapport | Matrice des droits | **Fait** | `tests/Feature/Rights/Phase7AccessMatrixTest.php`, ce rapport |
| Hors phase (plan §1) | K-12 (D65, Q98), K-18 (lot 2), I-18 et I-19 (phase 9), purges (phase 9) | **Non développé**, comme prévu | — |

## 2. Fichiers créés ou modifiés

145 fichiers depuis `b1f3fd9` (environ 11 900 lignes ajoutées), en 35 commits.

| Domaine | Principaux fichiers |
| --- | --- |
| Domaine | `app/Domain/Crm/` : accès aux fiches, recherche, carte, profil, vue d'ensemble, CA sur 12 mois, carnet, garde des risques, import (`Import/`), réclamations, segments, rappels ; actions `AddRecommendation`, `CreateCounterCustomer`, `UpdateCustomer`, `RecordConsent`, `RecordInteraction`, `RecordFollowUp`, `UpdateComplaint`, `ScheduleFollowUp` ; effet de l'approbation `blacklist` dans `App\Domain\Approvals` |
| Modèles | `CustomerSearchGrant`, `CustomerConsent`, `CustomerInteraction`, `Complaint`, `CustomerFollowUp`, `CustomerImport`, `CustomerImportRow` ; énumérations `InteractionType`, `ComplaintStatus`, `CustomerSegment`, `CustomerImportStatus`, `CustomerImportOutcome` |
| Interface | Section « Clients » du menu : Recherche de clients, Carnet d'adresses (super admin), Recommandations, Suivi clients ; fiche client ; « Import et sauvegarde » (Administration) ; réglages « Relation client » |
| Base | Migrations des tables de la phase et des colonnes `customers.needs_completion`, `customers.import_row_id` ; réglages `crm.*` (durée des autorisations, inactivité, fidélité, motifs, échéance des réclamations) |
| Commande | `aviator:import-customers` (simulation seule par défaut) |
| Documentation | Plan (écarts par lot, suivi de la charge), `docs/decisions.md` (D60 à D66), `docs/questions_ouvertes.md` (Q98, Q99), `docs/modele_donnees.md` (tables de la phase 7), `docs/import_clients_modele.md` |

## 3. Tests

| Commande | Résultat |
| --- | --- |
| `composer check` sur le poste, dernier lancement avant ce rapport | Pint passé ; Larastan 0 erreur ; Pest **1 479 tests, 1 477 réussis, 2 ignorés** (6 513 assertions) ; `composer audit` sans avis ; `npm run build` OK |
| CI GitHub (`composer check`, MariaDB 10.11) | **Verte** sur chaque envoi des lots L1 à L9 |

**Tests ignorés sur le poste** : les 2 mêmes que depuis la phase 2 (`tests/Feature/Release/ReleaseScriptsTest.php`), exécutés en CI.

Critère d'acceptation et règles clés :

| Exigence | Test | Fichier |
| --- | --- | --- |
| **Scénario 13** | L'admin et l'agence ouvrent le carnet : état « accès refusé », tentative journalisée, aucune coordonnée ; export refusé, même en appelant l'action Livewire ou le domaine | `tests/Feature/Crm/AddressBookTest.php` |
| **Scénario 14** | Liste noire saisie à Tunis ; alerte à Djerba dès la recherche ; réservation bloquée sans dérogation du super admin | `tests/Feature/Crm/RecommendationTest.php` |
| **Import (K-06, D63)** | Fichier de 1 000 lignes simulé sans écriture : doublons internes et externes, anomalies, fiches à compléter, rapport sans valeur fautive ; import par paquets de 200 et reprise sans double import ; fiche à compléter interdite de location | `tests/Feature/Crm/CustomerImportTest.php` |
| D60 : accès aux fiches | Super admin partout ; autorisation de 8 h à l'auteur de la recherche seulement ; document actif ; numéro deviné : 404 et journal ; même réponse pour une fiche inexistante | `CustomerRecordAccessTest.php` |
| Fuites indirectes (RG-14) | Recherche globale, sélecteurs de client, exports, état Livewire de la fiche, `?client=` deviné | `CustomerLeakAuditTest.php`, `CustomerRecordTest.php` |
| Q65, Q66, Q48 | Vigilance pendant l'attente ; sortie de liste noire par le super admin seul ; conducteur additionnel sur liste noire bloqué | `RecommendationTest.php` |
| K-14, K-15 | Portée par agence, suite donnée obligatoire au traitement, délai calculé, aucun texte dans les journaux | `InteractionTest.php` |
| K-16, K-17 | Effectifs des segments sur un jeu connu ; segments refusés à l'admin et à l'agence ; rappels visibles et cochés par leur responsable, leur auteur ou le super admin | `SegmentFollowUpTest.php` |
| **Matrice des droits** | 9 écrans × 3 profils ; capacités réservées au super admin ; réclamation, interaction et rappel d'une autre agence refusés par la policy et par 6 actions du domaine, sans écriture ; refus de fiche journalisé | `tests/Feature/Rights/Phase7AccessMatrixTest.php` |
| Architecture | Aucun SQL brut hors `Domain/Statistics` ; aucun `float` ; aucun export générique | `tests/Arch/DatabaseAccessTest.php`, `NoFloatAmountsTest.php`, `CustomerLeakAuditTest.php` |

Matrice des écrans (code HTTP) :

| Écran | Super admin | Admin | Agent de Sfax |
| --- | :-: | :-: | :-: |
| Rechercher un client | 200 | 200 | 200 |
| Carnet d'adresses | 200 | 200, état « accès refusé » journalisé | 200, état « accès refusé » journalisé |
| Fiche d'un client de Sfax (contrat en cours) | 200 | 200 | 200 |
| Fiche d'un client de Sousse (contrat en cours) | 200 | 200 | 404 journalisé |
| Fiche d'un client sans document ni recherche | 200 | 404 | 404 |
| Recommandations et liste noire | 200 | 200 | 200 |
| Suivi clients | 200, avec les segments | 200, sans segments | 200, sans segments |
| Import et sauvegarde | 200 | 403 | 403 |
| Réglages « Relation client » | 200 | 403 | 403 |

**Vérification dans le navigateur** (poste, base de développement) :
- chaque lot a été comparé à sa capture à 1 440 et 390 px ; le détail est dans les écarts du plan ;
- au lot L10, parcours des 7 écrans de la phase avec le compte d'agence (`qa.ui.agence`) puis le super admin (`qa.ui.sa`, double authentification) ;
- résultat : statuts conformes à la matrice, carnet « accès refusé » pour l'agence et complet pour le super admin, segments pour le super admin seul ;
- aucune erreur de console ni débordement horizontal à 390 px.

**Non vérifié** :
- l'import du fichier réel d'Aviator (Q18) ;
- une vraie tablette ;
- l'admin du siège dans le navigateur (couvert par la matrice et les tests d'écran).

## 4. Défauts trouvés pendant la phase et corrigés

| Défaut | Comment il a été trouvé | Correction |
| --- | --- | --- |
| 1. **Coordonnées du client dans l'état Livewire de la fiche** : la page de consultation de Filament recopiait tous les attributs (téléphone, e-mail, adresse) dans l'état envoyé au navigateur, même pour l'agence (lot L3) | Lecture du rendu de la fiche | La fiche ne remplit plus de formulaire ; elle n'affiche que ce que renvoie `CustomerProfile`. Test sur l'état Livewire (`wire:snapshot`) |
| 2. **Client deviné à la réservation** : `SaveReservation` et `OpenContract::atCounter` acceptaient n'importe quel numéro de client ; l'agence pouvait ensuite ouvrir sa fiche par « document actif » (lot L5) | Audit des fuites indirectes | Les deux actions exigent l'accès à la fiche (D60), refus journalisé ; résultats de recherche verrouillés ; tests des phases 4 à 6 adaptés (`customerFoundBy()`) |
| 3. Débordement horizontal de la recherche à 390 px (lot L2) | Navigateur | Bouton radio masqué hors de la rangée de pastilles |
| 4. Statut d'une réclamation répété à côté de son badge (lot L8) | Navigateur | Échéance seule à côté du badge |
| 5. Libellés courts du rail de la tablette non mis à jour dans un test ancien (lot L8) | `composer check` | Liste attendue complétée (« Suivi ») |

## 5. Écarts au plan et décisions

Le détail de chaque lot est dans `docs/plans/phase_7.md`, sections « Écarts du lot ». Les écarts des lots L1 à L6 ont été validés le 04/12/2026 (plan, « Validation des points ouverts »).

| Sujet | Écart ou décision | Statut |
| --- | --- | --- |
| D60 à D66 | Appliquées comme validées le 04/12/2026 ; reportées dans `docs/decisions.md` | Validées |
| Tables `customer_segments`, `customer_segment_members` | Non créées : segments calculés à la demande (D64) ; `docs/modele_donnees.md` à jour | Conforme à D64 |
| Contrat concerné d'une recommandation (K-09) | Facultatif | Validé le 04/12/2026 |
| Droits de modification de la fiche | Identité, pièce et permis : tout profil qui ouvre la fiche ; coordonnées et parrain : super admin | Validé le 04/12/2026 |
| Export du carnet | Numéros complets de pièce et de permis (super admin seul, export journalisé) | Changement validé le 04/12/2026 |
| Import (L7) | Doublons **non importés** (et non fusionnés comme dans la maquette) ; pas d'écran de correspondance manuelle des colonnes tant que le fichier réel n'est pas connu ; CIN de moins de 8 chiffres rejetée ; permis sur une ligne « entreprise » rejeté | À valider |
| Fiche « à compléter » | Réservation et contrat refusés côté serveur, sans dérogation, jusqu'à la saisie de la pièce ou du permis | Conforme à D63 |
| Réclamations (L8) | Ouvertes aussi par un « litige » ; échéance par défaut de 3 jours (Q99) ; aucune notification au responsable | À valider, **Q99** |
| Segments (L9) | 5 cartes (« Particuliers » ajouté à la maquette) ; « Inactifs » limité aux fiches créées avant la date de coupure ; « Entreprises » sans exiger le matricule fiscal | À valider |
| Rappels de suivi (L9) | « + Rappel » ajouté à l'en-tête de la fiche ; aucune notification ni relance automatique ; un rappel n'appartient à aucune agence (vu par son responsable, son auteur et le super admin) | À valider |
| Import, segments | Permission du carnet complet (`customers.address_book`) plutôt qu'une permission nouvelle | Choix d'implémentation |

## 6. Charge consommée

Budget 21 j, seuil d'alerte 25,2 j. Détail au plan §7.

| Lot | Prévu (j) | Estimé (j) |
| --- | ---: | ---: |
| L1. Données et accès aux fiches | 1,5 | 1,25 |
| L2. Recherche et création au comptoir | 1,5 | 1,5 |
| L3. Fiche client | 2,5 | 2,25 |
| L4. Vue d'ensemble | 1,5 | 1,25 |
| L5. Carnet d'adresses et fuites | 2,5 | 2,5 |
| L6. Recommandations et liste noire | 3 | 2,75 |
| L7. Import des clients | 3 | 2,75 |
| L8. Interactions et réclamations | 1,75 | 1,5 |
| L9. Segments et rappels | 1,5 | 1,25 |
| L10. Droits, revue, rapport | 1,25 | 1 |
| **Total** | **20** | **18** |

Ce sont des estimations du temps passé, pas un relevé horaire. Les correctifs du §4 sont compris dans leurs lots.

## 7. Risques nouveaux

| Risque | Parade |
| --- | --- |
| **Fichier réel des clients différent du modèle** (Q18) | Reconnaissance des en-têtes à compléter (petite reprise) ; simulation obligatoire avant tout import |
| **Liste noire sans cadre juridique** (Q17, Q67) | Motifs en liste fermée, aucune purge ; mise en production soumise au conseil juridique et au récépissé de l'INPDP (phase 10) |
| Segments calculés à chaque ouverture de la page | Quelques requêtes sur ~1 000 clients ; à remesurer en recette, avec une mise en cache si besoin |
| Rappels et réclamations sans notification | Visibles sur la page « Suivi clients » seulement ; notification à ajouter si la direction le demande (Q99) |
| Données de test dans la base de développement : comptes `qa.ui.agence`, `qa.ui.sa`, interactions, réclamations, rappels, imports de fichiers fictifs | Base de développement seulement ; réinitialisable par `migrate:fresh --seed` |

## 8. Questions pour la direction et le conseil juridique

| Question | Pour | Objet |
| --- | --- | --- |
| **Q99** (nouvelle) | Direction | Échéance de traitement d'une réclamation (3 jours calendaires par défaut) ; notification du responsable |
| Q98 | Direction | Avantages des clients recommandés (K-12) : proposition de règles dans `docs/questions_ouvertes.md`, rien n'est codé |
| Q17, Q67 | Conseil juridique, direction | Motifs, durée de conservation, droit d'accès ; déclaration à l'INPDP avant la mise en production |
| Q18 | Direction | Échantillon anonymisé du fichier des clients, puis le fichier réel pour l'import |

## 9. Réserves

| Réserve | Origine | État |
| --- | --- | --- |
| Cadre juridique de la liste noire | Phase 7, préalable n° 1 (Q17, Q67) | Bloque la mise en production de la liste noire |
| Import du fichier réel des clients | Phase 7, préalable n° 2 (Q18) | Développé et testé sur des données de test |
| Mentions légales des factures | Phase 6 (D28) | À saisir |
| Saisie sur une vraie tablette | Phase 5, n° 1 | Vérifiée en largeur de tablette dans le navigateur seulement |
| Atelier avec les agences | Phase 4, n° 1 | Non tenu |
| Remesure du planning en recette | Phase 4, n° 2 | Non faite |
| Installation de la recette | Phase 2, n° 1 | **Non levée**, prioritaire |
| Saisie du paramétrage en recette | Phase 3, n° 1 | Non levée |

Commandes de déploiement en recette, à exécuter par le responsable technique dans le terminal web de cPanel, après l'envoi d'une archive construite depuis cette branche (workflow « Release » ou `scripts/build-release.sh`). Les migrations et les réglages `crm.*` de la phase 7 passent avec `install-release.sh` ; les permissions n'ont pas changé.

```bash
cd ~/deploiement
tar -xzf aviator-<version>.tar.gz ./scripts/install-release.sh ./scripts/rollback-release.sh
bash scripts/install-release.sh recette ~/deploiement/aviator-<version>.tar.gz
php ~/apps/recette/current/artisan aviator:check-environment
```

Import en secours par la commande, sur un fichier déposé dans le dossier privé de la recette (simulation seule sans `--import`) :

```bash
php ~/apps/recette/current/artisan aviator:import-customers <chemin-du-fichier.xlsx> --user=<adresse-du-super-admin>
```

**À valider** :
1. Ce rapport, au statut proposé « Validée avec réserves ».
2. Les écarts du §5 marqués « À valider » (import, réclamations, segments, rappels).
3. La conclusion de la revue (§10).
4. La pull request `phase/07-crm` vers `main`.
5. Les questions Q98 et Q99, à transmettre à la direction ; Q17 et Q67 au conseil juridique (§8).

## 10. Revue de la branche (05/12/2026)

Revue de `phase/07-crm` (`b1f3fd9..HEAD`) par Claude Code, sur cinq axes.

| Axe | Constat | Preuve |
| --- | --- | --- |
| Données personnelles (RG-14, RG-20) | Carnet, export, segments et import réservés au super admin, refus journalisés. Aucune ressource dans la recherche globale, aucun sélecteur de client alimenté par la base, aucun export générique. Pièce et permis jamais affichés en clair. Recherche, export et import journalisés sans la valeur recherchée ni le contenu du fichier. Textes des interactions, réclamations et rappels exclus de l'audit. Notifications sans donnée client | `CustomerLeakAuditTest`, `AddressBookTest`, `InteractionTest`, `SegmentFollowUpTest` |
| Droits par profil | 9 écrans × 3 profils. Documents CRM limités à l'agence (RG-13). Fiche ouverte seulement par recherche exacte ou document actif (D60), y compris depuis la réservation et le contrat (défaut 2 corrigé). Aucune suppression d'interaction, de réclamation, de rappel ni de recommandation | `Phase7AccessMatrixTest`, `CustomerRecordAccessTest` |
| Règles métier | Toutes dans `app/Domain/Crm`, appelées par les pages Filament. Liste noire effective dans la transaction de la décision d'approbation. CA sur 12 mois calculé par une seule règle (`CustomerRevenue`) pour la fiche, le carnet et les segments. Montants en `brick/math`, aucun `float`, aucun SQL brut | `RecommendationTest`, `tests/Arch/` |
| Hébergement mutualisé | Aucune tâche permanente : segments calculés à la demande ; import par paquets de 200 lignes, un paquet par rafraîchissement, reprenable ; commande en secours | `CustomerImportTest` |
| Documentation et tests | Chaque « fait » renvoie à un test ; ce qui n'a pas été vérifié est nommé (§3) ; les écarts sont tracés par lot dans le plan | Ce rapport, plan §7 |

**Observations non bloquantes** :

1. La facture validée garde un instantané du client (nom, matricule, RNE, adresse) : l'agence voit l'adresse d'un client sur ses propres factures, comme sur le document papier (accepté le 04/12/2026).
2. Le lien vers la fiche dans les listes (BO-Recos, approbations) est calculé sans journaliser de refus, pour ne pas inscrire un refus par ligne affichée ; l'ouverture de la fiche, elle, journalise.
3. Le filtre « Segment » du carnet lit les identifiants du segment, puis filtre la liste : sans effet aux volumes d'Aviator.
4. **Défaut antérieur à la phase, non corrigé** : la page de connexion répond par une erreur 500 (« No hint path defined for [layouts] ») quand un utilisateur déjà connecté y revient dans certains cas. 2 occurrences dans le journal du poste (03/12 et 04/12), antérieures à la phase 7 pour la première. À traiter à part.
5. Le test d'écriture hors du domaine repère les appels statiques sur les modèles, pas un `->save()` sur une instance chargée ailleurs (même limite qu'en phases 5 et 6).

**Conclusion** : aucun défaut bloquant. La branche peut être fusionnée dans `main` après validation de ce rapport.
