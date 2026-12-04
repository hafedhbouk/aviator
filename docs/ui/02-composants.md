# 02 · Composants réutilisables

Tous les écrans sont assemblés à partir de ces composants. Rendu visuel : planches `captures/design-system/DS-Actions.png` (boutons, statuts, alertes, messages), `DS-Formulaires.png` (champs, assistant, signature), `DS-Donnees.png` (tableaux, graphiques, planning), `DS-Navigation.png` (coques, états d'écran), `DS-Images.png` (images des véhicules). Ils existent en **composants Blade anonymes** préfixés `x-av.` (dossier `resources/views/components/av/`), utilisables à la fois dans les vues Filament personnalisées du back-office et dans l'espace client. Quand Filament fournit l'équivalent (champ de formulaire, colonne de tableau, action), on **habille le composant Filament** avec les tokens au lieu de le recréer.

Conventions communes :

- Chaque composant accepte `class` et transmet `$attributes` à l'élément racine.
- Les variantes sont des props nommées (`variant`, `size`, `tone`), jamais des classes CSS libres.
- Tous les éléments cliquables sont de vrais `<button type="button">` ou `<a href>`. Aucun `div` cliquable.
- États obligatoires pour tout élément interactif : **repos, survol, focus clavier, désactivé, chargement**.

## 1. Actions

### `x-av.button`

| Prop | Valeurs | Défaut |
| --- | --- | --- |
| `variant` | `primary` · `secondary` · `ghost` · `danger` · `danger-soft` · `link` | `primary` |
| `size` | `sm` (36 px) · `md` (40 px) · `lg` (48 px, tablette et comptoir) · `xl` (52 à 54 px, action finale mobile) | `md` |
| `icon` / `icon-position` | nom d'icône ; `start` · `end` | — |
| `loading` | booléen : remplace l'icône par un indicateur, désactive, garde la largeur | `false` |
| `block` | pleine largeur | `false` |

| Variante | Repos | Survol | Texte |
| --- | --- | --- | --- |
| `primary` | fond `lagon`, sans bordure | `lagon-700` | blanc, 14 à 16 px, 600 |
| `secondary` | fond blanc, bordure 1 px `line-strong` | fond `bg` | `ink` |
| `ghost` | transparent | fond `bg` | `lagon-700` ou `ink-700` |
| `danger` | fond `danger` | `danger-700` | blanc (« Envoyer la demande » de suppression) |
| `danger-soft` | fond blanc, bordure `line-strong` | fond `danger-50` | `danger-700` (« Désactiver », « Refuser ») |
| `link` | — | souligné | `lagon-700` |

Focus clavier : anneau 2 px `lagon` + décalage 2 px, sur toutes les variantes. Désactivé : fond `disabled`, texte `subtle`, curseur interdit, `disabled` réel (jamais seulement visuel). Un bouton désactivé affiche **la raison** à côté (« Choisissez le traitement de la caution pour continuer »).

Rayon `rounded-md` (6 px) au back-office ; `rounded-lg` (8 px) dans l'espace client. Bouton flottant mobile (« + Nouvelle ») : `rounded-pill`, 56 px, `shadow-lg`, positionné au-dessus de la barre d'onglets.

### `x-av.icon-button`

Carré de 44 × 44 px minimum, `aria-label` obligatoire (ex. « Notifications, 2 non lues », « Appeler l'agence de Sousse »). Compteur optionnel `count` : pastille `danger`, 16 px, blanc 10 px gras.

### `x-av.dropdown-menu`

Menu d'actions de ligne (« ⋯ ») : fond blanc, `rounded-lg`, `shadow-md`, éléments de 40 px. Les actions destructrices sont en bas, séparées par un filet, en `danger-700`, avec des points de suspension quand elles ouvrent une confirmation (« Annuler… »).

## 2. Statuts et messages

### `x-av.badge`

Pastille `rounded-pill`, 11 à 12 px, 600, padding 2 × 8 px : **glyphe + libellé**, toujours les deux. Props : `family` + `status` (dictionnaire ci-dessous, aussi dans `tokens/aviator-tokens.json`), ou `tone` + `label` pour un usage libre.

| Famille (`family`) | Statut → libellé · glyphe · ton |
| --- | --- |
| `vehicle` (5.1) | `available` Disponible ● success · `reserved` Réservé ◆ info · `rented` Loué ▶ brand · `maintenance` En maintenance ▲ warning · `unavailable` Indisponible ■ danger · `retired` Sorti du parc × neutral |
| `reservation` (C-08) | `draft` Brouillon ○ neutral · `confirmed` Confirmée ● success · `converted` Convertie en contrat → info · `expired` Expirée ◌ warning · `cancelled` Annulée × danger |
| `contract` | `ongoing` En cours ▶ brand · `late` Retour en retard ! danger · `closed` Clôturé ▣ neutral · `pending_discount` Remise à approuver ◷ approval |
| `invoice` (E) | `draft` Brouillon ○ neutral · `validated` Validée ▣ brand · `partially_paid` Partiellement payée ◐ warning · `paid` Payée ● success · `overdue_30` Impayée > 30 j ! danger · `credit_note` Avoir ↺ info |
| `deposit` (F-02) | `received` Reçue ◆ info · `to_return` À restituer ▲ warning · `returned` Restituée ● success · `partially_offset` Partiellement compensée ◐ neutral · `withholding_pending` Retenue à approuver ◷ approval |
| `recommendation` (K-08) | `recommended` Recommandé ★ success · `standard` Standard ○ neutral · `watch` Vigilance ▲ warning · `blacklist` Liste noire ■ dark · `blacklist_proposed` Liste noire proposée ◷ approval |

Tons : `success` (50/700), `info` (lagon-50/lagon-700), `brand` (fond `marine`, texte blanc), `warning`, `danger`, `approval`, `neutral`, `dark` (fond `ink`, texte blanc). Les statuts sont des **enums PHP** (`App\Enums\VehicleStatus`…) qui exposent `label()`, `glyph()` et `tone()` ; la vue ne traduit jamais un statut elle-même.

### `x-av.alert`

Encart pleine largeur : fond `-50`, bordure 1 px `-200`, rayon 8 px, padding 12 × 14 px, glyphe en gras + titre 600 + texte + action optionnelle (bouton `secondary` `sm` ou lien). Rôle `status` (information) ou `alert` (erreur bloquante).

| Ton | Exemple de la maquette |
| --- | --- |
| `info` | « Le véhicule sera disponible à 14:00, après le délai de préparation de 2 h. » |
| `success` | « Contrat enregistré. Le contrat CT-00218 est prêt à être signé. » + « Imprimer le PDF » |
| `warning` | « Client en vigilance. Motif factuel saisi par l'agence de Sfax… » + « Voir l'historique » |
| `danger` | « Départ impossible : assurance expirée… » + « Changer de véhicule » |
| `approval` | « En attente d'approbation du super admin… » |
| `dark` | « Client sur liste noire. Réservation et contrat impossibles sans dérogation du super admin (RG-15). » + « Demander une dérogation » |

Un message d'erreur **dit comment corriger** (« Vérifiez le compteur ou demandez une correction tracée »).

### `x-av.toast`

Confirmation éphémère en bas au centre : fond `marine`, texte blanc 14 px, glyphe coloré, action optionnelle, 5 s, `role="status"`. Exemples : « Encaissement de 450,000 DT enregistré. · Reçu », « Demande envoyée au super admin. · Suivre », « Le véhicule vient d'être réservé par une autre agence. · Actualiser » (conflit RG-02).

### `x-av.state`

État d'écran ou de bloc, centré, glyphe dans un cercle `-50`, titre 600, texte, action.

| `kind` | Titre type | Action type |
| --- | --- | --- |
| `loading` | « Chargement du planning… » : **squelettes** à la place des lignes, pas de toupie plein écran | — |
| `empty` | « Aucune réservation pour le moment » | `primary` « + Nouvelle réservation » |
| `no-result` | « Aucun véhicule disponible du 02/12 au 09/12 en citadine à Sousse » | `secondary` « Élargir la recherche » |
| `error` | « Enregistrement impossible. La connexion a été interrompue. Vos saisies sont conservées. » | `secondary` « Réessayer » |
| `success` | « Contrat CT-00218 créé. Le véhicule est passé en « Loué ». » | `primary` « Imprimer le contrat » |
| `forbidden` | « Cette page est réservée au super admin. La tentative a été enregistrée dans le journal d'audit. » | `secondary` « Retour au tableau de bord » |
| `pending` | « Retenue en attente. Demande envoyée au super admin le 28/11 à 16:20. » | `secondary` « Voir la demande » |
| `locked` | « Période d'octobre clôturée. Exportée le 05/11/2026 (RG-12). » (fond `marine-50`) | — |

## 3. Formulaires

Règles : libellé **au-dessus** du champ (13 px, 600, `ink-700`), aide **en dessous** (12 px, `muted`), erreur en dessous (12 px, 600, `danger-700`, glyphe ✕) qui remplace l'aide. Champs de 40 px (48 px sur tablette et smartphone), bordure `line-strong`, rayon 6 px (8 px côté client), focus bordure `lagon` + anneau. Champ obligatoire : astérisque après le libellé. Lecture seule : fond `bg`, glyphe ▣ « verrouillé ». Sections de formulaire titrées (H2 16 px 600) et numérotées quand l'ordre compte (« 1. Période et agences »).

**Les contrôles métier sont vérifiés par le serveur** ; l'interface les annonce au plus tôt (validation Livewire en direct) mais n'en est jamais la seule garde.

| Composant | Équivalent Filament | Spécificités |
| --- | --- | --- |
| `x-av.input` | `TextInput` | États : vide, focus, rempli, erreur, lecture seule |
| `x-av.input-money` | `TextInput` numérique + suffixe « DT » | 3 décimales, espace des milliers, virgule, alignement à droite, `inputmode="decimal"` |
| `x-av.input-km` | `TextInput` numérique + suffixe « km » | Entier, `inputmode="numeric"`, contrôle RG-04 / B-03 en direct |
| `x-av.date-time` | `DatePicker` + `TimePicker` | `jj/mm/aaaa`, 24 h, pas de 30 min ; heures hors ouverture de l'agence grisées avec explication |
| `x-av.date-range` | composant personnalisé | Calendrier mensuel ; jours occupés barrés en `icon-off` (RG-01) ; période en `lagon-50`, bornes en `lagon` |
| `x-av.select` | `Select` | Sur mobile, chevron ▾ et liste native |
| `x-av.customer-search` | `Select` avec recherche serveur | Recherche par pièce, permis, téléphone ou **nom exact** (K-04) ; **aucun résultat sans critère** ; résultat = initiales, nom, type, fin du numéro de pièce, nombre de locations, badge de recommandation ; « + Créer un nouveau client » en pied |
| `x-av.checkbox-card` / `x-av.radio-card` | `CheckboxList` / `Radio` habillés | Carte cliquable 44 px min., bordure `lagon` 1,5 px quand cochée, fond `row-selected` |
| `x-av.switch` | `Toggle` | 44 × 26 px (52 × 30 côté client), piste `lagon` / `line-strong`, `role="switch"` + `aria-checked` ; le libellé est cliquable |
| `x-av.segmented` | `ToggleButtons` | Piste `disabled`, segment actif blanc et texte `marine` ; `role="tablist"` ou `radiogroup` |
| `x-av.chips` | filtres personnalisés | Pastilles 36 à 40 px ; sélectionnée `marine` texte blanc ; défilement horizontal sur mobile |
| `x-av.file-upload` | `FileUpload` | Zone `dropzone` ; PDF, JPG, PNG · 10 Mo max. ; boutons « Choisir un fichier » et « Prendre une photo » (`capture="environment"`) ; compression à l'envoi |
| `x-av.photo-grid` | `FileUpload` multiple | Tuiles 96 px ; vide = pointillés + « Prendre une photo » ; prise = fond `success-50`, bordure `success`, « ✓ photo prise » |
| `x-av.fuel-gauge` | composant personnalisé | 8 segments (1/8 à Plein), `role="radiogroup"`, chaque segment 44 px de haut, libellé « 5 huitièmes » ; écart au départ affiché sous la jauge |
| `x-av.damage-map` | composant personnalisé | Schéma du véhicule (dessus, côtés) avec repères numérotés ; liste des dommages liée ; nouveau dommage en `danger` |
| `x-av.signature-pad` | composant personnalisé | **Double signature** client + agent (D7) ; chaque bloc : nom, statut (● Signé 09:41 / ▲ En attente), zone « Signez ici », « Effacer » tant que non validé ; bouton final « Valider l'état des lieux (2 signatures requises) » désactivé tant qu'il en manque une ; plein écran en paysage sur smartphone |
| `x-av.wizard` | `Wizard` (formulaire en étapes) | Voir ci-dessous |

### `x-av.wizard` (création de contrat)

- **7 étapes** : Client · Conducteurs · Véhicule · Tarif et options · Caution · Récapitulatif · État des lieux et signature.
- Ordinateur et tablette : barre d'étapes nommées en haut (pastille ✓ `lagon` = faite, `marine` = en cours, blanche bordée = à venir ; filet `lagon` entre étapes faites).
- Smartphone : sur-titre « Étape 2 sur 7 · Conducteurs », barre de progression de 7 segments, ligne « Suivante : … ».
- Pied fixe : « ← Étape précédente » (`ghost`), « Enregistrer le brouillon » (`secondary`), « Continuer : caution → » (`primary`, le libellé nomme l'étape suivante).
- Brouillon enregistré à chaque étape ; retour possible sans perte.

## 4. Données

### `x-av.kpi-tile`

Carte blanche bordée, padding 16 à 20 px : libellé 13 px `ink-700` + icône ⓘ (formule, source, limites de l'indicateur, module I), valeur `text-kpi` tabulaire, variation (« ▲ +6,2 % vs nov. 2025 » en `success-700` ou `danger-700` selon le sens métier, pas selon le signe), note 12 px `muted`. Variante cliquable (filtre) : bordure `lagon` 2 px et fond `row-selected` quand active, `role="tab"` + `aria-selected`.

### `x-av.table`

Voir `04-tableaux-graphiques.md`.

### `x-av.timeline`

Historique vertical : point 14 px (plein `lagon` = fait, anneau = en cours, gris = à venir), filet 2 px, titre 13 px 600, méta 12 px `muted` (date, heure, auteur). Utilisé pour l'historique des documents (J-05), la caution côté client, les réclamations.

### `x-av.progress`

Barre 6 à 8 px, `chart-track`, remplissage `lagon`. Variante empilée pour la caution : restitué (`success`) + retenu (`warning`) ≤ reçu, avec légende textuelle « ● Restitué 650,000 · ▲ Retenu 200,000 · reste 150,000 DT » (RG-08).

### `x-av.diff-table`

Tableau Champ / Avant / Après du journal d'audit (J-05) : avant barré en `danger-700`, après en `success-700` 600.

### `x-av.doc-link`

Lien vers un PDF : étiquette « PDF » 10 px 700 `danger-700` bordée, nom du document, action « Imprimer » ou « ↓ ». 52 px de haut sur mobile.

## 5. Images

### `x-av.vehicle-image`

Photo du véhicule (B-08) si elle existe, sinon **illustration de repli** de sa catégorie (`citadine`, `berline`, `suv`, `utilitaire`) dans la couleur de la fiche (B-01). Aucune liste ni planning ne reste sans image.

| Format | Taille | Usage |
| --- | --- | --- |
| `thumb` | 56 × 38 ou 64 × 44 | listes, tableaux, recherche |
| `planning` | 120 × 72 (88 × 56 sur tablette) | ligne du planning, contrats |
| `card` | 16:10 | catalogue, espace client, tableau de bord |
| `main` | 4:3 | fiche véhicule, état des lieux |

Props : `vehicle` (ou `kind` + `color`), `format`, `radius`. `alt` = « Marque Modèle, immatriculation ». Les photos sont servies hors du dossier public (6.2) via une route signée.

Clients : **initiales** dans un cercle, jamais de portrait (le cahier ne prévoit pas de photo de client).

## 6. Navigation et surcouches

| Composant | Rôle |
| --- | --- |
| `x-av.sidebar` · `x-av.rail` · `x-av.tabbar` | Coques de navigation (voir 03-navigation) |
| `x-av.topbar` | Fil d'Ariane, recherche globale, sélecteur d'agence, action rapide, notifications, profil |
| `x-av.agency-selector` | « Toutes agences » + 4 agences avec pastille de couleur et nombre de véhicules ; affiché mais **non modifiable** pour un utilisateur d'agence |
| `x-av.global-search` | Ctrl K ; résultats groupés clients / véhicules / documents, filtrés par les droits |
| `x-av.notification-center` | Liste des notifications (texte générique, J-14), « Tout marquer comme lu » |
| `x-av.modal` | Fenêtre centrée, `rounded-xl`, `shadow-lg`, largeur 480 à 640 px, focus piégé, Échap ferme |
| `x-av.sheet` | Panneau qui monte du bas sur smartphone : poignée 40 × 4 px, `rounded-xl` haut, fond assombri `marine-900` à 45 % |
| `x-av.drawer` | Panneau latéral droit (détail d'une ligne) sur ordinateur |
| `x-av.approval-card` | Demande d'approbation : type (Remise, Retenue sur caution, Liste noire, Dérogation), agence, objet, montant, demandeur et heure, « Refuser » (`danger-soft`) + « Approuver » (`primary`) |

## 7. Espace client (lot 2)

Mêmes tokens, coques distinctes (voir 03-navigation, section 5). Composants propres, préfixés `x-av.client.` :

| Composant | Contenu |
| --- | --- |
| `client.search-form` | Agence de départ (4 boutons radio), « Retour dans une autre agence » (interrupteur), départ et retour (date + heure), bouton « Voir les véhicules disponibles » |
| `client.category-card` | Image 16:10, nom, exemples de modèles « ou similaire », équipements, « à partir de 95,000 DT / jour », étiquette cuivre optionnelle |
| `client.result-card` | Comme ci-dessus + total de la période, caution, bouton « Choisir » |
| `client.quote` | Lignes du devis, total HT, caution, conditions d'annulation, encart « Rien à payer maintenant » |
| `client.booking-result` | Confirmation (✓), attente de validation (◷) ou invitation à contacter l'agence (☏), sans motif (L-12) |
| `client.rental-card` | Location en cours : bandeau `marine`, véhicule, dates, progression, documents PDF, agence (appel, itinéraire), « Demander une prolongation » |
| `client.deposit-timeline` | Caution : montant, mode, étapes |
| `client.thread` | Fil de messages : bulles client (`lagon`, à droite) et agence (`bg`, à gauche) |
| `client.star-rating` | 5 boutons étoile de 48 px, `role="radiogroup"`, libellés « 4 sur 5 · Bien » |
