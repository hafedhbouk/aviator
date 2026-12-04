# 04 · Tableaux et graphiques

## 1. Tableaux (`x-av.table`, tables Filament habillées)

### Anatomie

1. **Barre de filtres** au-dessus, sur une ligne : recherche (« Rechercher une facture… »), filtres en listes ou pastilles (`Agence ▾`, `Catégorie ▾`, `Période ▾`), interrupteur « Comparer à N-1 » s'il y a lieu, puis à droite le nombre de résultats et « Exporter en Excel » (uniquement pour les profils autorisés).
2. **Pastilles de statut** optionnelles au-dessus du tableau (« Tous 42 · Disponible 19 · Loué 19 … ») : filtres rapides avec compteur, une seule active.
3. **En-tête** : fond `bg`, 12 px 600 `ink-700`, 40 px ; colonne triée marquée ↑/↓ et `aria-sort`.
4. **Lignes** : 48 à 56 px, séparateur `line`, survol `bg`, sélection `row-selected` ; ligne en retard `row-late`. La première colonne métier (n° de document, immatriculation) est un lien `lagon-700` 600.
5. **Colonnes** : identifiant · objet (vignette véhicule `thumb` + modèle + immatriculation) · personne · période · montant (aligné à droite, tabulaire) · statut (`x-av.badge`) · action principale de la ligne (bouton `sm`) ou menu ⋯.
6. **Pied** : « 1–5 sur 128 factures · total TTC affiché 3 732,595 DT », pagination ‹ 1 2 3 … 26 ›.

### Règles

- Montants à droite, tabulaires, toujours `DT` avec 3 décimales ; négatifs précédés de « − » (signe moins, pas un tiret).
- Dates `JJ/MM/AAAA HH:MM` sur deux lignes si besoin (date, puis « → date de fin » en `muted`).
- **Jamais de statut par la seule couleur** : badge glyphe + libellé.
- Action principale par ligne visible quand elle est fréquente (« Enregistrer le retour », « Voir le contrat ») ; le reste dans ⋯.
- Tri par défaut documenté pour chaque écran ; pagination à 25 lignes.
- Les colonnes optionnelles ne s'affichent qu'à partir de 1 440 px.
- Une colonne sensible (téléphone, pièce) est **masquée hors droits** côté serveur, pas seulement visuellement (K-04).
- Tableau vide : `x-av.state` `empty` ; filtres sans résultat : `no-result` avec « Effacer les filtres ».

### Tablette et smartphone

- Tablette : colonnes réduites aux colonnes clés (identifiant, objet, période, statut, action), le reste dans le détail.
- Smartphone : **une carte par ligne** : en-tête (n° 12 px `muted` + badge), corps (vignette + titre 15 px 600 + sous-titre), pied (période à gauche, montant à droite), note d'alerte éventuelle en dessous ; toute la carte est un lien vers le détail.

## 2. Graphiques

Bibliothèque : graphiques des widgets Filament (Chart.js) ou SVG serveur pour les barres simples ; pas de bibliothèque payante (2.1).

### Règles communes

- **Un seul axe** par graphique ; jamais de double axe.
- Une série = une couleur, fixe : agences par leur couleur (01-fondations 1.4) ; série principale en `lagon` ou `marine` ; **N-1 en pointillé de la même couleur**.
- Quadrillage `chart-grid` discret, axes en `muted` 11 à 12 px.
- **Survol** : repère vertical + info-bulle (période, valeur N, valeur N-1, variation). Sur mobile, le toucher affiche la même info-bulle.
- Légende toujours présente dès deux séries ; libellés directs quand il y a 4 séries ou moins.
- Sous chaque graphique : lien « Voir en tableau » (tableau équivalent, accessible et exportable) ; c'est aussi l'alternative pour les lecteurs d'écran.
- Chaque indicateur a une icône ⓘ qui affiche **sa formule, sa source et ses limites** (module I). La rentabilité porte la mention « estimation de gestion, pas un résultat comptable ».
- Filtres d'indicateur : mois, année, agence, catégorie, véhicule, comparaison à N-1, export Excel (module I).

### Types utilisés

| Type | Où | Spécification |
| --- | --- | --- |
| Courbe | CA HT par mois (tableaux de bord) | 12 mois, 2 séries (année en cours plein 2 px, N-1 pointillé), points 4 px, info-bulle au survol |
| Barres horizontales | Comparaison des 4 agences (I-14), charges par nature (I-01) | Une barre par agence dans sa couleur, valeur en libellé direct à droite ; repère vertical noir 2 px pour N-1 ; métrique au choix par contrôle segmenté (Taux d'utilisation · CA HT · Revenu par jour disponible · Contrats) |
| Barres verticales | Engagements de leasing et de crédit par mois (I-03) | 12 barres `lagon` (mois en cours plus foncé), survol avec détail « 23 loyers de leasing et 6 mensualités » |
| Barres divergentes | Rentabilité par véhicule (I-08) | Axe central, positif `chart-positive` à droite, négatif `chart-negative` à gauche, valeur en libellé « +38 % » / « −6 % » ; **pas de rouge d'erreur** |
| Barre de répartition | Part du CA par agence, réservations (convertie / annulée / expirée / à venir) | Barre empilée 12 px, segments séparés de 2 px, légende textuelle avec pourcentages |
| Jauge | Taux d'utilisation, loyers payés | `x-av.progress` |

### Petits écrans (J-09)

Le super admin doit lire les statistiques sur smartphone : barres simples et chiffres clés, une colonne ; les courbes deviennent des barres horizontales triées ; « Voir en tableau » reste disponible ; pas de légende flottante sur le tracé.

## 3. Planning (`x-av.planning`, C-02)

- **Frise par véhicule** : une ligne par véhicule (vignette `planning` + modèle + immatriculation + note d'alerte), groupée par agence (« SOUSSE · 6 véhicules affichés », pastille de couleur).
- Colonnes : jours (14 sur ordinateur, 7 sur tablette) ; aujourd'hui surligné `lagon-50`.
- Barres : contrat en cours (fond `marine`, ▶), réservation confirmée (contour `lagon`, ◆), brouillon (contour pointillé `neutral`, ○), en attente d'approbation (fond `approval-50`, ◷), maintenance (fond `warning-50`, ▲), délai de préparation (hachures légères), retard (fond `danger`, !), indisponible (fond `danger-50` hachuré, motif). Texte de la barre : n° + client + heure de retour, tronqué avec points de suspension.
- En tête : encart des réservations **par catégorie à affecter** à un véhicule, avec « Affecter le … ».
- Glisser-déposer sur ordinateur et tablette ; toute modification repasse par le **service de disponibilité** (RG-01, RG-02) et peut être refusée par le serveur (toast « Le véhicule vient d'être réservé par une autre agence · Actualiser »).
- Smartphone : consultation seulement : vue **Agenda** (jours en pastilles + liste des mouvements) ou **Véhicules** (bandeau de 7 cases par véhicule, glyphes et légende).
- Un utilisateur d'agence voit la disponibilité des autres agences **en lecture** (3.1).
