# 01 · Fondations : tokens, typographie, espacements, dimensions

Rendu visuel : `captures/design-system/DS-Fondations.png`. Valeurs validées avec la direction artistique **B « Marine & Lagon »** (étape 2) et le design system (étape 3), complétées à l'étape 5 (responsive). Elles sont livrées en code dans :

- `tokens/aviator-theme.css` : thème Tailwind CSS v4 (`@theme`), à importer dans le thème Filament et dans le CSS de l'espace client ;
- `tokens/aviator-tokens.json` : mêmes valeurs en JSON, plus le dictionnaire des statuts (libellé, glyphe, ton).

**Règle absolue :** aucune couleur, taille ou ombre en dur dans les vues. Toute valeur passe par un token. Une valeur manquante se signale ; elle ne s'invente pas.

## 1. Couleurs

### 1.1 Marque

| Token Tailwind | Hex | Usage | Interdit |
| --- | --- | --- | --- |
| `marine` | `#12304F` | Titres H1, montants clés, en-têtes sombres, pastilles « sélectionné » des filtres | — |
| `marine-900` | `#0C2238` | Menu latéral, rail tablette, en-tête mobile, bandeau de l'espace client | Fond de contenu |
| `lagon` | `#0B7A84` | Bouton principal, élément de menu actif, focus, interrupteur activé, barre de progression | Texte de moins de 14 px |
| `lagon-700` | `#075F67` | Survol du bouton principal, texte de lien, texte sur `lagon-50` | — |
| `lagon-50` | `#E6F4F5` | Fond d'information, menu actif clair, onglet de section actif | — |
| `cuivre` | `#C68A70` | Logo, filet de 3 px sous l'en-tête client, avatar du client, étiquette « La plus demandée » | **Texte sur fond blanc** ; tout usage dans le back-office hors logo |
| `cuivre-50` / `cuivre-700` | `#F4E9E3` / `#5E3320` | Encart de marque de l'espace client (« Rien à payer maintenant », étapes « Comment ça marche ») | Statuts |

Le logo (`logo-transparent.svg`) se pose **toujours sur `marine-900`**, jamais sur fond blanc (décision D1).

### 1.2 Neutres

| Token | Hex | Usage |
| --- | --- | --- |
| `ink` | `#1A2733` | Texte principal |
| `ink-700` | `#3E4B57` | Texte secondaire fort, en-têtes de colonnes |
| `muted` | `#56636E` | Libellés d'aide, métadonnées (6:1 sur blanc) |
| `subtle` | `#6B7680` | Texte d'exemple des champs, bouton désactivé |
| `line` | `#DDE3E6` | Bordures de cartes et tableaux |
| `line-strong` | `#C9D2D7` | Bordure de champ, de bouton secondaire, de pastille non sélectionnée |
| `line-soft` | `#EEF1F2` | Séparateurs internes de liste |
| `bg` | `#F3F5F6` | Fond du back-office, en-têtes de tableau |
| `bg-client` | `#F6F7F8` | Fond de l'espace client |
| `surface` | `#FFFFFF` | Cartes, champs, en-tête, barre d'onglets |
| `disabled` | `#E4E8EB` | Fond d'un bouton désactivé, piste d'un contrôle segmenté |

### 1.3 Sémantique

Chaque ton a trois valeurs : **base** (icône, trait, barre), **50** (fond doux), **700** (texte sur fond doux, contraste ≥ 4,5:1).

| Ton | Base | 50 | 700 | Glyphe | Sens |
| --- | --- | --- | --- | --- | --- |
| `success` | `#157F4A` | `#E8F6EE` | `#11663B` | ● | Disponible, confirmée, payée, restituée, recommandé |
| `warning` | `#B45309` | `#FEF3E2` | `#8A4006` | ▲ | Échéance proche, vigilance, à restituer, à compléter |
| `danger` | `#C2261F` | `#FDECEC` | `#9B1C17` | ■ / ! | Erreur, blocage, retard, annulation, impayé ancien |
| `approval` | `#6D3FC0` | `#F1ECFB` | `#5A2FA6` | ◷ | **Uniquement** les demandes soumises au super admin |
| `neutral` | `#8A929E` | `#F0F2F5` | `#3A4350` | ○ | Brouillon, standard, archivé, sorti du parc |
| `info` | `#0B7A84` | `#E6F4F5` | `#075F67` | ◆ / ⓘ | Information, réservé, reçu, attendu |

Bordures d'encarts d'alerte : variantes `-200` (voir le fichier de tokens). Le violet `approval` ne sert à rien d'autre ; le rouge `danger` n'est jamais utilisé pour une valeur négative de graphique (voir `chart-negative`).

### 1.4 Agences

Couleur fixe par agence, utilisée uniquement dans les graphiques, les pastilles d'agence et l'avatar d'agence. Une agence garde sa couleur quel que soit le filtre.

| Agence | Token | Hex |
| --- | --- | --- |
| Djerba (siège) | `agency-djerba` | `#00949E` |
| Sfax | `agency-sfax` | `#C0683A` |
| Sousse | `agency-sousse` | `#2F5FD0` |
| Tunis | `agency-tunis` | `#B4457A` |

Une 5ᵉ agence (A-02) reçoit une couleur à valider ; ne pas en générer une automatiquement.

### 1.5 États d'interface et graphiques

| Token | Usage |
| --- | --- |
| `row-selected` `#F3FAFA` | Ligne ou carte sélectionnée, toujours avec une bordure `lagon` de 1,5 à 2 px |
| `row-late` `#FFF7F7` | Ligne d'un retour en retard |
| `todo-bg` / `todo-line` | Valeur de paramétrage « [À DÉFINIR] » |
| `dropzone-bg` / `dropzone-line` | Zone d'ajout de photo ou de fichier (bordure pointillée 1,5 px) |
| `nav-section` / `nav-ink` / `nav-divider` | Titres de section, texte inactif et filet du menu sombre |
| `chart-positive` / `chart-negative` | Barres divergentes (marge, rentabilité) |
| `chart-track` / `chart-grid` | Fond des jauges, quadrillage |

### 1.6 Couleurs des véhicules

Les couleurs de carrosserie (illustrations de repli, section 06 du design system) sont des **données** de la fiche véhicule (B-01), pas des tokens. Elles alimentent uniquement le composant `x-av.vehicle-image`.

## 2. Typographie

Polices : **Manrope** (titres, 600 à 800) et **Inter** (tout le reste, 400 à 700), auto-hébergées en WOFF2 (pas d'appel à Google Fonts en production, pour la performance 4G et l'hébergement en Tunisie).

| Token | Police | Taille / interligne | Graisse | Usage |
| --- | --- | --- | --- | --- |
| `text-display` | Manrope | 32/40 | 700 | Titre des planches publiques, H1 des pages vitrines |
| `text-title-1` | Manrope | 26/34 (28/36 sur les H1 du back-office) | 700 | H1 de page, couleur `marine` |
| `text-title-2` | Manrope | 20/28 | 700 | Titre de carte importante, H1 mobile (22 à 24) |
| `text-title-3` | Inter | 16/24 | 600 | Titre de carte ou de section (H2) |
| `text-body` | Inter | 14/22 | 400 | Texte courant, cellules |
| `text-label` | Inter | 13/18 | 500 à 600 | Libellés de champs, en-têtes de colonnes, filtres |
| `text-caption` | Inter | 12/16 | 400 | Métadonnées, aide, pied de tableau |
| `text-amount` | Inter | 15/22 | 600 | Montants en ligne, **chiffres tabulaires** |
| `text-kpi` | Inter | 28/34 | 700 | Valeur de tuile d'indicateur, **chiffres tabulaires** |
| `text-input` | Inter | 16/24 | 400 | Champs sur smartphone et tablette (évite le zoom iOS) |

Règles :

- Montants, dates, heures, kilométrages, immatriculations et numéros de document : utilitaire `tabular` (`font-variant-numeric: tabular-nums`).
- Montants en dinars : **3 décimales**, virgule décimale, espace fine pour les milliers, suffixe « DT » : `1 250,500 DT`. Formatage centralisé (un helper `money()` côté PHP, jamais dans la vue).
- Dates `JJ/MM/AAAA`, heures `HH:MM` (24 h). Jours abrégés : « sam. 12/12 ».
- Capitales réservées aux titres de section du menu et aux sur-titres (12 à 13 px, espacement 0,08 em).

## 3. Espacements

Échelle Tailwind par défaut (base 4 px). Seuls ces pas sont utilisés :

| Pas | px | Usage type |
| --- | --- | --- |
| 1 | 4 | Icône ↔ texte |
| 2 | 8 | Badges, petits groupes, écart entre pastilles |
| 3 | 12 | Champs d'une même ligne, écart vertical en carte mobile |
| 4 | 16 | Entre cartes, padding de page smartphone |
| 5 | 20 | Padding de carte, padding de page tablette |
| 6 | 24 | Sections de formulaire, gouttière de grille |
| 8 | 32 | Blocs de page |
| 10 | 40 | Padding de page ordinateur |
| 12 | 48 | Séparation majeure |
| 16 | 64 | Pages publiques, planches |

## 4. Rayons et ombres

| Token | Valeur | Usage |
| --- | --- | --- |
| `rounded-sm` | 4 px | Cases à cocher, tags, vignettes de 48 px |
| `rounded-md` | 6 px | Boutons, champs, vignettes de véhicule |
| `rounded-lg` | 8 px | Cartes, tableaux, tuiles |
| `rounded-xl` | 12 px | Modales, tiroirs, cartes de l'espace client |
| `rounded-pill` | 999 px | Badges de statut, pastilles de filtre, interrupteurs |
| `shadow-sm` | `0 1px 2px rgba(18,48,79,.06)` | Cartes au repos (optionnel : les cartes ont surtout une bordure `line`) |
| `shadow-md` | `0 4px 12px rgba(18,48,79,.10)` | Menus déroulants, survol de carte cliquable |
| `shadow-lg` | `0 12px 32px rgba(18,48,79,.16)` | Modales, tiroirs, panneau du bas mobile, bouton flottant |

## 5. Dimensions de référence

| Élément | Ordinateur (≥ 1280) | Tablette (768 à 1279) | Smartphone (< 768) |
| --- | --- | --- | --- |
| Navigation | Menu latéral 248 px, `marine-900` | Rail 88 px, icône + libellé 11 px | Barre d'onglets en bas, 5 entrées |
| En-tête | 64 px, blanc, bordure basse `line` | 64 px | 56 à 64 px, `marine-900` |
| Padding de page | 40 px horizontal, 32 px vertical | 20 px | 16 px |
| Largeur maximale du contenu | 1 600 px | — | — |
| Grille | 12 colonnes, gouttière 24 px | 6 colonnes, gouttière 16 px | 1 colonne |
| Bouton (hauteur) | 40 px (36 px compact) | 48 px | 48 à 52 px (54 px action finale) |
| Champ (hauteur) | 40 px | 48 px | 48 px |
| Zone tactile minimale | — | 44 × 44 px (48 au comptoir) | 44 × 44 px |
| Ligne de tableau | 48 à 56 px | 56 à 64 px | carte |
| Vignette véhicule | 56 × 38 (liste), 64 × 44 | 88 × 56 | 56 × 38 à 96 × 64 |

Les maquettes de référence sont dessinées à **1 440 px** (ordinateur), **1 024 et 768 px** (tablette) et **390 px** (smartphone).

> **Correction par rapport à la planche DS-Fondations :** la planche indiquait une tablette de 768 à 1 023 px avec un rail de 72 px. L'étape 5 (responsive, validée) a fixé **768 à 1 279 px et 88 px**. Ce sont ces valeurs qui s'appliquent.

## 6. Mouvement

- Transitions courtes : 150 ms (survol, focus), 200 ms (ouverture de menu, tiroir), courbe `ease-out`.
- Pas d'animation décorative ; respect de `prefers-reduced-motion` (transitions supprimées).
- Chargement : squelettes gris (`neutral-50`) à la place des lignes ; pas de toupie plein écran.

## 7. Icônes

Icônes **SVG en trait** (24 × 24, trait 1,75 px, extrémités arrondies), couleur `currentColor`. Les tracés utilisés dans les maquettes sont repris dans `x-av.icon` (voir 02-composants). Dans Filament, utiliser le jeu Heroicons « outline » équivalent quand il existe, sinon le SVG de la maquette.

Les **glyphes de statut** (● ◆ ▶ ▲ ■ × ○ → ◌ ! ▣ ◐ ↺ ★ ◷) des maquettes garantissent qu'un statut ne dépend jamais de la seule couleur. Certains (◐, ◷) dépendent de la police du téléphone : **les remplacer par de petites icônes SVG** de même sens dans `x-av.badge`, en conservant le libellé.
