# 03 · Navigation

Deux applications, une seule base de code (cahier 2.1) :

- **Back-office** : panneau Filament (`/admin`), 3 profils internes, menu filtré par profil.
- **Espace client** (lot 2) : pages Blade + Livewire (`/`), authentification séparée (garde `customer`), navigation propre. Un client n'accède jamais au back-office.

## 1. Coques du back-office

| Taille | Coque | Détail |
| --- | --- | --- |
| Ordinateur ≥ 1280 px | Menu latéral 248 px | Fond `marine-900`. Logo en haut (bandeau 80 px, filet `nav-divider`). Sections en capitales 11 px `nav-section`. Élément : 36 px, 14 px, `nav-ink` ; actif : fond `lagon`, texte blanc 600, `aria-current="page"`. Compteur à droite (violet `approval` pour Approbations). |
| Tablette 768 à 1279 px | Rail 88 px | Même fond. Logo 80 × 40. Éléments empilés 56 px : icône 22 px + libellé 11 px ; actif fond `lagon` arrondi 8 px. Rail agence : Aujourd'hui, Planning, Réservations, Contrats, Clients, Véhicules, Caisse, Plus. |
| Smartphone < 768 px | En-tête `marine-900` + barre d'onglets en bas | En-tête : logo (ou « ‹ Retour » sur un écran de détail), nom de l'agence, cloche. Barre blanche collée en bas, bordure haute `line`, 5 onglets maximum (icône 22 px + libellé 10 px), actif `lagon-700` 700, marge basse de sécurité 8 px. Le reste du menu est dans « Plus ». |

L'**état des lieux** et la **signature** masquent la navigation et passent en plein écran (tablette et smartphone).

Onglets smartphone :

| Profil | Onglets |
| --- | --- |
| Super admin (J-09) | Accueil · Approbations · Recherche · Rentabilité · Plus |
| Utilisateur d'agence | Aujourd'hui · Planning · Réservations · Clients · Plus |
| Admin siège | Accueil · Planning · Factures · Véhicules · Plus *(non maquetté ; même logique, à confirmer)* |

### Mise en œuvre Filament

- Menu latéral : navigation du panneau (`NavigationGroup` = section, `NavigationItem` = entrée) habillée par le thème ; l'ordre et les libellés ci-dessous sont **normatifs**.
- Rail tablette : menu latéral repliable en mode icônes sur la plage 768 à 1279 px (options de repli de la barre latérale du panneau, à vérifier dans la documentation Filament 5), libellé court sous l'icône.
- Barre d'onglets smartphone : composant `x-av.tabbar` injecté par un *render hook* du panneau, affiché seulement sous 768 px ; le menu latéral Filament reste accessible par « Plus ».
- Une entrée non autorisée **n'est pas affichée** ; son URL directe renvoie l'état `forbidden` (« Accès non autorisé ») et l'événement est journalisé. Masquer ne suffit pas : chaque page et action est protégée par une policy (6.2).

## 2. Menus par profil (normatifs)

`●` = visible · `—` = absent. Les entrées pointent vers les écrans du dossier `ecrans/`.

| Section | Entrée | Écran | Super admin | Admin siège | Agence |
| --- | --- | --- | --- | --- | --- |
| Pilotage | Tableau de bord | BO-Dashboard-SA / BO-Dashboard-Admin | ● | ● | — |
| | Aujourd'hui | BO-Dashboard-Agence | — | — | ● |
| | Approbations (compteur violet) | file d'approbations du tableau de bord | ● | — | — |
| | Statistiques | BO-Stats-Renta (SA, AS) · BO-Stats-Activite (agence, son agence) | ● | ● | ● |
| Opérations | Planning | BO-Planning | ● | ● | ● |
| | Réservations | BO-Resa-Liste | ● | ● | ● |
| | Contrats et états des lieux | BO-Contrat-Liste | ● | ● | ● |
| | Cautions | BO-Cautions | ● | ● | ● |
| Finances | Factures et avoirs (agence : « Factures ») | BO-Factures | ● | ● | ● |
| | Encaissements et caisse | BO-Caisse | ● | ● | ● |
| | Impayés et relances (agence : « Impayés ») | BO-Factures, filtre « Impayées » | ● | ● | ● |
| | Exports comptables | BO-Exports | ● | ● | — |
| Parc | Véhicules | BO-Parc-Liste | ● | ● | ● (lecture, D3 : déclarations) |
| | Santé du parc | `ecrans/11-parc-leasing.md` (E3) | ● | ● | ● (son agence) |
| | Transferts entre agences | BO-Transferts | ● | ● | ● (ses agences) |
| | Leasing et financements | BO-Leasing | ● | ● | — |
| | Maintenance et sinistres | BO-Maintenance | ● | ● | ● (son agence) |
| | Amendes | BO-Amendes | ● | ● | ● (lecture, son agence) |
| | Dépenses et fournisseurs | BO-Depenses | ● | ● | — |
| | Renouvellement du parc | `ecrans/11-parc-leasing.md` (E8) | ● | ● | — |
| Clients | Recherche de clients | BO-CRM-Recherche | ● | ● | ● |
| | Carnet d'adresses (journalisé) | BO-Carnet | ● | — | — |
| | Recommandations | BO-Recos | ● | ● | ● |
| | Suivi clients | BO-CRM | ● | ● | ● |
| Administration | Paramétrage | BO-Parametres | ● | ● | — |
| | Utilisateurs et droits | BO-Users | ● | — | — |
| | Journal d'audit | BO-Audit | ● | — *(à valider)* | — |
| | Import et sauvegarde | BO-Outils | ● | — | — |

Entrées hors menu : fiches et assistants (réservation, contrat, facture, caution, client, véhicule, intervention, sinistre, avoir) ; notifications (cloche) ; profil (avatar).

## 3. En-tête du back-office (`x-av.topbar`)

De gauche à droite :

1. **Fil d'Ariane** : Module › Liste › Document (ex. « Opérations › Réservations › RS-00342 »), dernier élément en `ink` 600. Masqué sur smartphone (bouton retour).
2. **Recherche globale** : champ « Client, véhicule, n° de document », raccourci **Ctrl K** ; résultats groupés (clients, véhicules, documents) **filtrés par les droits**. Pour un client, la recherche obéit à K-04 (pièce, permis, téléphone ou nom exact).
3. **Sélecteur d'agence** : « Toutes agences » + Djerba · siège, Sfax, Sousse, Tunis (pastille de couleur, nombre de véhicules). Super admin et admin siège uniquement. Pour un utilisateur d'agence, l'agence est affichée (pastille + « Agence de Sousse ») et **non modifiable**.
4. **Action rapide** : « + Nouvelle réservation » (et « Nouveau contrat » au comptoir).
5. **Notifications** : cloche + compteur ; centre de notifications avec « Tout marquer comme lu » ; textes génériques sans montant ni motif (J-14), détail après ouverture.
6. **Profil** : avatar (initiales SA, AS ou couleur d'agence), nom, agence, préférences de notification (J-13), double authentification, déconnexion.

## 4. Routes et nommage

| Élément | Convention | Exemple |
| --- | --- | --- |
| Écran (maquette) | `BO-…`, `R-…` (variante d'appareil), `C-…` (client) | `BO-Resa-Detail` |
| Ressource Filament | singulier anglais, `…Resource` | `ReservationResource` |
| Page de ressource | `List…`, `Create…`, `View…`, `Edit…` | `ViewReservation` |
| Page Filament libre | nom métier | `TodayPage` (Aujourd'hui), `PlanningPage`, `ApprovalsPage`, `CashRegisterPage` |
| URL back-office | `/admin/{ressource-au-pluriel}/{id}` en anglais | `/admin/reservations/351` |
| URL client | français, courte | `/`, `/vehicules`, `/devis`, `/compte/locations`, `/compte/factures`, `/compte/messages`, `/compte` |
| Composant Livewire client | `Client\…` | `Client\QuoteForm` |
| Libellés | fichiers de traduction `lang/fr/*.php` ; aucune chaîne en dur | `__('reservation.status.confirmed')` |

La correspondance complète écran → ressource → route est dans `README.md`, section Inventaire.

## 5. Espace client (lot 2)

- **En-tête** : bandeau `marine-900`, filet **cuivre 3 px** en bas ; logo à gauche (ou « ‹ Retour » + titre de l'écran précédent) ; à droite « Se connecter » (visiteur) ou avatar cuivre aux initiales (connecté, lien vers « Mon compte »).
- **Visiteur** (pages publiques) : pas de barre d'onglets ; **pied de page** `marine-900` avec Agences et horaires, Conditions de location, Confidentialité, Contact (L-23).
- **Client connecté** : barre d'onglets en bas : **Réserver · Mes locations · Factures · Messages · Compte**, compteur rouge sur Messages en cas de réponse non lue.
- **Parcours de réservation** (devis, confirmation) : pas d'onglets, barre d'action collée en bas.
- Ordinateur : même contenu centré (colonne de 480 à 720 px), en-tête horizontal avec les 5 entrées en liens texte ; pas de menu latéral.

## 6. Parcours principaux (liens entre écrans)

| Parcours | Enchaînement |
| --- | --- |
| Réservation au comptoir | Aujourd'hui → + Nouvelle réservation (BO-Resa-Creation) → Confirmer → BO-Resa-Detail → Convertir en contrat |
| Contrat | BO-Resa-Detail ou « Nouveau contrat au comptoir » → BO-Contrat-Wizard (7 étapes) → État des lieux (BO-EDL-Tablette) → BO-Contrat-Detail |
| Restitution | Aujourd'hui ou BO-Contrat-Liste « Enregistrer le retour » → BO-Restitution → facture complémentaire (BO-Facture-Detail) et caution (BO-Caution-Detail) |
| Approbation | Notification push → tableau de bord du super admin (carte d'approbation) → Approuver / Refuser → notification à l'agence |
| Encaissement | BO-Facture-Detail « Encaisser » ou BO-Caisse « + Encaissement » → clôture de caisse |
| Export comptable | BO-Exports : contrôles → journaux → clôture de la période |
| Client en ligne | C-Accueil → C-Resultats → C-Devis (connexion C-Connexion si besoin) → confirmation → C-Locations |
