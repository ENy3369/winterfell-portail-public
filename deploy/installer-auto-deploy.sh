#!/bin/bash
# Installe le déploiement automatique depuis GitHub. À lancer avec sudo, depuis une copie du dépôt :
#   sudo bash deploy/installer-auto-deploy.sh
# Relançable : met à jour le script et les unités, garde la clé et l'état.
set -e
[ "$(id -u)" = 0 ] || { echo "Lance-moi avec sudo."; exit 1; }
ICI=$(cd "$(dirname "$0")" && pwd)
ETAT=/var/lib/winterfell-deploy

install -d -m 700 "$ETAT"
install -m 755 "$ICI/auto-deploy.sh" /usr/local/sbin/winterfell-deploy
install -m 644 "$ICI/winterfell-deploy.service" "$ICI/winterfell-deploy.timer" /etc/systemd/system/
[ -f "$ETAT/cle" ] || ssh-keygen -q -t ed25519 -N '' -C 'winterfell-pi-deploy' -f "$ETAT/cle"
systemctl daemon-reload

echo "Clé à ajouter sur GitHub (dépôt > Settings > Deploy keys > Add deploy key, sans cocher « Allow write access ») :"
cat "$ETAT/cle.pub"
echo
echo "Puis : sudo systemctl enable --now winterfell-deploy.timer"
