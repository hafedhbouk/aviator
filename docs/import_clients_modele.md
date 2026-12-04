# Import des clients existants — modèle de colonnes proposé

> Phase 7, lot L1 (publication anticipée), pour l'import du lot L7 (K-06, D63).
> **Proposition d'Aviator Laravel en attendant l'échantillon réel (Q18).** Si le fichier actuel a d'autres colonnes, l'import s'y adaptera par une table de correspondance ; envoyez un échantillon anonymisé d'au moins 50 lignes au format réel (Excel, colonnes, encodage).

## Fichier

- Format `.xlsx` (première feuille) ou `.csv` (UTF-8, séparateur `;`).
- Première ligne : en-têtes ci-dessous, dans n'importe quel ordre ; colonnes inconnues ignorées et signalées.
- Une ligne par client. Les conducteurs additionnels ne sont pas importés.

## Colonnes

| En-tête | Obligatoire | Contenu | Contrôle |
| --- | --- | --- | --- |
| `type` | Oui | `particulier` ou `entreprise` | Valeur de la liste |
| `prenom` | Particulier | Prénom | 100 caractères au plus |
| `nom` | Particulier | Nom | 100 caractères au plus |
| `raison_sociale` | Entreprise | Raison sociale | 255 caractères au plus |
| `matricule_fiscal` | Non | Matricule fiscal (entreprise) | 32 caractères au plus |
| `rne` | Non | Identifiant au registre national des entreprises | 64 caractères au plus |
| `date_naissance` | Non | `JJ/MM/AAAA` | Date valide, dans le passé |
| `nationalite` | Non | Code pays à deux lettres (`TN`, `FR`…) | ISO 3166-1 |
| `telephone` | Non | Téléphone, tout format (`98 765 432`, `+216 98765432`) | Harmonisé en `+216XXXXXXXX` pour la Tunisie |
| `email` | Non | Adresse e-mail | Format valide |
| `adresse`, `ville`, `pays` | Non | Adresse postale | — |
| `type_piece` | Si `numero_piece` | `cin`, `passeport` ou `carte_sejour` | Valeur de la liste |
| `numero_piece` | Voir plus bas | Numéro de la pièce d'identité | Chiffré à l'enregistrement |
| `expiration_piece` | Non | `JJ/MM/AAAA` | Date valide |
| `numero_permis` | Voir plus bas | Numéro du permis de conduire (particulier) | Chiffré ; le client devient aussi conducteur |
| `date_permis` | Non | Date d'obtention du permis, `JJ/MM/AAAA` | Date valide, dans le passé |
| `agence_origine` | Oui | Code de l'agence : `DJE`, `SFX`, `SOU`, `TUN` | Agence existante |
| `source` | Non | Source d'acquisition (bouche-à-oreille, site, agence…) | Texte libre court |

## Règles appliquées (D63)

1. **Simulation obligatoire** : le fichier est d'abord contrôlé sans aucune écriture ; le rapport liste les lignes importables, les doublons et les anomalies.
2. **Doublons** : même pièce, même permis ou même téléphone, dans le fichier ou avec un client déjà en base (comparaison par empreinte) : la ligne **n'est pas importée** et figure au rapport.
3. **Sans pièce ni permis** : la ligne est importée avec la mention « à compléter » ; le client **ne peut pas louer** tant que la pièce ou le permis n'est pas saisi (D40).
4. **Anomalie** (colonne obligatoire vide, valeur hors liste, date invalide) : ligne non importée, au rapport avec le numéro de ligne et la colonne en cause ; **la valeur n'est jamais recopiée** dans le rapport.
5. Import par paquets de 200 lignes ; une reprise après interruption n'importe jamais deux fois la même ligne.
6. Rapport téléchargeable par le super admin seul, conservé sur le disque privé, et journalisé.
