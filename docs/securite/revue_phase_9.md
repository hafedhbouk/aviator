# Revue de sécurité — phase 9 (D93)

Lot L17 de la phase 9, branche `phase/09-stats-mobile-securite`, décembre 2026. La grille est celle de la décision D93 : 14 thèmes.

## Lecture du document

- Chaque point donne un constat, sa preuve et la correction apportée.
- Une preuve est un test exécuté par `composer check` ou une commande dont le résultat est cité.
- Un test qui déclenche lui-même l'événement attendu ne compte pas comme preuve.
- Quand une correction est faite dans ce lot, son test a été lancé **sans la correction** : il échoue. Puis il a été lancé **avec** : il passe. Le document le signale « (échoue sans la correction) ».
- Une limite connue est écrite comme telle et n'est jamais présentée comme corrigée.

## Synthèse

| | |
| --- | --- |
| Corrections apportées | 4 : avatar chargé depuis un service étranger, politique de sécurité du contenu, cookie de session `Secure` en production, en-tête `X-Frame-Options` à `DENY` |
| Tests ajoutés | scénario 11 (parcours de toutes les routes et de tous les écrans), scénario 12 complété (dépenses, fiche de caution), CSRF, sorties non échappées, ressources tierces, en-têtes, cookie |
| Dépendances | `composer audit` : 7 avis sur Laravel et Guzzle publiés le 09/12/2026, corrigés par mise à jour (L16) ; `npm audit` : 0 vulnérabilité |
| Limites connues | scripts en ligne autorisés par la politique de sécurité du contenu (§10) ; les actions sur un enregistrement ne sont pas parcourues automatiquement (§3) |

## 1. Authentification et 2FA

| Constat | Preuve | Correction |
| --- | --- | --- |
| 2FA par application obligatoire pour le super admin et l'admin ; facultative pour l'utilisateur d'agence, sauf si le réglage l'impose (J-03, Q76) | `tests/Feature/Auth/PanelAccessTest.php` (« impose l'activation de la 2FA au super admin et à l'admin », « n'impose pas la 2FA à l'utilisateur d'agence ») ; `AccountSecurityTest.php` (« impose la 2FA aux utilisateurs d'agence quand le réglage est activé ») | — |
| Codes de récupération hachés. La 2FA ne se réinitialise que par la console : les sessions sont alors coupées et l'opération est journalisée | `AccountSecurityTest.php` (« stocke les codes de récupération hachés, jamais en clair », « réinitialise la 2FA, coupe les sessions et journalise ») | — |
| Composition des mots de passe (D19) : ni nom ni e-mail, par le profil comme par le lien de réinitialisation | `AuthenticationFlowsTest.php` | — |
| Compte désactivé ou sans profil refusé. La désactivation coupe les sessions et les jetons « se souvenir de moi » | `PanelAccessTest.php`, `AccountSecurityTest.php`, `tests/Feature/Admin/UsersAndAuditScreensTest.php` | — |
| Deux super admins au plus (compte de secours, Q2), créés par la console | `CreateSuperAdminCommandTest.php` | — |

## 2. Sessions et cookies

| Constat | Preuve | Correction |
| --- | --- | --- |
| Cookie de session `HttpOnly`, `SameSite=Lax`, durée 120 minutes, sessions en base | `tests/Feature/Infrastructure/HttpSecurityTest.php` (« marque le cookie de session Secure, HttpOnly et SameSite=Lax en production ») | — |
| Le marquage `Secure` dépendait de `SESSION_SECURE_COOKIE`, absente de `.env.example`, ou du schéma de la requête. Une requête arrivée en `http` derrière un proxy aurait reçu un cookie non sécurisé | même test : requête en `http` en production, cookie `Secure` exigé (échoue sans la correction) | `AppServiceProvider` force `session.secure` hors du poste et des tests, avec le schéma `https` |

## 3. Autorisations et portée par agence

| Constat | Preuve | Correction |
| --- | --- | --- |
| **Scénario 11, routes.** Toute route sans authentification figure dans une liste publique déclarée, avec sa raison : connexion, réinitialisation par lien signé, manifeste, service worker, page hors connexion, logo public, ressources de Livewire, `up`. Un visiteur non connecté est renvoyé vers la connexion sur chaque autre route en lecture, même avec un identifiant inventé | `tests/Feature/Rights/RouteSweepTest.php` (« ne laisse sans authentification que les routes publiques déclarées », « renvoie le visiteur non connecté vers la connexion sur chaque route protégée en lecture ») | — |
| **Scénario 11, écrans.** Chaque écran sans paramètre du back-office (68 routes) répond à chaque profil (super admin, admin, agent) le code de la table des droits. La table doit nommer tous les écrans : un écran ajouté sans être classé fait échouer le test | `RouteSweepTest.php` (« classe chaque écran… », « répond à chaque profil… ») | — |
| **Scénario 12.** Réservations, contrats, factures, avoirs, encaissements, caisses et cautions de Sousse : refus à l'agent de Sfax par l'écran, la policy, l'action de domaine et la requête Livewire appelée directement | `tests/Feature/Rights/Phase4AccessMatrixTest.php` (réservations), `Phase5AccessMatrixTest.php` (contrats), `Phase6AccessMatrixTest.php` (documents de facturation) | Fiche de la caution ajoutée à la matrice de la phase 6 (adresse et composant) |
| **Scénario 12, dépenses.** Elles sont réservées au siège. L'agent de Sfax est refusé par la policy, l'action de domaine (annulation, saisie) et l'écran, adresse comme composant. Une requête Livewire rejouée (composant ouvert par l'admin, appelé par l'agent) n'annule rien ; un témoin prouve que le même appel, fait par l'admin, annule bien | `tests/Feature/Rights/CrossAgencyExpensesTest.php` | — |
| **Limite.** Les actions sur un enregistrement (fiche, modification, boutons d'action) ne sont pas parcourues automatiquement : il faudrait un enregistrement de chaque type dans chaque état. Elles restent couvertes par les matrices des phases 4 à 7 et par le scénario 12 | — | — |

## 4. RG-14 et fuites indirectes

| Constat | Preuve | Correction |
| --- | --- | --- |
| Carnet d'adresses et export du fichier clients réservés au super admin ; les refus sont journalisés | `tests/Feature/Privacy/CustomerDataAccessTest.php`, `tests/Feature/Rights/Phase7AccessMatrixTest.php` | — |
| Recherche globale fermée sur toutes les ressources, aucun sélecteur de clients alimenté par la base. Chaque téléchargement est relu : liste exacte des fichiers qui servent un fichier, y compris l'export du journal d'audit (L16), qui ne contient aucune donnée de fiche client | `tests/Feature/Crm/CustomerLeakAuditTest.php` | — |
| Recherche de clients limitée par heure. Le super admin est prévenu une seule fois, sans donnée client | `tests/Feature/Crm/CounterCustomerTest.php` (« refuse la 31e recherche de l'heure… ») | — |
| Texte des push générique : ni nom, ni montant, ni immatriculation | `tests/Arch/PushTextTest.php` | — |

## 5. Injection et SQL brut

| Constat | Preuve | Correction |
| --- | --- | --- |
| Aucun SQL brut hors de `App\Domain\Statistics`, qui applique la portée explicitement, et de `EnvironmentProbe` (variables techniques de MariaDB). Les valeurs sont toujours liées, jamais concaténées | `tests/Arch/DatabaseAccessTest.php` | — |
| Avis de sécurité sur `whereRelation()` à deux arguments (laravel/framework < 13.46.0) | `composer audit` | Mise à jour vers 13.46.0 (§13) |

## 6. Injection de scripts (vues Blade, notifications)

| Constat | Preuve | Correction |
| --- | --- | --- |
| Quatre sorties Blade non échappées (`{!! !!}`), toutes relues : mentions légales passées par `e()` puis `nl2br`, variables CSS du fichier de tokens, liste du service worker encodée avec `JSON_HEX_TAG`. Toute nouvelle sortie fait échouer le test | `tests/Arch/RawOutputTest.php` (« n'a de sortie Blade non échappée que celles relues ») | Test ajouté |
| HTML construit en PHP (`HtmlString`, colonnes `->html()`) dans 11 fichiers relus. Les données saisies passent par `e()`, par `{{ }}` de Blade ou par le composant `x-av.badge`. Toute nouvelle source fait échouer le test | `RawOutputTest.php` (« ne produit du HTML non échappé que dans les fichiers relus ») | Test ajouté |
| Les notifications n'affichent que des textes fixes et des liens de l'application | `tests/Arch/PushTextTest.php` | — |

## 7. Protection contre la falsification de requêtes (CSRF)

| Constat | Preuve | Correction |
| --- | --- | --- |
| Chaque route d'écriture passe par `PreventRequestForgery` : déconnexion, abonnement push et essai, requêtes et dépôts de Livewire. Aucune adresse n'est exemptée. Les modes « même site » et « origine seule » restent désactivés | `tests/Feature/Infrastructure/CsrfTest.php` | Test ajouté |
| Laravel saute la vérification pendant les tests. Le test retire ce raccourci : une requête sans jeton est refusée, et la même requête avec le jeton de session passe (témoin) | `CsrfTest.php` (« refuse une requête d'écriture sans jeton ») | — |

## 8. Fichiers déposés

| Constat | Preuve | Correction |
| --- | --- | --- |
| Type vérifié sur le contenu, nom aléatoire ; seul un chemin du dossier de dépôt est accepté | `tests/Feature/Fleet/VehicleDocumentFileTest.php` (« refuse un fichier dont le contenu ne correspond pas à un type accepté », « refuse un chemin qui ne vient pas du dossier de dépôt ») | — |
| Dépôt temporaire de Livewire : lien signé, 60 dépôts par minute au plus | `RouteSweepTest.php` (liste publique) | — |

## 9. Fichiers privés et liens signés

| Constat | Preuve | Correction |
| --- | --- | --- |
| Disque privé hors du dossier public ; aucune route `storage/{path}` ; aucun lien symbolique | `tests/Feature/Infrastructure/HttpSecurityTest.php`, `tests/Feature/Setup/PublicFileRouteTest.php` | — |
| Pièce d'un véhicule d'une autre agence : réponse 404, sans révéler que la pièce existe. Fichier servi en téléchargement, sans cache ni interprétation du type | `VehicleDocumentFileTest.php` | — |
| Exports comptables par lien signé ; chaque téléchargement est journalisé | `tests/Feature/AccountingExport` | — |

## 10. En-têtes et HTTPS

| Constat | Preuve | Correction |
| --- | --- | --- |
| Aucune politique de sécurité du contenu (CSP) n'était envoyée | `HttpSecurityTest.php` (« envoie une politique de sécurité du contenu limitée à l'application ») | Ajout de la politique : `default-src 'self'`, `object-src 'none'`, `base-uri 'self'`, `form-action 'self'`, `frame-ancestors 'none'`, `frame-src 'none'`, images `'self' data: blob:`, aucune origine étrangère |
| Les fichiers servis (pièces privées, logo) portent leur propre politique, plus stricte (`sandbox`, aucun script). Elle est conservée : la politique générale ne remplace jamais une politique déjà posée. Écart trouvé par le contrôle complet pendant ce lot et corrigé avant le commit | `tests/Feature/Fleet/VehicleDocumentFileTest.php` (« affiche une image à l'agent… » : `sandbox` exigé), `HttpSecurityTest.php` (« garde la politique plus stricte d'un fichier servi ») | `SecurityHeaders` ne pose sa politique que si la réponse n'en a pas |
| `X-Frame-Options` valait `SAMEORIGIN` ; aucune page n'est affichée dans un cadre | `HttpSecurityTest.php` | `DENY` |
| L'appareil photo était autorisé sur tout le site | `HttpSecurityTest.php` (« n'ouvre l'appareil photo qu'à l'écran des états des lieux ») | `camera=(self)` sur l'écran des états des lieux seulement, `camera=()` ailleurs |
| HSTS hors du poste local ; adresses en `https` en production | `HttpSecurityTest.php` | — |
| Vérification au navigateur, sur le site local avec les ressources compilées comme en production (super admin) : 13 écrans, dont le tableau de bord, Aujourd'hui, le planning, la nouvelle réservation, un contrat et son état des lieux, les statistiques, le journal d'audit, les utilisateurs, les factures, les réglages, le profil et la recherche de clients. Résultat : aucune violation de la politique, aucune erreur dans la console ; Alpine actif (aucun `x-cloak` restant, menu de l'utilisateur ouvert au clic) ; requête Livewire aboutie (filtre « Sécurité » du journal, réponse 200) | parcours du lot L17, sans test automatique | — |
| **Limite connue.** Les scripts gardent `'unsafe-inline'` et `'unsafe-eval'`, exigés par Livewire et Alpine dans Filament. La politique n'empêche donc pas un script injecté de s'exécuter. La protection repose sur l'échappement des vues (§6) | — | — |

## 11. Limitation des tentatives

| Constat | Preuve | Correction |
| --- | --- | --- |
| Connexions bloquées après 6 tentatives ; le blocage est journalisé sans le mot de passe essayé | `AuthenticationFlowsTest.php` (« journalise un blocage après 6 vraies tentatives… ») | — |
| Recherches de clients limitées par heure (RG-14) | `CounterCustomerTest.php` | — |
| Dépôts temporaires limités à 60 par minute | `RouteSweepTest.php` (liste publique) | — |

## 12. Secrets et journaux

| Constat | Preuve | Correction |
| --- | --- | --- |
| `.env`, `.env.backup` et `.env.production` ignorés par Git ; seuls `.env.example` et `.env.testing.example` sont suivis, sans valeur secrète | `git ls-files` (L17) ; recherche dans les fichiers suivis d'une clé d'application, d'une clé privée ou d'une clé VAPID privée : aucun résultat | — |
| Chiffrés en base : secret 2FA, codes de récupération, numéros de pièce d'identité et de permis. Changement de clé outillé | `tests/Feature/Models/CustomerTest.php` (« stocke le numéro de pièce chiffré, jamais en clair »), `tests/Feature/Console/KeyRotationCommandsTest.php` (« couvre toutes les colonnes chiffrées des modèles »), `docs/gestion_des_cles.md` | — |
| Journal d'audit sans numéro de pièce, ni en clair ni chiffré ; journal en lecture seule ; purge selon les durées de conservation (D91) | `tests/Feature/Audit/AuditTrailTest.php`, `tests/Feature/Admin/LogPurgeAndStorageTest.php` | — |
| **Fuite trouvée par la revue.** L'avatar par défaut de Filament était une image demandée à `ui-avatars.com` avec les initiales de l'utilisateur : un service étranger, appelé à chaque page. Trouvée au navigateur grâce à la nouvelle politique de sécurité du contenu, qui bloquait l'image | `tests/Feature/Infrastructure/ThirdPartyResourcesTest.php` : avatar dessiné sur place ; aucune ressource d'un autre site sur trois écrans, pour le super admin et l'agent (échoue sans la correction) | `InitialsAvatarProvider` : initiales en SVG en ligne, aux couleurs des tokens |

## 13. Dépendances

| Constat | Preuve | Correction |
| --- | --- | --- |
| 7 avis publiés le 09/12/2026 : 6 sur `laravel/framework` 13.45.0 (en-tête `X-Forwarded-Prefix`, redirection ouverte, `whereRelation()`, mémoire de la validation), 1 sur `guzzlehttp/guzzle` 8.6.2. Ils faisaient échouer la CI du lot L15 | `composer audit`, exécuté par `composer check` en local comme en CI : « No security vulnerability advisories found » | Mise à jour vers `laravel/framework` 13.46.0, `guzzlehttp/guzzle` 8.7.0 et `guzzlehttp/psr7` 3.6.1 (commit `chore:` du lot L16) |
| Paquets JavaScript (compilation des ressources seulement, rien n'est installé sur le serveur) | `npm audit` le 10/12/2026 : « found 0 vulnerabilities », dépendances de développement comprises | `npm audit` ajouté à `composer check`, donc à la CI (accord du 10/12/2026) |

## 14. Service worker et push

| Constat | Preuve | Correction |
| --- | --- | --- |
| Abonnement accepté seulement vers les services de push des navigateurs courants ; refus journalisé | `tests/Feature/Mobile/PushSubscriptionTest.php` | — |
| Push chiffré et signé (VAPID), sans texte en clair ; texte générique | `PushSubscriptionTest.php`, `tests/Feature/Notifications/PushDeliveryTest.php`, `tests/Arch/PushTextTest.php` | — |
| Service worker servi par l'application sans cache, portée limitée à `/admin`. Il ne met en cache que la page hors connexion, une icône et les ressources statiques (`/build/`, `/fonts/`, `/images/`). Les pages viennent toujours du réseau, jamais d'une copie | `tests/Feature/Mobile/PwaTest.php` (« sert le service worker sans cache, autorisé sur tout le back-office ») ; `worker-src 'self'` (§10) | — |
