<?php
declare(strict_types=1);

/* Règles du casino, sans base de données ni session : tests/casino.php les vérifie seules.
   Une carte s'écrit rang puis couleur : "As" (as de pique), "Th" (dix de cœur), "7d", "Qc". */

const CARD_RANKS = '23456789TJQKA';
const CARD_SUITS = 'shdc';

function new_deck(int $decks = 1): array
{
    $d = [];
    for ($n = 0; $n < $decks; $n++) foreach (str_split(CARD_RANKS) as $r) foreach (str_split(CARD_SUITS) as $s) $d[] = $r . $s;
    for ($i = count($d) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$d[$i], $d[$j]] = [$d[$j], $d[$i]]; } // shuffle() est prévisible
    return $d;
}
function card_value(string $c): int { return strpos(CARD_RANKS, $c[0]) + 2; } // 2 à 14 (as)

/* ---- Roulette européenne, un seul zéro ---- */

const ROULETTE_RED = [1, 3, 5, 7, 9, 12, 14, 16, 18, 19, 21, 23, 25, 27, 30, 32, 34, 36];
const ROULETTE_WHEEL = [0, 32, 15, 19, 4, 21, 2, 25, 17, 34, 6, 27, 13, 36, 11, 30, 8, 23, 10, 5, 24, 16, 33, 1, 20, 14, 31, 9, 22, 18, 29, 7, 28, 12, 35, 3, 26];

function roulette_color(int $n): string { return $n === 0 ? 'green' : (in_array($n, ROULETTE_RED, true) ? 'red' : 'black'); }

/**
 * Ce que rend 1 jeton misé sur $bet quand la bille tombe sur $n, mise comprise : 36, 3, 2 ou 0 (perdu). null = mise inconnue.
 * Mises : n0 à n36 (plein), d1 à d3 (douzaines), c1 à c3 (colonnes : c1 = 1, 4, 7…), red, black, even, odd, low (1-18), high (19-36).
 */
function roulette_return(string $bet, int $n): ?int
{
    if (preg_match('/^n(0|[1-9]\d?)$/D', $bet, $m)) return (int) $m[1] > 36 ? null : ((int) $m[1] === $n ? 36 : 0);
    if (preg_match('/^([dc])([123])$/D', $bet, $m)) {
        $k = (int) $m[2];
        return $n > 0 && ($m[1] === 'd' ? (int) ceil($n / 12) : ($n - 1) % 3 + 1) === $k ? 3 : 0;
    }
    $even = ['red' => roulette_color($n) === 'red', 'black' => roulette_color($n) === 'black', 'even' => $n > 0 && $n % 2 === 0, 'odd' => $n % 2 === 1, 'low' => $n >= 1 && $n <= 18, 'high' => $n >= 19];
    return isset($even[$bet]) ? ($even[$bet] ? 2 : 0) : null;
}

/* ---- Blackjack : 6 jeux battus à chaque main, le croupier reste sur 17, le blackjack paie 3 contre 2 ---- */

const BJ_DECKS = 6;

function bj_points(string $c): int { $v = card_value($c); return $v === 14 ? 11 : min($v, 10); }
/** [total, souple] : souple quand un as compte encore pour 11. */
function bj_total(array $cards): array
{
    $t = 0; $aces = 0;
    foreach ($cards as $c) { $t += bj_points($c); if ($c[0] === 'A') $aces++; }
    while ($t > 21 && $aces) { $t -= 10; $aces--; }
    return [$t, $aces > 0];
}
function bj_natural(array $cards): bool { return count($cards) === 2 && bj_total($cards)[0] === 21; }

/** Nouvelle main. $shoe sert aux tests : les cartes sont tirées par la fin. */
function bj_deal(int $bet, ?array $shoe = null): array
{
    $s = ['shoe' => $shoe ?? new_deck(BJ_DECKS), 'dealer' => [], 'hands' => [], 'at' => 0, 'over' => false, 'paid' => 0];
    $me = [];
    $me[] = array_pop($s['shoe']); $s['dealer'][] = array_pop($s['shoe']);
    $me[] = array_pop($s['shoe']); $s['dealer'][] = array_pop($s['shoe']);
    $s['hands'][] = ['cards' => $me, 'bet' => $bet, 'done' => false, 'split' => false, 'doubled' => false];
    // Le croupier regarde sa carte cachée : un blackjack, d'un côté ou de l'autre, termine la main tout de suite.
    if (bj_natural($me) || bj_natural($s['dealer'])) bj_settle($s);
    return $s;
}

/** Jetons à ajouter pour cette action (doubler, séparer), ou null si elle n'est pas permise maintenant. */
function bj_cost(array $s, string $do): ?int { return $s['over'] ? null : bj_hand_cost($s['hands'], $s['at'], $do); }
/** Même chose pour la main $at d'un joueur : sert aussi aux tables à plusieurs. */
function bj_hand_cost(array $hands, int $at, string $do): ?int
{
    $h = $hands[$at] ?? null;
    if (!$h) return null;
    if ($do === 'hit' || $do === 'stand') return 0;
    if ($do === 'double') return count($h['cards']) === 2 ? $h['bet'] : null;
    if ($do === 'split') return count($hands) === 1 && count($h['cards']) === 2 && bj_points($h['cards'][0]) === bj_points($h['cards'][1]) ? $h['bet'] : null;
    return null;
}

/** Joue l'action ; vérifier bj_cost() avant. */
function bj_act(array &$s, string $do): void
{
    bj_play($s['hands'], $s['at'], $s['shoe'], $do);
    if ($s['at'] >= count($s['hands'])) bj_settle($s);
}
/** Joue l'action sur la main $at d'un joueur, puis passe à sa main suivante si celle-ci est finie. */
function bj_play(array &$hands, int &$at, array &$shoe, string $do): void
{
    $h = $hands[$at];
    if ($do === 'hit') $h['cards'][] = array_pop($shoe);
    if ($do === 'stand') $h['done'] = true;
    if ($do === 'double') { $h['bet'] *= 2; $h['doubled'] = true; $h['cards'][] = array_pop($shoe); $h['done'] = true; }
    if ($do === 'split') {
        $other = ['cards' => [array_pop($h['cards'])], 'bet' => $h['bet'], 'done' => false, 'split' => true, 'doubled' => false];
        $h['cards'][] = array_pop($shoe);
        $other['cards'][] = array_pop($shoe);
        $h['split'] = true;
        if ($h['cards'][0][0] === 'A') $h['done'] = $other['done'] = true; // as séparés : une carte chacun
        if (bj_total($other['cards'])[0] === 21) $other['done'] = true;
        $hands[] = $other;
    }
    if (bj_total($h['cards'])[0] >= 21) $h['done'] = true;
    $hands[$at] = $h;
    while ($at < count($hands) && $hands[$at]['done']) $at++;
}

/** Le croupier tire jusqu'à 17, s'il reste une main à battre (ni sautée, ni payée d'office par un blackjack). */
function bj_dealer_play(array &$dealer, array &$shoe, array $players): void
{
    if (bj_natural($dealer)) return;
    foreach ($players as $hands) {
        $natural = count($hands) === 1 && bj_natural($hands[0]['cards']);
        foreach ($hands as $h) if (!$natural && bj_total($h['cards'])[0] <= 21) {
            while (bj_total($dealer)[0] < 17) $dealer[] = array_pop($shoe);
            return;
        }
    }
}
/** [résultat, jetons rendus] d'une main face au croupier. $natural : blackjack servi (pas après une séparation). */
function bj_outcome(array $h, bool $natural, array $dealer): array
{
    $t = bj_total($h['cards'])[0];
    $d = bj_total($dealer)[0];
    $dbj = bj_natural($dealer);
    if ($t > 21) return ['bust', 0];
    if ($natural && $dbj) return ['push', $h['bet']];
    if ($natural) return ['blackjack', $h['bet'] + intdiv($h['bet'] * 3, 2)];
    if ($dbj) return ['lose', 0];
    if ($d > 21 || $t > $d) return ['win', $h['bet'] * 2];
    if ($t === $d) return ['push', $h['bet']];
    return ['lose', 0];
}

/** Le croupier joue, puis chaque main est payée. */
function bj_settle(array &$s): void
{
    bj_dealer_play($s['dealer'], $s['shoe'], [$s['hands']]);
    $natural = count($s['hands']) === 1 && bj_natural($s['hands'][0]['cards']);
    $s['paid'] = 0;
    foreach ($s['hands'] as &$h) {
        [$h['result'], $h['paid']] = bj_outcome($h, $natural, $s['dealer']);
        $h['done'] = true;
        $s['paid'] += $h['paid'];
    }
    unset($h);
    $s['at'] = count($s['hands']);
    $s['over'] = true;
}

/** Ce que voit le joueur : la carte cachée du croupier reste cachée pendant la main. */
function bj_view(array $s): array
{
    $dealer = $s['over'] ? $s['dealer'] : [$s['dealer'][0], null];
    $out = [
        'over' => $s['over'], 'dealer' => $dealer, 'dealerTotal' => bj_total(array_filter($dealer))[0], 'at' => $s['at'], 'paid' => $s['paid'],
        'bet' => array_sum(array_column($s['hands'], 'bet')),
        'hands' => array_map(function ($h) { return ['cards' => $h['cards'], 'bet' => $h['bet'], 'total' => bj_total($h['cards']), 'result' => $h['result'] ?? null, 'paid' => $h['paid'] ?? 0, 'doubled' => $h['doubled']]; }, $s['hands']),
        'can' => [],
    ];
    foreach (['hit', 'stand', 'double', 'split'] as $do) if (bj_cost($s, $do) !== null) $out['can'][$do] = bj_cost($s, $do);
    return $out;
}

/* ---- Poker : force des mains ---- */

const POKER_HANDS = ['Carte haute', 'Paire', 'Double paire', 'Brelan', 'Suite', 'Couleur', 'Full', 'Carré', 'Quinte flush'];

/** [score, catégorie] d'une main de 5 cartes : un score plus grand gagne, égal partage. */
function poker_eval5(array $c): array
{
    $v = array_map('card_value', $c);
    rsort($v);
    $flush = count(array_unique(array_map(function ($x) { return $x[1]; }, $c))) === 1;
    $u = array_values(array_unique($v));
    $straight = 0;
    if (count($u) === 5) $straight = $u[0] - $u[4] === 4 ? $u[0] : ($u === [14, 5, 4, 3, 2] ? 5 : 0); // l'as compte pour 1 dans 5-4-3-2-A
    $groups = [];
    foreach (array_count_values($v) as $val => $n) $groups[] = [$n, (int) $val];
    rsort($groups); // les plus nombreuses d'abord, puis les plus fortes
    $shape = array_column($groups, 0);
    $ranks = array_column($groups, 1);
    if ($straight && $flush) { $cat = 8; $ranks = [$straight]; }
    elseif ($shape[0] === 4) $cat = 7;
    elseif ($shape === [3, 2]) $cat = 6;
    elseif ($flush) $cat = 5;
    elseif ($straight) { $cat = 4; $ranks = [$straight]; }
    elseif ($shape[0] === 3) $cat = 3;
    elseif ($shape === [2, 2, 1]) $cat = 2;
    elseif ($shape[0] === 2) $cat = 1;
    else $cat = 0;
    $score = $cat;
    foreach (array_pad($ranks, 5, 0) as $r) $score = $score * 15 + $r;
    return [$score, $cat];
}

/** Meilleure main de 5 cartes parmi 5 à 7 : score, nom et cartes retenues. */
function poker_best(array $cards): array
{
    $n = count($cards);
    $best = null;
    for ($mask = 0; $mask < 1 << $n; $mask++) {
        $five = [];
        for ($i = 0; $i < $n; $i++) if ($mask >> $i & 1) $five[] = $cards[$i];
        if (count($five) !== 5) continue;
        [$score, $cat] = poker_eval5($five);
        if (!$best || $score > $best['score']) $best = ['score' => $score, 'cat' => $cat, 'cards' => $five];
    }
    $royal = $best['cat'] === 8 && in_array('A', array_map(function ($x) { return $x[0]; }, $best['cards']), true) && in_array('K', array_map(function ($x) { return $x[0]; }, $best['cards']), true);
    $best['name'] = $royal ? 'Quinte flush royale' : POKER_HANDS[$best['cat']];
    return $best;
}

/* ---- Poker : une table de Texas Hold'em sans limite ----
   Toute la table tient dans un tableau, enregistré en JSON. La page interroge le serveur toutes les secondes ;
   poker_tick() fait alors avancer le temps : joueur trop lent, main suivante, joueur parti. */

const POKER_SEATS = 6;     // places d'une table, sauf celles des rooms (une de plus : ROOM_EXTRA_SEATS)
const POKER_TURN = 30;   // secondes pour jouer
const POKER_PAUSE = 7;   // entre deux mains, le temps de voir qui gagne
const POKER_RUNOUT = 2.5; // tout le monde à tapis : secondes entre deux cartes du tableau
const POKER_GONE = 120;  // sans nouvelles d'un joueur hors d'une main, il est levé de table
const POKER_MISSES = 2;  // temps dépassés d'affilée avant d'être noté absent

/** Les emotes pour chambrer à table : clé => [emoji, texte]. Liste fermée : on n'envoie qu'une clé. */
const POKER_EMOTES = [
    'lol' => ['😂', 'Mdr'], 'cool' => ['😎', 'Trop facile'], 'bluff' => ['🤔', 'Bluff ?'], 'eyes' => ['👀', 'Je te vois'],
    'sleep' => ['😴', 'Tu joues ou quoi ?'], 'clown' => ['🤡', 'Clown'], 'cry' => ['😭', 'Ouin ouin'], 'money' => ['💸', 'Merci pour les jetons'],
    'fire' => ['🔥', 'En feu'], 'skull' => ['💀', 'RIP'], 'bye' => ['👋', 'Bye bye'], 'gg' => ['🤝', 'GG'],
];
/** Les emotes du « Pack Chambreur » de la boutique : seuls ceux qui l'ont achetées peuvent les lancer (vérifié par l'API). */
const POKER_EMOTES_PACK = [
    'goat' => ['🐐', 'GOAT'], 'salt' => ['🧂', 'Salé'], 'popcorn' => ['🍿', 'Popcorn'],
    'toi' => ['🫵', 'Toi'], 'crown' => ['👑', 'Le roi'], 'rat' => ['🐀', 'Rat'],
];
const POKER_EMOTE_SHOW = 4;    // secondes d'affichage
const POKER_EMOTE_WAIT = 1.5;  // pas plus d'une emote par joueur dans ce délai

/** Le joueur du siège $seat lance une emote. */
function poker_emote(array &$t, int $seat, string $key, float $now): ?string
{
    if (!isset(POKER_EMOTES[$key]) && !isset(POKER_EMOTES_PACK[$key])) return 'Cette emote n\'existe pas.';
    if (!$t['seats'][$seat]) return 'Tu n\'es pas assis.';
    $last = $t['emotes'][$seat] ?? null;
    if ($last && $now - $last['t'] < POKER_EMOTE_WAIT) return 'Doucement avec les emotes.';
    $t['ek'] = ($t['ek'] ?? 0) + 1;
    $t['emotes'][$seat] = ['e' => $key, 't' => $now, 'k' => $t['ek'], 'u' => $t['seats'][$seat]['u']];
    return null;
}

function poker_new(int $sb, int $bb, int $seats = POKER_SEATS): array
{
    return ['sb' => $sb, 'bb' => $bb, 'seats' => array_fill(0, $seats, null), 'dealer' => -1, 'hand' => null, 'hands' => 0, 'next' => 0, 'log' => [], 'v' => 0];
}
function poker_say(array &$t, string $msg): void { $t['log'] = array_slice(array_merge($t['log'], [$msg]), -30); }
/** Les sièges de $list dans l'ordre du jeu, en partant de celui qui suit $from. */
function poker_order(int $from, array $list): array
{
    $list = array_values($list);
    $n = 100; // plus que n'importe quelle table n'a de sièges : seul l'ordre autour de la table compte
    usort($list, function ($a, $b) use ($from, $n) { return ($a - $from - 1 + $n) % $n <=> ($b - $from - 1 + $n) % $n; });
    return $list;
}
function poker_active(array $t): bool { return $t['hand'] && !$t['hand']['over']; }
/** Ce joueur a-t-il encore des cartes dans la main en cours ? */
function poker_in_hand(array $t, int $seat): bool { return poker_active($t) && isset($t['hand']['p'][$seat]) && !$t['hand']['p'][$seat]['folded']; }
function poker_seat_of(array $t, int $user): ?int
{
    foreach ($t['seats'] as $i => $s) if ($s && $s['u'] === $user) return $i;
    return null;
}

function poker_sit(array &$t, int $seat, int $user, string $name, int $chips, float $now): ?string
{
    if ($seat < 0 || $seat >= count($t['seats'])) return 'Ce siège n\'existe pas.';
    if (poker_seat_of($t, $user) !== null) return 'Tu es déjà assis à cette table.';
    if ($t['seats'][$seat]) return 'Ce siège est déjà pris.';
    if (poker_active($t) && isset($t['hand']['p'][$seat])) return 'Ce siège se libère à la fin de la main.';
    $t['seats'][$seat] = ['u' => $user, 'name' => $name, 'stack' => $chips, 'away' => false, 'miss' => 0, 'seen' => $now];
    if (!poker_active($t)) $t['next'] = max($t['next'], $now + 2);
    poker_say($t, "$name s'assoit avec $chips jetons.");
    return null;
}

/** Lève le joueur ; renvoie les jetons qu'il emporte. Dans une main, il se couche et laisse ce qu'il a misé. */
function poker_leave(array &$t, int $seat, float $now): int
{
    $s = $t['seats'][$seat];
    if (!$s) return 0;
    $t['seats'][$seat] = null;
    poker_say($t, "{$s['name']} quitte la table avec {$s['stack']} jetons.");
    if (poker_in_hand($t, $seat)) {
        $t['hand']['p'][$seat]['folded'] = true;
        poker_progress($t, $now, $t['hand']['turn'] === $seat ? $seat : null);
    }
    return $s['stack'];
}

function poker_put(array &$t, int $seat, int $n): void
{
    $t['hand']['p'][$seat]['bet'] += $n;
    $t['hand']['p'][$seat]['total'] += $n;
    $t['seats'][$seat]['stack'] -= $n;
    if ($t['seats'][$seat]['stack'] <= 0) $t['hand']['p'][$seat]['allin'] = true;
}

/** Nouvelle main entre les joueurs prêts. $deck sert aux tests : les cartes sont tirées par la fin. */
function poker_deal(array &$t, float $now, ?array $deck = null): void
{
    $ready = array_keys(array_filter($t['seats'], function ($s) { return $s && $s['stack'] > 0 && !$s['away']; }));
    $t['dealer'] = $d = poker_order($t['dealer'], $ready)[0];
    $order = poker_order($d, $ready);
    // À deux, le donneur paie la petite blinde et parle le premier avant le flop.
    [$sb, $bb] = count($ready) === 2 ? [$d, $order[0]] : [$order[0], $order[1]];
    $deck = $deck ?? new_deck();
    $p = [];
    foreach ($order as $i) $p[$i] = ['u' => $t['seats'][$i]['u'], 'cards' => [], 'bet' => 0, 'total' => 0, 'folded' => false, 'allin' => false, 'acted' => false];
    foreach ([0, 1] as $round) foreach ($order as $i) $p[$i]['cards'][] = array_pop($deck);
    $t['hands']++;
    $t['hand'] = ['n' => $t['hands'], 'deck' => $deck, 'board' => [], 'street' => 0, 'turn' => null, 'deadline' => 0, 'bet' => $t['bb'], 'min' => $t['bb'], 'p' => $p, 'over' => false, 'result' => null, 'sb' => $sb, 'bb' => $bb];
    poker_put($t, $sb, min($t['sb'], $t['seats'][$sb]['stack']));
    poker_put($t, $bb, min($t['bb'], $t['seats'][$bb]['stack']));
    poker_say($t, "Main n° {$t['hands']} : {$t['seats'][$d]['name']} donne.");
    poker_progress($t, $now, $bb);
}

/** Joue une action du joueur dont c'est le tour ; renvoie un message d'erreur, ou null. $to = mise totale visée pour ce tour. */
function poker_act(array &$t, int $seat, string $do, int $to, float $now, bool $auto = false): ?string
{
    $h = $t['hand'];
    if (!poker_active($t) || $h['turn'] !== $seat) return 'Ce n\'est pas à toi de jouer.';
    $p = $h['p'][$seat];
    $name = $t['seats'][$seat]['name'];
    $owe = $h['bet'] - $p['bet'];
    $max = $p['bet'] + $t['seats'][$seat]['stack'];
    if ($do === 'allin') { $do = 'raise'; $to = $max; }
    if ($do === 'raise' && $to >= $max) $to = $max;
    if ($do === 'raise' && $to <= $h['bet']) {
        if ($to < $max) return 'Pour relancer, mise plus que ' . $h['bet'] . '.';
        $do = 'call'; // tapis plus petit que la mise : il suit
    }
    if ($do === 'call' && $owe <= 0) $do = 'check';
    if ($do === 'fold') {
        $t['hand']['p'][$seat]['folded'] = true;
        poker_say($t, $auto ? "$name tarde et se couche." : "$name se couche.");
    } elseif ($do === 'check') {
        if ($owe > 0) return "Suis à $owe ou couche-toi.";
        poker_say($t, $auto ? "$name tarde et parle." : "$name parle.");
    } elseif ($do === 'call') {
        poker_put($t, $seat, min($owe, $t['seats'][$seat]['stack']));
        poker_say($t, "$name suit" . ($t['hand']['p'][$seat]['allin'] ? ' et fait tapis.' : '.'));
    } elseif ($do === 'raise') {
        $inc = $to - $h['bet'];
        if ($inc < $h['min'] && $to < $max) return 'Relance au moins à ' . ($h['bet'] + $h['min']) . '.';
        poker_put($t, $seat, $to - $p['bet']);
        if ($inc >= $h['min']) $t['hand']['min'] = $inc;
        $t['hand']['bet'] = $to;
        foreach ($t['hand']['p'] as $i => $o) if ($i !== $seat && !$o['folded'] && !$o['allin']) $t['hand']['p'][$i]['acted'] = false;
        $all = $t['hand']['p'][$seat]['allin'] ? ' (tapis)' : '';
        poker_say($t, $h['bet'] ? "$name relance à $to$all." : "$name mise $to$all.");
    } else return 'Action inconnue.';
    $t['hand']['p'][$seat]['acted'] = true;
    if (!$auto) $t['seats'][$seat]['miss'] = 0;
    poker_progress($t, $now, $seat);
    return null;
}

/** Après une action : main gagnée, joueur suivant, carte suivante ou abattage. $from = siège qui vient de jouer (null : personne). */
function poker_progress(array &$t, float $now, ?int $from): void
{
    $h = $t['hand'];
    $live = array_keys(array_filter($h['p'], function ($p) { return !$p['folded']; }));
    if (count($live) === 1) { poker_win_alone($t, $live[0], $now); return; }
    if (!empty($h['runout'])) return; // le tableau se déroule tout seul (poker_tick)
    $act = array_values(array_filter($live, function ($i) use ($h) { return !$h['p'][$i]['allin']; }));
    $pending = array_values(array_filter($act, function ($i) use ($h) { return !$h['p'][$i]['acted'] || $h['p'][$i]['bet'] < $h['bet']; }));
    $alone = count($act) === 1 && $h['p'][$act[0]]['bet'] >= $h['bet']; // seul à pouvoir miser : personne en face
    if ($pending && !$alone) {
        if ($from === null && in_array($h['turn'], $pending, true)) return; // un autre est parti : le tour ne change pas
        $t['hand']['turn'] = poker_order($from ?? $h['turn'], $pending)[0];
        $t['hand']['deadline'] = $now + POKER_TURN;
        return;
    }
    // Tour d'enchères fini : on ramasse les mises et on retourne des cartes.
    foreach ($t['hand']['p'] as $i => $p) {
        $t['hand']['p'][$i]['bet'] = 0;
        if (!$p['folded'] && !$p['allin']) $t['hand']['p'][$i]['acted'] = false;
    }
    $t['hand']['bet'] = 0;
    $t['hand']['min'] = $t['bb'];
    if ($t['hand']['street'] >= 3) { poker_showdown($t, $now); return; }
    if (count($act) < 2) {
        // Plus personne ne peut miser : les jeux se retournent, puis le tableau sort carte par carte (poker_tick).
        $t['hand']['runout'] = true;
        $t['hand']['turn'] = null;
        $t['hand']['deadline'] = $now + POKER_RUNOUT;
        poker_say($t, 'Plus personne ne peut miser : les jeux sont retournés.');
        return;
    }
    poker_street($t);
    $t['hand']['turn'] = poker_order($t['dealer'], $act)[0];
    $t['hand']['deadline'] = $now + POKER_TURN;
}

/** Retourne la carte suivante du tableau : le flop (trois cartes), la turn ou la river. */
function poker_street(array &$t): void
{
    $t['hand']['street']++;
    for ($k = $t['hand']['street'] === 1 ? 3 : 1; $k > 0; $k--) $t['hand']['board'][] = array_pop($t['hand']['deck']);
}

/** Pots, du principal aux pots annexes : chacun se joue entre ceux qui ont misé jusqu'à son niveau. */
function poker_pots(array $players): array
{
    $live = array_filter($players, function ($p) { return !$p['folded']; });
    $levels = array_unique(array_column($live, 'total'));
    sort($levels);
    $pots = [];
    $prev = 0;
    foreach ($levels as $level) {
        $amount = 0;
        foreach ($players as $p) $amount += max(0, min($p['total'], $level) - $prev);
        $who = array_keys(array_filter($live, function ($p) use ($level) { return $p['total'] >= $level; }));
        if ($amount > 0) $pots[] = ['amount' => $amount, 'seats' => $who];
        $prev = $level;
    }
    $rest = 0; // misé par un joueur couché au-delà de tous les autres
    foreach ($players as $p) $rest += max(0, $p['total'] - $prev);
    if ($rest && $pots) $pots[count($pots) - 1]['amount'] += $rest;
    return $pots;
}

function poker_win_alone(array &$t, int $seat, float $now): void
{
    $pot = array_sum(array_column($t['hand']['p'], 'total'));
    $t['seats'][$seat]['stack'] += $pot;
    $t['hand']['result'] = ['reveal' => false, 'won' => [$seat => $pot], 'top' => [], 'pots' => [['amount' => $pot, 'names' => [$t['seats'][$seat]['name']], 'hand' => null]]];
    poker_say($t, "{$t['seats'][$seat]['name']} remporte $pot jetons.");
    poker_end($t, $now);
}

function poker_showdown(array &$t, float $now): void
{
    $h = $t['hand'];
    $best = [];
    foreach ($h['p'] as $i => $p) if (!$p['folded']) $best[$i] = poker_best(array_merge($p['cards'], $h['board']));
    $won = [];
    $pots = [];
    $top = null; // cartes gagnantes du pot principal, mises en valeur
    foreach (poker_pots($h['p']) as $pot) {
        $high = max(array_map(function ($i) use ($best) { return $best[$i]['score']; }, $pot['seats']));
        $win = poker_order($t['dealer'], array_filter($pot['seats'], function ($i) use ($best, $high) { return $best[$i]['score'] === $high; }));
        $share = intdiv($pot['amount'], count($win));
        foreach ($win as $k => $i) {
            $gain = $share + ($k === 0 ? $pot['amount'] - $share * count($win) : 0); // le jeton indivisible va au premier après le donneur
            $t['seats'][$i]['stack'] += $gain;
            $won[$i] = ($won[$i] ?? 0) + $gain;
        }
        $names = implode(' et ', array_map(function ($i) use ($t) { return $t['seats'][$i]['name']; }, $win));
        $alone = count($pot['seats']) === 1;
        poker_say($t, $alone ? "$names récupère {$pot['amount']} jetons non suivis." : "$names " . (count($win) > 1 ? 'partagent' : 'remporte') . " {$pot['amount']} jetons avec : " . mb_strtolower($best[$win[0]]['name']) . '.');
        $pots[] = ['amount' => $pot['amount'], 'names' => explode(' et ', $names), 'hand' => $alone ? null : $best[$win[0]]['name']];
        $top = $top ?? $best[$win[0]]['cards'];
    }
    $t['hand']['result'] = ['reveal' => true, 'won' => $won, 'pots' => $pots, 'top' => $top ?? [], 'hands' => array_map(function ($b) { return $b['name']; }, $best)];
    poker_end($t, $now);
}

function poker_end(array &$t, float $now): void
{
    $t['hand']['over'] = true;
    $t['hand']['turn'] = null;
    $t['next'] = $now + POKER_PAUSE;
    // Ceux qui avaient demandé à montrer leurs cartes à la fin (et que l'abattage n'a pas déjà montrés).
    foreach ($t['hand']['p'] as $i => $p) if (!empty($p['show']) && !poker_visible($t, $i)) poker_reveal($t, $i);
}

/** Les cartes du siège $seat sont-elles déjà visibles de tous (abattage, ou montrées) ? */
function poker_visible(array $t, int $seat): bool
{
    $h = $t['hand'];
    $p = $h['p'][$seat];
    return !empty($p['shown']) || ($h['over'] && ($h['result']['reveal'] ?? false) && !$p['folded']);
}
function poker_cards_text(array $cards): string
{
    $suits = ['s' => '♠', 'h' => '♥', 'd' => '♦', 'c' => '♣'];
    return implode(' ', array_map(function ($c) use ($suits) { return ($c[0] === 'T' ? '10' : $c[0]) . $suits[$c[1]]; }, $cards));
}
function poker_reveal(array &$t, int $seat): void
{
    $t['hand']['p'][$seat]['shown'] = true;
    poker_say($t, "{$t['seats'][$seat]['name']} montre ses cartes : " . poker_cards_text($t['hand']['p'][$seat]['cards']) . '.');
}

/**
 * Montrer ses cartes à toute la table. Main finie : tout de suite. Main en cours : elles seront montrées à la fin
 * (un deuxième appel annule) — jamais pendant la main, pour ne rien dévoiler à ceux qui jouent encore.
 */
function poker_show(array &$t, int $seat, float $now): ?string
{
    $h = $t['hand'];
    if (!$h || !isset($h['p'][$seat]) || !$t['seats'][$seat] || $h['p'][$seat]['u'] !== $t['seats'][$seat]['u']) return 'Tu n\'as pas de cartes dans cette main.';
    if (!$h['over']) { $t['hand']['p'][$seat]['show'] = empty($h['p'][$seat]['show']); return null; }
    if (poker_visible($t, $seat)) return 'Tes cartes sont déjà visibles.';
    poker_reveal($t, $seat);
    $t['next'] = max($t['next'], $now + 4); // le temps que les autres les voient
    return null;
}

/** Fait avancer le temps. Renvoie les joueurs levés de table pour absence : [[membre, jetons], …]. */
function poker_tick(array &$t, float $now): array
{
    $out = [];
    // Tout le monde à tapis : une étape du tableau à chaque fois que le délai est passé, puis l'abattage.
    while (poker_active($t) && !empty($t['hand']['runout']) && $now >= $t['hand']['deadline']) {
        if ($t['hand']['street'] >= 3) { poker_showdown($t, $now); break; } // la pause avant la main suivante part d'ici : chacun voit le résultat
        poker_street($t);
        $t['hand']['deadline'] += POKER_RUNOUT;
    }
    if (poker_active($t) && $t['hand']['turn'] !== null) {
        $s = $t['hand']['turn'];
        if ($now > $t['hand']['deadline'] || $t['seats'][$s]['away']) {
            if (!$t['seats'][$s]['away'] && ++$t['seats'][$s]['miss'] >= POKER_MISSES) {
                $t['seats'][$s]['away'] = true;
                poker_say($t, "{$t['seats'][$s]['name']} est absent : ses mains seront passées.");
            }
            $p = $t['hand']['p'][$s];
            poker_act($t, $s, $p['bet'] >= $t['hand']['bet'] ? 'check' : 'fold', 0, $now, true);
        }
    }
    foreach ($t['seats'] as $i => $s) {
        if (!$s || $now - $s['seen'] < POKER_GONE || poker_in_hand($t, $i)) continue;
        $out[] = [$s['u'], poker_leave($t, $i, $now)];
    }
    if (!poker_active($t) && $now >= $t['next'] && count(array_filter($t['seats'], function ($s) { return $s && $s['stack'] > 0 && !$s['away']; })) >= 2) poker_deal($t, $now);
    return $out;
}

/** Ce que voit $user : ses cartes, et celles des autres seulement à l'abattage. */
function poker_view(array $t, int $user, float $now): array
{
    $h = $t['hand'];
    $mine = poker_seat_of($t, $user);
    $reveal = $h && $h['over'] && ($h['result']['reveal'] ?? false);
    $seats = [];
    foreach ($t['seats'] as $i => $s) {
        if (!$s) { $seats[] = null; continue; }
        $p = $h && isset($h['p'][$i]) && $h['p'][$i]['u'] === $s['u'] ? $h['p'][$i] : null;
        $shown = $p && $h['over'] && !empty($p['shown']);
        $runout = $p && !$h['over'] && !empty($h['runout']) && !$p['folded']; // tout le monde à tapis : les jeux sont retournés
        $show = $p && ($i === $mine || ($reveal && !$p['folded']) || $shown || $runout);
        $seats[] = [
            'name' => $s['name'], 'u' => $s['u'], 'stack' => $s['stack'], 'away' => $s['away'],
            'bet' => $p && !$h['over'] ? $p['bet'] : 0, 'in' => $p && !$p['folded'], 'allin' => $p && $p['allin'] && !$p['folded'],
            'cards' => $p ? ($show ? $p['cards'] : ($p['folded'] ? [] : [null, null])) : [],
            'won' => $h && $h['over'] ? ($h['result']['won'][$i] ?? 0) : 0,
            'hand' => $reveal && $p && !$p['folded'] ? ($h['result']['hands'][$i] ?? null) : (($shown || $runout) && count($h['board']) >= 3 ? poker_best(array_merge($p['cards'], $h['board']))['name'] : null),
            'shown' => $shown,
            'emote' => ($em = $t['emotes'][$i] ?? null) && $em['u'] === $s['u'] && $now - $em['t'] < POKER_EMOTE_SHOW ? ['e' => $em['e'], 'k' => $em['k']] : null,
        ];
    }
    $out = [
        'v' => $t['v'], 'sb' => $t['sb'], 'bb' => $t['bb'], 'seats' => $seats, 'me' => $mine, 'dealer' => $t['dealer'], 'log' => array_slice($t['log'], -12),
        'n' => $h['n'] ?? 0, 'board' => $h['board'] ?? [], 'over' => !$h || $h['over'], 'turn' => $h['turn'] ?? null,
        'left' => $h && !$h['over'] ? max(0, round($h['deadline'] - $now, 1)) : 0,
        'pot' => $h && !$h['over'] ? array_sum(array_column($h['p'], 'total')) - array_sum(array_column($h['p'], 'bet')) : 0,
        'result' => $h && $h['over'] ? $h['result']['pots'] : null,
        'top' => $reveal ? $h['result']['top'] : [],
        'mine' => null, 'can' => null, 'show' => null, 'scream' => scream_view($t, $now), 'runout' => $h && !$h['over'] && !empty($h['runout']),
    ];
    // Montrer mes cartes : 'now' (main finie, pas encore visibles), 'on' / 'off' (main en cours : à la fin ou non).
    if ($mine !== null && $h && isset($h['p'][$mine]) && $h['p'][$mine]['u'] === $user) {
        if (!$h['over']) $out['show'] = empty($h['p'][$mine]['show']) ? 'off' : 'on';
        elseif (!poker_visible($t, $mine)) $out['show'] = 'now';
    }
    // Ma combinaison, même couché : on garde ses cartes et on continue de suivre ce que le tableau en aurait fait.
    if ($mine !== null && $h && isset($h['p'][$mine]) && $h['p'][$mine]['u'] === $user && count($h['board']) >= 3) $out['mine'] = poker_best(array_merge($h['p'][$mine]['cards'], $h['board']))['name'];
    if ($mine !== null && poker_active($t) && $h['turn'] === $mine) {
        $p = $h['p'][$mine];
        $max = $p['bet'] + $t['seats'][$mine]['stack'];
        $out['can'] = ['call' => min($h['bet'] - $p['bet'], $t['seats'][$mine]['stack']), 'min' => min($h['bet'] + $h['min'], $max), 'max' => $max, 'raise' => $max > $h['bet'], 'opened' => $h['bet'] > 0];
    }
    return $out;
}

/* ---- Blackjack à plusieurs : jusqu'à 5 joueurs face au même croupier ----
   Pas de jetons posés sur la table : chaque mise est prise dans le portefeuille quand on la pose (par l'appelant),
   et ce que la table doit rendre s'accumule dans $t['pay'], que l'appelant verse puis vide.
   Déroulé : on mise (BJT_BET secondes après la première mise, ou dès que tout le monde a misé), on joue chacun son tour
   de gauche à droite, le croupier joue, on paie, puis une pause avant d'ouvrir les mises suivantes. */

const BJT_SEATS = 5;       // places d'une table, sauf celles des rooms (une de plus : ROOM_EXTRA_SEATS)
const BJT_BET = 15;      // secondes pour miser, à partir de la première mise
const BJT_TURN = 20;     // secondes pour jouer sa main
const BJT_PAUSE = 6;     // le temps de voir les résultats
const BJT_GONE = 120;    // sans nouvelles d'un joueur hors d'une main, il est levé de table
const BJT_RESHUFFLE = 78; // le croupier rebat quand il reste moins d'un quart du sabot

function bjt_new(int $min, int $max, int $seats = BJT_SEATS): array
{
    return ['min' => $min, 'max' => $max, 'seats' => array_fill(0, $seats, null), 'phase' => 'idle', 'deadline' => 0, 'next' => 0,
        'bets' => [], 'shoe' => [], 'dealer' => [], 'p' => [], 'turn' => null, 'n' => 0, 'log' => [], 'pay' => [], 'v' => 0];
}
function bjt_say(array &$t, string $msg): void { $t['log'] = array_slice(array_merge($t['log'], [$msg]), -30); }
function bjt_seat_of(array $t, int $user): ?int
{
    foreach ($t['seats'] as $i => $s) if ($s && $s['u'] === $user) return $i;
    return null;
}
/** Ce joueur a-t-il encore une main à jouer ? */
function bjt_playing(array $t, int $seat): bool { return $t['phase'] === 'play' && isset($t['p'][$seat]) && $t['p'][$seat]['at'] < count($t['p'][$seat]['hands']); }
function bjt_refund(array &$t, int $seat, string $why): void
{
    if (!isset($t['bets'][$seat])) return;
    $t['pay'][] = ['u' => $t['seats'][$seat]['u'], 'n' => $t['bets'][$seat], 'note' => $why];
    unset($t['bets'][$seat]);
}

function bjt_sit(array &$t, int $seat, int $user, string $name, float $now): ?string
{
    if ($seat < 0 || $seat >= count($t['seats'])) return 'Cette place n\'existe pas.';
    if (bjt_seat_of($t, $user) !== null) return 'Tu es déjà assis à cette table.';
    if ($t['seats'][$seat]) return 'Cette place est déjà prise.';
    if ($t['phase'] === 'play' && isset($t['p'][$seat])) return 'Cette place se libère à la fin de la main.';
    $t['seats'][$seat] = ['u' => $user, 'name' => $name, 'seen' => $now];
    bjt_say($t, "$name s'assoit.");
    return null;
}

/** Lève le joueur. Sa mise pas encore jouée lui est rendue ; ses mains en cours restent et seront payées. */
function bjt_leave(array &$t, int $seat, float $now): void
{
    $s = $t['seats'][$seat];
    if (!$s) return;
    bjt_refund($t, $seat, 'mise rendue');
    $t['seats'][$seat] = null;
    bjt_say($t, "{$s['name']} quitte la table.");
    if (bjt_playing($t, $seat)) {
        $p = &$t['p'][$seat];
        foreach ($p['hands'] as &$h) $h['done'] = true;
        unset($h, $p);
        $t['p'][$seat]['at'] = count($t['p'][$seat]['hands']);
        if ($t['turn'] === $seat) bjt_next($t, $now);
    }
    if ($t['phase'] === 'bet') {
        if (!$t['bets']) $t['phase'] = 'idle';
        elseif (bjt_ready($t)) bjt_deal($t, $now);
    }
}

/** Raison de refuser cette mise, ou null. 0 = retirer sa mise. */
function bjt_bet_error(array $t, int $seat, int $amount): ?string
{
    if ($t['phase'] === 'play') return 'Attends la fin de la main pour miser.';
    if ($amount === 0) return isset($t['bets'][$seat]) ? null : 'Tu n\'as pas de mise à retirer.';
    if ($amount < $t['min'] || $amount > $t['max']) return 'Mise entre ' . $t['min'] . ' et ' . $t['max'] . ' jetons à cette table.';
    return null;
}
/** Pose (ou change, ou retire) la mise ; l'appelant a déjà pris ou rendu la différence avec l'ancienne. */
function bjt_bet(array &$t, int $seat, int $amount, float $now): void
{
    $name = $t['seats'][$seat]['name'];
    if ($amount === 0) {
        unset($t['bets'][$seat]);
        bjt_say($t, "$name retire sa mise.");
        if ($t['phase'] === 'bet' && !$t['bets']) $t['phase'] = 'idle';
        return;
    }
    $t['bets'][$seat] = $amount;
    bjt_say($t, "$name mise $amount.");
    if ($t['phase'] === 'idle') bjt_open($t, $now);
    if ($t['phase'] === 'bet' && bjt_ready($t)) bjt_deal($t, $now);
}
/** Ouvre les mises : la main précédente quitte la table. */
function bjt_open(array &$t, float $now): void
{
    $t['phase'] = 'bet';
    $t['deadline'] = $now + BJT_BET;
    $t['p'] = [];
    $t['dealer'] = [];
}
/** Tous les joueurs assis ont misé : inutile d'attendre. */
function bjt_ready(array $t): bool
{
    if (!$t['bets']) return false;
    foreach ($t['seats'] as $i => $s) if ($s && !isset($t['bets'][$i])) return false;
    return true;
}

/** Distribue aux joueurs qui ont misé. $shoe sert aux tests : les cartes sont tirées par la fin. */
function bjt_deal(array &$t, float $now, ?array $shoe = null): void
{
    if ($shoe !== null) $t['shoe'] = $shoe;
    elseif (count($t['shoe']) < BJT_RESHUFFLE) { $t['shoe'] = new_deck(BJ_DECKS); bjt_say($t, 'Le croupier bat les cartes.'); }
    $order = array_keys($t['bets']);
    sort($order);
    $p = [];
    foreach ($order as $i) $p[$i] = ['u' => $t['seats'][$i]['u'], 'name' => $t['seats'][$i]['name'], 'hands' => [['cards' => [], 'bet' => $t['bets'][$i], 'done' => false, 'split' => false, 'doubled' => false]], 'at' => 0];
    $dealer = [];
    foreach ([0, 1] as $round) {
        foreach ($order as $i) $p[$i]['hands'][0]['cards'][] = array_pop($t['shoe']);
        $dealer[] = array_pop($t['shoe']);
    }
    foreach ($p as $i => $x) if (bj_natural($x['hands'][0]['cards'])) { $p[$i]['hands'][0]['done'] = true; $p[$i]['at'] = 1; }
    $t['n']++;
    $t['p'] = $p;
    $t['dealer'] = $dealer;
    $t['bets'] = [];
    $t['phase'] = 'play';
    $t['turn'] = null;
    bjt_say($t, "Main n° {$t['n']}.");
    foreach ($p as $x) if ($x['at']) bjt_say($t, "Blackjack pour {$x['name']} !");
    // Le croupier regarde sa carte cachée : avec un blackjack, il la retourne tout de suite.
    if (bj_natural($dealer)) bjt_settle($t, $now);
    else bjt_next($t, $now);
}

/** Donne la parole au premier joueur, de gauche à droite, qui a encore une main à jouer ; sinon le croupier joue. */
function bjt_next(array &$t, float $now): void
{
    foreach ($t['p'] as $i => $x) if ($x['at'] < count($x['hands'])) {
        $t['turn'] = $i;
        $t['deadline'] = $now + BJT_TURN;
        return;
    }
    bjt_settle($t, $now);
}

/** Jetons à ajouter pour cette action, ou null si ce n'est pas au joueur ou si le coup n'est pas permis. */
function bjt_cost(array $t, int $seat, string $do): ?int
{
    if ($t['phase'] !== 'play' || $t['turn'] !== $seat) return null;
    return bj_hand_cost($t['p'][$seat]['hands'], $t['p'][$seat]['at'], $do);
}
/** Joue le coup ; vérifier bjt_cost() et prendre les jetons avant. */
function bjt_act(array &$t, int $seat, string $do, float $now, bool $auto = false): ?string
{
    if (bjt_cost($t, $seat, $do) === null) return 'Ce coup n\'est pas permis maintenant.';
    $p = &$t['p'][$seat];
    $i = $p['at'];
    bj_play($p['hands'], $p['at'], $t['shoe'], $do);
    $h = $p['hands'][$i];
    $name = $p['name'] . (count($p['hands']) > 1 ? ' (main ' . ($i + 1) . ')' : '');
    $tot = bj_total($h['cards'])[0];
    $left = $p['at'] < count($p['hands']);
    unset($p);
    if ($do === 'split') bjt_say($t, "{$t['p'][$seat]['name']} sépare sa paire.");
    elseif ($do === 'double') bjt_say($t, "$name double : $tot" . ($tot > 21 ? ', sauté.' : '.'));
    elseif ($do === 'stand') bjt_say($t, $auto ? "$name tarde et reste à $tot." : "$name reste à $tot.");
    elseif ($tot > 21) bjt_say($t, "$name saute avec $tot.");
    if ($left) $t['deadline'] = $now + BJT_TURN;
    else bjt_next($t, $now);
    return null;
}

/** Le croupier joue, chaque main est payée, puis une pause. */
function bjt_settle(array &$t, float $now): void
{
    bj_dealer_play($t['dealer'], $t['shoe'], array_column($t['p'], 'hands'));
    $d = bj_total($t['dealer'])[0];
    bjt_say($t, bj_natural($t['dealer']) ? 'Blackjack du croupier.' : ($d > 21 ? "Le croupier saute avec $d." : "Le croupier fait $d."));
    $words = ['win' => 'gagné', 'blackjack' => 'blackjack', 'push' => 'égalité', 'lose' => 'perdu', 'bust' => 'sauté'];
    foreach ($t['p'] as $i => &$x) {
        $natural = count($x['hands']) === 1 && bj_natural($x['hands'][0]['cards']);
        $paid = 0;
        foreach ($x['hands'] as &$h) {
            [$h['result'], $h['paid']] = bj_outcome($h, $natural, $t['dealer']);
            $h['done'] = true;
            $paid += $h['paid'];
        }
        unset($h);
        $x['at'] = count($x['hands']);
        $x['paid'] = $paid;
        $net = $paid - array_sum(array_column($x['hands'], 'bet'));
        if ($paid) $t['pay'][] = ['u' => $x['u'], 'n' => $paid, 'note' => implode(', ', array_map(function ($h) use ($words) { return $words[$h['result']]; }, $x['hands']))];
        bjt_say($t, $net > 0 ? "{$x['name']} gagne $net." : ($net < 0 ? "{$x['name']} perd " . -$net . '.' : "{$x['name']} récupère sa mise."));
    }
    unset($x);
    $t['phase'] = 'done';
    $t['turn'] = null;
    $t['next'] = $now + BJT_PAUSE;
}

/** Fait avancer le temps : joueur trop lent, fin des mises, fin de la pause, joueur parti. */
function bjt_tick(array &$t, float $now): void
{
    if ($t['phase'] === 'play' && $t['turn'] !== null && $now > $t['deadline']) {
        $s = $t['turn'];
        // Trop lent : il reste sur toutes ses mains.
        for ($k = 0; $k < 4 && $t['turn'] === $s && $t['phase'] === 'play'; $k++) bjt_act($t, $s, 'stand', $now, true);
    }
    if ($t['phase'] === 'done' && $now >= $t['next']) {
        if ($t['bets']) bjt_open($t, $now);
        else $t['phase'] = 'idle';
    }
    if ($t['phase'] === 'bet' && ($now >= $t['deadline'] || bjt_ready($t))) bjt_deal($t, $now);
    foreach ($t['seats'] as $i => $s) {
        if (!$s || $now - $s['seen'] < BJT_GONE || bjt_playing($t, $i)) continue;
        bjt_leave($t, $i, $now);
    }
}

/** Ce que voit $user : tout, sauf la carte cachée du croupier pendant la main. */
function bjt_view(array $t, int $user, float $now): array
{
    $mine = bjt_seat_of($t, $user);
    $play = $t['phase'] === 'play';
    $seats = [];
    foreach ($t['seats'] as $i => $s) {
        if (!$s) { $seats[] = null; continue; }
        $p = isset($t['p'][$i]) && $t['p'][$i]['u'] === $s['u'] ? $t['p'][$i] : null;
        $seats[] = [
            'name' => $s['name'], 'u' => $s['u'], 'bet' => $t['bets'][$i] ?? 0,
            'hands' => $p ? array_map(function ($h) { return ['cards' => $h['cards'], 'bet' => $h['bet'], 'total' => bj_total($h['cards']), 'result' => $h['result'] ?? null, 'paid' => $h['paid'] ?? 0, 'doubled' => $h['doubled']]; }, $p['hands']) : [],
            'at' => $p && $play && $t['turn'] === $i ? $p['at'] : null,
            'net' => $p && isset($p['paid']) ? $p['paid'] - array_sum(array_column($p['hands'], 'bet')) : null,
        ];
    }
    $dealer = $play ? array_slice($t['dealer'], 0, 1) + [1 => null] : $t['dealer'];
    $out = [
        'v' => $t['v'], 'min' => $t['min'], 'max' => $t['max'], 'seats' => $seats, 'me' => $mine, 'phase' => $t['phase'], 'turn' => $t['turn'], 'n' => $t['n'],
        'dealer' => $t['dealer'] ? $dealer : [], 'dealerTotal' => $t['dealer'] ? bj_total(array_filter($dealer))[0] : null,
        'left' => in_array($t['phase'], ['bet', 'play'], true) ? max(0, round($t['deadline'] - $now, 1)) : 0,
        'log' => array_slice($t['log'], -12), 'can' => null, 'scream' => scream_view($t, $now),
    ];
    if ($mine !== null && $play && $t['turn'] === $mine) {
        $out['can'] = [];
        foreach (['hit', 'stand', 'double', 'split'] as $do) if (($c = bjt_cost($t, $mine, $do)) !== null) $out['can'][$do] = $c;
    }
    return $out;
}

/* ---- Roulette à plusieurs : une roue pour toute la table, qui tourne à la fin du temps des mises ----
   Phases : idle (personne n'a misé), bet (les mises sont ouvertes), spin (la bille tourne), done (résultats, puis on recommence).
   Les mises sont prises (ou rendues) par l'appelant au moment où on les pose ; les gains passent par $t['pay']. */
const RLT_BET = 20;     // secondes pour miser, à partir de la première mise
const RLT_SPIN = 5;     // le temps que la bille tourne
const RLT_PAUSE = 7;    // le temps de voir les résultats
const RLT_HERE = 30;    // secondes sans nouvelles avant de ne plus compter quelqu'un comme présent

function rlt_new(int $min, int $max): array
{
    return ['min' => $min, 'max' => $max, 'phase' => 'idle', 'deadline' => 0, 'n' => null, 'round' => 0, 'bets' => [], 'last' => [], 'res' => [],
        'hist' => [], 'here' => [], 'log' => [], 'pay' => [], 'v' => 0];
}
function rlt_say(array &$t, string $msg): void { $t['log'] = array_slice(array_merge($t['log'], [$msg]), -30); }
/** Note qu'un joueur regarde la table (toutes les 10 s au plus, pour ne pas réécrire la table à chaque rafraîchissement). */
function rlt_seen(array &$t, int $user, string $name, float $now): void
{
    if (!isset($t['here'][$user]) || $now - $t['here'][$user]['t'] > 10) $t['here'][$user] = ['name' => $name, 't' => $now];
    foreach ($t['here'] as $u => $h) if ($now - $h['t'] > RLT_HERE * 4) unset($t['here'][$u]);
}
/** Les joueurs présents (ceux qui regardent la table, et ceux qui ont misé ce tour-ci). */
function rlt_players(array $t, float $now): array
{
    $names = [];
    foreach ($t['here'] as $h) if ($now - $h['t'] <= RLT_HERE) $names[] = $h['name'];
    foreach ($t['bets'] as $b) $names[] = $b['name'];
    return array_values(array_unique($names));
}
/** Les mises demandées, vérifiées : [mises nettoyées, total] ou un message d'erreur. */
function rlt_check(array $t, $bets)
{
    if (!in_array($t['phase'], ['idle', 'bet'], true)) return 'Rien ne va plus : attends le prochain tour.';
    if (!is_array($bets)) return 'Mise invalide.';
    if (count($bets) > 60) return 'Pas plus de 60 cases à la fois.';
    $clean = [];
    $total = 0;
    foreach ($bets as $bet => $amount) {
        if (!is_int($amount) || $amount < 0 || $amount > 1e9 || roulette_return((string) $bet, 0) === null) return 'Mise invalide.';
        if ($amount) { $clean[(string) $bet] = $amount; $total += $amount; }
    }
    if ($total && ($total < $t['min'] || $total > $t['max'])) return 'Ta mise totale doit être entre ' . $t['min'] . ' et ' . $t['max'] . ' jetons à cette table.';
    return [$clean, $total];
}
/** Pose (ou change, ou retire) les mises d'un joueur ; l'appelant a déjà pris ou rendu la différence avec l'ancien total. */
function rlt_bet(array &$t, int $user, string $name, array $bets, int $total, float $now): void
{
    $had = $t['bets'][$user]['total'] ?? 0;
    if (!$total) {
        unset($t['bets'][$user]);
        if ($had) rlt_say($t, "$name retire sa mise.");
        if ($t['phase'] === 'bet' && !$t['bets']) $t['phase'] = 'idle';
        return;
    }
    $t['bets'][$user] = ['name' => $name, 'bets' => $bets, 'total' => $total];
    if ($total !== $had) rlt_say($t, "$name mise $total.");
    if ($t['phase'] === 'idle') {
        $t['phase'] = 'bet';
        $t['deadline'] = $now + RLT_BET;
        $t['res'] = [];
        $t['n'] = null;
    }
}
/** Fait avancer le temps : fin des mises (la bille part), fin du tour (on paie), fin de la pause. $n sert aux tests. */
function rlt_tick(array &$t, float $now, ?int $n = null): void
{
    if ($t['phase'] === 'bet' && $now >= $t['deadline']) {
        $t['n'] = $n ?? random_int(0, 36);
        $t['phase'] = 'spin';
        $t['round']++;
        $t['deadline'] = $now + RLT_SPIN;
        rlt_say($t, 'Rien ne va plus.');
    }
    if ($t['phase'] === 'spin' && $now >= $t['deadline']) {
        $n = $t['n'];
        $color = ['red' => 'rouge', 'black' => 'noir', 'green' => 'vert'][roulette_color($n)];
        rlt_say($t, "$n $color.");
        $t['res'] = [];
        foreach ($t['bets'] as $u => $b) {
            $win = 0;
            foreach ($b['bets'] as $bet => $amount) $win += $amount * roulette_return((string) $bet, $n);
            if ($win) $t['pay'][] = ['u' => $u, 'n' => $win, 'note' => "$n $color"];
            $t['res'][$u] = ['name' => $b['name'], 'bet' => $b['total'], 'win' => $win];
            $net = $win - $b['total'];
            rlt_say($t, $net > 0 ? "{$b['name']} gagne $net." : ($net < 0 ? "{$b['name']} perd " . -$net . '.' : "{$b['name']} récupère sa mise."));
            $t['last'][$u] = $b['bets']; // pour « même mise »
        }
        $t['hist'] = array_slice(array_merge([$n], $t['hist']), 0, 14);
        $t['bets'] = [];
        $t['phase'] = 'done';
        $t['deadline'] = $now + RLT_PAUSE;
    }
    if ($t['phase'] === 'done' && $now >= $t['deadline']) $t['phase'] = 'idle';
}
/** Ce que voit $user. Le numéro n'est donné qu'une fois les mises closes. */
function rlt_view(array $t, int $user, float $now): array
{
    $players = [];
    foreach ($t['bets'] as $u => $b) $players[] = ['u' => $u, 'name' => $b['name'], 'bet' => $b['total'], 'win' => null];
    if (!$t['bets'] && $t['phase'] === 'done') foreach ($t['res'] as $u => $r) $players[] = ['u' => $u, 'name' => $r['name'], 'bet' => $r['bet'], 'win' => $r['win']];
    return [
        'v' => $t['v'], 'min' => $t['min'], 'max' => $t['max'], 'phase' => $t['phase'], 'round' => $t['round'],
        'left' => in_array($t['phase'], ['bet', 'spin', 'done'], true) ? max(0, round($t['deadline'] - $now, 1)) : 0,
        'n' => in_array($t['phase'], ['spin', 'done'], true) ? $t['n'] : null, 'hist' => $t['hist'],
        'mine' => (object) ($t['bets'][$user]['bets'] ?? []), 'mineTotal' => $t['bets'][$user]['total'] ?? 0,
        'res' => $t['phase'] === 'done' ? ($t['res'][$user] ?? null) : null, 'last' => (object) ($t['last'][$user] ?? []),
        'players' => $players, 'here' => rlt_players($t, $now), 'log' => array_slice($t['log'], -12), 'scream' => scream_view($t, $now),
    ];
}

/* ---- Le Mur (un « crash ») : toute la table grimpe le même Mur, le multiplicateur monte, il faut encaisser avant qu'il tombe ----
   Phases : idle (personne n'a misé), bet (les mises sont ouvertes), climb (on grimpe), fall (le Mur est tombé : résultats, puis on recommence).
   Les multiplicateurs sont en centièmes (215 = ×2,15). La hauteur où le Mur tombe est tirée quand la montée commence et n'est
   envoyée aux pages qu'après la chute. Les mises sont prises (ou rendues) par l'appelant ; les gains passent par $t['pay']. */
const MUR_BET = 10;      // secondes pour miser, à partir de la première mise
const MUR_PAUSE = 6;     // après la chute, le temps de voir les résultats
const MUR_RATE = 0.09;   // vitesse de la montée : ×e^(0,09 t), soit ×2 en 7,7 s, ×10 en 25,6 s, ×100 en 51 s
const MUR_EDGE = 3;      // avantage de la maison, en % : le Mur tombe d'entrée (×1,00) 3 fois sur 100
const MUR_TOP = 100000;  // le Mur ne monte pas plus haut que ×1 000

function mur_new(int $min, int $max): array
{
    return ['min' => $min, 'max' => $max, 'phase' => 'idle', 'deadline' => 0, 'start' => 0, 'x' => null, 'round' => 0, 'bets' => [], 'last' => [], 'res' => [],
        'hist' => [], 'here' => [], 'log' => [], 'pay' => [], 'v' => 0];
}
function mur_say(array &$t, string $msg): void { $t['log'] = array_slice(array_merge($t['log'], [$msg]), -30); }
/** « ×2,15 » */
function mur_fmt(int $m): string { return '×' . number_format($m / 100, 2, ',', "\u{202F}"); }
/** Le multiplicateur $sec secondes après le départ. */
function mur_at(float $sec): int { return (int) floor(100 * exp(MUR_RATE * max(0.0, $sec)) + 1e-9); }
/** Les secondes qu'il faut pour atteindre le multiplicateur $m. */
function mur_time(int $m): float { return log($m / 100) / MUR_RATE; }
/**
 * Là où le Mur tombe. $r, tiré entre 0 et 1, sert aux tests. Le Mur passe ×m une fois sur m, moins l'avantage de la maison :
 * quelle que soit la hauteur où l'on encaisse, on récupère en moyenne 97 % de sa mise.
 */
function mur_point(?float $r = null): int
{
    $r = $r ?? random_int(0, 999999999) / 1e9; // le PHP du Pi est en 32 bits : pas d'entier au-delà de 2^31
    return (int) max(100, min(MUR_TOP, floor((100 - MUR_EDGE) / (1 - $r)))); // plafonné avant de devenir un entier, pour la même raison
}
/** Raison de refuser cette mise, ou null. $amount = 0 : retirer sa mise. $auto : encaisser tout seul à ce multiplicateur (0 = à la main). */
function mur_bet_error(array $t, int $amount, int $auto): ?string
{
    if (!in_array($t['phase'], ['idle', 'bet'], true)) return 'On grimpe déjà : attends la prochaine montée.';
    if ($amount && ($amount < $t['min'] || $amount > $t['max'])) return 'Ta mise doit être entre ' . $t['min'] . ' et ' . $t['max'] . ' jetons à cette table.';
    if ($auto && ($auto < 101 || $auto > MUR_TOP)) return 'L\'encaissement automatique va de ×1,01 à ' . mur_fmt(MUR_TOP) . '.';
    return null;
}
/** Pose (ou change, ou retire) la mise ; l'appelant a déjà pris ou rendu la différence avec l'ancienne. */
function mur_bet(array &$t, int $user, string $name, int $amount, int $auto, float $now): void
{
    $had = $t['bets'][$user]['bet'] ?? 0;
    if (!$amount) {
        unset($t['bets'][$user]);
        if ($had) mur_say($t, "$name retire sa mise.");
        if ($t['phase'] === 'bet' && !$t['bets']) $t['phase'] = 'idle';
        return;
    }
    $t['bets'][$user] = ['name' => $name, 'bet' => $amount, 'auto' => $auto, 'out' => null, 'win' => 0];
    if ($amount !== $had) mur_say($t, "$name mise $amount.");
    if ($t['phase'] === 'idle') {
        $t['phase'] = 'bet';
        $t['deadline'] = $now + MUR_BET;
        $t['res'] = [];
        $t['x'] = null;
    }
}
/** Le joueur descend à $m : il récupère sa mise fois $m. */
function mur_cash(array &$t, int $user, int $m): void
{
    $b = &$t['bets'][$user];
    $b['out'] = $m;
    $b['win'] = intdiv($b['bet'] * $m, 100);
    $t['pay'][] = ['u' => $user, 'n' => $b['win'], 'note' => 'descendu à ' . mur_fmt($m)];
    mur_say($t, $b['name'] . ' descend à ' . mur_fmt($m) . ' (+' . ($b['win'] - $b['bet']) . ').');
}
/** Le joueur encaisse maintenant ; renvoie un message d'erreur, ou null. mur_tick() est passé avant : le Mur tient encore. */
function mur_cashout(array &$t, int $user, float $now): ?string
{
    if ($t['phase'] !== 'climb') return $t['phase'] === 'fall' ? 'Trop tard : le Mur est tombé.' : 'La montée n\'a pas commencé.';
    if (!isset($t['bets'][$user])) return 'Tu n\'as pas misé sur cette montée.';
    if ($t['bets'][$user]['out'] !== null) return 'Tu es déjà descendu.';
    mur_cash($t, $user, min(mur_at($now - $t['start']), $t['x']));
    return null;
}
/** Fait avancer le temps : départ, encaissements automatiques, chute, fin de la pause. $r sert aux tests (voir mur_point). */
function mur_tick(array &$t, float $now, ?float $r = null): void
{
    if ($t['phase'] === 'bet' && $now >= $t['deadline']) {
        $t['x'] = mur_point($r);
        $t['phase'] = 'climb';
        $t['start'] = $now;
        $t['round']++;
        mur_say($t, 'On grimpe !');
    }
    if ($t['phase'] === 'climb') {
        $fall = $t['start'] + mur_time($t['x']);
        // Ceux qui avaient demandé à descendre plus bas que la chute sont payés à leur hauteur, même si personne n'a regardé la table à ce moment-là.
        $until = min($now, $fall);
        $auto = array_filter($t['bets'], function ($b) use ($t, $until) { return $b['out'] === null && $b['auto'] && $b['auto'] <= $t['x'] && $t['start'] + mur_time($b['auto']) <= $until; });
        uasort($auto, function ($a, $b) { return $a['auto'] <=> $b['auto']; });
        foreach ($auto as $u => $b) mur_cash($t, (int) $u, $b['auto']);
        if ($now >= $fall) {
            $x = $t['x'];
            mur_say($t, $x === 100 ? 'Le Mur tombe d\'entrée !' : 'Le Mur tombe à ' . mur_fmt($x) . '.');
            $t['res'] = [];
            foreach ($t['bets'] as $u => $b) {
                $t['res'][$u] = ['name' => $b['name'], 'bet' => $b['bet'], 'out' => $b['out'], 'win' => $b['win']];
                if ($b['out'] === null) mur_say($t, "{$b['name']} tombe avec le Mur (−{$b['bet']}).");
                $t['last'][$u] = ['bet' => $b['bet'], 'auto' => $b['auto']]; // pour « même mise »
            }
            $t['hist'] = array_slice(array_merge([$x], $t['hist']), 0, 16);
            $t['bets'] = [];
            $t['phase'] = 'fall';
            $t['deadline'] = $now + MUR_PAUSE;
        }
    }
    if ($t['phase'] === 'fall' && $now >= $t['deadline']) $t['phase'] = 'idle';
}
/** Ce que voit $user. La hauteur de la chute n'est donnée qu'une fois le Mur tombé. */
function mur_view(array $t, int $user, float $now): array
{
    $list = $t['phase'] === 'fall' ? $t['res'] : $t['bets'];
    $players = [];
    foreach ($list as $u => $b) $players[] = ['name' => $b['name'], 'bet' => $b['bet'], 'out' => $b['out'], 'win' => $b['win']];
    $mine = $list[$user] ?? null;
    return [
        'v' => $t['v'], 'min' => $t['min'], 'max' => $t['max'], 'phase' => $t['phase'], 'round' => $t['round'],
        'left' => in_array($t['phase'], ['bet', 'fall'], true) ? max(0, round($t['deadline'] - $now, 1)) : 0,
        'el' => $t['phase'] === 'climb' ? round($now - $t['start'], 3) : 0,
        'x' => $t['phase'] === 'fall' ? $t['x'] : null, 'hist' => $t['hist'],
        'mine' => $mine ? ['bet' => $mine['bet'], 'auto' => $mine['auto'] ?? ($t['last'][$user]['auto'] ?? 0), 'out' => $mine['out'], 'win' => $mine['win']] : null,
        'last' => $t['last'][$user] ?? null,
        'players' => $players, 'here' => rlt_players($t, $now), 'log' => array_slice($t['log'], -12), 'scream' => scream_view($t, $now),
    ];
}

/* ---- Chat des tables (poker et blackjack) : les messages sont dans casino_chat ---- */
const TABLE_CHAT_LEN = 300;   // caractères au plus par message
const TABLE_CHAT_SHOW = 40;   // messages renvoyés à chaque rafraîchissement de la table
const TABLE_CHAT_BURST = 6;   // messages au plus par joueur en 10 secondes

/** Le message tel qu'on l'enregistre : espaces resserrés, coupé à TABLE_CHAT_LEN ; '' s'il ne reste rien. */
function table_chat_clean(string $text): string
{
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return mb_substr($text, 0, TABLE_CHAT_LEN);
}

/* ---- Roue du jour : un tour gratuit par jour, de 50 à 500 jetons ---- */
// Les cases de la roue dans le sens des aiguilles d'une montre, la première sous l'aiguille au repos. Chaque case a la même
// chance : les petits gains reviennent plus souvent. Un tour rapporte 162,5 jetons en moyenne.
const WHEEL = [50, 100, 75, 200, 50, 150, 100, 500, 75, 250, 100, 300];

/** Case tirée au sort (indice dans WHEEL). */
function wheel_pick(): int { return random_int(0, count(WHEEL) - 1); }

/* ---- Aides de la banque (15/12/2026), pour qu'on ne reste pas à sec jusqu'au lundi ---- */
// Cashback : chaque jour, on peut réclamer une part de ce que la banque nous a pris la veille (heure de Paris), aux jeux
// contre la banque seulement. Le poker et les paris en sont exclus : les jetons y passent d'un membre à l'autre, et une cave
// posée avant minuit puis reprise après ferait croire à une grosse perte la veille.
const CASHBACK_RATE = 15;     // en % de la perte nette de la veille
const CASHBACK_MAX = 1000;    // au plus, par jour
const CASHBACK_GAMES = ['roulette', 'blackjack', 'mur', 'plinko'];
// Coup de pouce : une fois par jour, qui a moins de POUCE_BELOW jetons (en comptant ses mises sur les paris en cours)
// et n'est pas assis au poker remonte à POUCE_TO.
const POUCE_BELOW = 100;
const POUCE_TO = 500;

/** Le cashback d'une perte nette (en jetons ; 0 ou moins : rien). Arrondi en dessous, plafonné à CASHBACK_MAX. */
function cashback_amount(int $loss): int
{
    if ($loss <= 0) return 0;
    return min(CASHBACK_MAX, intdiv(min($loss, 1000000) * CASHBACK_RATE, 100)); // borné avant de multiplier : PHP 32 bits du Pi
}
/** Ce que le coup de pouce ajoute à $chips ($pending : jetons misés sur des paris en cours), ou null si on n'y a pas droit. */
function pouce_gain(int $chips, int $pending = 0): ?int
{
    return $chips + $pending < POUCE_BELOW ? POUCE_TO - $chips : null;
}

/* ---- Plinko : la bille tombe à travers PLINKO_ROWS rangées de clous de glace. À chaque clou, gauche ou droite à pile ou face ;
   la case d'arrivée est le nombre de fois où elle est partie à droite (0 tout à gauche, PLINKO_ROWS tout à droite). ---- */
const PLINKO_ROWS = 12;
const PLINKO_MIN = 1;      // mise par bille
const PLINKO_MAX = 5000;   // mise par bille ; ×200 au plus, le gain tient dans un entier même sur le PHP 32 bits du Pi
const PLINKO_BALLS = 10;   // billes au plus par lancer
/**
 * Les trois risques : clé => [nom, multiplicateurs en centièmes de la case 0 à la case 12 (symétriques)].
 * Les bords sont rares (2 chances sur 4 096) et paient gros ; le centre revient le plus souvent et rend moins que la mise.
 * La maison garde 1,3 % (Neige), 1,7 % (Blizzard) et 1,6 % (Long Hiver) : tests/casino.php le vérifie.
 */
const PLINKO_RISKS = [
    'neige' => ['Neige', [1000, 300, 150, 140, 110, 100, 50, 100, 110, 140, 150, 300, 1000]],
    'blizzard' => ['Blizzard', [3000, 1000, 400, 200, 110, 60, 30, 60, 110, 200, 400, 1000, 3000]],
    'hiver' => ['Long Hiver', [20000, 2500, 800, 200, 60, 20, 20, 20, 60, 200, 800, 2500, 20000]],
];

/** Ce qui ne va pas dans un lancer (null : il est bon). */
function plinko_error(string $risk, $bet, $balls): ?string
{
    if (!isset(PLINKO_RISKS[$risk])) return 'Choisis un risque.';
    if (!is_int($balls) || $balls < 1 || $balls > PLINKO_BALLS) return 'De 1 à ' . PLINKO_BALLS . ' billes par lancer.';
    if (!is_int($bet) || $bet < PLINKO_MIN || $bet > PLINKO_MAX) return 'Mise de ' . PLINKO_MIN . ' à ' . number_format(PLINKO_MAX, 0, ',', "\u{202F}") . ' jetons par bille.';
    return null;
}
/** Le chemin d'une bille : un 0 (gauche) ou un 1 (droite) par rangée. */
function plinko_path(): array
{
    $path = [];
    for ($i = 0; $i < PLINKO_ROWS; $i++) $path[] = random_int(0, 1);
    return $path;
}
/** Ce que rapporte une bille arrivée dans la case $slot, mise comprise (arrondi en dessous). */
function plinko_win(string $risk, int $bet, int $slot): int { return intdiv($bet * PLINKO_RISKS[$risk][1][$slot], 100); }
/** Une bille lâchée avec ce chemin : ['path' => [...], 'slot' => case, 'x' => multiplicateur en centièmes, 'win' => jetons rendus]. */
function plinko_ball(string $risk, int $bet, array $path): array
{
    $slot = array_sum($path);
    return ['path' => $path, 'slot' => $slot, 'x' => PLINKO_RISKS[$risk][1][$slot], 'win' => plinko_win($risk, $bet, $slot)];
}
/** Un multiplicateur en centièmes, à la française : 20000 → « ×200 », 60 → « ×0,6 », 110 → « ×1,1 ». */
function plinko_fmt(int $x): string { return '×' . rtrim(rtrim(number_format($x / 100, 2, ',', ''), '0'), ','); }
/** La couleur d'une case selon son multiplicateur : sous la mise, la mise ou un peu plus, beaucoup plus, le gros lot. */
function plinko_tier(int $x): string { return $x >= 2000 ? 'top' : ($x >= 300 ? 'high' : ($x >= 100 ? 'mid' : 'low')); }

/* ---- Tables actives (widget de la page Casino) ---- */

/**
 * Qui est à une table et où elle en est, d'après son état enregistré ($game : poker, blackjack, roulette ou mur).
 * people : [id => pseudo] (assis au poker et au blackjack ; présents ou ayant misé à la roulette et au Mur),
 * status : quelques mots, live : vrai quand un coup est en cours (pas en attente de mises ni d'adversaire).
 */
function table_live(string $game, array $t, float $now): array
{
    $people = [];
    if ($game === 'poker' || $game === 'blackjack') {
        foreach ($t['seats'] as $s) if ($s) $people[(int) $s['u']] = $s['name'];
    } else {
        foreach ($t['here'] as $u => $h) if ($now - $h['t'] <= RLT_HERE) $people[(int) $u] = $h['name'];
        foreach ($t['bets'] as $u => $b) $people[(int) $u] = $b['name'];
    }
    if ($game === 'poker') {
        $h = $t['hand'];
        if ($h && !$h['over']) return ['people' => $people, 'status' => ['Préflop', 'Flop', 'Turn', 'River'][$h['street']] ?? 'Main en cours', 'live' => true];
        return ['people' => $people, 'status' => count($people) < 2 ? 'Attend un adversaire' : 'Entre deux mains', 'live' => false];
    }
    $phases = [
        'blackjack' => ['bet' => 'Mises ouvertes', 'play' => 'Main en cours', 'done' => 'Résultats'],
        'roulette' => ['bet' => 'Mises ouvertes', 'spin' => 'La bille tourne', 'done' => 'Résultats'],
        'mur' => ['bet' => 'Mises ouvertes', 'climb' => 'Le Mur monte', 'fall' => 'Le Mur est tombé'],
    ];
    $status = $phases[$game][$t['phase']] ?? 'Attend les mises';
    return ['people' => $people, 'status' => $status, 'live' => $t['phase'] !== 'idle' && $t['phase'] !== 'bet'];
}

/* ---- Paris entre membres (pari mutuel) ----
   Chaque membre peut créer un pari : une question, de 2 à BET_OPTS_MAX réponses. Toutes les mises vont dans un pot ;
   quand le créateur désigne la bonne réponse, ceux qui l'ont jouée se partagent tout le pot au prorata de leur mise.
   La cote d'une réponse est donc pot total ÷ mises sur cette réponse : elle bouge à chaque mise (comme au PMU), et la
   banque ne prend rien. Les mises et le pot restent sous BET_POOL_MAX : le PHP du Pi est en 32 bits. */

const BET_OPTS_MAX = 8;
const BET_POOL_MAX = 100000000;
const BET_QUESTION_MAX = 140;
const BET_OPTION_MAX = 60;
const BET_DETAILS_MAX = 500;

/**
 * Vérifie et nettoie la question et les réponses d'un nouveau pari. Les réponses vides sont ignorées, les doublons
 * refusés (sans tenir compte des majuscules). Renvoie [erreur ou null, question, réponses].
 */
function bet_clean(string $question, array $options): array
{
    $q = trim(preg_replace('/\s+/u', ' ', $question));
    $opts = [];
    foreach ($options as $o) {
        $o = is_string($o) ? trim(preg_replace('/\s+/u', ' ', $o)) : '';
        if ($o !== '') $opts[] = $o;
    }
    if (mb_strlen($q) < 3) return ['Écris la question du pari.', $q, $opts];
    if (mb_strlen($q) > BET_QUESTION_MAX) return ['La question est trop longue (' . BET_QUESTION_MAX . ' caractères au plus).', $q, $opts];
    if (count($opts) < 2) return ['Il faut au moins deux réponses possibles.', $q, $opts];
    if (count($opts) > BET_OPTS_MAX) return ['Pas plus de ' . BET_OPTS_MAX . ' réponses.', $q, $opts];
    $seen = [];
    foreach ($opts as $o) {
        if (mb_strlen($o) > BET_OPTION_MAX) return ['« ' . mb_substr($o, 0, 20) . '… » est trop long (' . BET_OPTION_MAX . ' caractères au plus par réponse).', $q, $opts];
        $k = mb_strtolower($o);
        if (isset($seen[$k])) return ['La réponse « ' . $o . ' » est en double.', $q, $opts];
        $seen[$k] = true;
    }
    return [null, $q, $opts];
}

/** Total misé sur chaque réponse. $stakes : lignes ['opt' => n° de réponse, 'amount' => mise]. */
function bet_pools(array $stakes, int $nOpts): array
{
    $pools = array_fill(0, $nOpts, 0);
    foreach ($stakes as $s) if (isset($pools[(int) $s['opt']])) $pools[(int) $s['opt']] += (int) $s['amount'];
    return $pools;
}

/** Cote de chaque réponse (pot ÷ mises sur la réponse), null tant que personne ne l'a jouée. */
function bet_odds(array $pools): array
{
    $total = array_sum($pools);
    return array_map(function ($p) use ($total) { return $p > 0 ? $total / $p : null; }, $pools);
}
/** « ×2,35 », ou « — » sans cote. */
function fmt_odds(?float $o): string { return $o === null ? '—' : '×' . number_format(floor($o * 100 + 1e-9) / 100, 2, ',', "\u{202F}"); }

/**
 * Ce que toucherait une mise de $stake sur la réponse $opt si elle gagnait, une fois la mise ajoutée au pot,
 * et personne d'autre ne misant d'ici là.
 */
function bet_preview(array $pools, int $opt, int $stake): int
{
    if ($stake < 1 || !isset($pools[$opt])) return 0;
    $total = array_sum($pools) + $stake;
    return (int) floor($stake / ($pools[$opt] + $stake) * $total + 1e-6);
}

/**
 * Partage du pot quand la réponse $winner gagne : une somme par ligne de $stakes (mêmes clés), qui fait exactement
 * le pot. Chaque gagnant reçoit sa part arrondie à l'unité inférieure, puis les jetons restants vont un par un aux
 * plus grosses décimales (à égalité : la mise la plus ancienne). Si personne n'a joué la bonne réponse, tout le monde
 * est remboursé.
 */
function bet_payouts(array $stakes, int $winner): array
{
    $total = 0; $win = 0;
    foreach ($stakes as $s) { $total += (int) $s['amount']; if ((int) $s['opt'] === $winner) $win += (int) $s['amount']; }
    $out = [];
    if ($win === 0) {
        foreach ($stakes as $k => $s) $out[$k] = (int) $s['amount'];
        return $out;
    }
    $frac = [];
    $given = 0;
    foreach ($stakes as $k => $s) {
        if ((int) $s['opt'] !== $winner) { $out[$k] = 0; continue; }
        $share = (int) $s['amount'] / $win * $total;
        $out[$k] = (int) floor($share + 1e-6);
        $frac[$k] = $share - $out[$k];
        $given += $out[$k];
    }
    $keys = array_keys($frac);
    $pos = array_flip($keys); // le usort de PHP 7.4 n'est pas stable : l'ordre d'arrivée départage
    usort($keys, function ($a, $b) use ($frac, $pos) { return $frac[$b] <=> $frac[$a] ?: $pos[$a] <=> $pos[$b]; });
    for ($i = 0, $left = $total - $given; $left > 0; $i++, $left--) $out[$keys[$i % count($keys)]]++;
    return $out;
}

/**
 * Où en est un pari : open (on peut miser), closed (mises fermées, résultat attendu), won (réglé), void (annulé,
 * remboursé) ou dust (effacé par « Bite the dust », mises perdues). $closesAt : fin des mises (Y-m-d H:i:s) ou null.
 */
function bet_state(string $status, ?string $closesAt, int $now): string
{
    if ($status === 'open' && $closesAt !== null && strtotime($closesAt) <= $now) return 'closed';
    return $status;
}
