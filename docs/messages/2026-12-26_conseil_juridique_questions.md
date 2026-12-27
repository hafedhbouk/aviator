# Message au conseil juridique — Questions en attente de réponse

| Élément | Valeur |
| --- | --- |
| Destinataire | Conseil juridique d'Aviator |
| Expéditeur | Hafedh Boukthir |
| Rédigé le | 26/12/2026 |
| Statut | Brouillon, à relire et à envoyer par Hafedh ; modèle de contrat actuel à joindre |
| Source | `docs/questions_ouvertes.md` (version du 27/12/2026, Q151 à Q159 comprises) : questions ouvertes dont le conseil juridique est destinataire |
| Envoyés à part | Direction : `2026-12-26_direction_questions.md` ; cabinet : `2026-12-26_cabinet_questions.md` |

---

**Objet : Aviator, questions juridiques avant la mise en service de l'application**

Madame, Monsieur,

Aviator met en service une application de gestion de ses locations : réservations, contrats, états des lieux signés sur tablette, facturation et fichier des clients. Un espace client en ligne suivra. Plusieurs points demandent votre avis. En attendant, l'application applique la solution la plus prudente, indiquée sous chaque question (« En attendant »).

Les questions sont classées par urgence. Le numéro de chaque question permet de suivre la réponse. Certaines sont aussi posées à la direction ou au cabinet comptable ; elles sont signalées.

## 1. Nécessaire à la mise en service

**Q15 — Modèle de contrat et conditions générales.** Pouvez-vous valider le modèle de contrat et les conditions générales joints ?
En attendant : le PDF du contrat porte la mention « Modèle non validé ».

**Q113 — Démarrage sans contrat validé** (aussi posée à la direction). L'activité peut-elle démarrer avec ce modèle provisoire ?
En attendant : non, la mise en production reste bloquée.

**Q46 — Signature sur tablette.** La signature du client sur tablette, intégrée au PDF du contrat et de l'état des lieux, suffit-elle au regard de la loi n° 2000-83 sur les échanges et le commerce électroniques ? Faut-il aussi un exemplaire papier signé ?
En attendant : signature sur tablette, avec impression papier toujours possible.

**Q67 — Déclaration à l'INPDP** (aussi posée à la direction). La déclaration du traitement des données des clients (loi organique n° 2004-63, art. 7) est-elle faite, et qui s'en charge ? Le partage des recommandations entre les 4 agences et la liste noire demandent-ils une autorisation particulière ?
En attendant : pas de mise en production sans le récépissé de déclaration.

## 2. Données personnelles : durées de conservation et transferts

Les suppressions automatiques restent désactivées tant que les durées ne sont pas fixées.

**Q20 — Pièces d'identité et permis.** Combien de temps les conserver ?

**Q68 — Photos des états des lieux et signatures.** Combien de temps les conserver ?

**Q77 — Journaux** (aussi posée à la direction). Durée de conservation des journaux de connexion, des accès aux données des clients (dont les recherches) et de l'historique des documents ?
Proposition : 1 an pour les connexions et les accès aux données des clients ; 5 ans pour l'historique des documents.

**Q106 — Notifications et services étrangers** (aussi posée à la direction). Les notifications envoyées sur les téléphones transitent par les services de Google, Apple ou Mozilla, à l'étranger. Leur contenu est chiffré et ne contient aucune donnée personnelle : un texte générique et un lien vers l'application. Est-ce acceptable au regard de la loi n° 2004-63 (art. 52) et de la déclaration à l'INPDP ?
En attendant : notifications actives à ces conditions ; elles peuvent être coupées.

## 3. Fichier des clients

**Q17 — Recommandations et liste noire** (aussi posée à la direction). Les agences classent les clients en quatre niveaux : recommandé, standard, vigilance, liste noire. Quels motifs sont autorisés ? Combien de temps conserver une inscription ?
En attendant : motifs choisis dans une liste fermée, plus un commentaire factuel ; aucune suppression automatique. La liste noire n'est pas utilisée en production sans votre avis.

**Q149 — Clients récidivistes.** Le siège voit, dans un tableau des amendes, les clients signalés comme récidivistes d'après les amendes reçues pendant leurs locations. Quelle base légale pour ce signalement, et quelle durée de conservation ? Le signalement ne déclenche rien : ni liste noire, ni refus de location, ni notification.
En attendant : la colonne n'est pas affichée tant que votre réponse écrite n'est pas reçue.

**Q45 — Dommages** (aussi posée à la direction). Comment chiffrer un dommage facturé au client (devis, barème par élément) ? Quelle franchise, et comment l'option « franchise réduite » la modifie-t-elle ?
En attendant : montant saisi à la main avec justificatif, plafonné par la franchise de la catégorie.

## 4. Amendes

**Q135 — Refacturation des amendes au client** (aussi posée au cabinet). Quelle clause faut-il dans le contrat pour refacturer au client une amende reçue pendant sa location, éventuellement avec des frais de gestion ? Pour désigner le conducteur à l'administration (Q134) : quelle procédure, quel document et dans quel délai ?
En attendant : la refacturation est désactivée jusqu'à la clause validée et la confirmation écrite du cabinet.

## 5. Espace client et site public

Ces réponses sont nécessaires avant l'ouverture au public, pas avant la mise en service de l'application de gestion.

**Q23 — Conditions en ligne.** Pouvez-vous valider les conditions de réservation en ligne et la politique de confidentialité ?
En attendant : l'espace client n'est pas ouvert sans cette validation.

**Q118 — Suppression de compte** (aussi posée à la direction). Combien de temps conserver un compte fermé et les pièces envoyées par le client ?
En attendant : pièces supprimées à la fermeture ; factures, contrats et cautions conservés pendant la durée légale.

**Q123 — Export des données remis au client.** Le client peut demander l'export de ses données. Doit-il comprendre les informations internes à l'agence le concernant (recommandations, vigilance, notes, réclamations) ?
En attendant : exclues ; l'export comprend le compte, la fiche, les conducteurs, les consentements, les réservations, les contrats, les factures, les cautions et les messages.

**Q124 — Messages des visiteurs du site.** Combien de temps conserver les messages envoyés par le formulaire de contact ? La déclaration à l'INPDP (Q67) les couvre-t-elle ?
En attendant : 12 mois ; formulaire fermé tant que la déclaration n'est pas faite.

Nous restons à votre disposition pour vous transmettre tout document utile.

Bien cordialement,

Hafedh Boukthir
