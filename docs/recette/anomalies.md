# Registre des anomalies — recette du lot 1

Pour : les testeurs (inscription) et le responsable technique (traitement).

Une ligne par anomalie, inscrite par le testeur dès qu'il la constate. Le numéro (A-001, A-002…) est reporté dans le cahier de recette. Aucune donnée personnelle réelle dans la description : écrire « client de test n° 12 », jamais un nom, un téléphone ou une pièce d'identité.

## Gravité

| Gravité | Définition | Effet sur le procès-verbal |
| --- | --- | --- |
| **Bloquante** | Empêche une opération essentielle (réserver, faire un départ ou un retour, facturer, encaisser, clôturer la caisse, exporter), produit un montant ou une taxe faux, ou expose une donnée à qui n'y a pas droit | Aucun procès-verbal signé tant qu'une anomalie bloquante reste ouverte |
| **Majeure** | Gêne une opération sans l'empêcher, avec un contournement documenté | Acceptée au procès-verbal seulement avec une échéance de correction |
| **Mineure** | Libellé, présentation, confort | Listée ; corrigée selon la charge disponible |

La gravité est proposée par le testeur, puis confirmée par le responsable technique. En cas de désaccord, la direction tranche.

## Cycle de vie

**Ouverte** → **Corrigée** (version qui contient la correction, test automatisé ajouté) → **Vérifiée** (le testeur refait l'étape dans cette version) → **Close**.

Une anomalie peut aussi être **Rejetée** : c'est le comportement prévu, avec la référence de la règle ou de la décision. Elle peut aussi être **Reportée au lot 2**, sur décision de la direction.

## Registre

| N° | Date | Version | Testeur | Profil, agence | Écran, scénario | Étapes et constat | Attendu | Gravité | État | Version corrigée | Test ajouté | Vérifiée le |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A-001 | | | | | | | | | | | | |
