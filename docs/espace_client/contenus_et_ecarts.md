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
| C-Devis | Bloc « Démonstration · confirmation selon le paramètre » | Absent | `CLAUDE.md` ; fiche C-Devis |
| C-Devis | Issue « Contact agence » | Écran identique pour toute cause de refus (vigilance, liste noire, compte non complet), sans motif | D115 |
| C-Compte, données personnelles | « Télécharger mes données (lien envoyé par e-mail) » | Téléchargement direct après nouvelle saisie du mot de passe | D119 |
| Pages agences (avenant) | — | Lien vers l'itinéraire et plan statique ; aucune carte d'un service étranger intégrée | D123 |
| Prix affichés | HT, comme au comptoir (proposition P4) | HT, avec le total TTC du devis calculé par le service de tarification | P4, RG-18 |
