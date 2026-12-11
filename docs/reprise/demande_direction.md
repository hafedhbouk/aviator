# Mise en service de l'application — ce dont nous avons besoin

> À l'attention de la direction d'Aviator, et du cabinet comptable pour la partie 3.
> Envoyé par le responsable technique, le 11/12/2026.

La dernière phase du lot 1 a commencé : recette par vos équipes, reprise des données de votre système actuel, formation des 6 utilisateurs, puis mise en service. Pour la tenir, nous avons besoin des éléments ci-dessous.

## 1. Les fichiers à reprendre

Les modèles de colonnes sont joints (`modeles_fichiers.md`, et `import_clients_modele.md` pour les clients). Si vos fichiers sont différents, envoyez-les tels quels : nous adapterons l'import.

| Fichier | Contenu |
| --- | --- |
| Clients | Les ~1 000 clients |
| Véhicules | Tout le parc, avec kilométrage, assurance, visite technique et vignette |
| Financements | Leasings et crédits en cours |
| Contrats en cours | Véhicules partis et pas encore revenus à la date de bascule |
| Cautions | Cautions encore détenues pour ces contrats |
| Impayés | Factures non soldées |

**D'abord** un échantillon de 10 lignes par fichier, **anonymisé** (noms, numéros de pièce et de permis remplacés). **Ensuite** les fichiers complets, pour une répétition générale sur l'environnement de recette.

Les fichiers réels contiennent des données personnelles : ne les envoyez pas par une messagerie ou un service de partage hébergé hors de Tunisie. Remettez-les sur une clé chiffrée, ou déposez-les vous-même dans l'application de recette.

## 2. Vos décisions

| N° | Question | Ce qui sera appliqué sans réponse |
| --- | --- | --- |
| Q112 | Date et heure de la bascule ; à partir de quand l'ancien système ne reçoit plus aucune saisie ; qui conserve chaque mois une copie des sauvegardes, et sur quel support ? | Bascule un lundi matin, ancien système en lecture seule dès la veille ; les agences saisissent les réservations à venir dans l'application avant la bascule ; copie mensuelle par le super admin, sur un disque chiffré, en Tunisie |
| Q113 | Si le modèle de contrat n'est pas validé par le conseil juridique à la date de bascule, peut-on démarrer avec un contrat marqué « Modèle non validé » ? | Non : la mise en service attend la validation |
| Q114 | Adresse de l'application de gestion | `gestion.aviator.tn` |
| Q2 | Qui détient le compte super admin et signe le procès-verbal de recette ? | Aucune : nom nécessaire |

Restent aussi attendus avant la mise en service :
- la déclaration à l'INPDP (Q67) ;
- l'avis du conseil juridique sur la liste noire (Q17) et sur le contrat (Q15) ;
- les mentions légales des factures ;
- la signature du rapport de configuration fiscale ;
- la preuve du dépôt de la demande d'adhésion à TTN ;
- le quota d'espace de l'hébergement (Q108) ;
- le logo.

## 3. Pour le cabinet comptable

| N° | Question | Ce qui sera appliqué sans réponse (réglable) |
| --- | --- | --- |
| Q109 | Sommes déjà reçues dans l'ancien système sur un contrat encore en cours (acompte, location payée d'avance) : comment les enregistrer pour qu'elles ne soient comptées qu'une fois ? | « Encaissement repris » imputé sur la facture émise au retour, hors caisse du jour de la bascule, signalé à part dans l'export des encaissements |
| Q110 | Factures impayées de l'ancien système : peuvent-elles rester des « créances reprises » avec leur numéro d'origine, hors de la numérotation `AVI-` et du journal des ventes, leurs règlements figurant dans l'export des encaissements avec ce numéro ? | Oui |
| Q111 | Cautions en espèces détenues à la bascule : font-elles partie du fond de caisse de départ de chaque agence ? | Non : suivies comme cautions détenues, hors fond de caisse |

Merci de répondre par écrit : chaque réponse est conservée avec le dossier du projet.
