#!/bin/bash
# Met en ligne quelques fichiers du site, sans toucher au reste. À lancer avec sudo, depuis le dossier décompressé :
#   sudo bash ~/wf-fichiers/deploy/maj-fichiers.sh
# Chaque fichier du dossier (sauf deploy/) remplace celui du site ; l'ancien est d'abord sauvegardé.
set -e
SRC=$(cd "$(dirname "$0")/.." && pwd)
DST=/var/www/winterfell
SAUV=/var/backups/winterfell-fichiers-$(date +%F-%H%M%S)
[ "$(id -u)" = 0 ] || { echo "Lance-moi avec sudo."; exit 1; }

cd "$SRC"
FICHIERS=$(find . -type f ! -path './deploy/*' | sed 's|^\./||' | sort)
[ -n "$FICHIERS" ] || { echo "Aucun fichier à installer."; exit 1; }
for f in $FICHIERS; do
  case "$f" in app/*|public/*|bin/*|tests/*) ;; *) echo "Refusé, hors du code du site : $f"; exit 1 ;; esac
  case "$f" in *.php) php -l "$f" >/dev/null || { echo "Erreur PHP dans $f, rien n'a été installé."; exit 1; } ;; esac
done

echo "== Sauvegarde dans $SAUV"
for f in $FICHIERS; do
  if [ -f "$DST/$f" ]; then mkdir -p "$SAUV/$(dirname "$f")"; cp -a "$DST/$f" "$SAUV/$f"; fi
done

echo "== Installation"
for f in $FICHIERS; do
  mkdir -p "$DST/$(dirname "$f")"
  cp "$f" "$DST/$f" # un fichier remplacé garde son propriétaire et ses droits
  echo "   $f"
done

echo "== Terminé. Pour revenir en arrière : sudo cp -a $SAUV/. $DST/"
