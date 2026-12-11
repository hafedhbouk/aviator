# Essai de la PWA et des notifications push sur de vrais téléphones (poste local)

Plan de la phase 9, §0 point 1, lot L0. Tant que la recette n'est pas installée, l'essai se fait depuis le poste de développement, par le réseau local, avec les **données de développement** seulement. Aucun service de tunnel ni d'hébergement étranger n'est utilisé. Les notifications passent, comme en production, par le service de push du navigateur (Google pour Chrome sur Android, Apple pour Safari sur iPhone) : leur contenu est chiffré et générique (D86, Q106).

## Pourquoi un montage particulier

- Le push et l'installation exigent **HTTPS** avec un certificat **reconnu par le téléphone**.
- Le certificat de Laragon est autosigné, sans l'adresse IP du réseau local, et un téléphone ne peut pas résoudre `aviator.test`.
- Le script `scripts/dev-lan-https.sh` crée une **autorité locale** « Aviator dev LAN » et un certificat pour l'adresse IP du poste, servi par Apache sur le port **8443**.

## 1. Sur le poste (une fois)

1. Relever l'adresse IPv4 du poste sur le Wi-Fi : `ipconfig` (par exemple `192.168.1.71`).
2. Dans Git Bash : `scripts/dev-lan-https.sh 192.168.1.71`.
3. Laragon : « Recharger » Apache.
4. PowerShell **en administrateur** : `netsh advfirewall firewall add rule name="Aviator dev LAN" dir=in action=allow protocol=TCP localport=8443 profile=private` (le réseau Wi-Fi doit être en profil « privé »).
5. Clés VAPID locales : `php artisan aviator:push:keys --write-local` (écrit dans `.env` du poste seulement ; refusé hors environnement `local`).
6. Lancer la file : le planificateur traite la file `database` ; sur le poste, `php artisan schedule:work` ou `php artisan queue:work --stop-when-empty` après l'envoi.

## 2. Android (Chrome)

1. Transférer `C:\laragon\etc\ssl\aviator-lan\ca.crt` sur le téléphone (câble USB ou partage local).
2. Paramètres › Sécurité › Chiffrement et identifiants › Installer un certificat › **Certificat CA** ; choisir `ca.crt`.
3. Chrome : ouvrir `https://192.168.1.71:8443/admin`, se connecter avec un compte local de super admin.
4. Menu ⋮ › **Installer l'application** (ou « Ajouter à l'écran d'accueil »).
5. Ouvrir l'application installée, accepter les notifications, puis « Envoyer une notification d'essai ».

## 3. iPhone (iOS 16.4 ou plus, Safari)

1. Transférer `ca.crt` (AirDrop depuis un Mac, ou fichier ouvert dans Safari) ; Réglages › **Profil téléchargé** › Installer.
2. Réglages › Général › Informations › **Réglages des certificats** › activer la confiance totale pour « Aviator dev LAN ».
3. Safari : ouvrir `https://192.168.1.71:8443/admin`, se connecter.
4. Partager › **Sur l'écran d'accueil**. Les notifications ne fonctionnent que depuis l'application ainsi installée.
5. Ouvrir l'application depuis l'écran d'accueil, accepter les notifications, puis « Envoyer une notification d'essai ».

## 4. Résultat à noter (rapport du lot L0)

| Appareil | Version | Installation | Notification reçue | Ouverture → page | Remarque |
| --- | --- | --- | --- | --- | --- |
| Android | | | | | |
| iPhone | | | | | |

Si l'iPhone refuse le montage, les scénarios 19 et 21 sont prouvés par les tests automatisés et l'essai sur appareil devient une **réserve**, levée en recette (plan de la phase 9, §0).

## 5. Après l'essai

Supprimer la règle du pare-feu (`netsh advfirewall firewall delete rule name="Aviator dev LAN"`) et, si souhaité, `C:\laragon\etc\apache2\sites-enabled\aviator-lan.conf` ; retirer le certificat « Aviator dev LAN » des téléphones.
