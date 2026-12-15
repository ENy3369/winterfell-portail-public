<?php
/* ---- Boutique du casino : on dépense ses jetons en objets visibles de tous (cadres, titres, couleurs, emotes) ----
   On n'achète qu'avec ce qui dépasse le seuil du refill (CASINO_REFILL) : sinon le refill du lundi
   paierait les achats. Les objets restent après un « Bite the dust ». */

/** Le catalogue : rayon => [nom, [objet => [nom, prix, description, valeur]]]. La valeur sert à l'affichage (classe CSS, texte). */
const SHOP = [
    'cadre' => ['Cadres d\'avatar', [
        'cadre-or' => ['Cadre d\'or', 2000, 'Un anneau doré autour de ta photo, à toutes les tables.', 'or'],
        'cadre-givre' => ['Cadre de givre', 3500, 'Un double anneau glacé, qui scintille comme le Mur.', 'givre'],
        'cadre-braise' => ['Cadre de braise', 6000, 'Ta photo couve sous les braises : la lueur respire.', 'braise'],
        'cadre-royal' => ['Cadre royal', 12000, 'Pourpre et or, digne du Trône de fer.', 'royal'],
    ]],
    'titre' => ['Titres', [
        'titre-poisse' => ['Porte-poisse', 500, 'Pour assumer.', 'Porte-poisse'],
        'titre-bluff' => ['Bluffeur fou', 1500, 'Personne ne sait jamais ce que tu as.', 'Bluffeur fou'],
        'titre-fer' => ['Main de fer', 2500, 'Tu ne lâches rien.', 'Main de fer'],
        'titre-requin' => ['Requin', 4000, 'Tu sens le sang dans l\'eau.', 'Requin'],
        'titre-baron' => ['Baron du Nord', 8000, 'Une terre, un château, des jetons.', 'Baron du Nord'],
        'titre-roi' => ['Roi du Nord', 25000, 'Le titre ultime. The North remembers.', 'Roi du Nord'],
    ]],
    'couleur' => ['Couleurs de pseudo', [
        'couleur-glace' => ['Pseudo glacé', 1500, 'Ton nom en bleu glace.', 'glace'],
        'couleur-emeraude' => ['Pseudo émeraude', 1500, 'Ton nom en vert émeraude.', 'emeraude'],
        'couleur-sang' => ['Pseudo rouge sang', 1500, 'Ton nom en rouge Lannister.', 'sang'],
        'couleur-or' => ['Pseudo doré', 3000, 'Ton nom en lettres d\'or.', 'or'],
        'couleur-aurore' => ['Pseudo aurore', 7500, 'Ton nom aux couleurs d\'une aurore boréale, qui ondulent.', 'aurore'],
    ]],
    'emotes' => ['Emotes du poker', [
        'emotes-chambreur' => ['Pack Chambreur', 3000, 'Six emotes en plus aux tables de poker, rien qu\'à toi.', 'chambreur'],
    ]],
];
/** Les rayons dont on porte un seul objet à la fois. */
const SHOP_SLOTS = ['cadre', 'titre', 'couleur'];

/** [rayon, nom, prix, description, valeur] d'un objet, ou null. */
function shop_item(string $id): ?array
{
    foreach (SHOP as $slot => [, $items]) if (isset($items[$id])) return array_merge([$slot], $items[$id]);
    return null;
}
/** Le nom d'un membre avec sa couleur et son titre, pour les pages en PHP. */
function shop_name(string $name, array $look, bool $title = true): string
{
    $out = '<span class="' . (isset($look['color']) ? 'nc-' . e($look['color']) : '') . '">' . e($name) . '</span>';
    if ($title && isset($look['title'])) $out .= ' <span class="mtitle">' . e($look['title']) . '</span>';
    return $out;
}

/* ---- Screamers : une image en plein écran et un son, pour toute la table ----
   Pour en ajouter un : l'image dans public/assets/screamers, le son dans public/assets/sons, puis une ligne ici.
   clé => [nom, prix, image, son] */
const SCREAMERS = [
    'sleepy_leo' => ['Léo dort', 50, '/assets/screamers/sleepy_leo.webp', '/assets/sons/vine-boom.mp3'],
    'martin_choque' => ['Martin choqué', 50, '/assets/screamers/martin_choque.webp', '/assets/sons/vine-boom.mp3'],
    'zgeg' => ['Zgeg à 95 %', 50, '/assets/screamers/zgeg.webp', '/assets/sons/zgeg-doit-court.mp3'],
    'bruh' => ['Bruh', 50, '/assets/screamers/bruh.webp', '/assets/sons/bruh.mp3'],
    'ttsh' => ['Ttsh', 50, '/assets/screamers/ttsh.webp', '/assets/sons/ttsh.mp3'],
    'ahahah' => ['Ah ah ah', 50, '/assets/screamers/ahahah.webp', '/assets/sons/ahahah.mp3'],
];
const SCREAM_TABLE_WAIT = 30;  // secondes entre deux screamers à la même table, qui que ce soit
const SCREAM_USER_WAIT = 30;   // secondes entre deux screamers du même joueur, toutes tables confondues
const SCREAM_SHOW = 6;         // un joueur qui arrive juste après le voit encore pendant ce temps

/** « 4 min 05 s », « 35 s ». */
function scream_wait_text(int $s): string
{
    return $s >= 60 ? intdiv($s, 60) . ' min ' . sprintf('%02d', $s % 60) . ' s' : $s . ' s';
}
/** Ce qui empêche la table de prendre ce screamer maintenant, ou null. */
function scream_error(array $t, string $key, float $now): ?string
{
    if (!isset(SCREAMERS[$key])) return 'Ce screamer n\'existe pas.';
    if (empty($t['scream'])) return null;
    $wait = (int) ceil($t['scream']['t'] + SCREAM_TABLE_WAIT - $now);
    return $wait > 0 ? 'La table vient d\'en prendre un : encore ' . scream_wait_text($wait) . '.' : null;
}
function scream_add(array &$t, string $key, string $by, float $now): void
{
    $t['scream'] = ['k' => $key, 'by' => $by, 't' => $now, 'n' => ($t['scream']['n'] ?? 0) + 1];
}
/** Le dernier screamer de la table, pour que chaque écran le joue une fois ; wait = secondes avant le prochain. */
function scream_view(array $t, float $now): ?array
{
    $s = $t['scream'] ?? null;
    if (!$s) return null;
    return ['k' => $s['k'], 'by' => $s['by'], 'id' => $s['n'] . '-' . (int) $s['t'], 'age' => round($now - $s['t'], 1), 'wait' => max(0, (int) ceil($s['t'] + SCREAM_TABLE_WAIT - $now))];
}
/** Lance un screamer à une table : délais de la table puis du joueur, paiement (jetons hors table), puis la table le joue. */
function scream_buy(array &$t, int $user, string $name, string $key, string $table, float $now): ?string
{
    if ($err = scream_error($t, $key, $now)) return $err;
    if ($wait = scream_user_wait($user)) return 'Ton prochain screamer dans ' . scream_wait_text($wait) . '.';
    [$label, $price] = SCREAMERS[$key];
    if (!chips_move($user, -$price, 'screamer', $label . ' à ' . $table)) return 'Il te faut ' . fmt_chips($price) . ' jetons hors table pour ce screamer.';
    scream_add($t, $key, $name, $now);
    return null;
}
