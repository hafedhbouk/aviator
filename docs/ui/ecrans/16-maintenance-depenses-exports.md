# Écrans · Maintenance, sinistres, dépenses (module G) et exports comptables (module H)

Profils : **SA** · **AS** · **AG** (déclaration d'interventions et de sinistres sur les véhicules de son agence, décision D3 ; pas de dépenses ni d'exports).

---

## BO-Maintenance · Maintenance et sinistres

| | |
| --- | --- |
| Maquette | `BO-Maintenance` · 1 440 px · capture : [BO-Maintenance.png](../captures/BO-Maintenance.png) |
| Profils | SA, AS (toutes agences) · AG (son agence) |
| Filament | `MaintenanceOrderResource` · `ListMaintenanceOrders` (page enrichie) |
| Exigences | G-01, G-02, G-03, G-06, G-07, I-15, B-07 |

**Structure.**

1. H1 « Maintenance et sinistres », sous-titre « 4 agences · un véhicule en intervention n'est pas réservable (G-03) » ; actions « Déclarer un sinistre » (secondaire), « + Nouvelle intervention » (principal).
2. Tuiles : véhicules immobilisés, interventions en cours, entretiens en retard, sinistres ouverts.
3. **Véhicules immobilisés (G-07)** (« jours comptés dans le taux d'utilisation et les statistiques, I-15 ») : véhicule, statut (▲ En maintenance / ■ Indisponible), motif, depuis, retour prévu.
4. **Entretiens planifiés (G-01)** (« par kilométrage ou par date ») : véhicule, type, échéance (km ou date), écart, statut (◆ Planifié, ▲ en retard).
5. **Interventions et sinistres** : pastilles Tout · Réparations · Entretiens · Sinistres ; tableau : n° (OR-, SN-), véhicule, objet, fournisseur, montant, statut (▲ En cours, ■ Sinistre ouvert, ● Terminé, ● Indemnisé).

**Dépendances.** BO-Intervention, BO-Sinistre, BO-Vehicule-Fiche, BO-Planning.

---

## BO-Intervention · Ordre de réparation

| | |
| --- | --- |
| Maquette | `BO-Intervention` · 1 440 px (OR-0152, créé depuis une restitution) · capture : [BO-Intervention.png](../captures/BO-Intervention.png) |
| Profils | SA, AS · AG (son agence) |
| Filament | `MaintenanceOrderResource` · `CreateMaintenanceOrder` / `ViewMaintenanceOrder` |
| Exigences | G-02, G-03, G-04, G-05, RG-17, 5.1 |

**Structure.**

1. En-tête : H1 « Ordre de réparation OR-0152 » + ▲ En cours ; « Créé le 28/11/2026 à 15:40 depuis la restitution du contrat CT-00211 · agence de Sousse » ; « Terminer l'intervention » (principal).
2. Carte véhicule : image, modèle, immatriculation, catégorie, kilométrage, rattachement et localisation (« rattaché à Djerba, actuellement à Sousse »).
3. **Intervention (G-02)** : type, fournisseur (select G-05), dates (début, fin prévue), description.
4. **Montant et justificatif** : contrôle segmenté « Devis · 150,000 DT » / « Facture · 168,000 DT » ; Montant HT * ; **Mois d'imputation *** (« La dépense n'est comptée qu'une fois, dans ce mois », RG-17) ; justificatif (`file-upload`, « Ajouter le fichier »).
5. **Effet sur les réservations** : « Pendant l'intervention, le véhicule est en maintenance et non réservable (G-03) » ; réservations touchées listées avec « Réaffecter au Dacia Duster » (proposition du service de disponibilité).
6. **Suivi** : historique.

**Terminer l'intervention.** Confirmation ; le véhicule redevient « Disponible » (5.1) ; la dépense est enregistrée pour le mois d'imputation.

**Dépendances.** BO-Maintenance, BO-Restitution, BO-Depenses, BO-Planning.

---

## BO-Sinistre · Déclarer un sinistre

| | |
| --- | --- |
| Maquette | `BO-Sinistre` · 1 440 px (vue agence de Sousse) · capture : [BO-Sinistre.png](../captures/BO-Sinistre.png) |
| Profils | AG (véhicules de son agence, D3) · SA, AS |
| Filament | `IncidentResource` · `CreateIncident` |
| Exigences | G-06, G-07, I-21, 5.1 |

**Structure.** H1 « Déclarer un sinistre » + ○ Brouillon ; mention « Agence de Sousse · déclaration autorisée pour les véhicules de l'agence (décision D3) ».

| Section | Champs |
| --- | --- |
| 1. Véhicule et circonstances (G-06) | Véhicule (carte : modèle, immatriculation, contrat en cours au moment du sinistre), date et heure *, lieu, circonstances * (texte) |
| 2. Constat et tiers | « Un tiers est-il impliqué ? » (Oui / Non) ; si oui : identité, assureur et immatriculation du tiers ; constat amiable (fichier) |
| 3. Assurance et montants | Assureur (repris du véhicule), n° de déclaration, montant estimé, montant indemnisé (saisi plus tard) |
| Conséquences | Effet sur le statut du véhicule et sur les réservations à venir ; facturation éventuelle au client (franchise) |

Action « Déclarer le sinistre ». Succès : bandeau `success` « Sinistre SN-0020 déclaré. Le véhicule passe « Indisponible » jusqu'à l'expertise ; le siège est notifié. Le montant indemnisé sera saisi à la réponse de l'assureur. »

**Responsive.** Tablette et smartphone : une colonne, photos via l'appareil photo, barre d'action collée.

**Dépendances.** BO-Maintenance, BO-Vehicule-Fiche, BO-Contrat-Detail.

**Avenant « Évolutions du parc », lot E5 (D142, Q139) : fiche du sinistre (`ViewIncident`).** Actions ajoutées dans l'en-tête : « Noter une étape » (étape : déclaration à l'assureur, passage de l'expert, devis du garage reçu, réparation commencée, réparation terminée, relance de l'assureur, indemnité reçue, autre ; date entre le jour du sinistre et aujourd'hui ; précision ; pièce privée facultative ; agence tant que le sinistre est ouvert, siège jusqu'à la clôture) et « Ouvrir une réparation » (garage, début, fin prévue, travaux : ordre de réparation rattaché au sinistre, même véhicule et même contrat, qui retire le véhicule du planning sur la période ; devis ou facture du garage saisi ensuite sur l'ordre). Cartes ajoutées : **Réparations** (n° de l'ordre vers sa fiche, période, garage, devis ou facture HT ou « Devis à saisir », statut), **Bilan du sinistre** (réparations HT — à défaut, estimation de l'expert —, franchise facturée au client HT, indemnité de l'assureur, reste à charge = réparations − indemnité − franchise, jours d'immobilisation dus au sinistre et à ses réparations ; mention « Bilan provisoire » tant que l'indemnité n'est pas saisie), **Journal des étapes** (bandeau de relance : dernière nouvelle de l'assureur et date de relance, ▲ quand elle est dépassée), **Sinistralité du véhicule** (sinistres des 24 derniers mois, statut). Relance : notification push « Sinistre à relancer » chaque jour à 06:10 aux gestionnaires de la maintenance, une fois par échéance, délai réglable (réglages « Parc », 15 jours par défaut, 0 = aucune relance) ; groupe « Relances des assureurs (sinistres) » dans « Mes notifications ».

---

## BO-Depenses · Dépenses et fournisseurs

| | |
| --- | --- |
| Maquette | `BO-Depenses` · 1 440 px · capture : [BO-Depenses.png](../captures/BO-Depenses.png) |
| Profils | SA, AS |
| Filament | `ExpenseResource` · `ListExpenses` + `SupplierResource` |
| Exigences | G-04, G-05, G-08, I-01, I-10, RG-17 |

**Structure.**

1. H1 « Dépenses par véhicule », sous-titre « Suivi de gestion (G-04, G-08) · la comptabilisation reste faite par l'expert-comptable à partir des exports » ; « Exporter le rapport », « + Dépense ».
2. Filtres : période en contrôle segmenté (Novembre 2026 · Trimestre · 2026), Agence ▾, Fournisseur ▾ ; total de la période.
3. **Par nature** : barres horizontales (loyers de leasing, mensualités de crédit, réparations, assurance, entretiens, sinistres non couverts, autres).
4. **Par véhicule · coût total (G-08)** (« trié du plus coûteux au moins coûteux ») : Véhicule · Leasing / crédit · Entretiens · Réparations · Assurance · Autres · Immobilisation · Total ; pied « ▲ réparations au-dessus du seuil de 12 mois paramétré (I-10) · chaque dépense est rattachée à un seul mois (RG-17) ».
5. **Fournisseurs (G-05)** : nom, matricule fiscal, contact ; « + Fournisseur ».

**Nouvelle dépense (modale).** Véhicule, nature, fournisseur, montant HT, mois d'imputation *, justificatif ; contrôle des doublons (RG-17).

**Dépendances.** BO-Exports (journal des dépenses H-04), BO-Stats-Charges, BO-Vehicule-Fiche.

---

## BO-Exports · Exports pour l'expert-comptable

| | |
| --- | --- |
| Maquette | `BO-Exports` · 1 440 px (novembre 2026, période ouverte) · capture : [BO-Exports.png](../captures/BO-Exports.png) |
| Profils | SA, AS |
| Filament | Page libre `AccountingExportPage` |
| Exigences | H-01 à H-07, RG-12, F-07, Q1 |

**Structure.**

1. En-tête : H1 « Exports · novembre 2026 » + ● Période ouverte ; sous-titre « Pas de comptabilité dans l'application : ces journaux alimentent le logiciel de l'expert-comptable (module H) » ; sélecteur de mois (Septembre · Octobre · Novembre).
2. Alerte `warning` : « ▲ Format provisoire. Colonnes et codes à valider avec l'expert-comptable avant la phase 8 (Q1, H-05). »
3. **1. Contrôles avant export** : liste de contrôles avec état (● conforme, ▲ à corriger) et action directe : numérotation continue des factures et avoirs, factures en brouillon (« Valider la facture »), caisses non clôturées (« Clôturer la caisse de Sousse »), dépenses imputées à un seul mois.
4. **2. Journaux de la période** : contrôle segmenté **Ventes (H-01) · Encaissements (H-02) · Cautions (H-03) · Dépenses (H-04)** ; aperçu tableau du journal choisi (ventes : N°, Date, Client, Matricule fiscal, HT, Taxes, TTC) ; total et nombre de lignes ; « Excel (.xlsx) », « CSV ».
5. **3. Clôture de la période (H-06)** : texte « Après la clôture, plus aucune facture, aucun avoir ni encaissement ne peut être ajouté ou modifié en novembre 2026 (RG-12). Une erreur se corrige dans une période ouverte, par avoir. » ; case à cocher « J'ai transmis les journaux à l'expert-comptable et je confirme que novembre 2026 est complet » ; « Clôturer novembre 2026 », désactivé tant que la case n'est pas cochée **et** que des contrôles sont à corriger (« Corrigez d'abord les points signalés ci-dessus »).
6. **Historique des exports** : mois, journaux, auteur, date de clôture.

**Règles.** Les cautions sont exportées à part, jamais dans le journal des ventes (F-07). Une période clôturée affiche `x-av.state locked` partout où l'on tenterait d'y saisir.

**Responsive.** Ordinateur ; tablette en consultation (◐) ; smartphone non prévu (« Cet écran s'utilise sur ordinateur »).

**Dépendances.** BO-Factures, BO-Caisse, BO-Cautions, BO-Depenses, BO-Dashboard-Admin.

---

## BO-Amendes · Amendes (avenant « Évolutions du parc », lot E6)

| | |
| --- | --- |
| Maquette | Vidéo `scenario4_amendes.mp4` (D139) ; pas de maquette HTML |
| Profils | SA, AS : saisie, rattachement, décision, paiement (`fleet.manage`) · AG : lecture des amendes de ses agences |
| Filament | `FineResource` · `ListFines`, `CreateFine`, `ViewFine` ; menu Parc › Amendes (ajouté le 23/12/2026) |
| Exigences | Plan `docs/plans/evolutions_parc.md` (E6), Q134, Q135, Q136, Q140 |

**Registre (`ListFines`).** H1 « Amendes » ; sous-titre : nombre à traiter, nombre à échéance dans le délai d'alerte, montant à la charge d'Aviator (calculés par `FineRegister`). Tableau : n° (AM-), véhicule, infraction (date, heure, nature), contrat (ou « Hors location »), recherche (✓ Contrat trouvé, ▲ À vérifier, ! Hors location), montant, échéance, état, agence ; filtres état, recherche, agence.

**Nouvelle amende (`CreateFine`).** N° de l'avis (unique), autorité, immatriculation, date et heure de l'infraction (pas dans le futur), infraction, lieu, montant, « À payer avant le », avis scanné (disque privé). Encadré « Après l'enregistrement » : recherche du contrat, marge, hors location, alerte.

**Fiche (`ViewFine`).** Carte « Avis de contravention » ; carte « Qui conduisait le … à … ? » : contrat trouvé (n°, période réelle, client, agence de départ, conducteur principal et additionnels avec la validité du permis), ou contrats à vérifier avec leur période, ou hors location avec l'agence retenue ; carte « Suite » : échéance (bandeau `info`, `warning` dans le délai d'alerte, `danger` dépassée), état, décision, paiement, mention « Refacturation au client : non disponible » (Q135) et « désignation enregistrée, document à venir » (Q134). Actions : « Rattacher le contrat » (à traiter ou contestée), « Décider de la suite » (conducteur désigné — contrat requis —, à la charge d'Aviator, contestée, annulée), « Noter le paiement » (à la charge d'Aviator).

**Règles (`FineLookup`).** Contrats réellement partis et non annulés, du départ au retour réel (en cours si non restitué). Un seul contrat, à plus de la marge (réglages « Parc », 2 h, Q136) de tout départ ou retour : contrat trouvé. Près d'une borne ou deux contrats : à vérifier, rien retenu d'office. Aucun : hors location, agence du retour du dernier contrat restitué avant l'infraction, sinon agence du véhicule. Alerte push « Amende à régler » chaque jour à 06:15 aux profils `fleet.manage`, une fois par échéance, délai réglable (7 jours, Q140) ; groupe « Échéances des amendes » dans « Mes notifications ».

## BO-Transferts · Transferts entre agences (avenant « Évolutions du parc », lot E7)

| | |
| --- | --- |
| Maquette | Vidéo `scenario5_transfert_entre_agences.mp4` (D139) ; pas de maquette HTML |
| Profils | AG : demande pour son agence, départ depuis son agence, réception dans son agence, annulation avant le départ · SA : accord ou refus (approbations, `approvals.decide`) · SA, AS : toutes les actions (`fleet.manage`) |
| Filament | `TransferResource` · `ListTransfers`, `CreateTransfer`, `ViewTransfer` ; menu Parc › Transferts entre agences (ajouté le 23/12/2026) |
| Exigences | Plan `docs/plans/evolutions_parc.md` (E7), Q3, Q138 |

**Liste (`ListTransfers`).** H1 « Transferts entre agences » ; transferts qui partent des agences de l'utilisateur ou y arrivent (tous pour le siège). Tableau : n° (TR-), véhicule, de, vers, souhaité pour le, état (◷ Demandé, ◆ Accordé, ✕ Refusé, ▶ En transfert, ✓ Reçu, ● Annulé) ; filtre état. Bouton « + Demander un transfert ».

**Demande (`CreateTransfer`).** Agence qui a besoin du véhicule (celles de l'utilisateur), date souhaitée, véhicule d'une autre agence (tout le parc non cédé, avec son agence et son statut), distance du trajet (km), motif. Encadré « Ensuite » : accord du super admin, remise au convoyeur, « Transfert » au planning, réception et écart de kilométrage. La demande part au super admin comme demande d'approbation « Transfert entre agences » (fiche de l'approbation : section « Transfert demandé »).

**Fiche (`ViewTransfer`).** Cartes « Trajet », « Départ et arrivée » (kilométrage, carburant, convoyeur salarié ou prestataire, heures, auteurs), « Photos » (départ, arrivée ; disque privé), « Accord » (lien vers l'approbation), « Kilométrage » (écart entre les kilomètres parcourus et la distance prévue, alerte `warning` au-delà de la tolérance), « Réservations à réaffecter » (réservations à venir du véhicule dans l'agence de départ). Actions : « Remettre au convoyeur » (accordé, agence de départ), « Réceptionner le véhicule » (en transfert, agence d'arrivée), « Annuler le transfert » (demandé ou accordé, agence demandeuse ; la demande d'approbation en attente est annulée).

**Règles (`App\Domain\Transfers`).** Un seul transfert ouvert par véhicule ; ni véhicule cédé, ni véhicule déjà dans l'agence demandeuse. Départ : véhicule disponible, réservé plus tard ou indisponible pour ses seuls documents ; assurance valide obligatoire, visite technique échue acceptée et notée sur le transfert (« Parti sans visite technique valide », Q143) ; toujours dans l'agence de départ, arrivée prévue dans le futur ; une occupation « Transfert » (⇄) couvre le trajet dans le planning et le retire des disponibilités, une réservation qui chevauche refuse le départ (à réaffecter d'abord) ; le kilométrage est relevé dans le registre du véhicule. Réception : kilométrage au moins égal au départ, véhicule rattaché à l'agence d'arrivée, occupation libérée, écart calculé ; tolérance réglable dans les réglages « Parc » (50 km, Q138).
