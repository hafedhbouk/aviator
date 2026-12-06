#!/usr/bin/env bash
# Essai de la PWA et des notifications push sur de vrais téléphones, depuis le poste
# de développement (plan de la phase 9, §0 point 1, lot L0). Aucun service étranger :
# le téléphone joint le poste par le réseau local, en HTTPS.
#
# Ce que fait le script (sur le poste seulement, jamais sur un serveur) :
#   1. crée une petite autorité de certification locale « Aviator dev LAN » (CA:TRUE),
#      à installer sur le téléphone (iPhone : confiance totale à activer) ;
#   2. crée un certificat signé par elle pour l'adresse IP du poste ;
#   3. écrit un hôte virtuel Apache sur le port 8443 (fichier sans préfixe « auto. »,
#      que Laragon ne réécrit pas).
#
# Les clés restent dans C:/laragon/etc/ssl/aviator-lan, hors du dépôt.
#
# Usage, dans Git Bash : scripts/dev-lan-https.sh 192.168.1.71
# Puis : recharger Apache dans Laragon, ouvrir le port 8443 du pare-feu (commande affichée),
# installer ca.crt sur le téléphone, ouvrir https://<ip>:8443/admin.

set -euo pipefail

IP="${1:-}"
PORT="${PORT:-8443}"
LARAGON="${LARAGON:-/c/laragon}"
DIR="$LARAGON/etc/ssl/aviator-lan"
VHOST="$LARAGON/etc/apache2/sites-enabled/aviator-lan.conf"
ROOT="C:/laragon/www/aviator/public"

if [[ ! "$IP" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Usage : $0 <adresse IPv4 du poste sur le réseau local> (voir ipconfig)" >&2
    exit 1
fi

mkdir -p "$DIR"
cd "$DIR"

# Autorité locale, réutilisée si elle existe (le téléphone n'a à l'installer qu'une fois).
if [[ ! -f ca.key ]]; then
    openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 825 \
        -keyout ca.key -out ca.crt \
        -subj "/O=Aviator dev/CN=Aviator dev LAN" \
        -addext "basicConstraints=critical,CA:TRUE" \
        -addext "keyUsage=critical,keyCertSign,cRLSign" 2>/dev/null
fi

# Certificat du poste : 825 jours au plus (limite d'iOS), adresse IP en SAN.
cat > server.ext <<EOF
basicConstraints=CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=IP:${IP},DNS:aviator.test
EOF
openssl req -newkey rsa:2048 -nodes -sha256 -keyout server.key -out server.csr \
    -subj "/O=Aviator dev/CN=${IP}" 2>/dev/null
openssl x509 -req -in server.csr -CA ca.crt -CAkey ca.key -CAcreateserial \
    -out server.crt -days 825 -sha256 -extfile server.ext 2>/dev/null
rm -f server.csr server.ext

cat > "$VHOST" <<EOF
# Essai sur téléphone (scripts/dev-lan-https.sh) : https://${IP}:${PORT}/admin
Listen ${PORT}
<VirtualHost *:${PORT}>
    DocumentRoot "${ROOT}"
    ServerName ${IP}
    <Directory "${ROOT}">
        AllowOverride All
        Require all granted
    </Directory>
    SSLEngine on
    SSLCertificateFile      C:/laragon/etc/ssl/aviator-lan/server.crt
    SSLCertificateKeyFile   C:/laragon/etc/ssl/aviator-lan/server.key
</VirtualHost>
EOF

echo "Autorité locale : $DIR/ca.crt (à installer sur le téléphone)"
echo "Hôte virtuel    : $VHOST"
echo
echo "Étapes suivantes :"
echo "  1. Laragon : « Recharger » Apache."
echo "  2. Pare-feu (PowerShell en administrateur) :"
echo "     netsh advfirewall firewall add rule name=\"Aviator dev LAN\" dir=in action=allow protocol=TCP localport=${PORT} profile=private"
echo "  3. Téléphone : installer ca.crt (voir docs/essai_push_appareils.md), puis ouvrir https://${IP}:${PORT}/admin"
