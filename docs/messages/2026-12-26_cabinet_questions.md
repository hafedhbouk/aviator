# Message au cabinet comptable — Questions en attente de réponse

| Élément | Valeur |
| --- | --- |
| Destinataire | Cabinet d'expertise comptable d'Aviator |
| Expéditeur | Hafedh Boukthir |
| Rédigé le | 26/12/2026 |
| Statut | Brouillon, à relire et à envoyer par Hafedh ; mois de test des exports à joindre |
| Source | `docs/questions_ouvertes.md` (version du 27/12/2026, Q151 à Q159 comprises) : questions ouvertes ou répondues en partie dont le cabinet est destinataire |
| Envoyés à part | Direction : `2026-12-26_direction_questions.md` ; conseil juridique : `2026-12-26_conseil_juridique_questions.md` |

---

**Objet : Aviator, questions sur la facturation et les exports comptables**

Madame, Monsieur,

L'application de gestion d'Aviator applique le référentiel fiscal v1.0 que vous avez établi. Quelques points n'y sont pas tranchés. En attendant votre réponse, l'application applique la valeur indiquée sous chaque question (« En attendant »). Aucune règle fiscale n'est appliquée sans votre confirmation écrite.

Une réponse courte suffit, par exemple « Q86 : d'accord ». Le numéro de chaque question permet de suivre la réponse. Certaines questions sont aussi posées à la direction ou au conseil juridique ; elles sont signalées.

## 1. Nécessaire à la mise en service

**Acceptation des exports.** Nous vous transmettons les exports d'un mois de test (journaux des ventes, des encaissements, des cautions, des dépenses et des avoirs, en XLSX et en CSV). Pouvez-vous nous confirmer qu'ils conviennent, ou nous dire ce qu'il faut changer ? Nous vous demanderons la même vérification sur un mois réel en recette.

**Q1 et Q82 — Format des exports.** Quel logiciel utilisez-vous ? Séparateur du CSV, format des dates, codes comptables éventuels ? Le journal des ventes doit-il avoir une ligne par facture, ou une ligne par facture et par taux de TVA ?
En attendant : CSV en UTF-8 avec le séparateur `;`, dates au format JJ/MM/AAAA, sans code comptable ; une ligne par facture et par taux de TVA.

**Q80 — Remise des exports** (aussi posée à la direction). Comment souhaitez-vous recevoir les exports, puisque vous n'êtes pas utilisateur de l'application et que l'e-mail en est exclu ?
En attendant : l'admin génère les exports par période et vous les remet.

**Q87 et Q30 — Numérotation des factures.** La direction a choisi le 18/11/2026 une série distincte pour les avoirs et un format avec l'année pour les deux séries, chacune avec un compteur continu ; votre référentiel prévoit `AVI-{numéro}`. (a) Le format avec l'année, `AVI-{année}-{numéro}` (et `AV-{année}-{numéro}` pour les avoirs), avec un compteur continu, est-il admis à la place du format validé `AVI-{numéro}` ? (b) Une remise à zéro annuelle sera-t-elle souhaitée un jour ? (c) Les factures complémentaires (retard, dommages, kilomètres) restent-elles dans la série `AVI-` ?
En attendant : (a) format validé `AVI-{numéro}` ; (b) pas de remise à zéro ; (c) série `AVI-`.

**Q16 — Facturation électronique (TTN).** Selon votre référentiel, Aviator est dans la situation B (demande d'adhésion déposée). Nous demandons à la direction la date et la preuve du dépôt. Faut-il prévoir autre chose de votre côté avant la mise en service ?

### Reprise de l'ancien système

**Q109 — Sommes déjà reçues sur un contrat en cours à la bascule.** Comment les traiter pour qu'elles ne soient comptées qu'une fois ?
En attendant : enregistrées comme « encaissement repris », déduites de la facture de retour, hors caisse du jour, avec la date et le reçu d'origine ; elles apparaissent dans l'export des encaissements avec le mode « Reprise de l'ancien système ».

**Q110 — Impayés de l'ancien système.** Peuvent-ils rester des créances reprises, avec leur numéro d'origine, hors des séries `AVI-` et `AV-` et du journal des ventes ?
En attendant : oui ; leurs encaissements figurent dans l'export des encaissements, avec le numéro d'origine suivi de « (ancien système) ».

**Q111 — Cautions en espèces à la bascule** (aussi posée à la direction). Sont-elles comptées dans le fond de caisse de départ de chaque agence ?
En attendant : non, elles sont suivies à part, comme cautions détenues.

## 2. Factures et TVA

**Q86 — Arrondi de la TVA.** Le référentiel fixe la méthode de calcul, pas le mode d'arrondi au millime. Demi supérieur (0,0285 → 0,029) ou autre ?
En attendant : demi supérieur.

**Q85 — Livraison et kilomètres supplémentaires.** Le référentiel ne donne aucun code fiscal pour l'option « livraison » ni pour les kilomètres supplémentaires. Quel code et quelle TVA ?
En attendant : ni l'un ni l'autre n'est facturé.

**Q96 — Justificatif d'une ligne à règle conditionnelle.** Protection commerciale, réduction de franchise, réparation, frais de gestion : faut-il un justificatif rattaché à la ligne pour valider la facture, comme pour une ligne exonérée ou hors champ ?
En attendant : oui, pour toute ligne à règle conditionnelle.

**Q97 — Timbre fiscal d'un avoir.** Un avoir partiel reprend-il une part du timbre ? L'avoir qui solde la facture reprend-il son timbre ?
En attendant : aucun timbre sur un avoir partiel ; l'avoir qui solde la facture reprend le timbre (1,000 DT) et le reste exact de la TVA, de sorte que la somme des avoirs égale la facture au millime.

**Q79 — Facture annulée sans avoir.** Dans quel cas une facture peut-elle être annulée sans avoir ?
En attendant : seulement une facture numérotée jamais remise au client, avec un motif obligatoire ; son numéro est conservé. Toute facture remise se corrige par un avoir.

**Q34 — Prix HT ou TTC** (aussi posée à la direction). Les prix des grilles et des options sont-ils saisis HT ou TTC ?
En attendant : HT.

**Q50 — Moment de la facture** (aussi posée à la direction). Facture au départ ou au retour ? Une facture par mois pour les longues durées ?
En attendant : au retour, plus une facture complémentaire si besoin ; au-delà de 30 jours, une facture par période de 30 jours.

**Q95 — Répartition sur les lignes de la facture** (aussi posée à la direction). (a) La remise d'un contrat se répartit-elle entre la location et les options au prorata de leur montant ? (b) Pour une location de plus de 30 jours, chaque facture reprend-elle les jours exacts pour la location, et un prorata pour les options et la remise ? (c) Une période peut-elle être facturée dès son début ?
En attendant : (a) au prorata, le millime restant sur la ligne la plus élevée ; (b) oui, la somme des factures égale le contrat au millime ; (c) oui, la dernière période seulement au retour.

**Q40 — Acompte à la réservation** (aussi posée à la direction). Quel document remettre (reçu, facture d'acompte) ?
En attendant : acompte enregistré sur la réservation et déduit de la facture finale ; aucun document fiscal émis.

**Q51 — Retenue sur caution.** Une retenue sur caution règle-t-elle la facture de frais, qui entre alors dans le chiffre d'affaires ?
En attendant : oui ; la caution elle-même reste hors chiffre d'affaires.

**Q81 — Paiement de plusieurs factures** (aussi posée à la direction). Un paiement est proposé sur la facture la plus ancienne d'abord, puis confirmé par l'agent ; la part non imputée reste un acompte. D'accord ?

## 3. Exports et clôture des périodes

**Q100 — Avoirs dans le journal des ventes.** Les avoirs doivent-ils figurer seulement dans leur journal, ou aussi en négatif dans le journal des ventes ?
En attendant : seulement dans leur journal.

**Q103 — Facture annulée dans le journal des ventes.** Avec ses montants et le statut « Annulée », ou avec des montants à zéro ?
En attendant : avec ses montants et le statut « Annulée » (le choix se règle sans développement).

**Q104 — Acompte imputé le mois suivant.** L'imputation d'un acompte à une facture du mois suivant n'apparaît dans aucun journal. Faites-vous ce lettrage vous-mêmes, ou faut-il une ligne d'imputation ?
En attendant : aucune ligne ; un mois exporté ne change pas.

**Q83 — Réouverture d'une période close.** Une période close peut-elle être rouverte, ou toute correction passe-t-elle par un avoir dans la période ouverte ?
En attendant : correction par avoir ; réouverture exceptionnelle par le super admin, avec motif et nouvelle version des exports.

**Q101 — Portée de la clôture** (aussi posée à la direction). La clôture d'une période doit-elle aussi bloquer les mouvements de caution et les dépenses du mois ?
En attendant : oui, pour que les journaux d'une période close restent identiques.

## 4. Statistiques de gestion

Ces chiffres servent au pilotage, pas à la comptabilité. Votre avis évite des écarts avec vos propres chiffres.

**Q57 — Charges HT ou TTC.** Les charges (loyers de leasing, entretien) sont-elles comptées HT ? La TVA est-elle récupérable ?
En attendant : les statistiques utilisent les montants HT.

**Q58 — Mois des charges** (aussi posée à la direction). Un loyer de leasing compte-t-il au mois de son échéance ? L'assurance annuelle est-elle répartie sur 12 mois ?
En attendant : oui pour les deux.

**Q19 et Q59 — Rentabilité d'un véhicule** (aussi posées à la direction). Apport réparti sur la durée du leasing, prix d'achat réparti sur la durée de détention prévue (48 mois par défaut) ; pour un crédit, seuls les intérêts sont comptés, pour ne pas compter le capital deux fois. D'accord ?

## 5. Pour information : deux natures de dépense

**Q155 — Frais des transferts entre agences** (posée à la direction). Pour enregistrer les frais d'un transfert de véhicule entre agences, deux natures de dépense s'ajoutent : « Péage » et « Convoyage » (prestataire). Elles apparaîtront dans la colonne « Nature » du journal des dépenses. Le traitement ne change pas : montants et TVA de la pièce, saisis comme pour toute dépense. Merci de nous signaler si ces libellés vous posent problème.

## 6. Amendes

**Q135 — Refacturation des amendes au client** (aussi posée au conseil juridique). Quel traitement fiscal pour une amende refacturée au client, et pour d'éventuels frais de gestion ?
En attendant : la refacturation est désactivée jusqu'à votre confirmation écrite et la clause du contrat validée par le conseil juridique.

Nous restons à votre disposition pour en parler.

Bien cordialement,

Hafedh Boukthir
