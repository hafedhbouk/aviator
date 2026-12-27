# Message à la direction — Questions en attente de réponse

| Élément | Valeur |
| --- | --- |
| Destinataire | Direction d'Aviator |
| Expéditeur | Hafedh Boukthir |
| Rédigé le | 26/12/2026 |
| Statut | Brouillon, à relire et à envoyer par Hafedh |
| Source | `docs/questions_ouvertes.md` (version du 27/12/2026, Q151 à Q159 comprises) : questions ouvertes ou répondues en partie dont la direction est destinataire |
| Envoyés à part | Cabinet : `2026-12-26_cabinet_questions.md` ; conseil juridique : `2026-12-26_conseil_juridique_questions.md` |

---

**Objet : Questions en attente de votre réponse avant la mise en service**

Madame, Monsieur,

L'application de gestion est prête à être installée en recette. Plusieurs points attendent encore votre réponse. Pour ne pas bloquer le travail, l'application applique en attendant une valeur prudente, que le super admin peut modifier sans développement. Elle est indiquée sous chaque question (« En attendant »).

Les questions sont classées par urgence. La partie 1 conditionne la mise en service : sans réponse, nous ne pouvons pas démarrer. Les parties suivantes demandent seulement de confirmer ou de corriger la valeur appliquée. Une réponse courte suffit, par exemple « Q32 : d'accord » ou « Q42 : 23 ans ». Le numéro de chaque question permet de suivre la réponse.

Certaines questions sont aussi posées au cabinet comptable ou au conseil juridique ; elles sont signalées.

## 1. Nécessaire à la mise en service du lot 1

**Q7 — Calendrier.** Quelle date de mise en service visez-vous pour l'application de gestion ? Quel horizon pour l'espace client en ligne ?

**Q112 — Bascule.** Date et heure de la bascule ; gel de l'ancien système ; réservations à venir saisies à la main ou importées ; qui conserve la copie mensuelle des sauvegardes, et sur quel support (en Tunisie) ?
En attendant : bascule un lundi matin, ancien système en lecture seule dès la veille, réservations à venir saisies à la main par les agences, copie mensuelle par le super admin sur un disque chiffré conservé en Tunisie.

**Q114 — Adresse de l'application.** Quelle adresse pour l'application de gestion ?
En attendant : `gestion.aviator.tn`.

**Q2 — Compte super admin.** Qui détient le compte super admin ? Souhaitez-vous un second compte de secours ?
En attendant : un seul compte. Recommandation : un compte de secours désactivé, que le responsable technique peut réactiver, avec trace de chaque réactivation.

**Q18 — Fichier des clients.** Pouvez-vous nous transmettre le fichier actuel des quelque 1 000 clients (ou un échantillon anonymisé), pour répéter la reprise ? Un modèle de colonnes est prêt.

**Q21 — Autres données à reprendre.** Véhicules, contrats en cours, impayés, cautions détenues : dans quel fichier et sous quel format ?

**Q12 — Contrats de leasing en cours.** Pour chaque véhicule : société de leasing, échéancier, apport, valeur résiduelle.
En attendant : saisie à la main par l'admin, ou import d'un fichier Excel à la reprise.

**Q16 — Facturation électronique (TTN)** (le cabinet en est aussi informé). Vous nous avez indiqué que la demande d'adhésion à TTN est déposée. Pouvez-vous nous transmettre la date de dépôt et une copie de la preuve, le délai annoncé par TTN et le type de certificat de signature prévu ? La preuve du dépôt doit être conservée tant que les factures restent sur papier.

**Q113 — Contrat non validé** (aussi posée au conseil juridique). La production peut-elle démarrer avec un contrat dont le PDF porte la mention « Modèle non validé » ?
En attendant : non, le démarrage reste bloqué tant que le modèle de contrat n'est pas validé (Q15, conseil juridique).

**Q67 — Déclaration à l'INPDP** (aussi posée au conseil juridique). La déclaration du traitement des données des clients est-elle faite, et qui s'en charge ?
En attendant : pas de mise en production sans le récépissé.

**Q72 — Tablettes des agences.** Modèle, système, navigateur, appareil photo ? Faut-il les acheter (achat non chiffré) ? Un essai sur une tablette d'agence est nécessaire avant la mise en service.
En attendant : écrans conçus pour une tablette de 10 pouces en portrait, sous Chrome (Android) ou Safari (iPad).

**Q9 — Téléphones.** Le super admin et les agences ont-ils des téléphones Android ou iPhone ? Les notifications sur iPhone demandent iOS 16.4 ou plus.
En attendant : essais sur un Android récent et un iPhone récent.

**Q6 — Logo et charte graphique.** Pouvez-vous nous transmettre le logo et la charte d'Aviator ?
En attendant : couleurs et icônes provisoires.

## 2. Valeurs appliquées à confirmer ou à corriger

### 2.1 Tarifs et réservations

**Q10 — Grilles tarifaires et remises.** Grilles par agence et par saison ? Seuil de remise accordé aux agences ?
En attendant : une grille par catégorie et par saison, commune aux 4 agences, avec un tarif propre à une agence possible. Seuil de remise à 0 % : toute remise passe par l'approbation du super admin.

**Q32 — Jours facturés.** Par tranches de 24 h à partir de l'heure de départ, ou par jours du calendrier ?
En attendant : tranches de 24 h, avec la tolérance de retard de Q14 sur la dernière.

**Q33 — Location longue et changement de saison.** Une location de 10 jours paie-t-elle le prix journalier de la tranche « 8 à 14 jours » pour chaque jour ? Une location à cheval sur deux saisons ?
En attendant : le prix de la tranche de durée s'applique à tous les jours, et chaque jour suit le prix de sa saison.

**Q34 — Prix HT ou TTC** (aussi posée au cabinet). Les prix des grilles et des options sont-ils saisis hors taxes ou toutes taxes comprises ?
En attendant : hors taxes.

**Q88 — Validité des grilles.** Un prix s'applique-t-il selon le jour loué ou selon la date de la réservation ? Existe-t-il une durée maximale de location ?
En attendant : selon le jour loué ; une réservation garde le prix calculé à sa création ; pas de durée maximale.

**Q90 — Règles de réservation et alertes.** Durée minimale d'une location ? Préavis minimal avant le départ ? Expiration d'une réservation non confirmée ? Combien de jours avant l'échéance alerter sur l'assurance, la visite technique, l'entretien et la fin de leasing, et qui alerter ?
En attendant : aucune durée minimale, aucun préavis, aucune expiration automatique ; alertes d'échéance désactivées (destinataire proposé : l'admin du siège) ; alertes de retard et d'approbation actives.

**Q36 — Surréservation.** Pour une réservation par catégorie, sans véhicule précis, peut-on réserver plus de véhicules qu'il n'y en a de libres ?
En attendant : non.

**Q37 — Réservation pour une autre agence.** Une agence peut-elle créer une réservation au départ d'une autre agence ?
En attendant : non, seule l'agence de départ la crée ; les autres voient les disponibilités.

**Q38 — Planning des autres agences.** Le nom du client y est-il affiché ?
En attendant : non, seulement « Occupé ».

**Q39 — Client absent au départ.** Au bout de combien de temps libérer le véhicule ? Que devient l'acompte ?
En attendant : « non présenté » proposé après 2 h et confirmé par l'agence ; sort de l'acompte décidé au cas par cas.

**Q41 — Délai de préparation entre deux locations.** Une seule valeur ou une par catégorie ? S'applique-t-il aussi à un transfert ?
En attendant : 60 minutes, modifiable par catégorie.

**Q49 — Numéros des réservations et des contrats.** Un format particulier ?
En attendant : `RES-2027-00001` et `CTR-2027-00001`, numérotation commune aux agences.

**Q93 — Remise sur un contrat en cours.** Une remise accordée en cours de location (prolongation, geste commercial) passe-t-elle aussi par l'approbation du super admin ?
En attendant : oui, avec le même seuil.

### 2.2 Contrats et états des lieux

**Q14 — Retard, retour anticipé et caution.** Règles de retard ? Remboursement d'un retour anticipé ? Montant et mode de la caution par catégorie ?
En attendant : 60 minutes de tolérance, puis une journée de plus au tarif du contrat ; pas de remboursement d'un retour anticipé ; caution saisie à chaque contrat, faute de montant par catégorie.

**Q91 — Retard facturé à l'heure.** Si vous voulez facturer le retard à l'heure : quel tarif horaire par catégorie, et avec un plafond d'une journée ?
En attendant : retard facturé à la journée seulement.

**Q42 — Conducteur.** Âge minimum et ancienneté du permis, par catégorie ? Permis étrangers acceptés ?
En attendant : 21 ans et 2 ans de permis ; permis étranger accepté et signalé à l'agent.

**Q47 — Conducteur principal.** Le client particulier est-il automatiquement le conducteur principal ? Pour une entreprise, qui conduit ?
En attendant : un conducteur principal est obligatoire ; ce peut être le client lui-même ; pour une entreprise, une personne désignée.

**Q43 — Kilométrage.** Forfait par jour ou par contrat ? Prix du kilomètre supplémentaire ?
En attendant : kilométrage illimité.

**Q44 et Q92 — Carburant.** Règle du plein (même niveau au retour) ? Prix du litre manquant et frais de service ? Capacité des réservoirs saisie par véhicule ou par catégorie ?
En attendant : niveau relevé en huitièmes ; aucun frais de carburant calculé tant que le prix du litre et la capacité du réservoir (par véhicule) ne sont pas saisis.

**Q45 — Dommages** (aussi posée au conseil juridique). Comment chiffrer un dommage (devis, barème) ? Quelle franchise par catégorie, et comment la « franchise réduite » la modifie-t-elle ?
En attendant : montant saisi à la main avec justificatif, plafonné par la franchise de la catégorie (sans plafond si elle n'est pas saisie).

**Q94 — Options lors d'une prolongation.** Siège enfant, GPS : prolongés au même prix ? Le plafond par location couvre-t-il toute la durée prolongée ?
En attendant : oui, au prix du contrat, plafond appliqué à toute la durée.

**Q73 — Retour hors des heures d'ouverture** (boîte à clés). Quelle heure de retour retenir ?
En attendant : l'heure déclarée par le client, saisie à l'ouverture suivante et mentionnée dans l'état des lieux.

**Q29 — Cas non prévus par le cahier des charges.** Peut-on suivre ces cas : sinistre ou vol pendant une location, panne d'un véhicule réservé, immobilisation longue, épave, assurance expirée pendant une location ?
En attendant : ces cas sont gérés et tracés ; la réservation concernée est signalée à l'agence pour réaffectation.

**Q26 — Retour dans une autre agence.** Si vous décidez de développer le retour dans une autre agence (hors avenant), qui fait l'état des lieux, la facture et l'encaissement ?
En attendant : rien n'est développé. Si c'est retenu, l'agence de retour recevrait un droit limité sur le contrat, qui resterait rattaché à l'agence de départ.

### 2.3 Factures, caisse et cautions

**Q50 — Moment de la facture** (aussi posée au cabinet). Au départ ou au retour ? Une facture par mois pour les longues durées ?
En attendant : au retour, avec une facture complémentaire si besoin ; au-delà de 30 jours, une facture par période de 30 jours.

**Q95 — Répartition sur les lignes de la facture** (aussi posée au cabinet). La remise d'un contrat se répartit-elle entre la location et les options ? Pour une location de plus de 30 jours, chaque période peut-elle être facturée dès son début ?
En attendant : remise répartie au prorata ; périodes facturées dès leur début, la dernière au retour.

**Q40 — Acompte à la réservation** (aussi posée au cabinet). Quel document remettre ? L'acompte est-il remboursé en cas d'annulation ?
En attendant : acompte enregistré sur la réservation puis déduit de la facture ; aucun document fiscal.

**Q81 — Paiement de plusieurs factures** (aussi posée au cabinet). Un paiement est proposé sur la facture la plus ancienne d'abord, puis confirmé : d'accord ?

**Q89 — Conditions de paiement.** Paiement comptant pour tous ? Un délai pour les entreprises ?
En attendant : comptant pour tous ; un délai par entreprise serait chiffré à part.

**Q52 — Approbations du super admin.** Toutes les retenues sur caution passent-elles par lui, ou seulement au-delà d'un seuil ? Que faire s'il ne répond pas alors que le client attend ? Un suppléant ? Seuil de remise en % ou en montant ?
En attendant : toutes les retenues ; seuil de remise en %, par profil, à 0 % ; pas de suppléant ; une demande sans réponse reste en attente.

**Q53 — Relance des impayés.** Par quel moyen, puisqu'il n'y a ni SMS ni e-mail ?
En attendant : relance par téléphone ou courrier, notée dans l'historique ; notification au client avec l'espace client.

**Q54 — Caution par carte.** Sans terminal relié à l'application, suffit-il de noter la référence d'autorisation ?
En attendant : oui, sans aucune donnée de la carte.

**Q55 — Caisse.** Fond de caisse, qui clôture, comment traiter un écart ?
En attendant : clôture quotidienne par l'agent ; écart saisi avec un motif, visible par l'admin.

**Q56 — Reçu de caution.** Faut-il un reçu numéroté pour la caution et sa restitution ?
En attendant : oui, numéroté `CAU-2027-00001`.

**Q111 — Cautions en espèces à la bascule** (aussi posée au cabinet). Sont-elles comptées dans le fond de caisse de départ ?
En attendant : non, suivies à part comme cautions détenues.

**Q80 — Remise des exports au cabinet** (aussi posée au cabinet). Le cabinet n'utilise pas l'application et l'e-mail en est exclu : comment lui remettre les exports comptables ?
En attendant : l'admin génère les exports par période et les remet au cabinet. Option possible : un accès « cabinet » limité aux exports.

**Q101 — Clôture d'une période** (aussi posée au cabinet). La clôture d'un mois exporté doit-elle aussi bloquer les mouvements de caution et les dépenses de ce mois ?
En attendant : oui, pour que les exports d'un mois clos restent identiques.

**Q25 — Factures par e-mail.** Le cahier prévoit l'envoi des factures par e-mail, alors que l'e-mail est réservé à la sécurité des comptes. Faut-il le maintenir ?
En attendant : non ; facture remise en PDF au comptoir, puis disponible dans l'espace client.

**Q24 — Paiement en ligne.** Le cahier dit que le client peut « réserver, payer et suivre » ses locations en ligne, alors que le paiement en ligne est exclu. Corriger en « réserver et suivre » ?
En attendant : aucun paiement en ligne.

### 2.4 Statistiques, véhicules et alertes

**Q13 — Apports.** S'agit-il bien de l'apport initial à l'achat ou au leasing, et non d'apports d'associés ?
En attendant : apport initial seulement ; les apports d'associés relèvent de la comptabilité générale, hors périmètre.

**Q19 et Q59 — Rentabilité** (aussi posées au cabinet). Sur quelle durée répartir l'apport et le prix d'achat ? Pour un crédit, ne compter que les intérêts ?
En attendant : apport réparti sur la durée du leasing ; prix d'achat réparti sur 48 mois (modifiable par véhicule) ; pour un crédit, seulement les intérêts.

**Q58 — Mois des charges** (aussi posée au cabinet). Un loyer de leasing compte-t-il au mois de son échéance ? L'assurance annuelle est-elle répartie sur 12 mois ?
En attendant : oui pour les deux.

**Q105 — Mois du chiffre d'affaires.** Une location sur deux mois compte-t-elle au mois de la facture ?
En attendant : oui, comme dans les exports comptables.

**Q60 — Historique.** Reprend-on les chiffres des années passées pour comparer avec l'année précédente ?
En attendant : non ; comparaison possible un an après la mise en service.

**Q61 — Statistiques des agences.** L'agent voit-il le chiffre d'affaires de son agence ?
En attendant : non, seulement l'activité (départs, retours, retards, contrats).

**Q62 — Seuils d'alerte.** Âge et kilométrage de renouvellement, nombre de réparations sur 12 mois, entretien préventif ?
En attendant : alertes désactivées tant que les seuils ne sont pas saisis.

**Q142 — Recommandation de renouvellement.** « Céder » quand deux seuils sont atteints ou proches, dont un atteint ; « proche » à moins de 5 % ; levée d'option recommandée si elle est remboursée en 12 mois au plus : d'accord ? Ce n'est qu'une recommandation, la décision reste la vôtre.

**Q28 — Statut « Réservé ».** Le statut d'un véhicule décrit son état du moment : « Réservé » signifie qu'il part dans les 24 heures. Les disponibilités se calculent toujours sur les dates. D'accord ?

### 2.5 Clients, accès et sécurité

**Q4 — Téléphone du client.** L'agent voit-il le téléphone d'un client pendant une location en cours ?
En attendant : oui, seulement pour un contrat en cours de son agence, et chaque consultation est tracée.

**Q17 — Recommandations et liste noire** (aussi posée au conseil juridique). Niveaux, motifs autorisés, durée de conservation d'une inscription ?
En attendant : les 4 niveaux du cahier, motifs choisis dans une liste fermée, aucune suppression automatique. La liste noire n'est pas utilisée en production sans l'avis du conseil juridique.

**Q98 — Avantages des clients recommandés.** Quels avantages (remise, caution réduite) et à quelles conditions ?
En attendant : aucun avantage automatique.

**Q99 — Réclamations.** Quel délai de traitement ? Faut-il prévenir le responsable ?
En attendant : 3 jours, sans notification.

**Q76 — Double authentification des agents.** Doit-elle être obligatoire pour les agents, comme pour le super admin et l'admin ? Nous le recommandons.
En attendant : désactivée ; le super admin peut l'activer à tout moment.

**Q107 — Journal d'audit.** L'admin du siège doit-il le consulter ?
En attendant : non, le super admin seul.

**Q77 — Durée de conservation des journaux** (aussi posée au conseil juridique). 1 an pour les connexions et les accès aux données des clients, 5 ans pour l'historique des documents : d'accord ?
En attendant : aucune suppression automatique.

**Q106 — Notifications et services étrangers** (aussi posée au conseil juridique). Les notifications passent par les services de Google, Apple ou Mozilla, à l'étranger, chiffrées et sans donnée personnelle. Est-ce acceptable ?
En attendant : oui à ces conditions ; les notifications peuvent être coupées.

**Q5 — Langues.** Les documents remis aux clients et l'espace client doivent-ils exister aussi en anglais ou en arabe ?
En attendant : français seulement. L'arabe demanderait un changement d'outil de génération des PDF.

## 3. Espace client et site public

Ces réponses sont nécessaires avant l'ouverture au public, pas avant la mise en service de l'application de gestion.

**Q22 — Réservation en ligne.** Confirmée tout de suite ou après validation de l'agence ? Jusqu'à quand le client peut-il modifier ou annuler ?
En attendant : validation par l'agence sous 24 h ; modification et annulation jusqu'à 48 h avant le départ.

**Q117 — Inscription sans e-mail.** La réservation d'un client inscrit par téléphone reste-t-elle « En attente » jusqu'à son premier passage à l'agence ?
En attendant : oui.

**Q118 — Suppression de compte** (aussi posée au conseil juridique). Qui traite les demandes, et dans quel délai ?
En attendant : le super admin, sous 30 jours.

**Q122 — Rappels au client.** À quelle heure envoyer le rappel la veille du départ et la veille du retour ?
En attendant : 18 h.

**Q116, Q119 et Q125 — Contenus et photos.** Photos et équipements de chaque catégorie, textes du site (services, « À propos », questions fréquentes, photos des agences, offres). Pour les photos des modèles déjà fournies, confirmez-vous qu'Aviator a le droit de les utiliser ?
En attendant : textes et visuels provisoires, marqués « à remplacer ».

**Q126 — Chiffres clés.** Années d'activité, nombre de véhicules, engagements.
En attendant : rien d'affiché au public.

**Q129 — Avis clients.** Avis réels à publier, avec l'accord écrit de chaque client.
En attendant : section masquée.

**Q120 — Fréquentation du site.** Souhaitez-vous la mesurer ? Un compteur simple, sans cookie ni service étranger, suffit-il ?
En attendant : aucune mesure.

## 4. Évolutions du parc

**Accords écrits.** Vous avez donné votre accord par téléphone pour l'avenant « Évolutions du parc » (10 000 DT HT, Q131) et pour son complément (8 000 DT HT, Q144). Pouvez-vous nous adresser ces deux accords par écrit ?

**Q133 — Check-list mécanique au retour.** Points proposés : pneus, freins, niveaux, voyants. Merci de les faire confirmer ou compléter par les agences.

**Q150 — Couleur des transferts au planning.** Si vous souhaitez une couleur propre aux transferts, elle doit être fixée avec la charte graphique (Q6).
En attendant : les transferts gardent l'affichage « Occupé », avec leur symbole ⇄.

### Transferts entre agences : suite du complément

Les réponses à Q152, Q153 et Q154 sont à nous donner en premier : elles changent le travail à faire.

**Q151 — Signature d'un convoyeur prestataire.** Un convoyeur extérieur, qui n'a pas de compte dans l'application, signe-t-il sur la tablette de l'agence, avec son nom saisi ?
En attendant : oui.

**Q152 — Signatures obligatoires.** Au départ et à l'arrivée d'un transfert, la signature de l'agent et celle du convoyeur sont-elles obligatoires ? Que faire si le convoyeur refuse de signer ou est absent ?
En attendant : les deux signatures sont demandées à chaque étape ; s'il en manque une, l'agent en note le motif sur le transfert.

**Q153 — État du véhicule au départ** (à voir aussi avec les agences). Pour comparer les dommages à l'arrivée, l'agent de départ marque-t-il les dommages sur le schéma, ou reprend-on ceux du dernier état des lieux du véhicule ?
En attendant : on reprend le dernier état des lieux, que l'agent de départ confirme ou complète ; les dommages ajoutés (au départ comme à l'arrivée) sont décrits par zone, sans schéma. Un schéma complet, comme à l'état des lieux, demanderait 0,5 à 1 jour de travail en plus.

**Q154 — Dommage découvert à l'arrivée.** Un dommage constaté à l'arrivée d'un transfert ne relève d'aucun contrat de location. Faut-il ouvrir un sinistre, le retenir sur la facture du prestataire, ou seulement le noter ?
En attendant : le dommage est noté sur le transfert et signalé au siège, qui peut ouvrir un sinistre ; rien n'est refacturé au convoyeur.
À noter : un dommage découvert à l'arrivée d'un transfert, s'il n'est pas réparé, doit être reporté à la main sur l'état des lieux de la location suivante. Souhaitez-vous qu'il y soit repris automatiquement ? (travail supplémentaire, hors du complément actuel)

**Q155 — Natures des frais** (le cabinet en est aussi informé). Pour enregistrer les frais d'un transfert, nous ajoutons deux natures de dépense : « Péage » et « Convoyage » (prestataire). D'accord ?
En attendant : les deux natures sont proposées ; elles comptent avec les autres charges dans les statistiques.

**Q156 — Agence qui supporte les frais.** Vous avez indiqué que les frais sont à la charge de l'agence qui demande le véhicule. Le carburant est souvent payé par l'agence de départ ou par le convoyeur : la dépense est-elle tout de même enregistrée au nom de l'agence demandeuse ?
En attendant : oui, avec la pièce rattachée au transfert.

**Q157 — Kilomètres du tableau mensuel.** Faut-il compter la distance prévue ou les kilomètres réellement parcourus (relevés du compteur) ?
En attendant : les kilomètres réels ; la distance prévue pour un transfert pas encore arrivé.

**Q158 — Tableau mensuel vu par une agence.** Que voit l'agent d'agence ? Le cahier des charges réserve les dépenses au siège : l'agent doit-il tout de même voir les frais de transfert à la charge de ses agences ?
En attendant : les transferts qui partent de ses agences ou y arrivent, sans les frais ; le siège voit tout.

**Q159 — Schéma du trajet.** Le trajet est dessiné sur un schéma des quatre agences, sans carte. Souhaitez-vous fixer vous-même la place de chaque agence sur le schéma ?
En attendant : agences placées du nord au sud selon leur ville ; le super admin peut ajuster leur place.

Nous restons à votre disposition pour en parler de vive voix.

Bien cordialement,

Hafedh Boukthir
