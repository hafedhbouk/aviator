# Écrans · Facturation, encaissements et cautions (modules E et F)

Profils : **SA** · **AS** (toutes agences) · **AG** (son agence ; pas d'annulation de facture, 3). Montants en DT, 3 décimales. Les taux de taxe affichés dans les maquettes sont **de démonstration** : ils viennent du référentiel fiscal v1.0 saisi dans le paramétrage (A-08).

---

## BO-Factures · Factures et avoirs

| | |
| --- | --- |
| Maquette | `BO-Factures` · 1 440 px · capture : [BO-Factures.png](../captures/BO-Factures.png) |
| Profils | SA, AS, AG (son agence ; menu « Factures » et « Impayés ») |
| Filament | `InvoiceResource` · `ListInvoices` |
| Exigences | A-07, E-01, E-03, E-04, E-07, RG-06, RG-07 |

**Structure.**

1. H1 « Factures et avoirs », sous-titre « Numérotation unique pour les 4 agences, continue et sans trou · série distincte pour les avoirs (A-07) » ; actions « Journal de caisse » (→ BO-Caisse), « Exporter ».
2. Tuiles : Facturé HT du mois · Encaissé · **Reste à encaisser** (« dont 5 169,500 DT échus depuis plus de 30 jours ») · Avoirs du mois.
3. **Impayés par ancienneté (E-07)** : barre de répartition (< 15 j, 15 à 30 j, 30 à 60 j, > 60 j) et montant total échu.
4. Pastilles : Toutes · Brouillons · À encaisser · Impayées > 30 j · Payées · Avoirs ; le menu « Impayés et relances » ouvre cet écran filtré.
5. Tableau : N° · Date · Client · Contrat · Agence · HT · TTC · Payé · Solde · Statut ; pied : « ▣ document validé : jamais modifié ni supprimé (RG-06) · correction par avoir · montants en DT, 3 décimales ».

**Règles.** Brouillon sans numéro définitif ; numéro attribué **à la validation**, dans une transaction (RG-07). Pas de bouton « Supprimer » sur une facture validée, nulle part.

**États.** Vide : « Aucune facture sur la période ». Période clôturée : `x-av.state locked` sur la période (RG-12).

**Responsive.** Smartphone (◐) : cartes (n°, client, TTC, solde, statut) ; pas d'export.

**Dépendances.** BO-Facture-Detail, BO-Avoir, BO-Caisse, BO-Exports.

---

## BO-Facture-Detail · Facture

| | |
| --- | --- |
| Maquette | `BO-Facture-Detail` · 1 440 px (FA-000125, partiellement payée) · capture : [BO-Facture-Detail.png](../captures/BO-Facture-Detail.png) |
| Profils | SA, AS, AG (son agence ; « Créer un avoir » réservé à SA et AS, 3) |
| Filament | `InvoiceResource` · `ViewInvoice` |
| Exigences | E-01, E-03 à E-06, E-08, E-10, A-01, A-08, RG-05, RG-06 |

**Structure.**

1. En-tête : H1 « Facture FA-000125 » + badge ; « Hannibal Tours SARL · contrat CT-00205 · agence de Djerba · validée le 26/11/2026 à 17:42 » ; actions « PDF », « Envoyer par e-mail » (E-10), « Créer un avoir », « Enregistrer un encaissement » (principal).
2. Bandeau `locked` : « ▣ Facture validée, verrouillée. Elle ne peut être ni modifiée ni supprimée ; toute correction passe par un avoir lié (RG-06). »
3. **Aperçu de la facture** (gauche, format A4 réduit) : émetteur (raison sociale, matricule fiscal, siège), client (matricule fiscal, adresse), date, contrat, période, véhicule ; lignes Désignation / Qté / P.U. HT / Total HT ; taxes par taux ; timbre ; total TTC ; mentions légales « selon le référentiel fiscal v1.0 ».
4. **Règlement** (droite) : TTC, payé, solde, barre de progression.
5. **Encaissements (E-06)** : date, mode, référence, montant.
6. **Relances (E-08)** : historique (date, canal, auteur) + « Relancer ».

**Encaissement.** Modale : montant (pré-rempli au solde, modifiable pour un paiement partiel), mode (espèces, chèque, carte, virement, traite), référence, date ; imputation sur la facture ; reçu. Refusé si la période est clôturée (RG-12).

**Dépendances.** BO-Factures, BO-Avoir, BO-Caisse, BO-Contrat-Detail, BO-Client-Fiche.

---

## BO-Avoir · Nouvel avoir

| | |
| --- | --- |
| Maquette | `BO-Avoir` · 1 440 px (sur FA-000124) · capture : [BO-Avoir.png](../captures/BO-Avoir.png) |
| Profils | SA, AS |
| Filament | Action « Créer un avoir » de `ViewInvoice` → page `CreateCreditNote` |
| Exigences | E-04, D-08, RG-06, RG-07 |

**Structure.** H1 « Nouvel avoir », sous-titre « Sur la facture validée FA-000124 · Amine Ben Salah · contrat CT-00209 · l'avoir reste lié à la facture d'origine (E-04) ».

1. **Lignes de la facture à créditer** : tableau Désignation / Facturé HT / Montant crédité HT ; par ligne, contrôle segmenté « Totalité · 30,000 DT » / « Partiel · 15,000 DT » ou « non crédité » ; aide « Avoir total : cochez toutes les lignes ».
2. **Motif de l'avoir *** : `radio-card` Prestation non effectuée · Erreur de tarif · Geste commercial · Restitution anticipée (D-08).
3. **Aperçu de l'avoir** (collant) : numéro (« attribué à la validation »), facture d'origine et son TTC, total HT crédité, taxes, total TTC crédité ; « Un avoir ne peut pas dépasser le montant facturé. La facture FA-000124 n'est pas modifiée. » ; « Valider l'avoir ».

**Validation.** Confirmation « Valider l'avoir ? Le numéro définitif sera attribué… » ; succès : bandeau `success` « Avoir AV-000019 validé. Numéro attribué à la validation, à la suite d'AV-000018, sans trou (RG-07). Il est verrouillé comme la facture. »

**Dépendances.** BO-Facture-Detail, BO-Factures, BO-Exports.

---

## BO-Caisse · Encaissements et caisse

| | |
| --- | --- |
| Maquette | `BO-Caisse` · 1 440 px (Sousse, 28/11/2026) · capture : [BO-Caisse.png](../captures/BO-Caisse.png) |
| Profils | AG (sa caisse) · SA, AS (toutes, lecture et contrôle) |
| Filament | Page libre `CashRegisterPage` |
| Exigences | E-06, E-09, F-01, F-07, RG-12 |

**Structure.**

1. En-tête : H1 « Caisse du samedi 28/11/2026 » + badge ● Ouverte ; « Agence de Sousse · ouverte à 08:02 · fonds de caisse 200,000 DT (E-09) » ; « ‹ 27/11 » (jour précédent), « + Encaissement ».
2. Tuiles par mode : Espèces · Chèque · Carte · Virement · Total encaissé (« hors cautions »).
3. **Encaissements du jour** : Heure · Client · Document (lien) · Mode · Montant.
4. **Mouvements de cautions** (« suivis à part, hors chiffre d'affaires, F-07 ») : caution reçue (+), restituée (−), retenue (◷ en attente).
5. **Clôture de la caisse espèces** : fonds à l'ouverture, encaissements en espèces, cautions en espèces reçues et restituées, **espèces attendues** ; « Espèces comptées » en deux choix rapides (« Conforme » / « Avec écart ») ou saisie ; écart affiché (« ▲ Écart de −5,000 DT : il sera indiqué sur le journal de caisse et visible du siège ») ; « Clôturer la caisse du jour ».

**Règles.** Une caisse clôturée est en lecture seule ; l'écart est journalisé (J-04) et visible du siège.

**Responsive.** Smartphone (◐) : tuiles 2 × 2, listes en cartes, clôture accessible.

**Dépendances.** BO-Facture-Detail, BO-Caution-Detail, BO-Exports.

---

## BO-Cautions · Cautions

| | |
| --- | --- |
| Maquette | `BO-Cautions` · 1 440 px · capture : [BO-Cautions.png](../captures/BO-Cautions.png) |
| Profils | SA, AS, AG (son agence) |
| Filament | `DepositResource` · `ListDeposits` |
| Exigences | F-01, F-02, F-07, F-08, RG-08 |

**Structure.** H1 « Cautions », sous-titre « Suivies à part, jamais comptées dans le chiffre d'affaires (F-07) · restitué + retenu ≤ reçu (RG-08) ». Tuiles (en cours, à restituer, retenues à approuver, ancienneté). Pastilles : Toutes · Reçue · À restituer · Retenue à approuver · Partiellement compensée · Restituée. Tableau : Contrat · Client · Mode · Agence · Reçu · Restitué · Retenu · Âge · État.

**Dépendances.** BO-Caution-Detail, BO-Contrat-Detail.

---

## BO-Caution-Detail · Caution

| | |
| --- | --- |
| Maquette | `BO-Caution-Detail` · 1 440 px (CT-00211, vue super admin) · capture : [BO-Caution-Detail.png](../captures/BO-Caution-Detail.png) |
| Profils | SA (approbation) · AS, AG (demande, restitution) |
| Filament | `DepositResource` · `ViewDeposit` |
| Exigences | F-02 à F-06, RG-08, J-04 |

**Structure.**

1. En-tête : H1 « Caution · CT-00211 » + badge ; client, véhicule, agence, mode et référence ; « Reçu de restitution (PDF) ».
2. Barre empilée reçu / restitué / retenu + rappel RG-08.
3. **Retenue en attente d'approbation (F-05)** (fond `approval-50`) : montant, motif, demandeur et heure, **justificatifs (F-04)** (photo, état des lieux de retour, facture de frais) ; « Refuser la retenue » (`danger-soft`, motif obligatoire) et « Approuver la retenue de … » (principal), **visibles pour le super admin seulement**. Pour l'agence : `x-av.state pending` « Retenue en attente · Demande envoyée au super admin le … ».
4. **Restitution du solde** : montant restituable calculé par le serveur, mode, « Restituer … » (désactivé tant que la retenue n'est pas décidée) ; reçu imprimable (F-03).
5. **Mouvements** : historique (reçue, retenue demandée, approuvée, restituée).

**Règles.** Double restitution impossible ; restitué + retenu ≤ reçu (RG-08), recalculé et verrouillé côté serveur à chaque mouvement.

**Dépendances.** BO-Cautions, BO-Restitution, BO-Facture-Detail, BO-Dashboard-SA.
