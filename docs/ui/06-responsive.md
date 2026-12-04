# 06 · Règles responsive

Rendu visuel : `captures/design-system/R-Regles.png`.

Un seul back-office, trois tailles d'écran : mêmes écrans, mêmes données, **mêmes droits** ; seule la disposition change. L'agence travaille surtout sur tablette au comptoir et au parking ; le super admin pilote depuis son smartphone (J-09, J-10).

## 1. Tailles

| Nom | Plage | Préfixe Tailwind | Référence maquette | Navigation |
| --- | --- | --- | --- | --- |
| Smartphone | < 768 px | (aucun) | 390 px | Barre d'onglets en bas, 5 entrées |
| Tablette | 768 à 1 279 px | `md:` | 768 portrait, 1 024 paysage | Rail sombre 88 px |
| Ordinateur | ≥ 1 280 px | `xl:` | 1 440 px | Menu latéral sombre 248 px |

Développement **mobile first** pour l'espace client ; back-office conçu à 1 440 puis décliné.

## 2. Ce qui change d'une taille à l'autre

| Élément | Smartphone | Tablette | Ordinateur |
| --- | --- | --- | --- |
| Navigation | Barre d'onglets ; « Plus » ouvre le reste du menu | Rail sombre ; sélecteur d'agence dans l'en-tête | Menu latéral sombre complet |
| Tableaux | Cartes empilées : 3 à 4 informations, statut en pastille | Tableau réduit aux colonnes clés ; le reste dans le détail | Tableau complet, colonnes triables |
| Filtres | Pastilles défilantes ; filtres avancés dans un panneau du bas | Une ligne au-dessus de la liste | Une ligne au-dessus de la liste |
| Formulaires | Une colonne ; barre d'actions collée en bas | Deux colonnes | Deux ou trois colonnes |
| Assistant (contrat) | Barre de progression et « Étape 2 sur 7 » | Étapes nommées en haut | Étapes nommées en haut |
| Planning | Agenda du jour ou bandeau 7 jours, en consultation | Grille 7 jours, glisser-déposer au doigt | Grille 14 jours, glisser-déposer |
| Action principale | Bouton flottant ou barre basse | En haut à droite, 48 px de haut | En haut à droite |
| Détail d'un élément | Plein écran avec retour | Plein écran ou panneau latéral | Panneau latéral ou page |
| Fenêtres de dialogue | Panneau qui monte du bas | Fenêtre centrée | Fenêtre centrée |
| Graphiques | Barres simples et chiffres clés ; tableau en lien | Comme l'ordinateur, sur une colonne | Complet, survol avec détail |
| Tuiles d'indicateurs | 2 par ligne | 4 par ligne | 4 à 5 par ligne |

## 3. Tactile et terrain

| Sujet | Règle |
| --- | --- |
| Zones tactiles | 44 × 44 px minimum ; 48 px pour les boutons du comptoir et du parking |
| Champs | Texte à 16 px (pas de zoom automatique iPhone) ; pavé numérique pour kilométrage et montants |
| Photos | Le bouton ouvre directement l'appareil photo ; miniature et coche une fois la photo prise |
| Signatures | Zone de signature plein écran, téléphone tourné en paysage ; tablette recommandée |
| Connexion faible | Brouillon conservé sur l'appareil jusqu'à l'envoi ; message clair si l'envoi échoue *(proposition P2, à valider)* |
| Application installée | Ajout à l'écran d'accueil pour les notifications sur iPhone (iOS 16.4 ou plus) (J-11) |

## 4. Écrans par appareil (proposition P5, à valider)

`✓` complet · `◐` consultation et actions courtes · `—` renvoie vers l'ordinateur.

| Écran | Ordinateur | Tablette | Smartphone |
| --- | --- | --- | --- |
| Tableau de bord | ✓ | ✓ | ✓ |
| Aujourd'hui (agence) | ✓ | ✓ | ✓ |
| Approbations | ✓ | ✓ | ✓ |
| Planning | ✓ | ✓ | ◐ |
| Réservations | ✓ | ✓ | ✓ |
| Contrat et état des lieux | ✓ | ✓ | ✓ |
| Restitution | ✓ | ✓ | ✓ |
| Factures et caisse | ✓ | ✓ | ◐ |
| Clients et recherche | ✓ | ✓ | ✓ |
| Parc et maintenance | ✓ | ✓ | ◐ |
| Statistiques | ✓ | ✓ | ◐ |
| Exports comptables | ✓ | ◐ | — |
| Paramétrage et droits | ✓ | ◐ | — |
| Import et sauvegarde | ✓ | — | — |

« — » n'est pas une restriction de droits : l'écran affiche « Cet écran s'utilise sur ordinateur » avec un lien de retour.

## 5. Maquettes de déclinaison

| Maquette | Taille | Écran de référence |
| --- | --- | --- |
| BO-Dashboard-SA-Mobile | 390 | BO-Dashboard-SA |
| BO-Vehicule-Fiche-Mobile | 390 | BO-Vehicule-Fiche |
| BO-EDL-Tablette | 768 | état des lieux de BO-Contrat-Wizard (étape 7) et de BO-Restitution |
| R-Agence-Tablette | 1 024 | BO-Dashboard-Agence |
| R-Planning-Mobile | 390 | BO-Planning |
| R-Resa-Mobile | 390 | BO-Resa-Liste |
| R-Contrat-Mobile | 390 | BO-Contrat-Wizard (étape 2) |
| R-Restitution-Mobile | 390 | BO-Restitution |

Les autres écrans se déclinent en appliquant les règles de la section 2 ; la fiche de chaque écran (dossier `ecrans/`) précise les points particuliers.
