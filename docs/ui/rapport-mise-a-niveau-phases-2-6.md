# Rapport · Mise à niveau de l'interface des phases 2 à 6

Branche `ui/mise-a-niveau-phases-2-6` (depuis `main`, `363600d`). État au 03/12/2026 : **rapport final** du lot, **validé par Hafedh le 04/12/2026**. Tous les écrans prévus sont traités (§2) et la vérification finale est faite (§1 bis) ; les écarts avec la maquette sont notés sans être tranchés (§2, §5).

Référence : `docs/ui/ecarts-phases-2-6.md` (état des lieux, contradictions C1 à C27, découpage). Décision budgétaire (Hafedh, 29/11/2026) : les 42 j restants vont sur un avenant, sur la marge du lot 1 (`docs/projet.md`).

## 1. Contrôles

- `composer check` (Pint, Larastan, Pest sur MariaDB, `composer audit`, `npm run build`) exécuté avant chaque commit ; dernier résultat cité dans le compte rendu de chaque lot.
- Rendu comparé aux captures à 1 440 px, 1 024 ou 768 px et 390 px avec des comptes de recette visuelle **locaux** (`qa.ui.*@aviator.test`, base de développement uniquement, autorisés par Hafedh).
- Dernier `composer check` (03/12/2026, après les dernières corrections) : Pint sans erreur, Larastan 0 erreur, Pest 1 317 tests (1 315 passés, 2 ignorés, 5 470 assertions), aucune faille signalée par `composer audit`, `npm run build` réussi.

## 1 bis. Vérification finale (lot UI-5)

### Accessibilité automatique (axe-core 4.10.3)

- 27 écrans à 1 440 px avec le compte d'administration, 10 écrans à 390 px avec le compte du super admin.
- Défauts relevés puis corrigés (commit `a211dab`) :
  - anneau de focus invisible sur le menu, les onglets et les listes déroulantes de Filament ;
  - contrastes insuffisants sur le fil d'Ariane, les descriptions et les valeurs vides ;
  - boutons sans nom du planning ;
  - zone de défilement de l'historique des statuts inaccessible au clavier ;
  - liste de définitions mal formée dans la fenêtre d'avoir.
- Restent, hors de notre code : les rôles ARIA internes de guava/calendar (`aria-required-children`, `aria-required-parent`) sur le planning. Bibliothèque conservée (D35).

### Clavier

- Anneau de focus vérifié sur le menu, les onglets, les menus d'actions, les champs de l'état des lieux (y compris date et heure) et le choix de photo.
- Une fenêtre d'action testée au clavier : ouverture par Entrée, focus piégé (aucune sortie sur 20 tabulations), fermeture par Échap, focus rendu au bouton d'origine.
- La navigation n'a pas été parcourue au clavier écran par écran. Seuls ces éléments ont été vérifiés.

### Quatre parcours manuels (base de développement, comptes `qa.ui.*`)

| Parcours | Déroulé | Résultat |
| --- | --- | --- |
| 1. Réservation au comptoir puis départ sur tablette | RES-2026-00112, puis contrat CTR-2026-00003 : conducteur, ouverture de caisse, caution CAU-2026-00001 (700 DT), état des lieux de départ à 1 024 px (kilométrage, carburant, signature), départ. Second passage d'un seul tenant : CTR-2026-00004 (caution CAU-2026-00003) | Réussi. Refus attendus constatés : kilométrage inférieur au dernier relevé (RG-04), caution en espèces sans caisse ouverte |
| 2. Restitution avec frais et caution | CTR-2026-00004 : retour à 45 700 km, carburant 3/4, dommage placé sur le schéma (150,000 DT HT). « Facturer » : AVI-000003 reprend location et dommage ; dossier de dommage complété (constat, devis), facture validée (369,900 DT) ; « Demander une retenue » de 178,500 DT avec justificatif | Réussi. Code fiscal choisi pour la recette : valeur de développement, sans portée fiscale. Défauts trouvés : C36 et les étapes de la restitution (corrigées) |
| 3. Facture réglée en deux paiements | CTR-2026-00003 : retour, « Facturer », validation (AVI-000002, 261,610 DT), encaissements de 100,000 DT en espèces puis de 161,610 DT par carte, statut « Payée », émission, caution restituée (CAU-2026-00002), contrat clôturé | Réussi |
| 4. Approbation d'une retenue par le super admin sur smartphone | 390 px : approbation depuis la carte de l'accueil, agence de Sousse prévenue ; l'agence applique ensuite la retenue | Réussi, avec les écarts d'affichage C37 |

Données créées dans la base de développement : les réservations, contrats, cautions, factures, la demande d'approbation et le dossier de dommage cités ci-dessus, ainsi qu'une caisse ouverte à Sousse. Aucune n'est en recette ni en production.

Défauts trouvés et corrigés pendant les parcours (commits `17f93b4` et `5f2b164`) :

- un dommage saisi sans position était refusé sans aucun message ; le refus s'affiche maintenant (C36) ;
- les étapes de la restitution envoyaient toujours vers la facture complémentaire, refusée tant que la location n'est pas facturée. Elles indiquent maintenant « Facturer » d'abord ;
- l'avertissement « Total HT provisoire » du brouillon de facture était aligné à droite dans une colonne étroite. Il prend maintenant toute la largeur. Ce rendu n'a pas été revu à l'écran faute de brouillon dans la base de développement ; les tests passent.

## 2. Écrans traités et état

| Écran | Maquette | État | Commentaire |
| --- | --- | --- | --- |
| Thème, polices, logo | DS-Fondations | Conforme | Tokens lus dans la copie exacte de `docs/ui/tokens/aviator-theme.css` (test) ; Inter et Manrope en WOFF2 dans le dépôt ; logo sur `marine-900` ; mode sombre désactivé |
| Coques (menu, rail, onglets, en-tête) | DS-Navigation, 03-navigation | Conforme avec écarts | Menu normatif par profil (test sur le rendu) ; rail 88 px avec libellés courts ; barre d'onglets et « Plus » ; agence affichée et « + Nouvelle réservation ». Écarts : fil d'Ariane dans l'en-tête de page et non dans la barre du haut ; recherche Ctrl K absente (C27) ; tailles 11 et 10 px du menu ramenées à 12 px (pas de token) ; rail du super admin défilant (12 entrées, seul le rail de l'agence est dessiné) |
| Connexion, 2FA, réinitialisation | Non maquetté | Conforme | Logo sur bandeau `marine-900`, carte, bouton `lagon` |
| Accès non autorisé | `x-av.state forbidden` | Conforme | Sans annonce de journalisation (C14) |
| Profil utilisateur | Non maquetté | Habillé | Composants Filament habillés ; préférences de notification en phase 9 |
| Paramétrage | BO-Parametres | À ajuster | Une entrée de menu, sections à gauche avec référence A-0x, message de la maquette. Écarts : grilles en liste par tranches et non en matrice (C10) ; agences en tableau et non en cartes ; titre de page = section (la maquette garde « Paramétrage ») |
| Aujourd'hui | BO-Dashboard-Agence, R-Agence-Tablette | Conforme avec écarts | Titre du jour et horaires, bandeau de retard, tuiles, départs et retours avec action de ligne, cartes, disponibilité ailleurs ; tuiles-filtres et liste unique sur tablette et smartphone. Écarts : « Activité de l'agence » (phase 9, C5) ; grille « Véhicules de l'agence » de la tablette non faite ; « Appeler le client » non ajouté (Q4) |
| Tableau de bord SA | BO-Dashboard-SA | Partiel | File d'approbations (refus motivé, approbation par le domaine, toast), « Retards et échéances ». Tuiles et graphiques : phase 9 (C5) |
| Tableau de bord AS | BO-Dashboard-Admin | Partiel | « Loyers de leasing du mois », « Impayés à relancer », « Retards et échéances » ; carte des exports : phase 8 |
| Véhicules (liste) | BO-Parc-Liste | Conforme avec écarts | Pastilles à compteurs, vignette, statut, échéances d'assurance et de visite ; colonnes réduites sur tablette et smartphone. Écarts : colonne Financement, filtres Financement et Échéances, « Exporter » (C7) |
| Formulaire du véhicule | BO-Vehicule-Form | Conforme avec écarts | « Ajouter un véhicule » avec consigne, sommaire collant, sections numérotées avec références B-0x, ordre et libellés de la maquette, kilométrage en « km », mode de financement en cartes, « Enregistrer le véhicule », toast « Véhicule enregistré » ; mêmes champs et mêmes règles (SaveVehicle). Écarts : C34 |
| Leasing et financements (fiche) | BO-Leasing | Conforme avec écarts | Titre « Contrat de leasing … » (ou « Crédit bancaire … »), société, lien vers le véhicule, agence ; 5 tuiles lues dans l'échéancier enregistré (aucun calcul de loyer) ; conditions en « libellé → valeur » ; carte « Fin du leasing » dont les deux choix ouvrent la décision existante préremplie (SettleFinancing, journalisée) ; frise des loyers ; échéancier avec N° « n / N », statut ● Payé / ○ À payer, pointage et « Marquer comme payé ». Écarts : « Exporter l'échéancier » absent (C7) ; carte de fin affichée tant que le leasing est ouvert (la maquette la montre « à l'approche de l'échéance » sans seuil : le seuil d'alerte paramétré n'est pas repris ici) ; liste des financements inchangée |
| Réservations (liste) | BO-Resa-Liste | À ajuster | Pastilles, vignette ou catégorie, période sur deux lignes, statut. Reste : tuiles, précision sous le statut, badge de recommandation, cartes du smartphone |
| Contrats (liste) | BO-Contrat-Liste | Conforme avec écarts | Pastilles dont « Retour en retard », action de ligne, ligne en retard en `row-late` |
| Factures (liste) | BO-Factures | À ajuster | Statut unique (C4), pastilles de la maquette, « Journal de caisse ». Reste : tuiles, barre d'ancienneté (C29), colonnes Contrat, HT, TTC, Payé |
| Cautions, encaissements, demandes (listes) | BO-Cautions | À ajuster | Statut en pastille ; « Retenue à approuver » dérivé. Reste : tuiles, pastilles |
| État des lieux | BO-EDL-Tablette | Conforme avec écarts | Plein écran sans menu, sections numérotées, jauge `radiogroup` de 48 px, schéma, photos, signature, bouton final. Écarts : 9 niveaux de carburant (C16), signature du client seule (C17), tuiles photo par angle non faites ; dommages « Jantes » et « Intérieur » impossibles à saisir (C36) |
| Contrat (fiche) | BO-Contrat-Detail | Conforme avec écarts | Titre « Contrat … » et sous-titre avec statut ; actions fréquentes au premier niveau, autres dans « Plus d'actions ». Cartes Véhicule (illustration, départ réel ou prévu, retour prévu et agence de retour, conducteur principal), Conditions et montants (valeurs figées du contrat, rien n'est recalculé), État des lieux de départ (kilométrage, carburant, dommages, photos, signature ou absence du client, caution reçue ou prévue), Documents (D-10, `x-av.doc-link`, mêmes routes que « Imprimer », reçu de caution), Historique (journal d'audit et réception de la caution) ; les sections détaillées restent dessous. Écarts : « Enregistrer le retour » de la maquette = action existante « État des lieux de retour », « Restitution anticipée » absente (un retour avant la date prévue passe par le même parcours), libellés et parcours inchangés ; ligne « Facturé à ce jour » absente (somme non lue sans calcul) ; grille et saison du tarif non affichées (non figées sur le contrat) ; carburant « Même niveau qu'au départ » (politique enregistrée) au lieu de « Plein / plein » |
| Contrat en brouillon (étapes) | BO-Contrat-Wizard, R-Contrat-Mobile | Conforme avec écarts | Barre des 7 étapes sur la fiche du brouillon (faite ✓, en cours, à venir), lue dans l'état du contrat, avec l'action à faire ; « Étape n sur 7 » et barre segmentée sur smartphone ; absente après le départ. Écart (C15) : pas d'assistant pas à pas en pages successives ; les étapes renvoient aux actions existantes de la fiche, le parcours n'est pas modifié |
| Fiche véhicule | BO-Vehicule-Fiche | Conforme avec écarts | Bandeau (image 4:3, modèle, statut, immatriculation, caractéristiques), synthèse en cartes « libellé → valeur » avec références B-0x, onglets Synthèse · Documents · Historique des statuts · Kilométrage, actions secondaires regroupées. Écarts : onglets Locations, Maintenance, Charges et rentabilité, Financement (phases 7 à 9 ou à relier) ; « + Photos » (C9) ; cartes Financement et Rentabilité |
| Nouvelle réservation | BO-Resa-Creation | Conforme avec écarts | Page unique : sections numérotées (période et agences, véhicule, client, options) et « Estimation (C-06) » collante ; mêmes champs, mêmes règles qu'avant (assistant retiré). Écarts : tuiles de véhicules en liste déroulante filtrée par disponibilité ; récapitulatif TTC non affiché (taxes à la facture) |
| Réservation (fiche) | BO-Resa-Detail | Conforme avec écarts | Titre et sous-titre avec statut ; au premier niveau « Annuler la réservation », « Modifier les dates », « Confirmer », « Convertir en contrat → », le reste dans « Plus d'actions ». Bandeaux d'état (brouillon et expiration, annulée avec motif, approbations) ; cartes Véhicule (illustration, caractéristiques, documents valides au départ par DepartureGuard), Période et agences, Client (initiales, type, nombre de locations), Estimation (devis figé, C-06), Historique (journal d'audit, J-05). Annulation (C13) : conséquence, « tracée et ne peut pas être défaite », motifs en cartes qui pré-remplissent le texte, « Garder la réservation ». Écarts : badge du véhicule = son statut courant (la maquette montre « Réservé ») ; badge de recommandation, permis, conducteur additionnel, acompte versé et caution prévue non affichés (phase 7 ou données absentes de la réservation) ; « Ouvrir la fiche client » absent (fiche client en phase 7) ; bouton d'annulation actif sans motif choisi (le texte reste obligatoire) |
| Facture (fiche) | BO-Facture-Detail | Conforme avec écarts | Bandeau `locked`, aperçu A4 réduit (émetteur et client figés, lignes, taxes par taux enregistrées, timbre, mentions ; rien n'est recalculé), colonne Règlement avec barre, Encaissements, Relances ; sections secondaires repliées. Écarts : « Envoyer par e-mail » absent (C20) ; actions du brouillon et de l'émission conservées (C21) |
| Nouvel avoir | BO-Avoir | Conforme avec écarts | Nouvelle page depuis « Créer un avoir » : lignes avec « Totalité · montant », « Partiel » (saisie HT) ou « Non créditée », motif en 4 cartes qui pré-remplissent le texte (modifiable, 10 caractères au moins), aperçu collant, confirmation, toast avec le numéro AV-. Le domaine (`CreateCreditNote`) reçoit les montants par ligne et garde ses plafonds. Écarts : taxes et TTC crédités non affichés avant validation (calculés par le domaine aux taux figés, C22) ; ancienne fenêtre conservée (C32) ; droits (C33) |
| Planning | BO-Planning | Conforme avec écarts | Blocs aux couleurs et glyphes de la légende, 14 jours, pastilles d'agence, légende, sous-titre ; guava/calendar 3.2.2 et contournements inchangés (D35). Encart « ◆ n réservations par catégorie à affecter » (client, catégorie, départ, agence, délai en `warning` ou « départ dépassé » en `danger`) avec « Affecter un véhicule » : action existante AssignVehicle, véhicules proposés par le service de disponibilité, le premier présélectionné ; la frise se recharge. Smartphone (R-Planning-Mobile) : vues Agenda (7 jours, mouvements du jour lus comme « Aujourd'hui », barre de couleur selon le statut) et Véhicules (7 cases par véhicule, glyphes, projection Q38), consultation seule. Écarts : clic sur un bloc en panneau latéral ; double ligne d'en-tête des jours ; points d'activité sous les jours de l'agenda non affichés (7 lectures de plus par page) ; bouton « Affecter le <véhicule> » remplacé par une fenêtre avec le véhicule présélectionné |
| Caisse du jour | BO-Caisse | Conforme avec écarts | Nouvelle page : statut, tuiles par mode, encaissements du jour, mouvements de cautions, clôture des espèces (montant attendu de CashRegister), jour précédent, agence au choix pour le siège ; entrée « Encaissements et caisse » (C23). Écarts : « + Encaissement » ouvre les factures à encaisser (l'encaissement se fait depuis la facture) ; choix rapides « Conforme / Avec écart » remplacés par la saisie du compté |
| Restitution | BO-Restitution | Conforme avec écarts | Nouvelle page guidée : comparaison départ et retour, frais figés et total HT, caution, étapes ; accès par « Restitution → » sur le contrat restitué. Écarts : bouton unique « Générer la facture et clôturer » non reproduit (C19 : codes fiscaux à choisir par l'agent, D54) ; vue smartphone R-Restitution-Mobile non spécifique |
| Caution (fiche) | BO-Caution-Detail | Conforme avec écarts | Nouvelle fiche : montants et barre empilée, retenue en attente avec décision du super admin, état « en attente » pour l'agence, restitution, mouvements. Écarts : vignettes des justificatifs (consultables depuis la demande d'approbation) ; non vérifiée visuellement faute de caution dans la base de développement (4 tests) |

## 3. Écrans restant à faire dans ce lot

| Écran | Maquette | Charge estimée |
| --- | --- | --- |
| Aucun : la vérification finale est faite (§1 bis) | — | 0 j |
| **Total restant** | | **0 j** |

## 4. Tests adaptés (affichage ou libellé seulement)

| Test | Adaptation | Raison |
| --- | --- | --- |
| `tests/Unit/Support/MoneyTest.php` | Montant négatif attendu avec « − » au lieu de « - » | Signe moins de la maquette (04-tableaux-graphiques §1) |
| `tests/Feature/Billing/CashSessionTest.php` | Message d'écart attendu avec « − » | Même raison (le message utilise `Money::format()`) |
| `tests/Feature/Setup/SettingsPagesTest.php` | Notification « Modifications enregistrées et inscrites au journal d'audit. » | Libellé de la maquette ; journalisation déjà vérifiée par ce test |
| `tests/Feature/Setup/CompanyProfileTest.php` | Même notification | Libellé de la maquette ; journalisation vérifiée par ce test |

Aucun autre test existant n'a été modifié. Un test a été **ajouté**, sans rien changer aux tests existants du fichier, dans `tests/Feature/Rental/InspectionScreensTest.php`. Il vérifie que le refus d'un dommage sans position s'affiche (C36). Nouveaux tests : `tests/Feature/Ui/` (thème, navigation, composants, format et états, « Aujourd'hui », file d'approbations, listes, caution, caisse, restitution, étapes du contrat, avoir, formulaire du véhicule, leasing, planning, réservation, contrat).

## 5. Contradictions et points à trancher

Les contradictions C1 à C27 de l'état des lieux restent ouvertes avec leur proposition par défaut appliquée. Compléments constatés pendant le lot :

| N° | Sujet | Constat | Choix appliqué |
| --- | --- | --- | --- |
| C1 | Agence de retour | Le réglage « Restitution dans une autre agence » existe déjà (Q3, désactivé par défaut) | Rien à ajouter : le paramètre décide |
| C28 | Paramétrage et agence | L'agence ne voit plus « Paramétrage » dans le menu (03-navigation), mais les policies lui ouvrent toujours en lecture les agences, catégories, options et moyens de paiement par l'URL | Policies inchangées (interdit de les modifier dans ce lot) ; à trancher |
| C29 | Tranches d'ancienneté des impayés | Maquette : < 15 j, 15-30, 30-60, > 60 ; domaine (E-07) : à échoir, 0-30, 31-60, 61-90, > 90 | Tranches du domaine |
| C30 | Statuts sans équivalent dans la maquette | Réservation « En attente », « Non présenté » ; contrat « Restitué », « Annulé » ; facture « Émise », « Avoir total », « Annulée » ; règlement « Non payée » ; approbation « Approuvée », « Refusée », « Annulée » | Glyphe et ton proposés, marqués `TODO(UI-C4)` dans les enums |
| C31 | Tokens manquants | 11 px (titres de section, libellés du rail), 10 px (libellés des onglets) | 12 px (`text-caption`) |
| C32 | Ancienne fenêtre d'avoir | La page BO-Avoir remplace la fenêtre « creditNote » de la fiche, mais un test de parcours (`BillingScreensTest`, avoir total) appelle cette fenêtre | Fenêtre conservée sous « Avoir rapide » ; « Créer un avoir » ouvre la page. Suppression à décider (le test serait alors réécrit sur la page) |
| C35 | Points de rupture des tokens | `aviator-theme.css` définit `md` (768px) et `xl` (1280px) en px ; Tailwind garde `sm`, `lg` et `2xl` en rem. Les media queries sont alors émises dans l'ordre md, xl, sm, lg, 2xl : sur un même élément, `sm:` l'emporte sur `md:` et `xl:`, et `lg:` sur `xl:` | Les vues de ce lot n'emploient que `md` et `xl` quand elles combinent des points de rupture (vérifié par recherche) ; les tokens, copie exacte, ne sont pas modifiés. À corriger dans le dossier UI (tokens en rem, ou `sm` et `lg` en px) |
| C34 | Formulaire du véhicule complet | La maquette saisit en une fois le leasing ou le crédit (société, loyers, valeur résiduelle), l'assurance, la visite technique et les documents ; l'application les saisit à part (Leasing et financements, onglet Documents de la fiche), avec leurs propres règles (B-05, B-12) | Sections 1 à 3 seulement ; les sections 4 et 5 et les champs du financement demanderaient d'enchaîner plusieurs actions du domaine à l'enregistrement : à décider. Sommaire sans états ✓ et ! (erreurs signalées sur les champs) |
| C36 | Dommage hors schéma (phase 5) | « Dommage hors schéma » n'envoie aucune position, que le domaine (`RecordInspection`) exige. Les zones « Jantes » et « Intérieur », qui n'ont pas de forme sur le schéma, ne peuvent donc pas être saisies | Le refus est désormais affiché (`TODO(C36)`). Domaine inchangé. À trancher : position facultative pour ces zones, ou formes ajoutées au schéma |
| C37 | Approbation sur smartphone | Constaté au parcours 4 à 390 px : la liste de l'onglet Approbations est un tableau tronqué, et « Tout voir » y mène ; le titre de la fiche reste « Afficher Demande d'approbation » ; la carte Client affiche des tirets pour une retenue ; la confirmation s'ouvre au centre et non en panneau du bas ; la barre d'onglets compte Accueil · Approbations · Plus, car Recherche et Rentabilité relèvent des phases 7 et 9 | Non modifié ; à reprendre avec la fiche R-Approbation-Mobile |
| C38 | Codes fiscaux des lignes | La liste « Code fiscal et libellé » affiche le code interne en anglais (par exemple `VEHICLE_DAMAGE_COMPENSATION`) | Non modifié : les codes viennent du référentiel fiscal ; un libellé français est à valider avant tout affichage |
| C39 | Facture en brouillon | Le fil d'Ariane affiche « facture » en minuscule. « Annuler sans avoir » est proposé sur une facture payée et non émise | Seulement constaté : le comportement de l'annulation n'a pas été vérifié dans le domaine, à examiner |
| C33 | Avoir et utilisateur d'agence | La fiche UI réserve « Créer un avoir » à SA et AS ; la policy `InvoicePolicy::creditNote` l'ouvre à tout profil de l'agence de la facture | Policy inchangée : l'utilisateur d'agence voit l'action et la page pour son agence ; à trancher |

## 6. Écrans de la maquette non développés dans ce périmètre

Statistiques des tableaux de bord et « Activité de l'agence » (phase 9) ; carte des exports (phase 8) ; numérotation des factures (écran en phase 9, D27) ; onglets Maintenance et Charges de la fiche véhicule (phases 8 et 9) ; recherche et fiche client, recommandations (phase 7) ; préférences de notification et push (phase 9) ; exports de listes (C7) ; envoi de facture par e-mail (C20).

## 7. Charge

| Lot | Charge estimée |
| --- | --- |
| UI-0 à UI-3 (dossier, thème, coques, composants) | 6,75 j |
| UI-4a socle, UI-4b paramétrage | 2,5 j |
| UI-4c Aujourd'hui, tableaux de bord, approbations | 3,5 j |
| Listes (UI-4d à UI-4g) | 2,5 j |
| État des lieux, fiche du contrat (en-tête) | 1,5 j |
| Fiche véhicule, en-têtes des fiches | 2 j |
| Planning | 1,5 j |
| Fiche de caution | 1,5 j |
| Caisse du jour | 2 j |
| Restitution | 1,5 j |
| Fiche de facture (aperçu A4, règlement) | 1,25 j |
| Nouvelle réservation en page unique | 1,25 j |
| Étapes du contrat en brouillon | 0,75 j |
| Nouvel avoir | 1 j |
| Formulaire du véhicule | 0,75 j |
| Leasing et financements (fiche) | 1 j |
| Planning : encart « à affecter », vues smartphone | 1,25 j |
| Fiche de réservation et annulation | 1,25 j |
| Fiche du contrat | 0,75 j |
| Vérification finale (axe, clavier, quatre parcours, corrections, rapport) | 2,5 j |
| **Réalisé** | **37 j** pour 48,75 j estimés |
| Reste (§3) | 0 j |

L'écart à la baisse vient surtout de l'assistant de contrat (5 j prévus) : remplacé par la barre d'étapes sur la fiche, sans refonte du parcours (C15). Un assistant en pages successives reste possible si vous le demandez (environ 4 j de plus).

Hors de ce lot : correctifs de sécurité de Filament 5.12.4 (branche `fix/filament-5.12.1`, 0,25 j), fusionnés dans la branche UI ; 18 avis du 28/11/2026, dont un contournement d'autorisation des actions montées. Deux surcharges françaises devenues sans objet retirées.

## 8. Suites décidées le 04/12/2026 (branche `fix/ui-decisions-c36-c39`)

Décisions de Hafedh après la validation du lot (`docs/projet.md`, décision du 04/12/2026). Elles s'ajoutent au rapport validé, sans le modifier.

| N° | Décision | Réalisation | Tests |
| --- | --- | --- | --- |
| C36 | Position sur le schéma facultative pour « Jantes et pneus » et « Intérieur » | Colonnes `x` et `y` des dommages rendues facultatives (migration `2026_12_04_000001`). Le domaine (`RecordInspection::addDamage`) exige toujours la position pour les zones dessinées, et `x` va toujours avec `y`. `VehicleZone::requiresPosition()` porte la règle. « Dommage hors schéma » préchoisit « Jantes et pneus ». Le dommage apparaît dans la liste avec la mention « (hors schéma) », sans point sur le schéma, et il est repris au retour | `InspectionTest` (2 tests ajoutés), `InspectionScreensTest` (le test ajouté au lot UI-5 est remplacé par deux tests conformes à la décision) |
| C37 | Approbation sur smartphone, à revoir librement | Voir le détail sous ce tableau | `DepositTest` (2 tests ajoutés) ; rendu vérifié à 390 px |
| C38 | Codes fiscaux en français | Les libellés du référentiel validé remplacent le code interne, sans aucun ajout de règle fiscale, dans quatre endroits : la liste « Code fiscal et libellé », le choix de la ligne, l'aperçu des lignes de la facture et le formulaire et la liste des options. Le code interne reste en base, dans les journaux et dans le message de refus du domaine (« le code … exige un justificatif »), qui n'a pas été modifié | `BillingScreensTest` (1 test ajouté) |
| C39 | « Annuler sans avoir » sur une facture payée non émise | Le domaine refusait déjà cette annulation (`CancelInvoice` : « annulez d'abord l'encaissement », Q79, test existant dans `PaymentTest`). Seul l'écran proposait le bouton, qui est désormais masqué dès qu'un encaissement est imputé. Le fil d'Ariane d'un brouillon affiche aussi « Brouillon de facture » (ou « Brouillon d'avoir ») au lieu de « facture » | `BillingScreensTest` (1 test ajouté, 1 assertion ajoutée) |

Détail de C37 :

- **Fiche de la demande :**
  - le titre devient « Retenue sur caution · CTR-… », et le sous-titre affiche la pastille d'état et l'agence ;
  - le montant demandé passe en premier ;
  - une nouvelle carte « Retenue demandée » regroupe la retenue, la caution reçue, le reste disponible, le reçu de caution, la facture des frais et le **justificatif**. Ce justificatif n'était consultable nulle part : il passe par une nouvelle route privée protégée par les policies, ouverte au super admin et à l'agence de la caution ;
  - la carte Client est renseignée pour une retenue ;
  - les sections passent en deux colonnes sur smartphone ;
  - les boutons « Refuser » et « Approuver » sont côte à côte, en 48 px.
- **Liste :** cartes empilées sur smartphone, avec le montant, ligne entière cliquable et état vide en français.
- **Fenêtres :** sur tout smartphone, les confirmations s'ouvrent en panneau du bas (pleine largeur, coins hauts arrondis, boutons de 48 px).

Charge : **1,5 j**. Le lot UI passe à 38,5 j réalisés pour 48,75 j estimés.

## 9. Décisions sur C15 et C32 à C35 (04/12/2026, branche `fix/ui-decisions-c15-c35`)

| N° | Décision | Réalisation | Tests |
| --- | --- | --- | --- |
| C15 | a) Barre d'étapes conservée | Aucun changement : le contrat naît de la réservation, puis la barre de 7 étapes sur la fiche du brouillon guide la suite | — |
| C32 | a) Supprimer l'« Avoir rapide » | Fenêtre retirée de la fiche de facture ; « Créer un avoir » ouvre la page BO-Avoir, seule voie restante | `BillingScreensTest` (E-04) : le test passe désormais par la page au lieu de la fenêtre et vérifie que la fenêtre n'existe plus |
| C33 | b) Avoir réservé au siège | `InvoicePolicy::creditNote` exige la permission « toutes agences », donc le super admin ou l'admin, en plus de l'agence de la facture. Le domaine (`CreateCreditNote`) et la page appliquent la même policy. **Cette restriction s'écarte du cahier des charges (§3.1 : « factures : son agence » pour l'utilisateur d'agence), qui ne traite pas les avoirs à part : elle est à faire confirmer par la direction** | Ajoutés : `Phase6AccessMatrixTest`, 1 test et 1 ligne de la matrice (page « nouvel avoir » : 403 pour l'agent) ; `CreditNoteTest`, refus pour l'agent de l'agence de la facture. Adaptés, l'avoir y est créé par un profil du siège, toutes les autres vérifications sont inchangées : `CreditNoteTest`, `BillingDocumentsTest`, `CashSessionTest`, `PaymentTest`, `CreditNoteConcurrencyTest`, `Phase6AccessMatrixTest` (données de départ) |
| C34 | a) Formulaire du véhicule en plusieurs saisies | Aucun changement | — |
| C35 | a) Tokens corrigés | Version 1.1 des tokens du dossier UI : `--breakpoint-md: 48rem` et `--breakpoint-xl: 80rem`, au lieu de 768px et 1280px (`aviator-theme.css` et `aviator-tokens.json`). La copie `resources/css/aviator-theme.css` reste identique au dossier. Dans le CSS produit, les media queries suivent maintenant l'ordre sm < md < lg < xl < 2xl. La consigne « ne combiner que `md` et `xl` » n'est plus nécessaire | `ThemeTest` (copie exacte) ; rendu vérifié à 1 440, 1 024 et 390 px |

Charge : **0,75 j**. Le lot UI passe à 39,25 j réalisés pour 48,75 j estimés.
