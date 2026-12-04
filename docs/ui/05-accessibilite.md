# 05 · Accessibilité

Niveau visé : **WCAG 2.2 AA** pour le back-office et l'espace client. Ces règles sont vérifiables et font partie de la recette.

## 1. Couleur et contraste

- Texte courant ≥ 4,5:1, grands textes et icônes utiles ≥ 3:1. Les paires des tokens sont déjà conformes : `ink`, `ink-700`, `muted` sur blanc ; `-700` sur `-50` ; blanc sur `lagon`, `marine`, `danger`, `approval`.
- `lagon` n'est pas utilisé pour du texte de moins de 14 px : utiliser `lagon-700`.
- `cuivre` n'est **jamais** une couleur de texte sur fond clair.
- **Aucune information par la couleur seule** : chaque statut a un glyphe (ou une icône) et un libellé ; les séries de graphiques ont une légende ; les jours occupés sont barrés en plus d'être grisés ; les erreurs ont un texte.

## 2. Clavier et focus

- Tout est utilisable au clavier, dans l'ordre visuel.
- Focus visible partout : anneau 2 px `lagon`, décalage 2 px ; jamais `outline: none` sans remplacement.
- Lien d'évitement « Aller au contenu » en tête de page.
- Modales, tiroirs et panneaux du bas : focus piégé, Échap ferme, focus rendu à l'élément d'origine.
- Raccourci Ctrl K pour la recherche globale, annoncé dans le champ.
- Glisser-déposer du planning : toujours une alternative par formulaire (« Modifier les dates », « Affecter le véhicule »).

## 3. Sémantique

- Un seul `h1` par écran, hiérarchie `h2` / `h3` respectée.
- Vrais éléments : `<button>`, `<a href>`, `<label for>`, `<fieldset>` + `<legend>` pour les groupes (choix de caution, cas de démonstration).
- Rôles ARIA utilisés par les maquettes, à conserver :

| Contrôle | Rôle et attributs |
| --- | --- |
| Menu actif | `aria-current="page"` |
| Pastilles de filtre, tuiles-filtres, onglets | `role="tablist"` / `role="tab"` + `aria-selected` |
| Contrôle segmenté exclusif, jauge de carburant, étoiles, choix de date | `role="radiogroup"` / `role="radio"` + `aria-checked` |
| Interrupteurs | `role="switch"` + `aria-checked` + libellé |
| Bouton bascule (cas de démonstration, filtres) | `aria-pressed` |
| Accordéon (fil de réclamation) | `aria-expanded` |
| Messages de confirmation, compteur de résultats | `role="status"` (annonce polie) |
| Erreur bloquante, confirmation de suppression | `role="alert"` / `role="alertdialog"` |
| Panneau du bas, modale | `role="dialog"` + `aria-modal="true"` + `aria-labelledby` |
| Boutons icônes | `aria-label` explicite (« Appeler l'agence de Sousse », « Notifications, 2 non lues ») |
| Barres de progression décoratives | `aria-hidden="true"` + valeur en texte à côté |

- Les tableaux ont un `<caption>` (ou `aria-label`) ; les en-têtes `<th scope="col">` ; le tri `aria-sort`.
- Les graphiques ont une alternative texte : titre, résumé chiffré et lien « Voir en tableau ».

## 4. Formulaires

- Chaque champ a un libellé visible ; le texte d'exemple n'est jamais le libellé.
- Aide et erreur reliées par `aria-describedby` ; champ en erreur `aria-invalid="true"`.
- Le message d'erreur dit **comment corriger**.
- Obligatoire : astérisque + `aria-required`.
- Types adaptés : `inputmode="decimal"` (montants), `numeric` (kilométrage), `tel`, `email` ; `autocomplete` sur les champs d'identité de l'espace client.
- Champs à 16 px sur mobile (pas de zoom forcé).

## 5. Tactile et mobile

- Cibles ≥ 44 × 44 px (48 px au comptoir et au parking), espacées d'au moins 8 px.
- Actions principales en bas d'écran, à portée de pouce ; barre collée avec marge de sécurité.
- Appareil photo ouvert directement ; signature en plein écran paysage.
- Pas d'information au seul survol : le survol des graphiques a un équivalent au toucher et en tableau.

## 6. Contenu

- Interface en français ; dates et nombres au format tunisien francophone (01-fondations, 2).
- Textes courts, verbes d'action sur les boutons (« Enregistrer le retour », « Générer la facture et clôturer »).
- Notifications et messages au client : aucune donnée sensible (J-14, L-12).
- `prefers-reduced-motion` respecté.

## 7. Contrôle en recette

Pour chaque écran livré : navigation complète au clavier, test au lecteur d'écran (NVDA ou VoiceOver) sur un parcours, contrôle automatique (axe) sans erreur bloquante, affichage à 200 % sans perte, test sur un smartphone Android et un iPhone.
