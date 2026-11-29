# Écrans · Espace client en ligne (module L, lot 2)

Pages Laravel **Blade + Livewire + Tailwind**, séparées du back-office, garde d'authentification `customer` (2, 6.2). **Mobile first** (référence 390 px). **Aucun paiement en ligne** : tout se règle à l'agence (L-09, L-10). La disponibilité et les prix passent par **les mêmes services que le comptoir** (RG-18) ; un client ne voit que ses propres données (RG-19) ; il ne voit jamais les recommandations ni la liste noire (L-12). Interface en français ; anglais et arabe selon **Q5** (L-24).

Coque : voir 03-navigation, section 5. Fond `bg-client`, cartes `rounded-xl`, boutons `rounded-lg` 48 à 54 px. Le cuivre apparaît davantage qu'au back-office (filet d'en-tête, avatar, étiquettes, encarts de marque), jamais en texte sur blanc.

---

## C-Accueil · Accueil et recherche (public)

| | |
| --- | --- |
| Maquette | `C-Accueil` · 390 px · capture : [C-Accueil.png](../captures/C-Accueil.png) |
| Profil | Visiteur et client |
| Route | `/` · Livewire `Client\SearchForm` |
| Exigences | L-06, L-07, L-23 |

**Structure.** En-tête public (logo, « Se connecter ») ; **bandeau** `marine` : sur-titre cuivre « DJERBA · SFAX · SOUSSE · TUNIS », H1 « Votre voiture de location, réservée en 2 minutes », phrase « Aucun paiement en ligne : vous réglez à l'agence, au départ » ; **carte de recherche** en chevauchement (`shadow-lg`) : agence de départ (4 boutons radio), interrupteur « Retour dans une autre agence » (affiche l'agence de retour, **dépend de Q3**), départ et retour (date + heure, 56 px), « Voir les véhicules disponibles » ; **Nos catégories à <agence>** : carrousel horizontal de `client.category-card` (image 16:10, nom, exemples « ou similaire », équipements, « à partir de 95,000 DT / jour »), mention « Prix indicatifs hors taxes en basse saison » ; **Comment ça marche** (3 étapes numérotées en cuivre) ; pied de page public.

**Règles.** Les catégories affichées dépendent de l'agence choisie (L-06). Prix « à partir de » lus dans la grille (A-04).

**États.** Chargement des catégories : squelettes de cartes. Dates invalides (retour avant départ, durée minimale A-06) : erreur sous les champs.

**Responsive.** Ordinateur : bandeau pleine largeur, carte de recherche en ligne horizontale, catégories en grille de 4.

**Dépendances.** C-Resultats, C-Connexion, pages publiques (conditions, confidentialité, agences, contact).

---

## C-Resultats · Catégories disponibles (public)

| | |
| --- | --- |
| Maquette | `C-Resultats` · 390 px · capture : [C-Resultats.png](../captures/C-Resultats.png) |
| Route | `/vehicules?agence=…&depart=…&retour=…` |
| Exigences | L-07, L-08, RG-18 |

**Structure.** En-tête avec « ‹ Recherche » ; résumé de la recherche cliquable (« Sousse → Sousse · sam. 12/12 10:00 → mar. 15/12 10:00 · 3 jours », « Modifier ») ; H1 « 3 catégories disponibles » + tri segmenté (Prix · Populaires) ; `client.result-card` par catégorie : image, étiquette cuivre « La plus demandée » éventuelle, nom, prix par jour, exemples, équipements en tags, **total HT de la période**, caution, « Choisir » ; mention « Le véhicule exact est attribué par l'agence dans la catégorie choisie. Les catégories indisponibles à ces dates ne sont pas affichées (L-07). »

**États.** Aucune catégorie disponible : `no-result` « Aucun véhicule disponible à ces dates à Sousse » + « Modifier la recherche » et suggestion d'une autre agence.

**Dépendances.** C-Devis.

---

## C-Devis · Devis et réservation sans paiement

| | |
| --- | --- |
| Maquette | `C-Devis` · 390 px (client connecté) · capture : [C-Devis.png](../captures/C-Devis.png) |
| Route | `/devis` · Livewire `Client\QuoteForm` |
| Exigences | L-08, L-09, L-11, L-12, A-05, RG-18, RG-21, Q14, Q22 |

**Structure (formulaire).** En-tête « ‹ Résultats », sans onglets. Carte de rappel (image, catégorie, agence, dates, exemples) ; **Options** : interrupteurs (Conducteur additionnel 20,000 DT HT forfait, Siège enfant 5,000 DT HT / jour, GPS 4,000 DT HT / jour, Franchise réduite 12,000 DT HT / jour : **prix lus dans A-05**) ; **Votre devis** : lignes (location, options), Total location HT, phrase sur les taxes, **caution demandée au départ** (Q14), **conditions d'annulation [à définir · Q22]** ; encart cuivre « ◆ Rien à payer maintenant. Vous réglez la location et la caution à l'agence de Sousse, au départ. Apportez votre permis et votre pièce d'identité. » ; barre collée « Réserver · 285,000 DT à régler en agence » + « Réservation au nom de … ».

Si le visiteur n'est pas connecté, « Réserver » ouvre C-Connexion puis revient au devis sans perte.

**Issues de la réservation (`client.booking-result`).**

| Issue | Quand | Affichage |
| --- | --- | --- |
| Confirmée | Paramètre « confirmation immédiate » (L-09) | ✓ `success` « Réservation confirmée » + récapitulatif (n°, catégorie, agence, dates, à régler en agence, caution) + « Voir mes locations » |
| En attente | Paramètre « validation par l'agence » (L-09) | ◷ `info` « Demande envoyée à l'agence · vous recevrez une notification dès sa réponse » ; expiration paramétrée (RG-21) |
| Contact agence | Client en vigilance ou sur liste noire (L-12) | ☏ `neutral` « Contactez l'agence pour finaliser · Nous ne pouvons pas finaliser cette réservation en ligne. L'agence de Sousse vous aide par téléphone ou au comptoir… » ; **aucun motif, aucun mot comme « vigilance »** ; bouton « Appeler l'agence » |

Le bloc « Démonstration · confirmation selon le paramètre (Q22) » de la maquette **n'existe pas en production**.

**États.** Prix recalculé par le serveur à chaque option (Livewire) ; conflit de disponibilité au moment de réserver : « Cette catégorie vient d'être réservée · Voir les autres catégories ».

**Dépendances.** C-Resultats, C-Connexion, C-Locations.

---

## C-Connexion · Création de compte et rattachement

| | |
| --- | --- |
| Maquette | `C-Connexion` · 390 px (3 étapes) · capture : [C-Connexion.png](../captures/C-Connexion.png) |
| Route | `/inscription`, `/connexion`, `/mot-de-passe-oublie` |
| Exigences | L-01, L-02, L-03, 6.2 (anti-robots, limitation des tentatives) |

**Étapes.** Barre de 3 segments.

1. **Créer mon compte** : segmenté E-mail · Téléphone ; Nom et prénom, adresse e-mail (ou téléphone), mot de passe (« Afficher », règle « 10 caractères ou plus »), case « J'accepte les conditions de réservation en ligne et la politique de confidentialité » (liens, **Q23**) ; « Créer mon compte » ; « Déjà un compte ? Se connecter · Mot de passe oublié ».
2. **Vérifiez votre e-mail** : code à 6 chiffres (6 cases), validité 15 min, « Vérifier », « Renvoyer le code ». **Inscription par téléphone** : Aviator n'envoie pas de SMS, le numéro ne peut pas être vérifié par code ; l'écran propose d'ajouter une adresse e-mail, sinon le numéro est confirmé par l'agence au premier passage (**proposition P3, à valider**).
3. **Déjà client d'une agence ?** (facultatif, L-02) : numéro de CIN, passeport ou permis ; « Retrouver mes locations » → « Une fiche client correspond. L'agence vérifie qu'il s'agit bien de vous… » ; « Passer cette étape » / « Accéder à mon espace ».

**États.** Erreurs : e-mail déjà utilisé, code erroné ou expiré, trop de tentatives (« Réessayez dans 15 minutes »).

**Dépendances.** C-Devis (retour), C-Locations.

---

## C-Locations · Mes locations

| | |
| --- | --- |
| Maquette | `C-Locations` · 390 px (onglet « En cours ») · capture : [C-Locations.png](../captures/C-Locations.png) |
| Route | `/compte/locations` |
| Exigences | L-13, L-14, L-15, L-19 |

**Structure.** H1 « Mes locations » ; segmenté À venir · En cours · Passées.

- **En cours** : `client.rental-card` : bandeau `marine` (vignette, « EN COURS · CT-00218 » en cuivre, modèle, immatriculation, agence) ; départ et retour prévu ; barre de progression ; « Retour dans 7 jours, à l'agence de Sousse » ; documents PDF « Contrat de location », « État des lieux de départ » (L-14) ; « Demander une prolongation » ; pied : agence, adresse, horaires, boutons ronds « Appeler » et « Itinéraire » ; lien vers la caution.
- **À venir** : liste ou `empty` « Aucune réservation à venir · Réserver un véhicule ». Modification et annulation selon les délais paramétrés ; au-delà, demande transmise à l'agence (L-11).
- **Passées** : cartes (véhicule, contrat, dates, agence, facture et son statut, « ★ Donner mon avis » si pas encore noté).

**Prolongation (L-15, panneau du bas).** Retour actuel ; choix de la nouvelle date (cartes radio) ; contrôle de disponibilité serveur immédiat : ● disponible (« Le complément est calculé par l'agence selon les tarifs et se règle en agence au retour ») ou ■ indisponible (« Le véhicule est déjà réservé à cette date… ») ; « Envoyer la demande » (désactivé si indisponible) ; après envoi : « ◷ Prolongation jusqu'au … demandée · l'agence vous répond par notification ».

**Dépendances.** C-Factures, C-Messages, C-Accueil.

---

## C-Factures · Factures et cautions

| | |
| --- | --- |
| Maquette | `C-Factures` · 390 px · capture : [C-Factures.png](../captures/C-Factures.png) |
| Route | `/compte/factures` |
| Exigences | L-16, L-17 |

**Structure.** **Mes cautions** : carte par caution (montant, mode, contrat, véhicule, badge : ◆ Reçue, ● Restituée…) avec `client.deposit-timeline` (versée, location en cours, restitution) ; « En cas de retenue, le montant, le motif et le justificatif (photo, facture) s'affichent ici (L-17) ». **Mes factures** : carte par facture (n°, date, contrat, agence, statut « ● Payée » / « à payer », montant TTC, « PDF ↓ ») ; location en cours : « facture émise au retour ».

---

## C-Messages · Messages, réclamations et avis

| | |
| --- | --- |
| Maquette | `C-Messages` · 390 px · capture : [C-Messages.png](../captures/C-Messages.png) |
| Route | `/compte/messages` |
| Exigences | L-18, L-19, K-14, K-15 |

**Structure.** **Avis sur la dernière location** (bordure cuivre) : `client.star-rating` 5 × 48 px, commentaire facultatif, « Envoyer mon avis » → « ✓ Avis envoyé » ; « Votre avis aide Aviator à s'améliorer » (distinct des recommandations internes). **Mes demandes** + « + Nouveau message » : formulaire (type : Question · Réclamation · Modifier une réservation ; location concernée ; message ; « + Photo » ; « Envoyer ») ; fils en accordéon (type et contrat, statut ◌ Envoyée / ● Résolue, sujet, dernière réponse) avec `client.thread`.

Les messages alimentent le journal des interactions du CRM (L-18).

---

## C-Compte · Mon compte

| | |
| --- | --- |
| Maquette | `C-Compte` · 390 px · capture : [C-Compte.png](../captures/C-Compte.png) |
| Route | `/compte` |
| Exigences | L-03, L-04, L-05, L-20, K-07, loi 2004-63 |

**Structure.** En-tête de profil (avatar cuivre, nom, « Client depuis 2024 · 6 locations »). Sections en cartes :

1. **Coordonnées** (« Modifier ») : e-mail (« ✓ vérifié »), téléphone, adresse.
2. **Mes documents** (L-04) : permis, pièce d'identité, avec statut de vérification (● Vérifié · valable jusqu'en…, ▲ Expire le…, ◷ Envoyée · en vérification) et « Voir » / « Mettre à jour » (photo) ; « Vos pièces sont vérifiées par l'agence avant le départ. Elles ne sont visibles que par Aviator. »
3. **Conducteurs supplémentaires** : liste + « + Ajouter un conducteur ».
4. **Notifications et préférences** (L-20) : interrupteurs (confirmation de réservation, rappel la veille du départ, rappel de retour, facture disponible, restitution de caution) et **« Offres et messages commerciaux »** désactivé par défaut (consentement daté, K-07) ; « Notifications sur ce téléphone uniquement, jamais par SMS ».
5. **Mes données personnelles** (L-05) : « Télécharger mes données » (lien envoyé par e-mail), « Demander la suppression de mon compte » → confirmation `alertdialog` (accès fermé ; factures et contrats conservés pendant la durée légale ; demande traitée par l'agence).
6. Langue (Français), « Changer mon mot de passe », « Se déconnecter ».
