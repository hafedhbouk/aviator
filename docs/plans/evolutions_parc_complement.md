# Plan — Complément « Évolutions du parc » (écarts aux vidéos)

| Élément | Valeur |
| --- | --- |
| Origine | Rapport `docs/rapports/evolutions_parc.md` §5 : ce que les vidéos montrent et que l'avenant ne livre pas. Complément chiffré demandé par Hafedh le 23/12/2026 |
| Périmètre | Lots C1 à C6 ci-dessous ; rien d'autre. La refacturation des amendes reste exclue (Q135, bloquante) |
| Charge estimée | **25,5 j**, seuil d'alerte **30,6 j** (+20 %) ; 23 j sans le calque au retour (C2a, repli au §4) |
| Prix | **8 000 DT HT** (accord oral de la direction du 25/12/2026, D150, Q144) ; travail nouveau, hors lots 1 et 2 et hors avenant D147 |
| Accord | Accord oral de la direction par téléphone le 25/12/2026 (D150) : formule complète ; **accord écrit attendu**, à déposer dans `docs/` |
| Branche | `phase/13-complement-parc`, créée le 25/12/2026 depuis `main` (`eff410c`) |
| Avancement | C1 réalisé le 25/12/2026 (frises du sinistre, de l'amende et du transfert, §7) ; C5a réalisé le 25/12/2026 (manque de véhicules au planning, §8) ; page d'essai du calque prête le 25/12/2026, à essayer sur une tablette d'agence (§9) ; C2b, C2c et C2d réalisés le 25/12/2026 (§9) ; C3 réalisé le 25/12/2026 (§10), tests complétés le 26/12/2026 après relecture ; C4 réalisé le 26/12/2026 (§11) ; C5b réalisé le 26/12/2026 (§12) ; C5e réalisé le 26/12/2026 (§13) ; C5f réalisé le 26/12/2026 (§14) ; C5g réalisé le 26/12/2026 (§15) ; C5c réalisé le 27/12/2026 (§16), tests et verrou complétés le 27/12/2026 après relecture ; C5d réalisé le 27/12/2026 (§17), tests complétés le 27/12/2026 après relecture ; C6 : droits et guides le 27/12/2026 (§18), captures et essai sur tablette à faire |
| Statut | **Validé** (25/12/2026, D150) |

## 1. Lots

| Lot | Contenu | Vidéo | Charge (j) |
| --- | --- | --- | --- |
| **C1** | **Frises d'étapes** : un composant `x-av.steps` (étapes numérotées, date sous chaque étape faite, étape en cours mise en avant), lu dans les états et les dates existants, sans nouveau statut. **Sinistre** : Déclaré, Expertisé, Indemnisé, Clos ; une étape sautée (clos sans indemnité) est marquée « sans objet ». **Amende** : Reçue, Contrat retrouvé (contrat rattaché), Décision (conducteur désigné, à la charge d'Aviator ou contestée, avec son libellé), Payée (seulement à la charge d'Aviator). **Transfert** : Demandé, Accordé, Parti, Réceptionné (l'arrivée et la réception sont une seule action, `Received`). **Fins alternatives** : transfert refusé ou annulé, amende annulée : la frise s'arrête à la dernière étape faite et se termine par l'état final, avec son glyphe et son libellé | 3, 4, 5 | 1,5 |
| **C2a** | **Calque au retour** : la photo du départ du même angle en transparence dans le viseur de la tablette. Aujourd'hui la photo est prise par l'appareil photo du système (`<input type="file" capture>`), dont l'application ne maîtrise pas le viseur : il faut une prise de vue dans la page (caméra du navigateur, aperçu, déclenchement, envoi par le circuit actuel des photos), à essayer sur les tablettes des agences. Repli : 0,5 j (§4) | 1 | 3 |
| **C2** | **Photos départ / retour** : (b) sur l'écran de comparaison, un curseur qui superpose les deux photos ; (c) bandeau kilométrage, carburant et nombre de dommages, départ contre retour ; (d) dossier photo imprimable en PDF (contrat, angles, dates), depuis l'écran de comparaison et le dossier de dommage | 1 | 3,5 |
| **C3** | **Sinistre** : photos du départ et du retour du contrat jointes d'office au dossier ; liste des pièces du dossier cochée au fil des étapes (constat, devis, facture de réparation, photos) | 3 | 2 |
| **C4** | **Amendes** : frise des contrats du véhicule autour de l'infraction (quelques jours avant et après, l'heure de l'infraction marquée) ; tableau de l'année : nombre à traiter, échéances proches, montant à la charge d'Aviator, clients récidivistes signalés. **Droits** : tableau toutes agences pour le siège (`fleet.manage`) ; l'agent voit les chiffres de ses agences, **sans** la colonne des récidivistes (RG-13, RG-14). Le signalement d'un récidiviste est une information : il ne déclenche rien, ni liste noire, ni refus de location, ni notification ; sa base légale est à confirmer (Q149) | 4 | 2,5 |
| **C5** | **Transferts** : (a) au planning, **manque de véhicules** détecté par agence et par catégorie (réservations confirmées sans véhicule libre), avec les véhicules libres des autres agences et un lien « Demander un transfert » prérempli ; (b) schéma du trajet entre les agences (dessin des quatre agences, sans fond de carte ni service extérieur) ; (c) signatures de l'agent et du convoyeur au départ et à l'arrivée ; (d) dommages comparés à l'arrivée (même schéma que l'état des lieux) ; (e) frais du trajet (carburant, péage, prestataire, autre : Q146) enregistrés comme dépenses rattachées au transfert ; (f) tableau du mois : nombre de transferts, kilomètres, frais ; (g) au planning, une couleur propre au transfert, au lieu de celle des blocs « occupé » (rapport §5) : token à ajouter d'abord à la référence UI (`docs/ui/tokens/`), le thème n'en étant qu'une copie (Q150) ; sans token, le bloc reste tel quel, avec son glyphe ⇄ | 5 | 10,5 |
| **C6** | Droits et sécurité des nouveaux écrans, captures comparées aux vidéos, essai sur tablette (C2a, C5c), guides, rapport ; 2,5 j comme E9 et E10 de l'avenant | — | 2,5 |
| | **Total** | | **25,5** |

« Quand céder » (vidéo 6) : rien à compléter, la vérification du rapport §5 le confirme.

Ordre proposé : C1 (réutilisé par C3, C4, C5), C5a (le plus utile aux agences), C2a (essai sur tablette tôt, pour choisir entre le calque et le repli), C2, C3, C4, le reste de C5, C6.

## 2. Règles et contraintes

- Aucun calcul dans les vues : le manque de véhicules (C5a) est calculé par un service de `app/Domain/Availability`, à partir des mêmes règles que la disponibilité (RG-01).
- Les frais d'un transfert (C5e) passent par le module des dépenses existant (TVA et justificatif comme une dépense ordinaire) ; aucune règle fiscale nouvelle.
- Le schéma du trajet (C5b) est un dessin de l'application : aucune carte ni aucun service hors de Tunisie.
- Le PDF du dossier photo (C2d) est produit sur le serveur, comme les PDF existants, sans service extérieur.
- Couleurs et composants : tokens et `x-av.*` uniquement ; frises et badges avec glyphe et libellé.

## 3. Questions

Reportées dans `docs/questions_ouvertes.md` le 25/12/2026, avec les réponses de la direction (D150). Q151 à Q159 (reste de C5) : ouvertes le 26/12/2026 dans `docs/questions_ouvertes.md` sur la branche `docs/questions-par-destinataire` (non fusionnée) et ajoutées au brouillon du message à la direction ; reportées ici sans toucher à ce fichier sur cette branche. Leurs valeurs par défaut s'appliquent derrière un paramètre isolé, avec `TODO(Q15x)`, comme pour Q149.

| N° | Question | À qui | Valeur par défaut | Réponse (25/12/2026) |
| --- | --- | --- | --- | --- |
| Q144 | Accord et prix du complément | Direction | Aucun développement sans accord | Formule complète, 8 000 DT HT ; accord oral, écrit attendu |
| Q145 | Manque de véhicules (C5a) : horizon (combien de jours à l'avance), par catégorie ou par modèle, alerte push à l'agence ou affichage seul | Direction, agences | 7 jours, par catégorie, affichage seul | Valeur par défaut |
| Q146 | Frais d'un transfert (C5e) : quelles natures (carburant, péage, prestataire, autre), à la charge de quelle agence | Direction | Les trois natures, à la charge de l'agence demandeuse | Toute nature (carburant, péage, prestataire, autre), à la charge de l'agence demandeuse |
| Q147 | Dossier photo imprimable (C2d) : contenu (toutes les photos ou seulement les angles avec dommage), signatures | Direction | Toutes les photos, signatures de l'état des lieux | Valeur par défaut |
| Q148 | Clients récidivistes (C4) : à partir de combien d'amendes, sur quelle période | Direction | 2 amendes sur 12 mois | Valeur par défaut |
| Q149 | Clients récidivistes (C4) : base légale du signalement d'un client d'après ses amendes (données personnelles), durée de conservation | Conseil juridique | Colonne absente tant que la réponse écrite n'est pas reçue | Ouverte ; valeur par défaut acceptée |
| Q150 | Couleur du transfert au planning (C5g) : token à ajouter à la référence UI | Responsable de la charte | Aucun token : bloc « occupé » avec le glyphe ⇄ | Ouverte ; valeur par défaut acceptée |
| Q151 | Signatures du transfert (C5c) : le convoyeur prestataire, sans compte, signe-t-il sur la tablette avec son nom saisi ? | Direction | Oui | Ouverte |
| Q152 | Signatures du transfert (C5c) : signatures de l'agent et du convoyeur, au départ et à l'arrivée, obligatoires ? Que faire en cas de refus ou d'absence ? | Direction | Les deux sont demandées ; s'il en manque une, motif obligatoire, noté sur le transfert | Ouverte |
| Q153 | Dommages du transfert (C5d) : état de départ marqué sur le schéma au départ, ou repris du dernier état des lieux du véhicule ? | Direction, agences | Repris du dernier état des lieux, confirmé ou complété par l'agent de départ | Ouverte |
| Q154 | Dommages du transfert (C5d) : un nouveau dommage à l'arrivée ne peut pas ouvrir de dossier de dommage (`damage_files.contract_id` obligatoire). Sinistre, retenue sur la facture du prestataire, ou simple note ? | Direction | Noté sur le transfert et signalé au siège ; l'admin peut ouvrir un sinistre (E5) depuis le transfert ; aucune refacturation | Ouverte |
| Q155 | Frais du transfert (C5e) : natures de dépense « Péage » et « Convoyage » à ajouter (il n'existe que carburant et autre), visibles dans le journal des dépenses ; aucune règle fiscale nouvelle | Direction, cabinet pour information | Ajout des deux natures | Ouverte |
| Q156 | Frais du transfert (C5e) : dépense au nom de l'agence demandeuse (Q146), même si l'agence de départ ou le convoyeur a payé ? | Direction | Oui, avec la pièce rattachée au transfert | Ouverte |
| Q157 | Tableau mensuel des transferts (C5f) : kilomètres prévus (`distance_km`) ou réels (arrivée − départ) ? | Direction | Kilomètres réels ; distance prévue pour un transfert pas encore arrivé | Ouverte |
| Q158 | Tableau mensuel des transferts (C5f) : que voit l'agent ? | Direction | Transferts au départ ou à l'arrivée de ses agences, et seulement les frais à leur charge ; le siège voit tout | Ouverte |
| Q159 | Schéma du trajet (C5b) : place des quatre agences, sans carte (la fiche agence n'a que la ville) | Direction | Placées du nord au sud selon leur ville ; le super admin peut ajuster | Ouverte |

## 4. Risques

- **Calque au retour (C2a)** : la prise de vue dans la page dépend du navigateur et de la caméra des tablettes ; à essayer sur une vraie tablette des agences dès le début du lot. Repli : la photo du départ du même angle affichée au-dessus du bouton « Prendre une photo », l'appareil photo du système restant utilisé (0,5 j au lieu de 3 j).
- **Manque de véhicules (C5a)** : sur le planning, un calcul de plus par affichage ; à mesurer sur un mois de 50 véhicules (condition 3 de D35).
- **Charge C5** : 10,5 j, le plus gros lot ; il peut être découpé (C5a seul : 3 j).

## 5. Charge par lot, si une partie seulement est retenue

| Choix | Lots | Charge (j) |
| --- | --- | --- |
| Minimal | C1, C5a, C6 | 7 |
| Agences d'abord | C1, C5 (tout), C6 | 14,5 |
| Complet, avec le repli de C2a | C1 à C6 | 23 |
| Complet | C1 à C6 | 25,5 |

## 6. Suivi de la charge

Charge estimée en jours, faute de relevé horaire. Seuil d'alerte : 30,6 j.

| Lot | Prévu (j) | Réalisé (j, estimé) | Cumul réalisé (j) | Cumul prévu (j) |
| --- | --- | --- | --- | --- |
| C1 | 1,5 | 1,5 | 1,5 | 1,5 |
| C5a | 3 | 2,5 | 4 | 4,5 |
| C2a (page d'essai) | 0,5 sur 3 | 0,5 | 4,5 | 5 |
| C2 | 3,5 | 2,5 | 7 | 8,5 |
| C3 | 2 | 1,5 | 8,5 | 10,5 |
| C3 (tests après relecture) | — | 0,5 | 9 | 10,5 |
| C4 | 2,5 | 2 | 11 | 13 |
| C4 (tests après relecture) | — | 0,25 | 11,25 | 13 |
| C5b | 1,25 | 1 | 12,25 | 14,25 |
| C5e | 1 | 1 | 13,25 | 15,25 |
| C5f | 1 | 1 | 14,25 | 16,25 |
| C5g | 0,25 | 0,25 | 14,5 | 16,5 |
| C5c | 1,5 | 1,75 | 16,25 | 18 |
| C5d | 2,5 | 2,25 | 18,5 | 20,5 |

Prévision du reste de C5, avec les valeurs par défaut de Q151 à Q159 (26/12/2026). C5 = 10,5 j, dont 3 j prévus pour C5a, donc 7,5 j pour C5b à C5g :

| Lot | Estimé (j) | Ce qui pèse |
| --- | --- | --- |
| C5b schéma du trajet | 1,25 | Place des agences réglable par le super admin (Q159) |
| C5e frais du trajet | 1 | Rattachement d'une dépense au transfert (nouvelle colonne), natures « Péage » et « Convoyage » (Q155), agence demandeuse (Q156) |
| C5f tableau du mois | 1 | Kilomètres réels (Q157), portée de l'agent (Q158) |
| C5g couleur au planning | 0,25 | Sans token tant que Q150 est ouverte : vérification seule |
| C5c signatures | 1,5 | Quatre signatures par transfert au lieu d'une par état des lieux, nom du convoyeur prestataire, motif d'absence (Q151, Q152) |
| C5d dommages à l'arrivée | 2,5 | État de départ repris du dernier état des lieux puis confirmé (Q153) ; nouveau dommage noté, signalé au siège, sinistre ouvert depuis le transfert (Q154) |
| **Total** | **7,5** | Égal à la part prévue : aucun dépassement annoncé, mais aucune marge |

Risque : C5d. Si la confirmation du départ (Q153) demande un schéma complet au départ, comme à l'état des lieux, compter 0,5 à 1 j de plus, soit C5 à 11 ou 11,5 j. Ce serait au plus 1 j au-dessus de C5, et la phase resterait sous le seuil d'alerte : 11,25 + 8,5 + 2,5 (C6) + 2,5 (reste de C2a, si le calque est retenu) = 24,75 j, contre 30,6 j. Ordre retenu : C5b, C5e, C5f, C5g, puis C5c et C5d.

## 7. Lot C1 (frises d'étapes) : choix de réalisation

- **Composant** `x-av.steps`, sur le modèle de la barre d'étapes de l'assistant (`docs/ui/02-composants.md` §3) : pastille ✓ `lagon` pour une étape faite, `marine` pour l'étape en cours, blanche bordée pour une étape à venir, filet `lagon` entre étapes franchies. La vidéo montre des étapes faites en vert (`success`) : la référence UI prime, l'écart est noté pour le rapport. Jamais la couleur seule : ✓, numéro ou « – », texte « en cours » ou « sans objet », `aria-current="step"`, état lu par les lecteurs d'écran.
- **Préparation par le domaine** : `IncidentProgress`, `FineProgress`, `TransferProgress` ; la vue n'affiche que le résultat (`App\Support\Ui\Progress`).
- **Dates** : colonnes existantes (déclaration, décision, paiement, départ, arrivée, clôture, annulation, décision du super admin) ; à défaut, date du passage au statut dans le journal d'audit (`StatusChanges`, comme l'historique du contrat). Journal purgé (Q77) : l'étape reste faite, sans date.
- **Amende contestée** : l'étape « Décision » reste en cours, avec « Contestée » et sa date, jusqu'à la décision suivante. Amende décidée sans contrat retrouvé (à vérifier) : « Contrat retrouvé » passe « sans objet », précisé « Non rattaché ».
- **Emplacement** : en tête de la fiche, sur toute la largeur, comme dans les vidéos 3, 4 et 5.

## 8. Lot C5a (manque de véhicules) : choix de réalisation

- **Détection** : `App\Domain\Availability\VehicleShortages`, réservations confirmées sans véhicule dont le départ tombe dans l'horizon réglé (Q145 : 7 jours, « Réglages › Parc », 0 = pas de signalement), par catégorie. Une réservation est signalée quand le décompte de `ReservationHold` (véhicules disponibles moins les autres réservations sans véhicule qui la chevauchent) tombe sous 1. Comme la prise d'une réservation interdit la surréservation (Q36), un manque vient toujours d'un véhicule parti ensuite (maintenance, transfert, indisponibilité). Les réservations qui ont déjà un véhicule ne sont pas reprises : la réaffectation d'un véhicule immobilisé est déjà proposée sur la fiche de l'intervention et du sinistre (D69).
- **Véhicules proposés** : même catégorie, libres sur toute la période de la réservation, dans une agence qui en garde au moins un libre pour ses propres réservations sans véhicule. Ne sont pas proposés : un véhicule sans assurance valide au départ (D149), un véhicule déjà pris par un transfert ouvert. Une visite technique échue est signalée. Le délai du trajet n'est pas estimé : le départ du transfert reste contrôlé par `DepartTransfer`.
- **Affichage seul** (Q145) : encart du planning, sous celui des réservations à affecter, dans la portée de l'utilisateur et les filtres de la page ; aucune notification, aucun nom de client.
- **Lien « Demander un transfert »** : seulement pour qui peut demander un transfert pour l'agence de la réservation ; il préremplit véhicule, agence, date et motif. Le formulaire ne reprend que les valeurs valables pour l'utilisateur, et `RequestTransfer` refait tous les contrôles. La distance reste à saisir.
- **Charge** : 2,5 j pour 3 j prévus (pas de nouvelle table, décompte de `ReservationHold` réutilisé).

## 9. Lots C2a et C2 (photos départ / retour) : choix de réalisation

- **Essai du calque (C2a)** : page hors menu « Essai de l’appareil photo », ouverte par son adresse (`/admin/parc/essai-appareil-photo`), pour tout utilisateur qui voit les contrats. On y choisit un véhicule de sa portée et un angle ; la photo du départ du dernier contrat du véhicule sert de calque. Le viseur s'ouvre dans la page (caméra arrière du navigateur, plein écran), avec un réglage de transparence ; la photo prise s'affiche à côté de celle du départ, avec la caméra et la résolution obtenues. La même page montre le repli : photo du départ au-dessus du bouton « Prendre une photo » habituel. **Rien n'est enregistré ni envoyé.** Le viseur (`resources/js/overlay-camera.js`) sera repris tel quel dans l'état des lieux si l'essai est concluant ; la photo prise suivra alors le circuit actuel (compression, envoi, angle).
- **À relever sur la tablette** (par le responsable technique, en https) : la caméra s'ouvre-t-elle, la caméra arrière est-elle choisie, le calque est-il lisible au parking, la photo est-elle nette, et la résolution affichée. Le choix entre le calque (3 j) et le repli (0,5 j) se fait sur ce résultat (§4).
- **Curseur (C2b)** : sur l'écran de comparaison, pour un angle photographié au départ et au retour, vue « Superposées » à côté de la vue « Côte à côte » ; la première photo de chaque côté, départ à gauche du curseur, retour à droite. Curseur au clavier (champ de plage natif, valeur annoncée aux lecteurs d'écran).
- **Bandeau (C2c)** : `App\Domain\Rental\InspectionDelta`, kilométrage, carburant et nombre de dommages relevés au départ et au retour, avec l'écart (kilomètres parcourus, huitièmes de carburant, dommages nouveaux). Les dommages du départ sont repris au retour (D-06) : « nouveaux » = ceux marqués nouveaux au retour, comme les frais du retour. Une valeur non relevée reste « — », sans écart.
- **Dossier photo (C2d)** : PDF généré à la demande par `ContractDocuments::photoFilePdf()` (dompdf, sans ressource distante, comme les autres PDF), jamais figé. Contenu (Q147, valeur par défaut) : contrat, client, véhicule, dates de validation des deux états des lieux, kilométrage, carburant et dommages, puis **toutes** les photos rangées par angle (départ à gauche, retour à droite, réduites comme celles de l'état des lieux, date de prise), puis les signatures du client au départ et au retour (ou le motif d'absence). Ouvert depuis l'écran de comparaison (« Dossier photo (PDF) ») et depuis la section « Dossiers de dommage » de la fiche du contrat ; même contrôle que les autres PDF du contrat (policy du contrat, 404 hors portée, 2FA des profils privilégiés).
- **Charge** : page d'essai 0,5 j, prise sur les 3 j de C2a (le viseur est réutilisable tel quel) ; C2 2,5 j pour 3,5 j prévus (PDF et miniatures existants réutilisés). Le reste de C2a (2,5 j, ou rien avec le repli) attend l'essai sur tablette.

## 10. Lot C3 (pièces du dossier de sinistre) : choix de réalisation

- **Pièces retrouvées, pas ressaisies** : `App\Domain\Maintenance\IncidentPieces` cherche chaque pièce là où elle est déjà jointe. Constat : celui du sinistre, ou la pièce « constat » du dossier de dommage rattaché. Devis : pièce de l'étape « Devis du garage reçu », justificatif d'une réparation rattachée saisie en devis, ou pièce « devis » du dossier de dommage. Facture : justificatif d'une réparation saisie en facture, pièce de l'étape « Réparation terminée », ou pièce « facture » du dossier de dommage. Aucune nouvelle table, aucun nouveau téléversement.
- **Cochée au fil des étapes** : une pièce absente n'est « à joindre » qu'à partir de l'étape où elle est attendue. Le constat est attendu dès la déclaration. Le devis l'est dès l'expertise, ou dès qu'une réparation est ouverte ou un devis noté. La facture l'est dès qu'une réparation est terminée (ordre terminé ou étape notée). Avant, la pièce est « attendue plus tard ». Sinistre clos sans réparation : facture « sans objet ». Sinistre sans contrat : photos « sans objet ». État toujours écrit, avec un glyphe (✓, !, ○, –).
- **Photos jointes d'office** : les photos du départ et du retour du contrat du sinistre, par angle (première de chaque côté), dans une carte de la fiche, avec les liens vers la comparaison et le dossier photo en PDF (C2d). Rien n'est copié : les photos restent celles de l'état des lieux, servies sous la policy du contrat.
- **Droits** : un lien n'apparaît que si l'utilisateur peut ouvrir le fichier (sinistre, réparation, ou contrat du dossier de dommage, avec la portée par agence), comme le contrôleur de chaque fichier ; sinon la pièce est nommée sans lien.
- **Charge** : 1,5 j pour 2 j prévus.

## 11. Lot C4 (amendes) : choix de réalisation

- **Frise du véhicule** : `App\Domain\Fines\FineVehicleTimeline`, en tête de la carte « Qui conduisait ? » de la fiche, comme dans la vidéo 4. Fenêtre de 15 jours : le jour de l'infraction, avec 7 jours avant et 7 jours après (`DAYS_AROUND`), en heure de Tunis. Blocs :
  - contrats réellement partis, du départ au retour réel, comme la recherche du contrat (E6) ; le contrat de l'amende est entouré et marqué « en cours au moment de l'infraction » ;
  - réparations commencées et transferts partis, hors annulés ;
  - un bloc encore en cours va jusqu'à maintenant.
  L'instant de l'infraction est un trait `danger` avec son étiquette. Positions calculées par le domaine en centièmes de pour cent entiers, sans flottant. Couleurs des blocs du planning (`av-plan-*`). Le dessin est doublé d'une liste lisible : glyphe, numéro, période.
- **Droits sur la frise** : un contrat que l'utilisateur ne peut pas ouvrir devient « Contrat d'une autre agence », sans numéro ni lien ; une réparation devient « Maintenance » et un transfert « Transfert », sans numéro ni lien. C'est la règle du planning (Q38). Aucun nom de client sur la frise.
- **Tableau de l'année** : `App\Domain\Fines\FineYearBoard`, au-dessus du registre des amendes, avec le choix de l'année (paramètre `annee`). Il porte sur les amendes dont l'infraction tombe dans l'année :
  - nombre, à traiter, échéance proche ou dépassée (délai d'alerte, Q140), montant à la charge d'Aviator (comme `FineRegister`) ;
  - le même décompte par agence.
  Portée par `AgencyScope` : « toutes agences » pour le siège, « vos agences » pour l'agent. Le sous-titre du registre (toutes années) est inchangé.
- **Clients récidivistes** (Q148, Q149) : paramètre isolé `aviator.fines.repeat_offenders`, `enabled` à `false` avec `TODO(Q149)`. Seuil de 2 amendes sur 12 mois (Q148), en paramètre. Désactivé, rien n'est calculé ni affiché. Activé, la liste des clients (amendes non annulées rattachées à un de leurs contrats) n'est calculée et affichée que pour le siège (`fleet.manage`) ; l'agent ne la voit jamais (RG-14). C'est une simple information : rien n'est enregistré ni déclenché. Le paramètre s'active à la réception de la réponse écrite du conseil juridique.
- **Charge** : 2 j pour 2,5 j prévus ; 0,5 j de plus pour les tests de C3 ajoutés après relecture, 0,25 j pour ceux de C4 (récidivistes : amende annulée et limite des 12 mois ; échéance dépassée ; transfert entre deux autres agences ; réparation encore en cours).

## 12. Lot C5b (schéma du trajet) : choix de réalisation

- **Dessin** : `App\Domain\Transfers\TransferRouteDiagram`, sous les informations de la carte « Trajet » de la fiche du transfert. Les agences actives, plus celles du transfert (même désactivées depuis), sont des points nommés sur un fond `bg`, sans carte ni service extérieur. Agence de départ en `marine` (« · départ »), d'arrivée en `lagon` (« · arrivée »), les autres en blanc. Trait pointillé `lagon` du départ à l'arrivée, distance prévue au milieu (« ⇄ 130 km »). Le dessin est doublé d'une phrase lisible : « De Sfax vers Sousse · 130 km prévus ».
- **Place des agences** (Q159, `TODO(Q159)`), en pour cent entiers, sans flottant :
  - réglée par le super admin dans la fiche agence (section « Place sur le schéma des transferts », colonnes `diagram_x` et `diagram_y`, de 0 à 100, toutes deux remplies ou toutes deux vides) ;
  - sinon, selon la ville, d'après le paramètre isolé `aviator.transfers.route_diagram.cities` (latitude et longitude des quatre villes, en millièmes de degré) : la plus au nord en haut, la plus au sud en bas, d'ouest en est, à l'échelle des seules agences placées ainsi ;
  - sinon (ville absente de la liste), sur le bord gauche, avec une phrase qui renvoie au super admin.
- **Droits** : la section n'apparaît qu'au super admin ; `SaveAgency` refuse aussi, côté serveur, une autre place envoyée par un autre profil. Le schéma ne montre que des noms d'agences et la distance déjà affichée sur la fiche, lue selon `TransferPolicy`.
- **Charge** : 1 j pour 1,25 j prévus.
- **À vérifier en C6, sur les captures** (relecture du 26/12/2026) :
  - deux agences dans la même ville ont la même place : points et noms se superposent (deux agences à Tunis, par exemple). Selon la réponse à Q159 ; en attendant, le super admin règle une place à la main. Si les captures montrent le problème avec les vraies villes : léger décalage ou note ;
  - une agence de ville inconnue est dessinée à 5 % du bord gauche, son nom centré sur le point, sans retour à la ligne : un nom comme « Kairouan » sort du cadre. Si la capture le confirme, aligner le nom à gauche du point dans ce cas.
- **Cas non testés**, traités par le même code que les cas testés : agence de départ désactivée après le transfert ; trajet qui part d'une agence placée à la main ; une seule ville connue (agence au milieu). À ajouter à `TransferTest` seulement s'il est repris pour un autre lot.

## 13. Lot C5e (frais du trajet) : choix de réalisation

- **Dépenses rattachées au transfert** : colonne `expenses.transfer_id` (plusieurs frais par transfert). Saisie par `RecordExpense`, comme toute dépense (TVA recopiée de la pièce, D68 ; mois d'imputation ; contrôle des doublons ; mois clos refusé), avec le véhicule du transfert imposé. Les frais comptent donc dans les dépenses du véhicule, le rapport des coûts, les statistiques et le journal des dépenses, sans calcul à part.
- **Qui saisit** : le siège (`expenses.manage`, D70), depuis la fiche du transfert (« Ajouter un frais »), une fois le véhicule parti (en transfert ou reçu, contrôlé de nouveau sous verrou). La carte « Frais du trajet » (natures, dates, fournisseur ou libellé, HT, TTC, frais annulés marqués, total des frais enregistrés) n'apparaît qu'au siège : les agents ne voient pas les dépenses (D70). Une erreur s'annule depuis la liste des dépenses, comme toute dépense ; la liste indique l'origine « Transfert TR-… ».
- **Natures** (Q146, `TODO(Q155)`) : carburant, péage, convoyage (prestataire), autre. « Péage » et « Convoyage » sont deux natures nouvelles, derrière le paramètre isolé `aviator.transfers.costs.toll_and_conveyance` (vrai par défaut ; faux : carburant et autre seulement, et les deux natures ne sont plus proposées nulle part). Aucune règle fiscale nouvelle : le journal des dépenses montre le libellé de la nature. Statistiques : comptées avec les autres charges (`charge_other`), comme au rapport des coûts.
- **Agence de la dépense** (Q146, `TODO(Q156)`) : l'agence demandeuse (arrivée), même si l'agence de départ ou le convoyeur a payé, avec la pièce jointe à la dépense ; paramètre isolé `aviator.transfers.costs.charged_to` (`requesting` ou `departure`).
- **Charge** : 1 j pour 1 j prévu.

## 14. Lot C5f (tableau du mois) : choix de réalisation

- **Tableau** : `App\Domain\Transfers\TransferMonthBoard`, au-dessus de la liste des transferts, avec le choix du mois (paramètre `mois`, du premier départ au mois en cours). Il porte sur les transferts partis dans le mois (en route ou reçus), en heure de Tunis : nombre, encore en route, kilomètres, frais du trajet (HT, frais enregistrés), puis par agence : départs, arrivées, kilomètres, frais à sa charge. Un transfert compte dans la ligne de son agence de départ et dans celle de son agence d'arrivée.
- **Kilomètres** (`TODO(Q157)`) : relevés (arrivée − départ) pour un transfert reçu, distance prévue pour un transfert encore en route, signalée sous les tuiles. Paramètre isolé `aviator.transfers.month_board.kilometres` (`actual` ou `planned`).
- **Portée** (`TODO(Q158)`) : le siège voit tous les transferts ; l'agent, ceux qui partent de ses agences ou y arrivent, et seulement les lignes de ses agences.
- **Frais et écart signalé** : la valeur par défaut de Q158 montre à l'agent les frais à la charge de ses agences, mais D70 (cahier des charges §3.1, BO-Depenses) réserve les dépenses au siège. Le cahier des charges fait foi : les frais ne sont montrés qu'au siège (`expenses.manage`). Le paramètre isolé `aviator.transfers.month_board.agent_costs` (faux) les montre à l'agent, pour ses agences seulement, si la direction revient sur D70.
- **Charge** : 1 j pour 1 j prévu.

## 15. Lot C5g (transfert au planning) : choix de réalisation

- **Sans token** (Q150, `TODO(Q150)`) : aucune couleur propre au transfert n'est ajoutée à la référence UI ; le bloc garde les couleurs du bloc « occupé » (`neutral-50`).
- **Écart corrigé** : vérification faite, le calendrier du poste fixe affichait devant un transfert le glyphe ○ des blocs « occupé » (le thème met le glyphe d'après la classe), alors que la légende et la vue mobile annoncent ⇄. Une classe `av-plan-transfer` reprend les couleurs du bloc « occupé » et affiche ⇄. Une autre agence voit toujours un simple bloc « Occupé » (○), sans détail (Q38).
- **Quand le token arrivera** : il s'ajoute d'abord à `docs/ui/tokens/`, puis au thème (copie exacte), et seule la règle `.av-plan-transfer` change.
- **À vérifier en C6, sur les captures** (relecture du 26/12/2026) : le glyphe ⇄ s'affiche devant le transfert dans le calendrier du poste fixe, et la légende est cohérente ; Pest ne peut pas le prouver.
- **Charge** : 0,25 j pour 0,25 j prévu.

## 16. Lot C5c (signatures du transfert) : choix de réalisation

- **Quatre cases** : l'agent et le convoyeur, au départ et à l'arrivée (table `transfer_signatures`, une ligne par case). Elles se remplissent sur la fiche du transfert pendant le trajet (véhicule parti, pas encore reçu) : le départ par l'agence de départ, l'arrivée par l'agence d'arrivée, le siège (`fleet.manage`) pour les deux. Champ de signature de l'état des lieux (même script, autre méthode Livewire) ; image réencodée en PNG sur le disque privé, servie après la policy du transfert. Une nouvelle signature remplace la précédente (ancienne image effacée) ; tout changement est journalisé (audit). Le transfert reçu, plus rien ne change.
- **Signataires** (`TODO(Q151)`) : l'agent signe sous son nom de compte ; le convoyeur sous le nom saisi, celui du transfert par défaut, même prestataire sans compte. Paramètre isolé `aviator.transfers.signatures.contractor_signs` (vrai ; faux : la signature du convoyeur prestataire n'est pas demandée).
- **Case vide** (`TODO(Q152)`) : refus ou absence, motif obligatoire (5 caractères au moins), noté sur la case. La réception refuse tant qu'une case demandée n'est ni signée ni motivée, et nomme les cases manquantes. Paramètre isolé `aviator.transfers.signatures.required` (vrai ; faux : signatures facultatives).
- **Après relecture (27/12/2026)** : les droits de l'étape sont revérifiés sur le transfert verrouillé (une signature envoyée au moment même de la réception ne s'enregistre pas sur un transfert reçu, comme pour les frais de C5e) ; si l'écriture échoue, l'image déjà posée sur le disque privé est effacée. Ce conflit simultané n'a pas de test dédié (commentaire dans `SignTransfer`). Tests ajoutés : journal d'audit (création à la première signature, modification au remplacement et au motif noté), case signée puis passée « sans signature » (image effacée, empreinte vide), motif vide refusé sur la fiche sans toucher la signature en place.
- **Charge** : 1,75 j pour 1,5 j prévu (0,25 j de relecture).

## 17. Lot C5d (dommages du trajet) : choix de réalisation

- **Sans schéma** : un dommage du transfert est une zone (celles du schéma de l'état des lieux), une description et une gravité, sans position (table `transfer_damages`). Le risque noté au §6 (schéma complet au départ, 0,5 à 1 j de plus) n'est pas pris : il ne le serait qu'à la demande de la direction en réponse à Q153.
- **État de départ** (`TODO(Q153)`) : au départ du véhicule, les dommages du dernier état des lieux de retour validé sont repris (« Déjà présent », lien `carried_from_id`). Pendant le trajet, l'agence de départ ou le siège le complète (« Ajouté au départ ») ; la signature de l'agent au départ (C5c), ou son motif d'absence, le confirme et le fige. Un dommage repris ne se retire pas. Paramètre isolé `aviator.transfers.damages.carry_from_last_inspection` (vrai ; faux : liste de départ vide, saisie entière).
- **Arrivée** (`TODO(Q154)`) : l'agence d'arrivée ou le siège note les nouveaux dommages pendant le trajet, avant la réception. À la réception, s'il y en a, le siège (`fleet.manage`) est notifié (push générique, détail dans le centre de notifications ; groupe « Dommages à l'arrivée des transferts » dans Mes notifications). Paramètre isolé `aviator.transfers.damages.notify_head_office`.
- **Sinistre** (`TODO(Q154)`) : sur un transfert reçu avec de nouveaux dommages, le siège (`fleet.manage`) a le bouton « Déclarer un sinistre », qui ouvre la déclaration E5 préremplie (véhicule, date d'arrivée, agence d'arrivée comme lieu, liste des dommages). La création reste celle du module E5 (`DeclareIncident` : numéro SN-, véhicule indisponible jusqu'à l'expertise, assureur repris) ; le transfert ne fait que l'ouvrir et le sinistre garde le lien (`incidents.transfer_id`), affiché sur les deux fiches. `DeclareIncident` refuse un transfert d'un autre véhicule, non reçu, ou un auteur hors siège. Aucune refacturation au convoyeur, aucune règle fiscale nouvelle. Paramètre isolé `aviator.transfers.damages.incident_from_transfer`.
- **Sinistre sans contrat** : c'est le sinistre E5 (`incidents`) qui est ouvert, pas le dossier de dommage d'un contrat (`damage_files`, dont `contract_id` reste obligatoire et n'est pas touché). `incidents.contract_id` est déjà facultatif depuis E5 (sinistre d'un véhicule non loué) : seule la colonne `incidents.transfer_id`, facultative, est ajoutée. Effets vérifiés : la policy du sinistre et AgencyScope ne lisent pas le contrat (le sinistre appartient à l'agence courante du véhicule, celle d'arrivée après la réception) ; la frise du sinistre (C1, `IncidentProgress`) ne dépend pas du contrat ; les pièces du dossier (`IncidentPieces`) ne proposent les photos d'état des lieux que pour un contrat, donc aucune pour un sinistre de transfert (les photos du transfert restent sur sa fiche) ; les statistiques des sinistres (`CustomersReport::depositsAndIncidents`) filtrent par agence et véhicule, sans contrat ; aucun export comptable ne lit les sinistres. Le champ « Dossier de dommage » de la déclaration reste masqué sans contrat.
- **Limite signalée** : l'état des lieux de départ du contrat suivant reprend toujours les dommages du dernier retour de contrat (lot D-06), pas ceux notés à l'arrivée d'un transfert. Un dommage découvert à l'arrivée et non réparé doit donc être reporté à la main sur l'état des lieux suivant. À présenter avec Q153 et Q154 ; le relier demanderait de toucher l'état des lieux du contrat, hors de ce lot.
- **Journal** : ajout et retrait de dommage journalisés (audit, « Dommage de transfert »).
- **Après relecture (27/12/2026)** : deux tests ajoutés. L'état de départ est aussi figé quand l'absence de signature de l'agent au départ est motivée (pas seulement par sa signature). La reprise lit le dernier retour validé du véhicule même s'il a été fait dans une autre agence, que l'agent de départ ne voit pas (lecture hors portée, `withoutGlobalScopes`), et ignore un retour plus récent encore en saisie (non validé).
- **Charge** : 2,25 j pour 2,5 j prévus (pas de schéma ; 0,25 j de relecture).


## 18. Lot C6 (droits et sécurité) : revue du 27/12/2026

Revue de tout ce que le complément ajoute au back-office, contre RG-13 (portée par agence) et RG-14 (carnet d'adresses), sur le modèle du lot E9 (`docs/plans/evolutions_parc.md` §7).

| Point | Constat |
| --- | --- |
| Écrans sans paramètre | Une seule page ajoutée, l'essai de l'appareil photo (C2a, `parc/essai-appareil-photo`, mêmes droits que les contrats), classée par profil dans `RouteSweepTest` ; les autres ajouts sont des cartes de pages existantes |
| Fiches | Photos départ / retour et dossier photo (C2) sous ContractPolicy ; pièces du sinistre (C3) : photos du contrat seulement si l'utilisateur voit le contrat ; frise de l'amende (C4) : contrat, réparation ou transfert hors de portée réduit à un bloc « occupé », sans numéro ni lien ; transfert (C5) : les deux agences concernées et le siège, comme en E7 |
| Fichiers privés | Signature de transfert (C5c) et dossier photo en PDF (C2d) : servis après la policy, désignés par l'enregistrement, double authentification des profils privilégiés ; hors de portée : 404 (`TransferTest`, `PhotoComparisonTest`) ; admin sans double authentification active : renvoyé vers son activation, rien n'est servi (`TransferTest`, ajouté en C6) |
| Chiffres par agence | Tableau de l'année des amendes (C4) : l'agent ne voit que ses agences, sans la colonne des récidivistes (absente pour tous tant que Q149 est ouverte) ; tableau du mois des transferts (C5f) : l'agent voit les transferts de ses agences, sans les frais (D70, Q158) ; frais du trajet (C5e) : siège seulement |
| Autres agences | Manque de véhicules (C5a) : véhicules libres des autres agences par plaque et agence, comme le sélecteur de la demande de transfert accepté en E9 ; aucun client ni aucune réservation d'une autre agence |
| Recherche globale, exports, sélecteurs | Aucune ressource, aucun export, aucun sélecteur de clients ajouté ; sinistre déclaré depuis un transfert : réservé au siège (C5d) |
| Notifications | Push générique (« Dommage à l'arrivée d'un transfert »), détail dans le centre de notifications seulement (`PushTextTest`) ; destinataires : `fleet.manage` |
| **Corrigé** | Fiche du transfert, carte « Dommages » : l'agent de l'agence de départ voyait le numéro du sinistre déclaré depuis le transfert, qui appartient à l'agence d'arrivée et qu'il ne peut pas ouvrir ; ne restent que les sinistres qu'il peut ouvrir (IncidentPolicy), comme la sinistralité corrigée en E9 |
| **Corrigé** (affichage) | Frise de l'amende (C4) : le transfert gardait la classe des blocs « occupé » ; il prend le style propre du transfert au planning (C5g), glyphe ⇄ |

Tests : `TransferTest` (numéro du sinistre absent pour l'agence de départ) et `FineTest` (classe du transfert dans la frise), qui échouent sans la correction et passent avec. Ajouté aussi : la route des signatures refuse un admin sans double authentification active (`TransferTest`).

Reste de C6 :

- **Captures** comparées aux vidéos (rapport de l'avenant §5), avec les trois points notés aux §12 et §15 : glyphe ⇄ au planning, deux agences de la même ville superposées sur le schéma du trajet, libellé d'une ville inconnue qui déborde. **Reportées à l'essai sur tablette** (décision de Hafedh, 27/12/2026) : le site local sert `D:\aviator`, utilisé par une autre branche ; les captures se feront au même moment que l'essai.
- **Essai sur tablette** (C2a, C5c) : avec une agence ; le reste de C2a en dépend.
- **Guides** : complétés le 27/12/2026 (agence, siège, super admin).
- **Rapport** : `docs/rapports/phase_13.md`, en brouillon jusqu'aux captures et à l'essai.
