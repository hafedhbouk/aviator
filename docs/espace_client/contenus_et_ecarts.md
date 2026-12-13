# Espace client — contenus et écarts aux maquettes

Phase 11, lot L0. Pour : le développement des lots L1 à L20 et la relecture du responsable technique.

## 1. Contenus des pages

Chaque contenu a une source dans l'application ou un porteur chez Aviator. En attendant la réponse, la valeur provisoire s'affiche, **marquée « à remplacer »** dans le back-office (jamais à l'écran du client). Aucune donnée réelle n'est inventée.

| Page | Contenu | Source ou porteur | Valeur provisoire |
| --- | --- | --- | --- |
| Toutes | Logo, couleurs | Q6, direction ; tokens `resources/css/aviator-theme.css` | « Aviator » en texte, tokens actuels (`marine`, `cuivre`) |
| C-Accueil | Bandeau, accroche | Maquette C-Accueil | Textes de la maquette : « Votre voiture de location, réservée en 2 minutes », « Aucun paiement en ligne : vous réglez à l'agence, au départ » |
| C-Accueil, C-Resultats | Agences proposées | Paramétrage (agences actives) | — |
| C-Accueil, C-Resultats | Photo, équipements, exemples de modèles par catégorie | Q116, saisis par l'admin du siège (D121) | Visuel neutre de la catégorie (`VehicleIllustration`) ; aucun équipement affiché tant qu'il n'est pas saisi |
| C-Accueil, C-Resultats, C-Devis | Prix « à partir de », devis | Grilles et options du paramétrage, par le service de tarification (RG-18) | — |
| C-Devis | Caution demandée | Catégorie (`deposit_amount`) | — |
| C-Devis | Conditions d'annulation | Réglage `online.change_deadline_hours` (Q22) | 48 h avant le départ |
| C-Connexion | Conditions de réservation en ligne, politique de confidentialité | Q23, conseil juridique | Premier jet rédigé d'après le fonctionnement réel ; **non publié** (`online.public_texts_published = false`) : la création de compte est fermée tant que Q23 n'est pas répondue |
| Pied de page | Agences et horaires | Paramétrage (A-02) | — |
| Pied de page | Contact | Fiche société (A-01), téléphone de chaque agence | — |
| Mentions légales | Raison sociale, matricule fiscal, adresse, hébergeur | Fiche société (A-01) ; Oxahost | — |
| C-Locations, C-Factures | Contrat, état des lieux, factures, reçus | PDF existants du lot 1 | — |

Site public (avenant, D122, si accepté) : contenus de Q119 ; valeurs provisoires tirées du cahier des charges, marquées « à remplacer ».

## 2. Écarts aux maquettes, décidés par le plan

La maquette reste la référence de la disposition. Ces points changent son comportement ou son texte :

| Écran | Maquette | Ce qui sera fait | Décision |
| --- | --- | --- | --- |
| C-Connexion, étape 3 | « Une fiche client correspond. L'agence vérifie qu'il s'agit bien de vous… » | Même message, qu'une fiche existe ou non : « Si une fiche correspond, l'agence vérifie qu'il s'agit bien de vous avant de rattacher vos locations » | D112 |
| C-Connexion, erreurs | « e-mail déjà utilisé » | Aucun message qui révèle qu'un compte existe : un e-mail déjà inscrit reçoit un message à son adresse (« vous avez déjà un compte »), l'écran affiche la même suite que pour une inscription nouvelle | D112 (même principe) |
| C-Connexion, inscription par téléphone | Numéro « confirmé par l'agence au premier passage » (proposition P3) | Le compte peut réserver, mais la réservation reste « En attente » jusqu'à ce passage | D113, Q117 |
| C-Connexion, inscription par téléphone (lot L2) | — | Un numéro déjà inscrit est accepté sans le dire (aucun SMS pour le vérifier) : plusieurs comptes peuvent porter le même numéro, chacun avec son mot de passe ; la connexion par téléphone essaie le mot de passe sur chaque compte du numéro | D112, D113 |
| C-Connexion, étape 2 (lot L2) | Six cases d'un chiffre | Un seul champ de 6 chiffres (`autocomplete="one-time-code"`) : saisie et collage du code reçu, lecteur d'écran | Accessibilité ; même disposition |
| C-Connexion, étape 1 (lot L2) | Liens vers les conditions et la politique de confidentialité | Texte sans lien tant que Q23 est ouverte ; la création de compte reste fermée (`online.public_texts_published = false`) | Q23, D121 |
| C-Connexion, mot de passe oublié (lot L2) | — | Code à 6 chiffres par e-mail, même message que l'adresse soit inscrite ou non ; un compte inscrit par téléphone seul s'adresse à l'agence (aucun SMS) | D112, D113 |
| C-Accueil | Interrupteur « Retour dans une autre agence » | Absent tant que Q3 n'est pas répondue (retour à l'agence de départ) | Q3, `docs/ui/90-decisions-ouvertes.md` |
| C-Accueil (lot L6) | Carte de recherche complète : agence, dates, « Voir les véhicules disponibles » | Agence de départ seule (boutons radio, rechargement au changement ; bouton « Afficher les catégories » sans JavaScript) ; dates et recherche au lot L7 | Plan, lots L6 et L7 |
| C-Accueil (lot L6) | Catégories de l'agence (liste de la maquette) | Catégorie active, avec au moins un véhicule localisé dans l'agence et encore au parc (même loué ou en maintenance), **et** un prix dans les grilles ; une catégorie sans grille ne se réserve pas en ligne : elle est absente. Agence absente ou inconnue de l'adresse : la première agence active par nom | L-06, RG-18 |
| C-Accueil (lot L6) | « à partir de 95,000 DT / jour » | Plus bas prix journalier HT des grilles actives encore valides, saisons à venir comprises, toutes tranches de durée ; la grille de l'agence prime sur la grille commune pour chaque saison (`App\Domain\Pricing\StartingPrice`) | L-06, RG-18, Q10 |
| C-Accueil (lot L6) | Carte de catégorie cliquable | Carte non cliquable jusqu'au lot L7 (recherche par dates) | Plan, lot L7 |
| C-Accueil (lot L6) | Villes en sur-titre et en pied de page | Villes des agences actives (paramétrage), plus de liste écrite dans la vue | §1, agences proposées |
| Catégories, back-office (lot L6) | — | Photo PNG, JPEG ou WebP de 2 Mo au plus, servie par la route des fichiers publics depuis le disque privé (D21), sans recompression ; au plus 8 équipements de 40 caractères | D118 (principe), D121 |
| C-Accueil (lot L7) | Départ et retour côte à côte, date en gras et heure dessous | Champs date et heure natifs du téléphone (`datetime-local`, pas de 15 min), l'un sous l'autre sur smartphone, côte à côte dès 640 px ; dates proposées : demain 10:00 pour 3 jours | Lisibilité à 390 px |
| C-Resultats (lot L7) | Tri « Prix · Populaires », étiquette « La plus demandée » | Tri par total HT seulement ; ni tri « Populaires » ni étiquette, faute de règle de popularité (aucune définie dans le cahier) | Signaler plutôt que deviner |
| C-Resultats (lot L7) | « 95,000 DT / jour » | Prix journalier affiché seulement s'il est le même chaque jour de la période (période à cheval sur deux saisons : total seul) | RG-18 |
| C-Resultats (lot L7) | — | Catégorie proposée si sa capacité restante est d'au moins un véhicule, avec le décompte du comptoir (véhicules disponibles moins réservations sans véhicule qui chevauchent, en attente comprises) ; décompte indicatif, sans verrou : le contrôle qui fait foi est celui de la réservation (lot L8, scénario 17) | RG-02, RG-18, RG-21 |
| C-Devis (lot L7) | Interrupteurs d'options recalculés par Livewire | Formulaire GET renvoyé au changement (page rechargée, calcul serveur) ; sans JavaScript, bouton « Recalculer le devis » | RG-18 ; aucune règle dans la vue |
| C-Devis (lot L7) | « Taxes appliquées sur la facture selon la réglementation en vigueur » | Même phrase tant que les règles fiscales ne sont pas validées ; sinon, net à payer du référentiel validé, repris dans « Réserver · … à régler en agence » | `docs/reference/regles_fiscales_validees/`, P4 |
| C-Devis (lot L7) | « Annulation : [conditions à définir · Q22] » | « Modification et annulation : en ligne jusqu'à 48 h avant le départ. Au-delà du délai, votre demande est transmise à l'agence. » (réglage `online.change_deadline_hours`) | D116, Q22 |
| C-Devis (lot L7) | « Réserver » | Visiteur : connexion puis retour au même devis, options comprises ; client connecté : bouton inactif jusqu'au lot L8 | Plan, lots L7 et L8 |
| C-Devis (lot L8) | « Réserver » | Client connecté : réservation au nom du compte ; un compte sans fiche crée une fiche « à compléter » (agence de départ comme origine), sa réservation reste « En attente » jusqu'à ce que l'agence complète la fiche et confirme | D125 |
| C-Devis (lot L8) | Issue « Confirmée » | Seulement si `online.auto_confirm` est actif, l'e-mail du compte vérifié et la fiche complète ; sinon « Demande envoyée à l'agence », avec l'heure d'expiration (réglage `online.pending_expiry_hours`, au plus tard l'heure du départ) | D113, D114, D125 |
| C-Devis (lot L8) | Issue « Contact agence » | Pour la vigilance et la liste noire seulement (écran identique, sans motif, téléphone de l'agence) ; une fiche incomplète ne renvoie plus vers l'agence : la réservation reste « En attente » (D125) | D115, D125 |
| C-Devis (lot L8) | — | Catégorie prise entre le devis et la réservation : retour au devis avec « Cette catégorie vient d'être réservée… » ; le contrôle sous verrou est celui du comptoir (scénario 17) | RG-02, RG-21 |
| Page de résultat (lot L8) | « Voir mes locations » | Lien vers « Mon compte » jusqu'au lot L10 (Mes locations) ; page affichée une fois (relue en session), puis retour à l'accueil | Plan, lot L10 |
| Notifications au client (lot L8) | Push « Réservation confirmée » | Avis enregistré dans la base (reçue, confirmée, refusée, expirée), textes génériques ; push au client au lot L15 (`TODO(L-20)`) | D120, RG-20 |
| Back-office, fiche réservation (lot L8) | — | Demande en ligne en attente : « Confirmer la demande » (fiche complète exigée) et « Refuser » (motif obligatoire, non communiqué au client) ; l'action « Annuler » générique est masquée pour ces demandes | D114, D115 |
| C-Locations (lot L10) | Segmenté À venir · En cours · Passées | Onglets par lien (`?onglet=…`, page rechargée, sans JavaScript) ; ouvert sur « En cours », sinon « À venir », sinon « Passées » | Accessibilité ; aucune règle dans la vue |
| C-Locations (lot L10) | Location en cours : « Demander une prolongation » | Absent jusqu'au lot L11 | Plan, lot L11 |
| C-Locations (lot L10) | Pied de carte : quartier, horaires, boutons « Appeler » et « Itinéraire » | Agence de retour : adresse et bouton « Appeler » (si un téléphone est saisi) ; horaires et itinéraire au lot L16 (pages agences, aucun service étranger intégré) | D123, plan lot L16 |
| C-Locations (lot L10) | « Caution de 800,000 DT versée le 28/11 · voir le détail » | Montant et date de la caution ; lien vers le détail au lot L12 | Plan, lot L12 |
| C-Locations (lot L10) | Documents « Contrat de location », « État des lieux de départ » | Contrat dès le départ validé (pas au brouillon) ; état des lieux seulement une fois son exemplaire signé figé, jamais un brouillon (D43) ; aussi proposés sur les locations passées. Bouton propre à la carte (libellé sur deux lignes) : `x-av.doc-link` tronque le libellé à 390 px | L-14, D43 |
| C-Locations (lot L10) | À venir : liste de réservations | Catégorie « ou similaire », sans immatriculation (véhicule affecté au départ) ; échéance de la demande en attente ; modification et annulation au lot L9 | L-11, plan lot L9 |
| C-Locations (lot L10) | Passées : facture et son statut, « ★ Donner mon avis » ; « 4 locations plus anciennes, depuis 2024 » | Facture au lot L12, avis au lot L17 ; 20 dernières affichées, les plus anciennes comptées (« demandez-en le détail à l'agence ») ; brouillons du comptoir et contrats annulés au brouillon non affichés | Plan, lots L12 et L17 |
| Page de résultat (lot L10) | « Voir mes locations » | Lien vers « Mes locations » (remplace « Mon compte » du lot L8) | Plan, lot L10 |
| C-Locations, prolongation (lot L11) | Panneau du bas, cartes radio de dates, contrôle de la date choisie | Page « Prolonger ma location » (lien de retour vers « Mes locations ») ; dates proposées : retour actuel + 1, 2, 3 ou 7 jours, même heure ; disponibilité de **chaque** date affichée (● disponible, ■ indisponible) ; une date indisponible ne se choisit pas ; aucune date disponible : envoi impossible, message pour contacter l'agence ; retour prévu dépassé : ni bouton ni date, « rapportez le véhicule ou appelez l'agence » | L-15, D116 ; sans JavaScript |
| C-Locations, prolongation (lot L11) | « ◷ Prolongation jusqu'au … demandée · l'agence vous répond par notification » | Repris sur la carte de la location tant que l'agence n'a pas décidé (badge « ◷ Demandée », ton info : le ton violet est réservé aux demandes au super admin) ; une seule demande ouverte par location | 01-fondations (tons) |
| C-Locations, prolongation (lot L11) | — | Décision de l'agence par l'action de prolongation du comptoir, sans remise ; refus avec motif non communiqué au client (« L'agence n'a pas pu accepter votre demande… ») ; avis au client dans la base jusqu'au lot L15 | D116, D120 |
| C-Factures (lot L12) | Statut « ● Payée » / « à payer » | Statut de paiement du back-office : « ● Payée », « ◐ Partiellement payée », « ▲ Non payée » ; avoir : « Avoir » ; facture annulée par un avoir total : « Avoir total » | Libellés uniques (enums) |
| C-Factures (lot L12) | Factures du client | Factures dont la fiche du compte est le client facturé ; une facture adressée à une société pour la location d'un de ses conducteurs n'apparaît pas au conducteur | RG-19 |
| C-Factures (lot L12) | Chronologie « versée, location en cours, restitution du chèque » | Lue dans les mouvements de la caution : versée, location en cours (ou véhicule rendu), chaque retenue (montant, motif) et chaque restitution, puis le reste à restituer ; « Restituée en totalité · aucune retenue » si tout est rendu | RG-08, L-17 |
| C-Factures (lot L12) | Texte « En cas de retenue, le montant, le motif et le justificatif s'affichent ici (L-17) » | Retenue affichée sous la chronologie (montant, date, motif, « Voir le justificatif » s'il existe) ; texte d'aide conservé, sans la référence L-17 | L-17 |
| C-Factures (lot L12) | — | Lien « Reçu de caution (PDF) » sur chaque caution (reçu `CAU-` du comptoir) | F-03, scénario 18 |
| C-Locations (lot L12) | « voir le détail » de la caution | Lien vers la caution dans « Factures et cautions » | Plan, lot L12 |
| C-Connexion, étape 3 (lot L3) | « Passer cette étape » vers C-Locations | Étape 3 ouverte après l'inscription (e-mail vérifié, ou inscription par téléphone) sauf retour à un devis, et depuis « Mon compte » (`/compte/rattachement`) ; « Passer cette étape » et « Accéder à mon espace » mènent à « Mon compte » | Plan, lot L3 |
| C-Connexion, étape 3 (lot L3) | Une fiche trouvée, ou rien | Compte « En vérification » qu'une fiche corresponde ou non, avis à l'agence de la fiche seulement s'il y en a une ; une seule demande à la fois, aucun nouvel essai tant qu'elle est en vérification (pas de série d'essais) ; sans fiche correspondante, la demande reste « En vérification » et la fiche est créée à la première réservation (D125) | D112 |
| C-Connexion, étape 3 (lot L3) | — | Refus de l'agence : « L'agence n'a pas pu rattacher votre compte », nouvel essai possible ; motif gardé au back-office ; fiche anonymisée ou déjà rattachée à un autre compte : aucune correspondance | D112 |
| Back-office (lot L3) | Aucun écran de validation dans les maquettes | Page « Rattachements en ligne » hors menu (`docs/ui/03-navigation.md` §2 inchangé), ouverte depuis la carte d'« Aujourd'hui » et la notification ; demandes de l'agence de la fiche seulement ; validation refusée si le compte a été relié entre-temps à une fiche créée par une réservation en ligne : rien n'est fusionné | Plan, lot L3 |
| C-Compte (lot L4) | Notifications : cinq interrupteurs et « Offres et messages commerciaux » | Seul le consentement commercial (K-07) est réglable ; les cinq notifications arrivent avec le lot L15 (L-20) | Plan, lots L4 et L15 |
| C-Compte (lot L4) | « Mes documents », « Mes données personnelles » | Absents jusqu'aux lots L5 (L-04) et L17 (L-05) | Plan |
| C-Compte (lot L4) | Conducteur « Permis ◷ en vérification » | « Permis valable jusqu'au … · vérifié par l'agence au départ » : les contrôles propres à la catégorie et aux dates, et la liste noire, sont refaits par l'agence à l'ajout au contrat, sans rien dire au client ; conducteur cité dans un contrat : « à modifier à l'agence » | D-03, Q48, RG-15 |
| C-Compte (lot L4) | Coordonnées « Modifier » | Téléphone, adresse et ville de la fiche ; l'e-mail, identifiant de connexion vérifié, ne change pas en ligne ; compte sans fiche : coordonnées du compte en lecture seule, ni conducteur ni consentement (la fiche naît à la première réservation, D125, ou au rattachement, L-02) | D110, D125 |
| C-Devis | Bloc « Démonstration · confirmation selon le paramètre » | Absent | `CLAUDE.md` ; fiche C-Devis |
| C-Devis | Issue « Contact agence » | Écran identique pour toute cause de refus (vigilance, liste noire, compte non complet), sans motif | D115 |
| C-Compte, données personnelles | « Télécharger mes données (lien envoyé par e-mail) » | Téléchargement direct après nouvelle saisie du mot de passe | D119 |
| Pages agences (avenant) | — | Lien vers l'itinéraire et plan statique ; aucune carte d'un service étranger intégrée | D123 |
| Prix affichés | HT, comme au comptoir (proposition P4) | HT, avec le total TTC du devis calculé par le service de tarification | P4, RG-18 |
