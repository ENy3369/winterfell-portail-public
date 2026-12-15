<?php
declare(strict_types=1);

/*
 * Les croupiers : chacun a son dessin (public/assets/croupiers/<image>.svg), ses répliques et ses sons dans casino.js
 * (DEALER_LINES, DEALER_FACE_SOUNDS) et la couleur de son tapis aux jeux en solo (classe room-<clé> dans app.css).
 * À chaque table, chacun choisit le sien (gardé dans le navigateur) : le premier est celui par défaut.
 */
const CASINO_DEALERS = [
    'dreamybull' => ['name' => 'Dreamybull', 'image' => 'dreamybull'],
    'bibi' => ['name' => 'Bibi', 'image' => 'bibi'],
    'octavor' => ['name' => 'Octavor', 'image' => 'octavor'],
];
/*
 * Les rooms, par palier de mises : leur jeton (public/assets/jetons/<chip>.svg), leurs couleurs (classe room-<clé> dans app.css)
 * et leurs tables, par jeu (les tables elles-mêmes sont créées par bin/update.php).
 */
const CASINO_ROOMS = [
    'petites' => ['name' => 'Petites mises', 'chip' => 5, 'poker' => [1, 3], 'blackjack' => [1, 3], 'roulette' => [1], 'mur' => [1],
        'motto' => 'Pour s\'échauffer, apprendre, ou jouer longtemps sans trembler.'],
    'grosses' => ['name' => 'Grosses mises', 'chip' => 100, 'poker' => [2, 4], 'blackjack' => [2, 4], 'roulette' => [2], 'mur' => [2],
        'motto' => 'Les gros tapis, pour ceux qui ont de quoi suivre.'],
];
/** Les tables des rooms ont une place de plus que les autres (bin/update.php agrandit celles qui existent déjà). */
const ROOM_EXTRA_SEATS = 1;
/** La room d'une table ($game : poker, blackjack, roulette ou mur), avec sa clé ; null si la table n'est dans aucune room. */
function room_of(string $game, int $table): ?array
{
    foreach (CASINO_ROOMS as $key => $r) if (in_array($table, $r[$game], true)) return $r + ['key' => $key];
    return null;
}
/** Le nombre de places d'une table ($game : poker ou blackjack) : une de plus si elle est dans une room. */
function table_seats(string $game, int $table): int
{
    return ($game === 'poker' ? POKER_SEATS : BJT_SEATS) + (room_of($game, $table) ? ROOM_EXTRA_SEATS : 0);
}
/** Les tables de la room, par jeu, dans l'ordre de CASINO_ROOMS. */
function room_tables(array $room): array
{
    $out = [];
    foreach (['poker' => poker_tables(), 'blackjack' => bjt_tables(), 'roulette' => rlt_tables(), 'mur' => mur_tables()] as $game => $tables) {
        $byId = array_column($tables, null, 'id');
        $out[$game] = array_values(array_filter(array_map(function ($id) use ($byId) { return $byId[$id] ?? null; }, $room[$game])));
    }
    return $out;
}
/** Les joueurs assis aux tables de la room ($tables : room_tables). */
function room_players(array $tables): array
{
    $names = [];
    foreach ($tables as $byGame) foreach ($byGame as $t) $names = array_merge($names, $t['players']);
    $names = array_values(array_unique($names));
    return $names;
}
/** Le dessin du croupier ($dealer : une ligne de CASINO_DEALERS), à mettre tel quel dans la page pour pouvoir l'animer. */
function croupier_svg(array $dealer): string
{
    return (string) @file_get_contents(dirname(__DIR__) . '/public/assets/croupiers/' . basename($dealer['image']) . '.svg');
}
/** Les boutons pour choisir son croupier (casino.js, soloDealer). */
function dealer_pick(): string
{
    $h = '<div class="dealerpick" role="group" aria-label="Choix du croupier"><span>Ton croupier :</span>';
    foreach (CASINO_DEALERS as $k => $d) $h .= '<button type="button" class="btn small" data-pick="' . $k . '" aria-pressed="false">' . e($d['name']) . '</button>';
    return $h . '</div>';
}
/** Tous les croupiers, cachés : casino.js montre celui qu'on a choisi. */
function dealer_boxes(): string
{
    $h = '';
    foreach (CASINO_DEALERS as $k => $d) $h .= '<div class="croupier atable" data-croupier data-who="' . $k . '" data-name="' . e($d['name']) . '" hidden>' . croupier_svg($d) . '<p class="bubble" data-bubble aria-hidden="true"></p></div>';
    return $h;
}
/** « Blindes 5/10 à 10/20 · mises de 1 à 500 jetons » : les bornes des mises des tables de la room (room_tables). */
function room_range_text(array $tables): string
{
    $parts = [];
    $poker = $tables['poker'];
    usort($poker, function ($a, $b) { return $a['bb'] <=> $b['bb']; });
    if ($poker) {
        [$lo, $hi] = [$poker[0], end($poker)];
        $parts[] = "Blindes {$lo['sb']}/{$lo['bb']}" . ($hi['bb'] !== $lo['bb'] ? " à {$hi['sb']}/{$hi['bb']}" : '');
    }
    $min = $max = [];
    foreach (['blackjack', 'roulette', 'mur'] as $g) { $min = array_merge($min, array_column($tables[$g], 'min')); $max = array_merge($max, array_column($tables[$g], 'max')); }
    if ($min) $parts[] = ($parts ? 'mises' : 'Mises') . ' de ' . fmt_chips(min($min)) . ' à ' . fmt_chips(max($max)) . ' jetons';
    return implode(' · ', $parts);
}
/**
 * Le tapis de roulette (boutons data-bet). Sur grand écran, les numéros en 3 lignes de 12 ; sur téléphone, en 12 lignes de 3.
 * Chaque case reçoit sa place dans les deux grilles : x, y, largeur, hauteur, puis les mêmes pour le téléphone.
 */
function roulette_board(): string
{
    $cell = function (string $bet, string $label, string $class, array $wide, array $narrow): string {
        [$x, $y, $w, $h] = $wide; [$mx, $my, $mw, $mh] = $narrow;
        return '<button type="button" class="cell ' . $class . '" data-bet="' . $bet . '" style="--x:' . $x . ';--y:' . $y . ';--w:' . $w . ';--h:' . $h . ';--mx:' . $mx . ';--my:' . $my . ';--mw:' . $mw . ';--mh:' . $mh . '"><span>' . e($label) . '</span><b class="stake" hidden></b></button>';
    };
    $board = $cell('n0', '0', 'green', [1, 1, 1, 3], [1, 1, 3, 1]);
    for ($n = 1; $n <= 36; $n++) $board .= $cell("n$n", (string) $n, roulette_color($n), [(int) ceil($n / 3) + 1, 3 - ($n - 1) % 3, 1, 1], [($n - 1) % 3 + 1, (int) ceil($n / 3) + 1, 1, 1]);
    foreach ([1, 2, 3] as $k) $board .= $cell("c$k", '2 à 1', 'out', [14, 4 - $k, 1, 1], [$k, 14, 1, 1]);
    foreach ([1, 2, 3] as $k) $board .= $cell("d$k", ['', '1 à 12', '13 à 24', '25 à 36'][$k], 'out side', [4 * $k - 2, 4, 4, 1], [4, 4 * $k - 2, 1, 4]);
    $outside = ['low', 'even', 'red', 'black', 'odd', 'high'];
    foreach (['low' => '1 à 18', 'even' => 'Pair', 'red' => 'Rouge', 'black' => 'Noir', 'odd' => 'Impair', 'high' => '19 à 36'] as $i => $label)
        $board .= $cell($i, $label, 'out side' . ($i === 'red' || $i === 'black' ? " $i" : ''), [2 * array_search($i, $outside, true) + 2, 5, 2, 1], [5, 2 * array_search($i, $outside, true) + 2, 1, 2]);
    return $board;
}
