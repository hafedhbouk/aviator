# Revue de sécurité et d'accessibilité de l'espace client — phase 11

Lot L19, branche `phase/11-espace-client`, 16 décembre 2026. Elle complète `revue_phase_9.md` (back-office) et en garde les règles de lecture : une preuve est un test exécuté par `composer check` ou une mesure dont le résultat est cité ; « (échoue sans la correction) » signale un test lancé d'abord sans la correction.

## Synthèse

| | |
| --- | --- |
| Défauts de sécurité corrigés | 8 (§1 à §3), dont un sérieux : un tiers pouvait choisir d'avance le mot de passe du compte d'un client |
| Cloisonnement entre clients | Aucun défaut : 18 routes sur 18 répondent 404 à un autre client et à un compte non rattaché (§4) |
| Accessibilité | 5 défauts corrigés ; contrôle axe sans erreur sur toutes les pages parcourues (§5) |
| Reste à faire en recette (L20) | Vrais téléphones Android et iPhone, lecteur d'écran, réponse envoyée avant le courriel sur le mutualisé (§6) |

Tests : `tests/Feature/Client/ClientSecurityTest.php`, sauf mention contraire.

## 1. Comptes et sessions

| Constat | Correction | Preuve |
| --- | --- | --- |
| **Compte préparé par un tiers.** Un tiers inscrivait l'adresse d'un client avec son propre mot de passe. Quand le titulaire s'inscrivait à son tour et saisissait le code reçu, le mot de passe du tiers restait valable : il pouvait ensuite entrer dans le compte | Le compte confirmé prend le nom et le mot de passe saisis dans la session qui présente le code (`PendingRegistration`, mot de passe haché) | « ne laisse pas un tiers choisir d'avance le mot de passe… » (échoue sans la correction) |
| **Sessions ouvertes ailleurs.** Changer ou réinitialiser le mot de passe ne fermait pas les sessions déjà ouvertes sur un autre appareil | `ProtectCustomerSession` : la session porte une empreinte du mot de passe ; si elle ne correspond plus, la session est fermée | « ferme les sessions ouvertes ailleurs… », « garde ouverte la session qui change son mot de passe… » (échouent sans la correction) |
| **Courriels sans limite par destinataire.** La limite portait sur l'adresse IP seule : en changeant d'IP, on pouvait inonder une boîte et multiplier les essais de codes | 5 courriels par heure, par compte et par sorte (`aviator.client.emails_per_hour`), soit 25 essais de code par heure au plus. Au-delà, le dernier code envoyé reste valable et l'écran ne change pas | « limite par heure les codes… », « limite par heure les courriels… » (échouent sans la correction) |
| **Durée de réponse.** Le courriel partait avant la réponse, seulement si l'adresse était inscrite : la durée pouvait révéler l'existence d'un compte (D112) | Envoi après la réponse ; à l'inscription, mot de passe haché dans tous les cas | « envoie le courriel après la réponse… » |

## 2. Réponses du serveur

| Constat | Correction | Preuve |
| --- | --- | --- |
| **Cache.** Les pages d'un client connecté pouvaient être gardées par le navigateur et revues par « Retour » après la déconnexion | `Cache-Control: no-store, private` sur toutes ces pages | « interdit à tout cache… » (échoue sans la correction) ; au navigateur, « Retour » après déconnexion mène à la connexion |
| **Scripts en ligne.** L'espace client héritait de la politique du back-office (`unsafe-inline`, `unsafe-eval`), dont il n'a pas besoin | `script-src 'self'` sur l'espace client ; le back-office garde la sienne (limite de la phase 9) | « n'autorise aucun script en ligne… » (échoue sans la correction) ; aucune erreur de console au navigateur |
| **Back-office sur le domaine client.** `/admin/login` et les requêtes Livewire répondaient aussi sur le domaine public | `HideBackOfficeOnClientDomain` : 404 sur ce domaine | « ne sert pas le back-office… » (échoue sans la correction) |

## 3. Paramètres

| Constat | Correction | Preuve |
| --- | --- | --- |
| Un tableau envoyé à la place d'un texte (`?fil[]=x`) provoquait une erreur 500 sur 6 routes | `ScalarInput` : tableau inattendu retiré, comme un champ absent ; seuls `options` et `keys` en sont | « supporte un tableau à la place de chaque paramètre… » : toutes les routes, visiteur et client (échoue sans la correction) |

## 4. Parcours des routes

| Profil | Résultat | Preuve |
| --- | --- | --- |
| Visiteur | Routes publiques toutes déclarées avec leur raison ; les autres renvoient à la connexion client | `tests/Feature/Rights/RouteSweepTest.php` |
| Client d'un autre, compte non rattaché | 404 sur les 18 routes qui désignent un enregistrement (contrat, état des lieux, facture, reçu de caution, justificatif, pièce, conducteur, fil, réservation, prolongation, avis), en lecture comme en écriture ; aucune écriture n'a d'effet. Témoin : les lectures répondent 200 au titulaire | « répond 404 à un autre client… » |
| Route ajoutée plus tard | Une route qui désigne un enregistrement sans figurer dans la table fait échouer le test | « nomme chaque route… » |
| Utilisateur du back-office | Non reconnu dans l'espace client, ni l'inverse | `tests/Feature/Client/ClientAreaTest.php` |

## 5. Accessibilité

Mesures au navigateur (Chromium, axe-core 4.14.1, règles WCAG 2.2 A et AA et bonnes pratiques) sur 35 adresses, en visiteur et en client, puis sur l'écran de fin de réservation.

| Contrôle | Résultat |
| --- | --- |
| Contrôle axe | Aucune erreur après correction (deux avant : bande de catégories hors clavier, nom de l'avatar différent du texte affiché) |
| Largeurs 320, 360, 390, 412, 640 et 1 280 px | Aucun défilement horizontal (320 px équivaut à un affichage à 400 % sur un écran de 1 280 px) |
| Cibles tactiles | Au moins 44 px partout, interrupteurs compris (zone étendue) ; une trentaine de liens et boutons mesuraient de 16 à 40 px. Exception permise : deux liens dans le fil d'une phrase |
| Clavier | Parcours par Tab de quatre pages (accueil, compte, nouveau message, devis) : « Aller au contenu » en premier, focus toujours visible. Corrigé : bouton du calendrier des champs de date |
| Titres | Un `h1` par page. Corrigé : écran de fin de réservation et compte fermé |
| Parcours complet à 390 px | Recherche, devis, option au clavier, réservation, annulation, déconnexion : aucune erreur |

Garde-fou : `tests/Arch/ClientAccessibilityTest.php` (hauteur des liens et boutons, `h1` par page).

## 6. Limites connues et points à vérifier en recette

- **Téléphones réels et lecteur d'écran** : non essayés. Le parcours a été fait dans Chromium à la largeur d'un téléphone, pas dans Safari. À faire au lot L20 (Android, iPhone, VoiceOver ou NVDA).
- **Envoi après la réponse** : dépend du serveur web du mutualisé (PHP-FPM ou LiteSpeed). Sinon, le courriel part quand même, mais la durée de réponse reste visible. À mesurer au lot L20.
- **Verrouillage par identifiant** : 5 échecs bloquent la connexion 15 minutes, même si un tiers les provoque. Choix de D111 ; la réinitialisation par courriel lève le verrou.
- **Compte par téléphone** : numéro non vérifié (aucun SMS, D113) ; il ne donne accès à aucune fiche sans rattachement accepté par l'agence.
- **Styles en ligne** : toujours autorisés (deux grilles au nombre de colonnes calculé).
