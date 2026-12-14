# Plan de la phase 11 — Espace client (lot 2)

| Élément | Valeur |
| --- | --- |
| Phase | 11. Espace client (lot 2) |
| Branche | `phase/11-espace-client`, créée le 12/12/2026 depuis `main` (`2cd640b`, fusion de la pull request n° 16, phase 10 validée avec réserves) |
| Budget | **45 j** de référence. **Seuil d'alerte : 54 j** (référence + 20 %). Le plan prévoit **44,5 j** de réalisation et **1,5 j** d'aléas, soit **46 j** (+2,2 %) (§4) |
| Statut | **Plan validé le 12/12/2026** (lots L0 à L20, décisions D108 à D121, questions Q115 à Q118 appliquées par défaut). Avenant « site public de l'agence » (§9) : D122 à D124 validées le 12/12/2026 ; développement après l'accord écrit de la direction sur son coût (Q121) |
| Critère d'acceptation | **Scénarios 17, 18 et 20 verts** en test automatisé ; **parcours complet sur smartphone** (compte, réservation, suivi, facture, caution), d'abord au navigateur émulé sur le poste, puis **sur de vrais téléphones en recette** ; revue de sécurité de l'espace client, exposé sur Internet. **Aucune mise en ligne par Claude Code** : les commandes sont préparées, Hafedh les exécute |
| Sources | Cahier §4.12 (L-01 à L-24), §5 (RG-18 à RG-21, tables `customer_accounts`, `customer_documents`, `reviews`), §6.2 (sécurité de l'espace client), §6.3, §7.1 (phase 11), §7.2 (scénarios 17, 18, 20) ; fiches UI `docs/ui/ecrans/18-espace-client.md` (C-Accueil, C-Resultats, C-Devis, C-Connexion, C-Locations, C-Factures, C-Messages, C-Compte), `docs/ui/03-navigation.md` §5, `docs/ui/90-decisions-ouvertes.md` (Q22, Q23, P3, P4) ; Q5, Q6, Q7, Q20, Q22, Q23, Q24, Q31, Q98 ; D13, D24, D61, D65, D85, D86 |

## 0. Préalables et réserves

### 0.1 Démarrage avant la mise en service du lot 1

Le cahier (§1) prévoit le lot 2 « dans un second temps, une fois le lot 1 en service », et le prompt de la phase suppose « lot 1 en production et validé ». **Ce n'est pas le cas** : la phase 10 est validée avec réserves, et la recette n'est pas installée. Le démarrage anticipé est une **décision du responsable technique du 12/12/2026** (D108, §2), pour employer le temps d'attente de la recette.

Conséquences, et parades :

| Conséquence | Parade |
| --- | --- |
| Les corrections du lot 1 demandées en recette (L13 de la phase 10) peuvent toucher les services partagés (disponibilité, tarification, cautions) | Corrections sur des branches `fix/…` créées depuis `main`, fusionnées sans attendre le lot 2 ; `main` fusionnée dans `phase/11-espace-client` après chacune. L'espace client n'appelle que les actions du domaine, jamais leur code interne |
| Le parcours sur smartphone, les notifications push et la page publique ne se vérifient pas sans serveur | Partie A sur le poste (navigateur émulé, push jusqu'au canal chiffré, comme en phase 9) ; partie B en recette (§0.2) |
| L'espace client s'ouvre sur Internet : un défaut s'y voit tout de suite | Aucune mise en ligne avant la recette signée du lot 1 **et** la validation de cette phase ; revue de sécurité (L19) |

### 0.2 Deux parties, comme la phase 10

- **Partie A, sur le poste** (L0 à L19) : tout ce qui se développe et se teste sans serveur.
- **Partie B, en recette** (L20) : essais sur de vrais téléphones (Android, iPhone), notifications push reçues, mesure des temps de réponse sur le mutualisé, essai par les agences du traitement des demandes en ligne.

La phase peut être présentée « validée avec réserves » après la partie A, comme la phase 10, si le responsable technique le décide ; **la mise en ligne de l'espace client, elle, attend la partie B**.

### 0.3 Préalables à la mise en ligne, hors développement

| Préalable | Porteur | Bloquant pour la mise en ligne | Origine |
| --- | --- | --- | --- |
| Lot 1 en production, recette du lot 1 signée | Hafedh, super admin | Oui | Cahier §1 |
| Conditions de réservation en ligne et politique de confidentialité validées juridiquement | Conseil juridique | **Oui** | Q23 |
| Déclaration INPDP couvrant l'espace client (comptes, pièces envoyées, avis) | Direction | **Oui** | Q67 |
| Adresse publique de l'espace client | Direction | Oui | Q115 |
| Logo et charte d'Aviator ; photos et équipements des catégories | Direction | Non (valeurs provisoires possibles) ; oui pour une page publique soignée | Q6, Q116 |
| Mode de confirmation des réservations en ligne et conditions d'annulation | Direction | Non (valeur par défaut) | Q22 |
| Langues de l'espace client | Direction | Non (français seul par défaut) | Q5 |
| Commande du lot 2 et calendrier souhaité | Direction | — | Q7 |

## 1. Périmètre

### Déjà en place (lot 1)

| Élément | Où | Réutilisé pour |
| --- | --- | --- |
| Disponibilité et tarification indépendantes de l'interface | `app/Domain/Availability/`, `app/Domain/Pricing/QuoteCalculator.php` | L-07, L-08, RG-18 |
| Statut de réservation « En attente », qui retient la capacité ; canal et date d'expiration | `ReservationStatus::Pending`, `ReservationHold`, colonnes `reservations.channel` et `expires_at` | L-09, RG-21 |
| Contrôle de la liste noire et de la vigilance à la réservation | `SaveReservation`, `CustomerRiskGate` | L-12, scénario 20 |
| Prolongation avec contrôle de disponibilité | `Domain/Rental` (scénario 3) | L-15 |
| PDF du contrat, de l'état des lieux, des factures, des reçus de caution | `Domain/Rental`, `Domain/Billing/Documents/` | L-14, L-16, L-17 |
| Interactions, réclamations, parrainage, consentements du CRM | `CustomerInteraction`, `Complaint`, `CustomerFollowUp`, K-07, K-13 | L-03, L-18, L-22 |
| Notifications push : abonnements polymorphes, textes génériques | `push_subscriptions.subscribable`, `PushEndpoints`, RG-20 (`Arch/PushTextTest.php`) | L-20 |
| Fichiers privés servis après contrôle | `PrivateFiles`, contrôleurs de fichiers | L-04 |
| Tokens de l'interface, maquettes et captures de l'espace client | `docs/ui/`, `resources/css/aviator-theme.css` | Toutes les pages |

### Dans la phase

Module L : **L-01 à L-09, L-11 à L-20, L-22 à L-24** ; RG-18 à RG-21 ; scénarios 17, 18 et 20 ; côté back-office, le traitement de ce que l'espace client produit (réservations en attente, rattachements, pièces, demandes de prolongation et de modification, messages, avis, demandes de suppression).

### Hors phase

| Élément | Raison |
| --- | --- |
| L-10, paiement en ligne | Hors périmètre (cahier) ; rien n'est codé, l'architecture le permet plus tard |
| L-21, avantages de fidélité | Dépend de K-12, non développé faute de règles (D65, Q98) |
| Anglais et arabe (L-24) | Q5 ouverte : français seul, libellés dans `lang/fr` ; une langue ajoutée se chiffre à part |
| SMS, e-mails commerciaux | Exclus par la direction le 17/11/2026 (`docs/projet.md`) : notifications push seulement ; e-mail réservé à la sécurité du compte |
| Application native | Hors périmètre ; l'espace client est installable (PWA) comme le back-office |
| Publication des avis sur les pages publiques | Non demandée (L-19 : distinct des recommandations) ; avis lus par Aviator seulement (D117) |

## 2. Décisions proposées (à valider)

| N° | Décision | Raison |
| --- | --- | --- |
| **D108** | **Démarrage du lot 2 avant la mise en service du lot 1** (décision du responsable technique, 12/12/2026), avec les parades du §0.1 ; mise en ligne seulement après la recette signée du lot 1 et la validation de la phase | Cahier §1 ; temps d'attente de la recette |
| **D109** | **Même application, garde `customer` séparée** : table `customer_accounts` (1 pour 1 avec `customers`, rattachement facultatif au départ), provider et garde `customer`, cookie de session distinct, routes de l'espace client sur leur propre domaine (Q115) par `Route::domain`, sans aucune route Filament ; un compte client ne reçoit jamais de rôle ni de permission | §6.2 « authentification des clients séparée » ; mutualisé : une seule application, un seul cron |
| **D110** | **RG-19 par construction** : chaque lecture de l'espace client passe par une portée « propriétaire » (`CustomerOwned`) fondée sur le client du compte connecté, jamais sur un identifiant reçu ; identifiants publics non devinables (ULID) dans les adresses ; test d'architecture : aucune requête de l'espace client sans cette portée ; scénario 18 testé sur chaque type de document | RG-19 ; scénario 18 |
| **D111** | **Protection anti-robots sans service étranger** : champ piège, délai minimal de remplissage, limitation par adresse IP et par identifiant (`RateLimiter`, cache `database`) ; pas de reCAPTCHA ni de service hébergé hors de Tunisie | §6.2 ; interdit du projet : aucune donnée hors de Tunisie |
| **D112** | **Rattachement à une fiche existante (L-02) sans fuite** : le numéro saisi est comparé en aveugle ; le client lit toujours le même message (« Si une fiche correspond, l'agence vérifie qu'il s'agit bien de vous avant de rattacher vos locations »), qu'une fiche existe ou non ; l'agence de la fiche valide le rattachement dans le back-office. La maquette C-Connexion (« Une fiche client correspond ») est corrigée en ce sens | §6.3 ; énumération des clients impossible |
| **D113** | **Inscription par téléphone (P3)** : le numéro n'est pas vérifiable sans SMS ; le compte peut réserver, mais la réservation reste « En attente » jusqu'au premier passage à l'agence, qui confirme le numéro. L'inscription par e-mail est recommandée à l'écran | P3 ; L-01 ; pas de SMS |
| **D114** | **Réservation en ligne (L-09, RG-21)** : créée par `SaveReservation` avec le canal `online`, statut « En attente » par défaut (`online.auto_confirm = false`, Q22), expiration après `online.pending_expiry_hours` (24 h), tâche planifiée, client notifié ; confirmation ou refus par l'agence depuis « Aujourd'hui » et la liste des réservations. Aucun véhicule précis en ligne : réservation par catégorie | L-09, RG-18, RG-21 ; Q22 |
| **D115** | **Client en vigilance ou sur liste noire (L-12, scénario 20)** : aucune réservation en ligne, même en attente ; même écran « Contactez l'agence » pour toute cause de refus, sans motif ni mot qui la trahisse ; refus journalisé côté back-office | L-12 ; D61 ; RG-15 |
| **D116** | **Modifications, annulations et prolongations demandées en ligne (L-11, L-15)** : dans le délai réglé (`online.change_deadline_hours`, 48 h, Q22), modification ou annulation directe par les actions du domaine ; au-delà, demande transmise à l'agence. Une prolongation est toujours une **demande** : disponibilité contrôlée tout de suite, décision et complément par l'agence | L-11, L-15 |
| **D117** | **Avis (L-19)** : table `reviews`, un avis par contrat clôturé, note de 1 à 5 et commentaire facultatif ; lus par le super admin et l'admin du siège ; jamais publiés, jamais mêlés aux recommandations internes | L-19 ; K-08 |
| **D118** | **Pièces envoyées (L-04)** : photo ou PDF, types et taille contrôlés, image recompressée côté serveur, stockage privé ; statut « Envoyée », « Vérifiée », « Refusée » ; vérification par l'agence avant le départ ; aucune pièce reprise automatiquement sur la fiche sans vérification | L-04 ; §6.2 ; Q20 |
| **D119** | **Données personnelles (L-05)** : export de ses données au format JSON et PDF, téléchargé après une nouvelle saisie du mot de passe (pas de lien par e-mail) ; demande de suppression enregistrée et traitée par le super admin : compte fermé, données anonymisées sauf factures, contrats et cautions conservés pendant la durée légale | L-05, loi 2004-63 ; Q20 |
| **D120** | **Notifications au client (L-20)** : push seulement, aux appareils du compte, textes génériques (RG-20) ; cinq événements de L-20 réglables par le client ; rappels la veille du départ et du retour par une tâche planifiée ; centre de notifications dans l'espace client | L-20 ; RG-20 ; D85, D86 |
| **D121** | **Contenus publics (L-06, L-23)** : photos, équipements et exemples de modèles saisis par l'admin du siège sur la catégorie ; textes des conditions, de la confidentialité et du contact saisis par le super admin, **non publiés tant que Q23 n'est pas répondue** (page « Bientôt disponible ») | L-06, L-23 ; Q23 |
| **D125** | **Compte sans fiche client (lot L8, validée le 13/12/2026)** : la première réservation en ligne crée la fiche depuis le compte, « à compléter », agence de départ comme origine ; réservation toujours « En attente » ; l'agence complète la fiche avant de confirmer | L-09, RG-21 ; D113, D114 |

## 3. Modèle de données

| Table | Contenu |
| --- | --- |
| `customer_accounts` | `ulid` U, `customer_id` U N (rattachement), `email` U N, `email_verified_at` N, `phone` N, `password`, `remember_token`, `status` (active, closed), `link_status` (none, requested, verified, refused), `link_document_hash` N, `terms_accepted_at`, `marketing_consent_at` N, `last_login_at` N, `deletion_requested_at` N |
| `customer_account_codes` | Codes de vérification de l'e-mail et de réinitialisation : `customer_account_id`, `purpose`, `code_hash`, `expires_at`, `attempts`, `used_at` |
| `customer_documents` | `ulid`, `customer_account_id`, `type` (cin, passport, residence_permit, license), `file_path` (disque privé), `status` (sent, verified, rejected), `valid_until` N, `verified_by` N, `verified_at` N, `rejection_reason` N |
| `customer_requests` | Demandes transmises à l'agence : `ulid`, `customer_account_id`, `reservation_id` N, `contract_id` N, `type` (change, cancel, extension), `payload` JSON, `status` (open, accepted, refused), `handled_by` N, `handled_at` N |
| `reviews` | `ulid`, `contract_id` U, `customer_id`, `rating` (1 à 5), `comment` N, `created_at` ; ajoutés au lot L14 : `customer_account_id` N (vidé si le compte disparaît), `agency_id` (agence du contrat) |
| Notifications (lot L15) | `customer_accounts.notification_preferences` (JSON N : types coupés par le client) ; `customer_reminders` : `customer_account_id`, `kind` (departure, return), `subject_id`, `sent_at`, unique (`kind`, `subject_id`, `customer_account_id`) ; réglage `online.reminder_hour` (18, Q122) |
| `vehicle_categories` | Colonnes ajoutées : `photo_path` N, `equipment` JSON N, `example_models` N, `public_description` N |
| `reservations` | Canal `online` (colonne existante) ; aucune colonne nouvelle |
| Réglages `online` | `enabled` (faux), `auto_confirm` (faux, Q22), `pending_expiry_hours` (24, RG-21), `change_deadline_hours` (48, Q22), `public_texts_published` (faux, Q23) |

Messages et réclamations (L-18) : tables existantes `customer_interactions` et `complaints`, avec le canal `online`. **Révisé au lot L13** : la « suite donnée » d'une interaction est interne (jamais lue par le client) et ne peut pas porter un fil de réponses ; deux tables s'ajoutent :

| Table | Contenu |
| --- | --- |
| `customer_messages` | Fil de l'espace client : `ulid` U, `customer_id`, `customer_account_id` N (vidé si le compte disparaît), `agency_id` (portée de l'agence), `type` (question, complaint, change), `contract_id` N, `reservation_id` N, `subject`, `status` (sent, answered, resolved), `interaction_id` N, `complaint_id` N, `last_reply_at` N, `customer_read_at` N |
| `customer_message_replies` | Messages du fil : `customer_message_id`, `user_id` N (vide : écrit par le client), `body` |

Chaque nouveau fil reste inscrit au journal des interactions (type `online`, ou `complaint` qui ouvre une réclamation) ; `customer_interactions.user_id` devient facultatif. Notifications : `push_subscriptions` (polymorphe) et `notifications` (Laravel), avec le compte client comme destinataire.

## 4. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | --- |
| **L0. Préparation** | Questions Q115 à Q118 à la direction ; contenus provisoires (catégories, textes) marqués comme tels ; liste des écarts aux maquettes (D112) | — | 0,5 j |
| **L1. Socle de l'espace client (D109, D110, D111)** | Garde et provider `customer`, `customer_accounts`, domaine et cookie distincts, coque Blade et Tailwind (en-tête, pied de page, barre d'onglets, tokens client), en-têtes de sécurité, limitation et champ piège, portée `CustomerOwned`, test d'architecture | Aucun accès croisé entre les gardes (un client sur `/admin`, un utilisateur sur `/compte`) ; RG-19 par construction ; limitations ; en-têtes | 4 j |
| **L2. Compte (L-01)** | Inscription par e-mail ou téléphone, code de vérification à 6 chiffres (15 min), connexion, verrouillage après échecs, mot de passe oublié, déconnexion, changement de mot de passe | Code expiré, réutilisé ou erroné refusé ; verrouillage ; e-mail déjà pris sans révéler s'il existe ; jetons hachés | 3 j |
| **L3. Rattachement (L-02, D112)** | Saisie d'un numéro de pièce ou de permis, comparaison en aveugle, demande à l'agence de la fiche ; écran de validation dans le back-office | Même réponse que la fiche existe ou non ; rattachement seulement après validation ; agence de la fiche seule | 2 j |
| **L4. Profil et préférences (L-03)** | Coordonnées, conducteurs supplémentaires, préférences de contact, consentement commercial daté (K-07) | Consentement daté et retirable ; conducteurs contrôlés comme au comptoir (âge, permis) | 2 j |
| **L5. Pièces envoyées (L-04, D118)** | Envoi par photo, contrôle et recompression, stockage privé ; file de vérification dans le back-office ; statut visible par le client ; pièce vérifiée exigée au départ | Type et taille refusés ; fichier servi au seul titulaire et à l'agence ; aucune pièce sur la fiche sans vérification | 2,5 j |
| **L6. Catalogue public (L-06, D121)** | Photos, équipements et exemples sur la catégorie (paramétrage de l'admin) ; page d'accueil et catégories par agence, prix « à partir de » lus dans la grille | Prix lus par le service de tarification ; catégorie inactive absente | 2 j |
| **L7. Recherche et devis (L-07, L-08)** | Formulaire de recherche, catégories disponibles, devis (location, options, caution, conditions d'annulation), recalcul serveur à chaque option ; retour au devis après connexion | Seules les catégories disponibles ; prix égal au devis du comptoir pour la même période (RG-18) ; aucune règle dans la vue | 3 j |
| **L8. Réservation en ligne (L-09, L-12, RG-21, D113 à D115)** | Réservation par `SaveReservation` (canal `online`), confirmation immédiate ou en attente selon le réglage, expiration planifiée, client notifié ; traitement par l'agence (confirmer, refuser) dans « Aujourd'hui » et la liste ; client en vigilance ou sur liste noire renvoyé vers l'agence | **Scénario 17** (en ligne et au comptoir en même temps, un seul gagnant, sous verrou) ; **scénario 20** ; expiration ; compte téléphone resté en attente | 4 j |
| **L9. Modification et annulation (L-11, D116)** | Modification et annulation directes dans le délai ; au-delà, demande à l'agence (`customer_requests`) ; traitement dans le back-office | Délai respecté à la minute ; demande au-delà ; prix recalculé à la modification | 2 j |
| **L10. Mes locations (L-13, L-14)** | À venir, en cours, passées ; contrat et état des lieux de départ en PDF ; coordonnées de l'agence | **Scénario 18** sur chaque document (contrat, état des lieux, facture, reçu de caution, pièce) ; adresses non devinables | 2,5 j |
| **L11. Prolongation (L-15, D116)** | Demande avec contrôle immédiat de disponibilité ; décision de l'agence par l'action de prolongation existante | Indisponible : envoi impossible ; acceptée : prix recalculé par le domaine | 1,5 j |
| **L12. Factures et cautions (L-16, L-17)** | Liste, statut, PDF des factures ; cautions avec leur chronologie, retenues, motif et justificatif | Seulement les factures émises ; justificatif servi au seul titulaire | 1,5 j |
| **L13. Messages et réclamations (L-18)** | Envoi, suivi du statut, réponses ; alimentent les interactions et réclamations du CRM ; réponse de l'agence depuis « Suivi clients » ; compteur de messages non lus | Message lié au client du compte ; réponse visible du seul titulaire ; aucune donnée interne (recommandations) exposée | 2 j |
| **L14. Avis (L-19, D117)** | Note et commentaire après une location clôturée ; lecture dans le back-office | Un avis par contrat ; contrat d'un autre client refusé ; jamais dans les recommandations | 1 j |
| **L15. Notifications au client (L-20, D120)** | Abonnement de l'appareil, préférences, cinq événements, rappels planifiés, centre de notifications | Textes génériques (`Arch/PushTextTest.php` étendu) ; appareils du seul destinataire ; préférence respectée | 3 j |
| **L16. Pages publiques et langue (L-23, L-24, D121)** | Conditions, confidentialité, agences et horaires, contact ; textes saisis par le super admin, publiés seulement après Q23 ; libellés dans `lang/fr` | Page masquée tant que non publiée ; aucune chaîne en dur hors `lang` (test) | 1,5 j |
| **L17. Données personnelles (L-05, D119)** | Export après nouvelle saisie du mot de passe ; demande de suppression et son traitement par le super admin (fermeture, anonymisation, conservation légale) | Export limité au titulaire ; anonymisation sans toucher aux factures et contrats ; journalisation | 1,5 j |
| **L18. Parrainage (L-22)** | Lien personnel à partager ; le nouveau client inscrit par ce lien est rattaché comme parrainé (K-13) | Lien sans donnée personnelle lisible ; parrainage visible au seul back-office | 0,5 j |
| **L19. Revue de sécurité et accessibilité** | Revue de l'espace client exposé sur Internet (gardes, portées, limitations, fichiers, en-têtes, CSRF, énumération) ; parcours des routes en visiteur, en client et en client d'un autre ; accessibilité (`docs/ui/05-accessibilite.md`) ; parcours complet au navigateur émulé (Android, iPhone, 390 px) | Balayage des routes par profil ; aucune page sans garde hors pages publiques | 2 j |
| **L20. Recette, revue, rapport** | Partie B en recette (vrais téléphones, push reçus, temps de réponse, essai par les agences) ; guide du client (une page) et mise à jour des guides du back-office ; commandes de mise en ligne préparées ; revue de la branche ; `docs/rapports/phase_11.md` | `composer check` | 2,5 j |
| **Aléas** | | | 1,5 j |
| **Total** | | | **46 j** |

Ordre : L0, L1, L2 (sans compte, rien ne se teste), puis la réservation (L6 à L8, cœur du lot et scénarios 17 et 20), le suivi (L10 à L12, scénario 18), puis le reste (L3 à L5, L9, L13 à L18), enfin L19 et L20.

À chaque fin de lot : `composer check` (nombre de tests, statut de chaque outil), commits fichier par fichier, commande de push, charge reportée au §8. Arrêt sur décision, écart ou risque de dépassement.

## 5. Risques

| Risque | Effet | Parade |
| --- | --- | --- |
| Corrections du lot 1 en recette pendant la phase | Conflits sur les services partagés | Branches `fix/…` depuis `main`, fusion de `main` dans la branche de phase après chacune (§0.1) |
| Robots et attaques sur les formulaires publics | Comptes fictifs, essais de mots de passe, charge sur le mutualisé | D111 ; verrouillage ; revue L19 ; journal de sécurité |
| Énumération des clients ou accès aux documents d'un autre | Fuite de données personnelles | D110, D112 ; scénario 18 sur chaque document ; identifiants non devinables |
| Réservations en ligne qui saturent la capacité sans être traitées | Catégories bloquées à tort | Expiration RG-21 (24 h) ; alerte aux agences ; tableau « En attente » sur « Aujourd'hui » |
| Charge du mutualisé (pages publiques sans cache applicatif) | Lenteurs | Pages publiques légères, prix « à partir de » mis en cache `database` à courte durée ; mesure en recette (L20) |
| Textes juridiques non validés (Q23) ou déclaration INPDP absente (Q67) | Mise en ligne impossible | Développement avec des textes provisoires, publication bloquée par le réglage `public_texts_published` |
| Notifications push non reçues sur iPhone sans installation | L-20 incomplet sur iPhone | Invitation à installer l'espace client (comme le back-office, D86) ; tout reste consultable dans l'espace client |

## 6. Questions nouvelles

| N° | Question | Destinataire | Valeur par défaut |
| --- | --- | --- | --- |
| **Q115** | Adresse publique de l'espace client (par exemple `www.aviator.tn` ou `reservation.aviator.tn`) ? Le site vitrine actuel d'Aviator, s'il existe, est-il remplacé ou renvoie-t-il vers l'espace client ? | Direction | `reservation.aviator.tn`, distinct du back-office (`gestion.aviator.tn`, Q114) |
| **Q116** | Photos, équipements et exemples de modèles de chaque catégorie, pour le catalogue public (L-06) | Direction | Visuels neutres et textes provisoires, marqués « à remplacer » |
| **Q117** | Inscription par téléphone sans SMS (P3) : la réservation d'un compte sans e-mail reste-t-elle « En attente » jusqu'au premier passage à l'agence ? | Direction | Oui (D113) |
| **Q118** | Qui traite les demandes de suppression de compte et dans quel délai ? Durée de conservation des comptes fermés et des pièces envoyées | Direction, conseil juridique | Super admin, sous 30 jours ; pièces supprimées à la fermeture ; factures, contrats et cautions conservés pendant la durée légale (Q20) |

Questions existantes à trancher pour cette phase : **Q5** (langues), **Q6** (logo et charte), **Q7** (commande et calendrier du lot 2), **Q22** (confirmation et délais), **Q23** (textes juridiques, bloquante pour la mise en ligne), **Q24** (texte du cahier sur le paiement), **Q67** (INPDP).

## 7. À valider

1. Le démarrage anticipé (D108) et ses parades (§0.1), et le découpage en partie A (poste) et partie B (recette).
2. Les décisions **D108 à D121**, en particulier D110 (portée propriétaire), D111 (anti-robots sans service étranger), D112 (rattachement sans fuite, écart à la maquette C-Connexion) et D119 (export sans lien par e-mail).
3. Les questions **Q115 à Q118** et leurs valeurs par défaut.
4. La charge : 44,5 j de réalisation et 1,5 j d'aléas, soit 46 j pour 45 j (+2,2 %, sous le seuil de 54 j).

## 9. Avenant proposé : site public de l'agence (demande du 12/12/2026, à valider)

**Demande du responsable technique** : un site web de l'agence, avec un **espace public** de présentation (marketing, publicité) et l'**espace privé** des clients inscrits. L'espace privé est le module L de ce plan. L'espace public dépasse ce que le cahier prévoit (L-06 catalogue, L-23 pages légales, C-Accueil) : c'est un **ajout au périmètre**, chiffré ici à part.

### 9.1 Déjà prévu au plan (sans charge nouvelle)

Accueil avec recherche (C-Accueil), catalogue des catégories par agence (L-06), recherche et devis (L-07, L-08), conditions, confidentialité, agences et horaires, contact (L-23), inscription et espace client (L-01 à L-20).

### 9.2 Ajouté par l'avenant

| Élément | Contenu | Charge |
| --- | --- | ---: |
| Accueil de présentation | Sections sous le bandeau de recherche : atouts d'Aviator, catégories en avant, les 4 agences, appel à créer son compte, offres du moment | 1 j |
| Pages véhicules et agences | Une page par catégorie (photos, équipements, conditions, « à partir de », bouton « Réserver ») ; une page par agence (adresse, horaires, téléphone, accès, catégories proposées) | 1 j |
| Pages de présentation | Nos services (par exemple location longue durée, entreprises), À propos, Questions fréquentes, Mentions légales | 1 j |
| Formulaire de contact | Visiteur non inscrit ; anti-robots (D111) ; message versé au CRM de l'agence choisie (interaction) | 0,5 j |
| Gestion des contenus | Pages et blocs de texte, images, offres du moment (titre, texte, image, dates de début et de fin), modifiables par le super admin dans le back-office, avec aperçu et publication ; journalisés | 3 j |
| Référencement | Titres et descriptions par page, adresses lisibles, `sitemap.xml`, `robots.txt`, aperçus de partage (Open Graph), données structurées (agence de location, adresses, horaires) | 1 j |
| Performance | Pages publiques en cache court (`database`), images redimensionnées et en WebP, aucune ressource tierce | 0,5 j |
| Tests, accessibilité, revue | Balayage des pages, accessibilité, contenus non publiés invisibles, revue | 1 j |
| **Total** | | **9 j** |

Au tarif du lot 2 (22 390 DT HT pour 45 j, soit environ 497,6 DT HT par jour), l'avenant représente environ **4 478 DT HT**.

### 9.3 Effet sur la phase

Phase 11 avec l'avenant : 46 j + 9 j = **55 j**, soit **+22,2 %** sur la référence de 45 j, **au-delà du seuil d'alerte de 54 j**. L'avenant est donc proposé **avec son propre budget** (9 j), et non pris sur celui de la phase : la phase reste suivie contre 46 j, l'avenant contre 9 j. Il exige l'accord de la direction sur ce surcoût.

### 9.4 Décisions proposées

| N° | Décision | Raison |
| --- | --- | --- |
| **D122** | **Site public de l'agence** en avenant au lot 2 : périmètre du §9.2, budget séparé de 9 j, accord de la direction requis avant tout développement ; développé après les lots L1 et L6 de la phase (même coque, mêmes catégories), avant L19 (la revue de sécurité couvre tout le site) | Demande du 12/12/2026 ; règle du budget (+20 %) |
| **D123** | **Aucun traceur ni service étranger** sur le site public : ni Google Analytics, ni pixel publicitaire (Facebook, Google Ads), ni carte Google Maps intégrée, ni police ou script chargé d'un autre site. Accès aux agences par un lien vers l'itinéraire et un plan statique. Mesure de fréquentation, si la direction la demande, par un simple compteur des pages vues côté serveur, sans cookie ni donnée personnelle | Données en Tunisie ; loi 2004-63 ; politique de confidentialité (Q23) plus simple |
| **D124** | **Les offres du moment sont du contenu, pas un prix** : une offre affichée ne change aucun tarif ; une remise réelle passe par la grille ou par une règle validée (K-12, Q98). Aucun code promotionnel dans le devis en ligne | Aucune règle de prix inventée ; RG-18 |

### 9.5 Questions

| N° | Question | Destinataire | Valeur par défaut |
| --- | --- | --- | --- |
| **Q119** | Contenus du site public : services à présenter (longue durée, entreprises, autres ?), textes « À propos », questions fréquentes, photos des agences, offres prévues | Direction | Textes provisoires marqués « à remplacer », rédigés à partir du cahier |
| **Q120** | Mesure de fréquentation du site : souhaitée ? Si oui, compteur simple côté serveur (D123) suffit-il ? | Direction | Aucune mesure |
| **Q121** | Accord de la direction sur l'avenant (9 j, environ 4 478 DT HT) | Direction | Pas de développement de l'avenant sans accord écrit |

## 8. Suivi de la charge

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) | Remarque |
| --- | ---: | ---: | ---: | --- |
| Plan | — | 0,5 | 0,5 | Ce document ; D108 à D121 et Q115 à Q118 ajoutées à `docs/decisions.md` et `docs/questions_ouvertes.md` |
| L0. Préparation | 0,5 | 0,5 | 1 | `docs/espace_client/demande_direction.md` (décisions Q5, Q7, Q22, Q115, Q117, Q118 ; contenus Q6, Q116 ; textes juridiques Q23, Q67 ; proposition du site public Q119 à Q121) ; `docs/espace_client/contenus_et_ecarts.md` (contenus par page et valeurs provisoires ; neuf écarts aux maquettes, dont le message d'inscription « e-mail déjà utilisé », qui révélerait un compte existant). Avenant « site public » chiffré (§9 : 9 j, budget séparé, D122 à D124 proposées, Q119 à Q121). Aucun code |
| L1. Socle de l'espace client | 4 | 3 | 4 | Garde `customer` et table `customer_accounts` (ULID public, statut, rattachement) ; réglages `online` (espace fermé par défaut : toutes les pages répondent 404) ; routes `client.*` sur leur domaine (`AVIATOR_CLIENT_DOMAIN`, Q115) ou sous `/client`, chargées avant le back-office ; cookie de session `aviator_client_session` ; portée `CustomerOwned` fermée par défaut et point d'entrée `CustomerPortal` (D110) ; anti-robots sans service étranger (champ piège, durée de saisie chiffrée) et limitations par IP et par identifiant (D111) ; coque Blade (en-tête et filet cuivre, pied de page, onglets du client connecté, entrées affichées au fil des lots) ; accueil, connexion et « Mon compte » en attente des lots L2 et L6. Tests : `tests/Feature/Client/ClientAreaTest.php`, `tests/Arch/CustomerPortalTest.php`, balayage des routes étendu au domaine client. Écarts : colonne `name` ajoutée à `customer_accounts` (nom du compte avant rattachement) ; le back-office reste joignable sous `/admin` sur le domaine client jusqu'à la réponse à Q115 |
| L2. Compte | 3 | 2,5 | 6,5 | `App\Domain\CustomerPortal\Accounts` : inscription par e-mail (code à 6 chiffres, 15 min, une fois, 5 essais, empreinte HMAC seule) ou par téléphone (D113, numéros non uniques), connexion par e-mail ou téléphone, verrouillage de 15 min après 5 échecs (journal de sécurité), mot de passe oublié par code, changement de mot de passe, déconnexion ; courriels de sécurité seulement (code, « vous avez déjà un compte ») ; création de compte fermée tant que Q23 est ouverte. Tests : `tests/Feature/Client/CustomerAccountsTest.php`. Constat corrigé : un compte tout juste créé n'avait pas de statut en mémoire tant qu'il n'était pas relu (« fermé » pour `isActive()`) ; valeurs par défaut ajoutées au modèle. Écarts aux maquettes : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L6. Catalogue public | 2 | 1,5 | 8 | Colonnes `photo_path`, `equipment`, `example_models`, `public_description` sur `vehicle_categories`, section « Catalogue en ligne » du formulaire de catégorie (admin du siège, D121), photo sur le disque privé servie par la route des fichiers publics (D21, liste blanche étendue aux photos de catégorie) ; `App\Domain\Pricing\StartingPrice` (prix « à partir de » lu dans les grilles, grille de l'agence prioritaire, nombre de requêtes fixe) ; `App\Domain\CustomerPortal\Catalogue\PublicCatalogue` (agences actives, catégories d'une agence : active, véhicule au parc dans l'agence, prix connu) ; C-Accueil : choix de l'agence de départ, carrousel de `client.category-card`, villes des agences actives en sur-titre et pied de page. Tests : `tests/Feature/Client/PublicCatalogueTest.php`, formulaire dans `tests/Feature/Setup/VehicleCategoryTest.php`. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 (dates et recherche au lot L7, catégorie sans grille absente) |
| L7. Recherche et devis | 3 | 2,5 | 10,5 | `App\Domain\CustomerPortal\Booking\OnlineBooking` : recherche contrôlée par `ReservationRules` (règles de période extraites de `SaveReservation`, communes au comptoir), catégories disponibles par `ReservationHold::freeUnits` (décompte du comptoir, en lecture seule) et `QuoteCalculator`, suggestion d'une autre agence, devis avec les options par leur code ; pages C-Resultats (`/vehicules`) et C-Devis (`/devis`), options recalculées par le serveur à chaque changement ; « Réserver » : connexion puis retour au même devis (`/devis/reserver`, garde `customer`) ; en-tête avec lien de retour. Tests : `tests/Feature/Client/OnlineSearchTest.php` (seules les catégories disponibles, prix égal au devis du comptoir, contrôles de période, retour au devis après connexion), balayage des routes. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 (formulaire GET au lieu de Livewire, pas de tri « Populaires ») |
| L8. Réservation en ligne | 4 | 3,5 | 14 | `PlaceOnlineReservation` (espace client) : devis recalculé, fiche « à compléter » créée au premier passage (D125), vigilance ou liste noire renvoyées vers l'agence sans motif et refus journalisé (D115), confirmation immédiate seulement avec `online.auto_confirm`, e-mail vérifié et fiche complète, sinon « En attente » avec expiration (au plus tard au départ) ; `SaveReservation::createOnline` et `confirmOnline` (canal `online`, mêmes verrou et décompte que le comptoir, devis figé), `ReviewOnlineReservation` (confirmer ; refuser avec motif interne) ; push aux utilisateurs de l'agence (`OnlineReservationAlert`, groupe « Demandes de réservation en ligne » des préférences), avis au client dans la base (reçue, confirmée, refusée, expirée) ; back-office : carte « Demandes de réservation en ligne » d'« Aujourd'hui », « En ligne » et filtre par canal dans la liste, actions « Confirmer la demande » et « Refuser » sur la fiche ; page de résultat (confirmée, en attente, « Contactez l'agence » avec le téléphone de l'agence). Tests : `tests/Feature/Client/OnlineBookingTest.php` (19), scénario 17 en processus parallèles `tests/Feature/Concurrency/OnlineReservationConcurrencyTest.php` (en ligne contre comptoir, en ligne contre en ligne). Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L10. Mes locations | 2,5 | 2 | 16 | `App\Domain\CustomerPortal\Rentals\MyRentals` : réservations et contrats de la fiche du compte par `CustomerPortal::owned` (RG-19), en trois onglets (à venir : en attente et confirmées ; en cours : contrats ouverts ; passées : contrats rendus ou clôturés, réservations annulées, expirées, non honorées, 20 dernières), progression et note de retour calculées côté serveur, caution versée ; contrat en PDF dès le départ validé et état des lieux de départ signé figé (D43), adressés par l'ULID du contrat (colonne `contracts.ulid` ajoutée, contrats existants compris : écart au §3, qui ne prévoyait aucune colonne sur les documents existants) ; page C-Locations (`/compte/locations`, onglets par lien) et `client.rental-card` ; « Voir mes locations » sur la page de résultat. Tests : `tests/Feature/Client/MyRentalsTest.php` (onglets, compte non rattaché, scénario 18 sur le contrat et l'état des lieux : autre client, compte non rattaché, identifiant ou numéro à la place de l'ULID), balayage des routes. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L11. Prolongation | 1,5 | 2 | 18 | Table `customer_requests` (§3, avec `agency_id` pour la portée de l'agence et `refusal_reason` gardé au back-office) ; `App\Domain\CustomerPortal\Rentals\ExtensionRequests` : dates proposées (+1, +2, +3, +7 jours, même heure), disponibilité du véhicule lue tout de suite sans verrou (`BlockRegistry::isFree`, délai de préparation compris), date indisponible impossible à envoyer, une demande ouverte par contrat (ligne du contrat verrouillée), push aux utilisateurs de l'agence du contrat, avis au client ; `App\Domain\Rental\Actions\ReviewCustomerRequest` : accepter par `ExtendContract` (disponibilité contrôlée sous verrou, prix recalculé au tarif figé du contrat, sans remise ; véhicule pris entre-temps : la demande reste ouverte), refuser avec motif ; fiche du contrat (« Accepter » et « Refuser la prolongation demandée ») et carte « Prolongations demandées en ligne » d'« Aujourd'hui » ; page « Prolonger ma location » (`/compte/locations/{ulid}/prolongation`) et état « Demandée » sur la carte de la location. Charge dépassée de 0,5 j : table des demandes (prévue au lot L9, faite ici) et décision au back-office. Tests : `tests/Feature/Client/ExtensionRequestTest.php`. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L12. Factures et cautions | 1,5 | 1,5 | 19,5 | `App\Domain\CustomerPortal\Billing\MyBilling` : factures **émises** de la fiche du compte (émises ou avoir total ; ni brouillon, ni facture seulement validée, ni annulée), statut de paiement, PDF figé à l'émission sinon généré depuis la facture (rien n'est recalculé), adressé par l'ULID de la facture (colonne `invoices.ulid` ajoutée, factures existantes comprises, hors du verrou RG-06 : écart au §3) ; ligne « facture émise au retour » des locations en cours ; cautions : montant, mode, contrat, véhicule, statut (RG-08), chronologie lue dans les mouvements (versée, location, retenues, restitutions, reste à restituer), retenues avec motif et justificatif, reçu de caution en PDF, adressés par l'ULID du contrat ; page C-Factures (`/compte/factures`) ; lien « voir le détail » de la caution dans « Mes locations ». Tests : `tests/Feature/Client/MyBillingTest.php` (seulement les factures émises, PDF figé ou généré, chronologies, scénario 18 sur la facture, le reçu de caution et le justificatif). Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L3. Rattachement | 2 | 2 | 21,5 | `App\Domain\CustomerPortal\Accounts\AccountLinks` : numéro de CIN, passeport ou permis comparé en aveugle (empreintes HMAC de la pièce d'identité des fiches et des conducteurs, puis du permis des conducteurs ; numéro jamais conservé), compte « En vérification » qu'une fiche corresponde ou non, une seule demande à la fois, demande `link` à l'agence de la fiche (colonne `customer_requests.customer_id` ajoutée) avec push à ses utilisateurs ; `App\Domain\Crm\Actions\ReviewAccountLink` : valider (compte relié à la fiche, rien n'est fusionné si le compte a déjà une autre fiche) ou refuser avec motif interne, agence de la fiche seule, avis générique au client ; page « Rattachements en ligne » (hors menu) et carte d'« Aujourd'hui » ; étape 3 de C-Connexion (`/compte/rattachement`) après l'inscription et depuis « Mon compte ». Tests : `tests/Feature/Client/AccountLinkTest.php` (même page que la fiche existe ou non, rattachement seulement après validation, agence de la fiche seule, refus, aucune fusion), balayage des routes. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L4. Profil et préférences | 2 | 2 | 23,5 | `App\Domain\CustomerPortal\Profile\MyProfile` : en-tête (client depuis, nombre de locations), coordonnées de la fiche (téléphone normalisé, adresse, ville ; e-mail du compte en lecture seule), consentement aux messages commerciaux daté et retirable par `RecordConsent::fromPortal` (ajout seul, source « espace client », K-07) ; `MyDrivers` : conducteurs supplémentaires ajoutés, modifiés ou retirés en ligne avec les contrôles généraux du comptoir (âge minimal, ancienneté et validité du permis, permis en double), le titulaire exclu (Q47), conducteur cité dans un contrat modifiable à l'agence seulement, adressé par son ULID (colonne `drivers.ulid` ajoutée, conducteurs existants compris) ; compte sans fiche : coordonnées du compte seulement, rien n'est enregistré ; page C-Compte refaite (cartes de la maquette), `/compte/coordonnees`, `/compte/conducteurs`. Tests : `tests/Feature/Client/MyProfileTest.php` (consentement daté et historisé, contrôles du conducteur, conducteur d'un autre client, du titulaire ou d'un contrat refusé). Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L5. Pièces envoyées | 2,5 | 2,5 | 26 | Table `customer_documents` (§3, avec `customer_id` : une pièce appartient à la fiche ; `customer_account_id` mis à vide si le compte disparaît) ; `App\Domain\CustomerPortal\Profile\MyDocuments` : permis et pièce d'identité (CIN, passeport, carte de séjour) en photo ou PDF, contenu réel contrôlé (JPEG, PNG, WebP, PDF ; 10 Mo), photo ré-encodée en JPEG par `ImageReencoder` (métadonnées et position GPS effacées, 1 600 px), PDF gardé tel quel, disque privé, nom aléatoire ; une nouvelle pièce remplace celle du même emplacement encore en vérification ; fichier servi au seul titulaire par l'ULID de la pièce ; états « Non envoyée », « ◷ Envoyée · en vérification », « ● Vérifiée · valable jusqu'en … », « ▲ Expire le … » (60 jours), « ✕ Expirée », « ✕ Refusée · à renvoyer » avec le motif de l'agence ; `App\Domain\Crm\CustomerDocumentBoard` et `Actions\ReviewCustomerDocument` : vérifier (fin de validité facultative, jamais passée) ou refuser avec motif, par qui peut ouvrir la fiche (`CustomerRecordAccess`), avis générique au client ; page « Pièces envoyées en ligne » (hors menu), carte d'« Aujourd'hui », pièces **vérifiées** seules sur la fiche du client, fichier du back-office par `CustomerDocumentFileController` ; `StartRental` refuse le départ tant qu'une pièce du client est en vérification. Tests : `tests/Feature/Client/CustomerDocumentsTest.php` (15 : types et taille refusés, métadonnées effacées, remplacement, scénario 18 sur la pièce, vérification et refus, expiration, départ bloqué), balayage des routes. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L9. Modification et annulation | 2 | 2 | 28 | `App\Domain\CustomerPortal\Rentals\ReservationChanges` : réservation à venir (en attente ou confirmée) de la fiche du compte, adressée par son ULID (colonne `reservations.ulid` ajoutée, réservations existantes comprises) ; délai `online.change_deadline_hours` (48 h) jusqu'à l'échéance comprise, à la minute ; dans le délai, modification directe des dates et des options (`SaveReservation::changeOnline` : règles de période, devis du comptoir sans remise, capacité et véhicule affecté contrôlés sous verrou) et annulation directe (`CloseReservation::cancelOnline`, motif fixe), agence prévenue (`OnlineReservationChangedNotification`) ; au-delà, ou pour une modification d'une réservation remisée, demande `change` ou `cancel` (une seule ouverte, push `ReservationChangeRequestNotification`) ; aperçu du nouveau prix par le serveur (formulaire GET), recalculé à l'enregistrement ; `ReviewCustomerRequest::acceptChange` (action du comptoir, remise gardée ; demande en attente : `changeOnline`), `acceptCancel`, `refuse` étendu ; actions « Accepter la modification / l'annulation demandée » et « Refuser la demande » sur la fiche de la réservation, carte d'« Aujourd'hui » ; liens « Modifier » et « Annuler » sur la carte de la réservation, pages `/compte/reservations/{ulid}/modifier` et `/annuler`. Tests : `tests/Feature/Client/ReservationChangesTest.php` (11 : délai à la minute, prix recalculé égal au devis du comptoir, indisponibilité, demande au-delà, une seule demande, réservation remisée, décision de l'agence de départ seule, scénario 18 sur la réservation). Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L13. Messages et réclamations | 2 | 2 | 30 | Tables `customer_messages` et `customer_message_replies` (§3 : fil adressé par son ULID, `agency_id` pour la portée de l'agence, lien vers l'interaction et la réclamation ; `customer_interactions.user_id` devient facultatif : message écrit par le client) ; `App\Domain\CustomerPortal\Messages\MyMessages` : fils de la fiche du compte (`CustomerPortal::owned`, RG-19), nouveau message (question, réclamation, modification d'une réservation ; location concernée parmi celles du compte), agence de la location, sinon agence d'origine ; interaction du CRM (nouveau type « Message en ligne », absent du comptoir) et, pour une réclamation, réclamation K-15 sans responsable ; réponse du client dans un fil ouvert ; réponses non lues (pastille de l'onglet « Messages ») ; `App\Domain\Crm\Actions\ReplyToCustomerMessage` (agence du fil, « Clore la demande » traite la réclamation liée) et `CustomerMessageBoard` ; carte « Messages en ligne » de « Suivi clients » ; push `OnlineMessageNotification` à l'agence, avis `CustomerMessageNotification` au client, textes génériques (RG-20) ; pages `/compte/messages` et `/compte/messages/nouveau`. Tests : `tests/Feature/Client/CustomerMessagesTest.php` (11). Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L14. Avis | 1 | 1 | 31 | Table `reviews` (§3, avec `customer_account_id` vidé si le compte disparaît et `agency_id` : agence du contrat) ; `App\Domain\CustomerPortal\Reviews\MyReviews` : un avis par contrat **clôturé** de la fiche du compte (`CustomerPortal::owned`, RG-19 ; contrat d'un autre client, non clôturé ou déjà noté : 404), note de 1 à 5 (libellés de la maquette) et commentaire facultatif de 1 000 caractères, contrat verrouillé et index unique contre le double envoi ; carte de C-Messages (dernière location clôturée non notée) et lien « ★ Donner mon avis » des locations passées (`/compte/locations/{ulid}/avis`) ; `App\Domain\Crm\ReviewBoard` et page « Avis clients » (hors menu, super admin et admin, ouverte depuis « Suivi clients » : moyenne entière au dixième, répartition, derniers avis) ; aucune recommandation créée (K-08). Tests : `tests/Feature/Client/ReviewsTest.php` (7), balayage des routes. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
| L15. Notifications au client | 3 | 2,5 | 33,5 | `ClientNotification` (classe commune des notifications au client : centre `database` toujours, push aux appareils du compte selon `CustomerPushPreferences`, textes `TEXTS` génériques, lien relatif) ; notifications existantes (réservation, rattachement, pièces, messages) passées dessus ; `RentalNoticeNotification` : rappel la veille du départ (réservation confirmée) et du retour (contrat en cours), facture disponible (`IssueInvoice`, avoirs exclus), caution restituée (`DepositDesk::refund`) ; cinq interrupteurs de C-Compte (activés par défaut ; les réponses de l'agence suivent toujours) ; `CustomerRentalNotices::remindTomorrow` lancée toutes les heures, à partir de `online.reminder_hour` (Q122), un rappel par document et par compte (`customer_reminders`), rien tant que l'espace est fermé ; abonnement de « Ce téléphone » (`/compte/notifications/appareil`, services de push contrôlés par `PushEndpoints`, un appareil n'a qu'un destinataire), service worker de l'espace client sans aucun cache (`/sw.js`), manifeste (push sur iPhone après ajout à l'écran d'accueil) ; centre de notifications `/compte/notifications` (50 dernières, marquées lues à l'affichage). Tests : `tests/Feature/Client/CustomerNotificationsTest.php` (9, push simulé et chiffré), facture et caution dans `BillingDocumentsTest` et `DepositTest`, `Arch/PushTextTest.php` étendu. Écarts : `docs/espace_client/contenus_et_ecarts.md` §2 |
