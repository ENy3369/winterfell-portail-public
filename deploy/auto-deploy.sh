#!/bin/bash
# Met le site en ligne depuis GitHub (branche main). Lancé chaque minute par winterfell-deploy.timer.
# Installé dans /usr/local/sbin/winterfell-deploy par deploy/installer-auto-deploy.sh.
#
# Quand main a changé : le code est vérifié (php -l, tests/casino.php sur le PHP du Pi),
# puis seuls les fichiers modifiés depuis le dernier déploiement sont copiés, ceux supprimés du dépôt
# retirés, l'ancienne version sauvegardée, et bin/update.php lancé. Si la vérification échoue, rien n'est installé.
# Résultat : public/deploiement.txt (visible sur le site) et journalctl -u winterfell-deploy.
set -euo pipefail
ETAT=/var/lib/winterfell-deploy
REPO=$ETAT/depot
DST=/var/www/winterfell
STATUT=$DST/public/deploiement.txt
CODE="app public bin tests README.md" # ce qui part sur le site ; jamais config/ ni storage/
export GIT_SSH_COMMAND="ssh -i $ETAT/cle -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile=$ETAT/known_hosts"

exec 9>/run/winterfell-deploy.lock
flock -n 9 || exit 0

[ -d "$REPO/.git" ] || git clone -q --no-checkout git@github.com:ENy3369/winterfell-portail.git "$REPO"
git -C "$REPO" fetch -q origin main
NEW=$(git -C "$REPO" rev-parse origin/main)
OLD=$(cat "$ETAT/installe" 2>/dev/null || true)
[ "$NEW" = "$OLD" ] && exit 0
[ "$NEW" = "$(cat "$ETAT/refuse" 2>/dev/null || true)" ] && exit 0 # déjà refusé, on attend le prochain push

COURT=${NEW:0:7}
MSG=$(git -C "$REPO" log -1 --format='%s' "$NEW")
QUAND=$(TZ=Europe/Paris date '+%d/%m/%Y %H:%M')
statut() { printf '%s\n' "$@" > "$STATUT"; chmod 644 "$STATUT"; }

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
mkdir "$TMP/code"
git -C "$REPO" archive "$NEW" $CODE | tar -x -C "$TMP/code"
chmod -R a+rX "$TMP"

# Vérifications, sous un utilisateur sans droits : le code poussé ne tourne jamais en root.
refuse() {
  echo "$NEW" > "$ETAT/refuse"
  statut "REFUSÉ le $QUAND : $COURT « $MSG »" "$1" "" "Le site reste sur ${OLD:0:7}." "" "$(tail -n 30 "$TMP/sortie")"
  echo "Refusé : $COURT, $1"
  tail -n 30 "$TMP/sortie"
  exit 1
}
while IFS= read -r -d '' f; do
  setpriv --reuid=nobody --regid=nogroup --clear-groups -- php -l "$f" > "$TMP/sortie" 2>&1 || refuse "Erreur PHP dans ${f#$TMP/code/}"
done < <(find "$TMP/code" -name '*.php' -print0)
(cd "$TMP/code" && setpriv --reuid=nobody --regid=nogroup --clear-groups -- php tests/casino.php) > "$TMP/sortie" 2>&1 || refuse "tests/casino.php a échoué sur le PHP du Pi."

# Fichiers à installer : ceux modifiés depuis le dernier déploiement (tous au premier passage).
# Fichiers supprimés du dépôt depuis le dernier déploiement : retirés du site (un renommage compte
# comme une suppression plus un ajout). Au premier passage, rien n'est retiré.
: > "$TMP/supprimes"
if [ -n "$OLD" ] && git -C "$REPO" cat-file -e "$OLD^{commit}" 2>/dev/null; then
  git -C "$REPO" diff --no-renames --name-only --diff-filter=ACMT "$OLD" "$NEW" -- $CODE > "$TMP/liste"
  git -C "$REPO" diff --no-renames --name-only --diff-filter=D "$OLD" "$NEW" -- $CODE > "$TMP/supprimes"
else
  (cd "$TMP/code" && find . -type f | sed 's|^\./||') > "$TMP/liste"
fi

SAUV=/var/backups/winterfell-auto-$(date +%F-%H%M%S)
# Un fichier retiré part dans la sauvegarde, comme les anciennes versions ; les dossiers vidés sont enlevés.
# Avant la copie, pour le cas où un fichier devient un dossier du même nom.
while IFS= read -r f; do
  [ -e "$DST/$f" ] || [ -L "$DST/$f" ] || continue
  mkdir -p "$SAUV/$(dirname "$f")"
  mv "$DST/$f" "$SAUV/$f"
  echo "retiré   $f"
  d=$(dirname "$f")
  while [ "$d" != . ] && rmdir "$DST/$d" 2>/dev/null; do d=$(dirname "$d"); done
done < "$TMP/supprimes"

if [ -s "$TMP/liste" ]; then
  rsync -rc --backup --backup-dir="$SAUV" --files-from="$TMP/liste" --itemize-changes "$TMP/code/" "$DST/"
  # update.php peut être relancé sans risque ; il tourne avec les droits du site.
  (cd "$DST" && setpriv --reuid=www-data --regid=www-data --init-groups -- php bin/update.php) > "$TMP/maj" 2>&1 || {
    statut "INSTALLÉ le $QUAND : $COURT « $MSG »" "mais bin/update.php a échoué :" "" "$(tail -n 30 "$TMP/maj")"
    echo "$NEW" > "$ETAT/installe"
    cat "$TMP/maj"
    exit 1
  }
fi
echo "$NEW" > "$ETAT/installe"
rm -f "$ETAT/refuse"
statut "OK le $QUAND : $COURT « $MSG »"
echo "Installé : $COURT"

# On garde les 30 dernières sauvegardes automatiques.
ls -1d /var/backups/winterfell-auto-* 2>/dev/null | head -n -30 | xargs -r rm -rf
