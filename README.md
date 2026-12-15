# Winterfell

> Copie publique du code de Winterfell, le site privé d'un groupe d'amis. Elle est générée depuis le dépôt privé : les photos et les sons des membres, les notes internes, les adresses du serveur et la configuration (`config/config.php`, `config/r2.php`, `storage/`) n'y sont pas. Les prénoms des membres ont été remplacés.

Site privé du groupe, en PHP 7.4 et MariaDB, sans dépendance à installer.

| Dossier | Contenu |
| --- | --- |
| `public/` | Seul dossier visible depuis Internet : `index.php`, styles, scripts, logo |
| `app/` | Le code. `routes.php` liste toutes les adresses, `pages/` contient une page par fichier |
| `config/` | `config.php` (mot de passe de la base, limites), à créer depuis `config.example.php` |
| `storage/` | Images, fichiers déposés, miniatures, vidéos, sessions. Jamais servi directement |
| `bin/` | `migrate.php` reprend l'ancien site, `update.php` met la base à jour après l'ajout de fonctions, `cleanup.php` supprime les fichiers expirés (cron), `sauvegarde.php` sauvegarde la base et les images sur R2 (cron), `encoder-videos.ps1` prépare les vidéos sur ton PC avant l'envoi sur R2 |
| `deploy/` | Configuration Apache |

## Ajouter une vidéo

Avec R2 (recommandé) : réencoder la vidéo sur ton PC avec `bin/encoder-videos.ps1`, puis aller dans Admin > Vidéos > « Envoyer une vidéo ». Le fichier part directement de ton navigateur vers R2, sans passer par le Pi. Créer ensuite la miniature sur la même page.

Sans R2 : copier le fichier dans le dossier des vidéos du Pi, puis aller dans Admin > Vidéos : choisir le fichier, la saison, le titre, et créer la miniature.

Une vidéo encore sur le Pi passe sur R2 avec le bouton « Envoyer sur R2 » de sa ligne : son titre, sa miniature et ses images du jeu sont gardés. L'ancien fichier reste sur le Pi, à supprimer à la main.

## Vidéos sur Cloudflare R2

Les vidéos sont lues depuis Cloudflare au lieu du Pi : elles ne dépendent plus de la connexion de la maison. Le bucket est privé ; le site donne à chaque membre connecté un lien signé, valable environ 6 heures. Gratuit jusqu'à 10 Go stockés (à peu près 9 heures de vidéo en 720p), la lecture n'est jamais facturée.

1. Dans le tableau de bord Cloudflare, ouvrir R2 et l'activer (une carte bancaire est demandée, rien n'est prélevé sous 10 Go).
2. Créer un bucket `winterfell-videos`.
3. Dans le bucket, Paramètres > Stratégie CORS, coller (en gardant seulement les adresses utilisées) :
   ```json
   [
     {
       "AllowedOrigins": ["https://winterfell.exemple.ts.net", "http://192.168.1.10:8000", "https://winterfell.exemple.fr"],
       "AllowedMethods": ["GET", "HEAD", "PUT"],
       "AllowedHeaders": ["Content-Type", "Range"],
       "ExposeHeaders": ["Content-Length", "Content-Range", "ETag"],
       "MaxAgeSeconds": 3600
     }
   ]
   ```
   Sans cette règle, l'envoi depuis l'admin, les miniatures et les images du jeu échouent.
4. R2 > Gérer les jetons d'API R2 > Créer un jeton : autorisation « Lecture et écriture d'objets », limité au bucket `winterfell-videos`.
5. Sur le Pi, mettre l'ID du compte, l'ID de clé d'accès et la clé secrète du jeton dans `config/r2.php` (même forme que le bloc `r2` de `config.example.php`, précédé de `<?php return`), ou dans le bloc `r2` de `config.php`. `config/r2.php` passe avant `config.php`.
6. Vérifier : `php tests/r2.php`.

Pour revenir au Pi, supprimer `config/r2.php` (ou vider le bloc `r2` de `config.php`) : les vidéos encore sur le Pi restent lisibles, celles sur R2 ne le sont plus.

## Sauvegardes

Chaque nuit à 4 h 37 heure du Pi (fuseau de Londres, donc 5 h 37 à Paris), `bin/sauvegarde.php` envoie sur R2 (dossier `sauvegardes/` du bucket, privé) une archive `winterfell-AAAA-MM-JJ.tar.gz` : la base entière (`base.sql`) et les dossiers `images`, `docs`, `thumbs` et `frames` de `storage/`. Environ 60 Mo. Sont gardées les 14 dernières nuits et le 1er de chacun des 6 derniers mois ; les autres sont retirées une fois celle du jour bien arrivée.

Pas sauvegardés : les vidéos encore sur le Pi (`storage/videos`, à garder ailleurs), les fichiers déposés (ils expirent en 3 jours) et les sessions.

- Tâche de nuit, dans `/etc/cron.d/winterfell` : `37 4 * * * www-data php /var/www/winterfell/bin/sauvegarde.php 2>&1 | logger -t winterfell-sauvegarde`
- Résultat : `journalctl -t winterfell-sauvegarde` (une ligne « OK » par nuit, sinon l'erreur).
- Lister : `sudo -u www-data php bin/sauvegarde.php liste`. Lien de téléchargement (1 heure) : `sudo -u www-data php bin/sauvegarde.php lien winterfell-AAAA-MM-JJ.tar.gz`.

Restaurer (sur le Pi, ou sur un nouveau Pi une fois le site et `config/` réinstallés) :
1. Télécharger l'archive avec le lien ci-dessus (`curl -o sauvegarde.tar.gz "LIEN"`), puis `tar -xzf sauvegarde.tar.gz`.
2. Base : `sudo mysql Winterfell < base.sql` (remplace les tables existantes). Pour vérifier d'abord, la charger dans une base d'essai.
3. Fichiers : `sudo cp -a images docs thumbs frames /var/www/winterfell/storage/` puis `sudo chown -R www-data:www-data /var/www/winterfell/storage`.

## Casino

Roulette, blackjack (seul ou à plusieurs) et poker (Texas Hold'em entre membres), avec des jetons sans valeur. Après la mise à jour du code, lancer `php bin/update.php` une fois : il crée les tables du casino, deux tables de poker et deux tables de blackjack.

- Chaque membre reçoit 1 000 jetons à sa première visite (`CASINO_START` dans `app/casino.php`).
- Chaque lundi, qui a moins de 2 500 y remonte (`CASINO_REFILL`). La boutique ne dépense que ce qui dépasse ce seuil. Un joueur assis à une table de poker est renfloué quand il se lève.
- Aides de la banque (`app/casino_rules.php`, page Casino) : chaque jour, le **cashback** rend 15 % de la perte nette de la veille à la roulette, au blackjack, au Mur et au Plinko (plafond 1 000, à réclamer ; poker et paris exclus). Le **coup de pouce** remonte à 500 qui a moins de 100 jetons (paris en cours compris), une fois par jour, hors table de poker. Colonnes `casino_wallets.cashback_on` et `pouce_on`.
- Un membre peut donner tous ses jetons (plus de plancher à 1 000 depuis le 14/12/2026). Un admin peut offrir des jetons au nom de la banque.
- Tables de poker : les ajouter dans `bin/update.php` (nom, petite et grosse blinde) puis relancer le script. Un joueur absent est couché après 30 secondes, et levé de table (avec son tapis) au bout de 2 minutes sans nouvelles.
- Tables de blackjack à plusieurs (5 places) : les ajouter dans `bin/update.php` (nom, mise minimum et maximum). Pas de jetons posés sur la table : chaque mise est prise dans le porte-monnaie et les gains y retournent. 15 secondes pour miser après la première mise, 20 pour jouer sa main (au-delà, le joueur reste).
- Rooms : chaque room (Dreamybull, du Corbeau) regroupe une table de poker et une de blackjack, avec son croupier dessiné, ses couleurs et ses répliques. La liste est dans `app/casino_rooms.php`, les dessins dans `public/assets/croupiers/`, les répliques dans `DEALER_LINES` (`public/assets/casino.js`). Les animations s'arrêtent si le téléphone ou l'ordinateur demande de réduire les animations.
- Succès (`/casino/succes`, et sur chaque profil) : le catalogue et ce que chaque partie débloque sont dans `app/casino_ach.php` ; ils s'enregistrent dans `casino_ach`, les compteurs (blackjacks, pots, pleins, ruines) dans `casino_stats`. Un succès tout juste débloqué s'annonce par une notification et dans le journal de la table. « Ruiné » = moins de 5 jetons après une partie, sans tapis au poker, une fois par chute.
- Paris entre membres (`/casino/paris`) : chacun crée un pari (une question, de 2 à 8 réponses, une fin des mises facultative) et partage son lien `/casino/paris/<code>`. Pari mutuel : les gagnants se partagent tout le pot au prorata, la cote d'une réponse est pot ÷ mises sur la réponse. Le créateur (ou un admin) ferme les mises, désigne la bonne réponse ou annule (tout le monde est remboursé). Tables `casino_bets` et `casino_bet_stakes`, code dans `app/casino_paris.php`, calculs dans `app/casino_rules.php`.
- Historique des jetons (`/casino/historique`, liens depuis la page Casino) : la courbe des fortunes de tous les membres, le bilan par jeu et les records de chacun, et la liste complète de ses mouvements (filtre par jeu, 50 par page). Périodes : aujourd'hui, 7 jours, 30 jours, tout, en partant de minuit. Les courbes et les bilans viennent de deux résumés de `casino_log`, `casino_curve` (solde par tranche de 5 min, 1 h, 3 h et 1 jour) et `casino_days` (par membre, jour et jeu), mis à jour avec les seules lignes nouvelles (colonne `casino_log.histo`) à chaque visite de la page et par `bin/update.php`. Code dans `app/casino_histo.php`, dessin dans `public/assets/histo.js`.
- Les règles des jeux sont dans `app/casino_rules.php` et se vérifient sans base : `php tests/casino.php`.

## Application sur téléphone

Le site s'installe comme une application (PWA), seulement par l'adresse HTTPS (`https://winterfell.exemple.ts.net`) : bouton « Installer l'app » dans le menu, ou sur iPhone, Partager puis « Sur l'écran d'accueil ». L'app installée garde sa propre connexion : il faut s'y reconnecter une fois.

- `public/manifest.json` : nom, couleurs, icônes et raccourcis (Chat, Casino, Vidéos, par appui long sur l'icône Android).
- `public/sw.js` : les pages viennent toujours du Pi (sinon `public/hors-ligne.html`) ; seuls les fichiers de `/assets/` sont gardés. Changer `VERSION` quand la page hors ligne change.
- Icônes : `public/assets/app/`, faites à partir de `logo.ico`. Pour les changer, prendre de nouveaux noms de fichiers (cache).

## Ajouter une page

Créer `app/pages/ma_page.php`, ajouter sa ligne dans `app/routes.php`, et son lien dans `app/layout.php` si elle doit être au menu. Une page est réservée aux membres connectés, sauf si la route précise `public` ou `admin`.

## Accès

- Réseau de la maison : `http://192.168.1.10:8000`
- Internet : `https://winterfell.exemple.ts.net`, par Tailscale Funnel et le service `tailscale-winterfell` (`deploy/tailscale-winterfell.service`)
- Domaine `winterfell.exemple.fr` : à racheter, le tunnel Cloudflare est déjà réglé

Fermer le lien Internet : `sudo systemctl disable --now tailscale-winterfell`. Le rouvrir : `sudo systemctl enable --now tailscale-winterfell`.
