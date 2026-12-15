<?php
// Tests des règles du casino, sans base de données : php tests/casino.php
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) { throw new ErrorException($msg, 0, $no, $file, $line); });
require __DIR__ . '/../app/casino_rules.php';
require __DIR__ . '/../app/casino_shop.php';
require __DIR__ . '/../app/casino_ach.php';
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function fmt_chips(int $n): string { return number_format($n, 0, ',', "\u{202F}"); } // comme dans casino.php

$fails = 0;
function check(string $name, bool $ok, $info = ''): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  RATÉ ') . $name . ($ok ? '' : '   ' . json_encode($info, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) $fails++;
}
function cards(string $s): array { return preg_split('/\s+/', trim($s)); }
function score(string $s): int { return poker_best(cards($s))['score']; }
/** Sabot ou paquet dont les cartes sortent dans l'ordre donné (elles sont tirées par la fin). */
function drawn(string $s): array { return array_reverse(cards($s)); }

echo "Mains de poker\n";
check('quinte flush royale', poker_best(cards('Ah Kh Qh Jh Th 2c 3d'))['name'] === 'Quinte flush royale');
check('la quinte flush bat le carré', score('9s 8s 7s 6s 5s') > score('As Ah Ad Ac Ks'));
check('le carré bat le full', score('2s 2h 2d 2c 3s') > score('As Ah Ad Kc Ks'));
check('full aux as bat full aux rois', score('As Ah Ad Kc Ks') > score('Ks Kh Kd Ac As'));
check('la couleur bat la suite', score('2h 5h 7h 9h Jh') > score('Ts 9h 8d 7c 6s'));
check('la suite à l\'as (roue) est la plus petite', score('As 2h 3d 4c 5s') < score('2s 3h 4d 5c 6s') && poker_best(cards('As 2h 3d 4c 5s'))['name'] === 'Suite');
check('A-K-Q-J-10 est une suite', poker_best(cards('As Kh Qd Jc Ts'))['name'] === 'Suite');
check('Q-K-A-2-3 n\'est pas une suite', poker_best(cards('Qs Kh Ad 2c 3s'))['name'] === 'Carte haute');
check('double paire : le kicker départage', score('Ks Kh 4d 4c As') > score('Kd Kc 4h 4s Qs'));
check('paire : les kickers départagent', score('8s 8h Ad 7c 5s') > score('8d 8c Ah 7s 4s'));
check('carte haute : la 5e carte compte', score('As Jh 9d 6c 4s') > score('Ad Jc 9h 6s 3s'));
check('même main = même score', score('As Kh 9d 6c 4s') === score('Ad Kc 9h 6s 4h'));
check('meilleure main sur 7 cartes', poker_best(cards('2c 7d Kh Ks Kd 7h 9s'))['name'] === 'Full');
check('deux paires + brelan sur 7 = full', poker_best(cards('Qs Qh 5d 5c 5h 2s 3d'))['name'] === 'Full');
check('trois paires : garde les deux meilleures', score('As Ah Kd Kc 2h 2s 9d') === score('As Ah Kd Kc 9d'));

echo "Roulette\n";
check('plein gagnant x36', roulette_return('n17', 17) === 36 && roulette_return('n17', 18) === 0);
check('le zéro se joue en plein', roulette_return('n0', 0) === 36);
check('le zéro fait perdre les chances simples', roulette_return('red', 0) === 0 && roulette_return('black', 0) === 0 && roulette_return('even', 0) === 0 && roulette_return('low', 0) === 0);
check('couleurs', roulette_color(1) === 'red' && roulette_color(2) === 'black' && roulette_color(0) === 'green' && roulette_color(36) === 'red');
check('douzaines', roulette_return('d1', 12) === 3 && roulette_return('d2', 13) === 3 && roulette_return('d3', 36) === 3 && roulette_return('d1', 13) === 0);
check('colonnes', roulette_return('c1', 34) === 3 && roulette_return('c2', 35) === 3 && roulette_return('c3', 36) === 3 && roulette_return('c1', 36) === 0);
check('mises inconnues refusées', roulette_return('n37', 1) === null && roulette_return('n00', 0) === null && roulette_return('x', 1) === null && roulette_return('d4', 1) === null);
$ok = true;
foreach (array_merge(array_map(function ($n) { return "n$n"; }, range(0, 36)), ['d1', 'd2', 'd3', 'c1', 'c2', 'c3', 'red', 'black', 'even', 'odd', 'low', 'high']) as $b) {
    $sum = 0;
    for ($n = 0; $n <= 36; $n++) $sum += roulette_return($b, $n);
    if ($sum !== 36) { $ok = false; check("espérance de $b", false, $sum); }
}
check('chaque mise rend 36/37 en moyenne (avantage de la banque : le zéro)', $ok);
check('la roue contient chaque numéro une fois', count(array_unique(ROULETTE_WHEEL)) === 37 && min(ROULETTE_WHEEL) === 0 && max(ROULETTE_WHEEL) === 36);

echo "Blackjack\n";
check('totaux souples', bj_total(cards('As 6d')) === [17, true] && bj_total(cards('As 6d Th')) === [17, false] && bj_total(cards('As Ad')) === [12, true] && bj_total(cards('As Ad 9c')) === [21, true]);
// ordre de distribution : joueur, croupier, joueur, croupier, puis les cartes tirées
$s = bj_deal(10, drawn('As 9c Kd 7h'));
check('blackjack payé 3 contre 2', $s['over'] && $s['paid'] === 25 && $s['hands'][0]['result'] === 'blackjack', $s['hands'][0]);
$s = bj_deal(10, drawn('9s Ac 9d Kh'));
check('blackjack du croupier : perdu tout de suite', $s['over'] && $s['paid'] === 0);
$s = bj_deal(10, drawn('As Ac Kd Kh'));
check('deux blackjacks : égalité', $s['over'] && $s['paid'] === 10);
$s = bj_deal(11, drawn('As 9c Kd 7h'));
check('blackjack sur mise impaire arrondi en dessous', $s['paid'] === 27);
$s = bj_deal(10, drawn('Ts Tc 6d 7h Kc 5s'));
bj_act($s, 'hit');
check('sauter : perdu, le croupier ne tire pas', $s['over'] && $s['paid'] === 0 && count($s['dealer']) === 2 && $s['hands'][0]['result'] === 'bust');
$s = bj_deal(10, drawn('Ts Tc 9d 7h'));
bj_act($s, 'stand');
check('19 contre 17 : gagné', $s['paid'] === 20 && $s['hands'][0]['result'] === 'win');
$s = bj_deal(10, drawn('Ts 6c 8d Th 5s'));
bj_act($s, 'stand');
check('le croupier tire jusqu\'à 17', $s['over'] && bj_total($s['dealer'])[0] === 21 && $s['paid'] === 0);
$s = bj_deal(10, drawn('Ts As 7d 6h 9c'));
bj_act($s, 'stand');
check('le croupier reste sur 17 souple', count($s['dealer']) === 2 && $s['hands'][0]['result'] === 'push' && $s['paid'] === 10);
$s = bj_deal(10, drawn('Ts 6c 8d Th Ks'));
bj_act($s, 'stand');
check('croupier qui saute : gagné', $s['paid'] === 20);
$s = bj_deal(10, drawn('5s Tc 6d 6h Th 9c'));
check('doubler coûte la mise', bj_cost($s, 'double') === 10 && bj_cost($s, 'split') === null);
bj_act($s, 'double');
check('doubler : une carte, mise doublée', $s['over'] && count($s['hands'][0]['cards']) === 3 && $s['hands'][0]['bet'] === 20 && $s['paid'] === 40, $s);
$s = bj_deal(10, drawn('8s Tc 8d 6h 3c Tc 9h'));
check('séparer une paire', bj_cost($s, 'split') === 10);
bj_act($s, 'split');
check('deux mains après séparation', count($s['hands']) === 2 && $s['hands'][0]['cards'] === ['8s', '3c'] && $s['hands'][1]['cards'] === ['8d', 'Tc'], $s['hands']);
check('pas de seconde séparation', bj_cost($s, 'split') === null && bj_cost($s, 'double') === 10);
bj_act($s, 'stand');
check('main suivante', !$s['over'] && $s['at'] === 1);
bj_act($s, 'stand');
// croupier T 6 = 16, tire : il ne reste plus de carte prévue, on vérifie seulement la fin
check('fin des deux mains', $s['over'] && count($s['hands']) === 2);
$s = bj_deal(10, drawn('As 9c Ad 7h Kc Qd Ts'));
bj_act($s, 'split');
check('as séparés : une carte chacun, main finie', $s['over'] && count($s['hands'][0]['cards']) === 2 && count($s['hands'][1]['cards']) === 2);
check('21 après séparation n\'est pas un blackjack', $s['hands'][0]['result'] === 'win' && $s['paid'] === 40, $s['hands']);
check('séparer deux figures différentes', bj_cost(bj_deal(10, drawn('Ks 5c Td 6h')), 'split') === 10);
check('la vue cache la carte du croupier', bj_view(bj_deal(10, drawn('Ts 9c 7d 8h')))['dealer'][1] === null);

echo "Poker : déroulé d'une main\n";
/** Table de test : joueurs [siège => jetons]. */
function table(array $stacks, int $sb = 5, int $bb = 10, float $now = 0, int $seats = POKER_SEATS): array
{
    $t = poker_new($sb, $bb, $seats);
    foreach ($stacks as $i => $c) poker_sit($t, $i, 100 + $i, "J$i", $c, $now);
    $t['next'] = 0;
    return $t;
}
/** Paquet pour poker_deal : cartes fermées par joueur dans l'ordre de distribution, puis le tableau. */
function deck_for(array $holes, string $board): array
{
    $seq = [];
    foreach ([0, 1] as $k) foreach ($holes as $h) $seq[] = cards($h)[$k];
    return array_reverse(array_merge($seq, cards($board)));
}
function chips_total(array $t): int
{
    $n = 0;
    foreach ($t['seats'] as $s) if ($s) $n += $s['stack'];
    if ($t['hand'] && !$t['hand']['over']) $n += array_sum(array_column($t['hand']['p'], 'total'));
    return $n;
}

$t = table([0 => 1000, 1 => 1000]);
poker_deal($t, 1, deck_for(['As Ks', '2c 7d'], '3h 8h Jd 4s 9c'));
check('à deux : le donneur paie la petite blinde et parle le premier', $t['dealer'] === 0 && $t['hand']['sb'] === 0 && $t['hand']['bb'] === 1 && $t['hand']['turn'] === 0);
check('blindes posées', $t['seats'][0]['stack'] === 995 && $t['seats'][1]['stack'] === 990);
check('pas de parole avec une mise à suivre', poker_act($t, 0, 'check', 0, 2) !== null);
check('pas de jeu hors de son tour', poker_act($t, 1, 'call', 0, 2) !== null);
check('relance trop petite refusée', poker_act($t, 0, 'raise', 15, 2) !== null);
check('relance', poker_act($t, 0, 'raise', 30, 2) === null && $t['hand']['bet'] === 30 && $t['hand']['turn'] === 1);
check('sur-relance minimale = 30 + 20', poker_act($t, 1, 'raise', 45, 3) !== null && poker_act($t, 1, 'raise', 50, 3) === null);
check('suivre', poker_act($t, 0, 'call', 0, 4) === null && $t['hand']['street'] === 1 && count($t['hand']['board']) === 3);
check('après le flop, la grosse blinde parle la première à deux', $t['hand']['turn'] === 1);
poker_act($t, 1, 'check', 0, 5);
poker_act($t, 0, 'check', 0, 5);
check('turn', $t['hand']['street'] === 2 && count($t['hand']['board']) === 4);
poker_act($t, 1, 'check', 0, 6);
poker_act($t, 0, 'raise', 100, 6);
poker_act($t, 1, 'fold', 0, 7);
check('couché : l\'autre gagne sans montrer', $t['hand']['over'] && !$t['hand']['result']['reveal'] && $t['seats'][0]['stack'] === 1050 && $t['seats'][1]['stack'] === 950, $t['seats']);
check('pause avant la main suivante', poker_tick($t, 8) === [] && $t['hand']['over']);

echo "Poker : montrer ses cartes\n";
$v = poker_view($t, 101, 8);
check('gagné sans abattage : les cartes du gagnant restent cachées', $v['seats'][0]['cards'] === [null, null] && $v['show'] === 'now', $v['seats'][0]);
check('le couché peut montrer les siennes', poker_view($t, 101, 8)['show'] === 'now' && poker_view($t, 100, 8)['show'] === 'now');
check('montrer ses cartes', poker_show($t, 0, 8) === null && $t['hand']['p'][0]['shown'] && end($t['log']) === 'J0 montre ses cartes : ' . poker_cards_text($t['hand']['p'][0]['cards']) . '.', end($t['log']));
$v = poker_view($t, 101, 8);
check('les autres les voient, avec le nom du jeu', $v['seats'][0]['cards'] === $t['hand']['p'][0]['cards'] && $v['seats'][0]['shown'] && $v['seats'][0]['hand'] !== null, $v['seats'][0]);
check('pas deux fois', poker_show($t, 0, 8) !== null && poker_view($t, 100, 8)['show'] === null);
check('la main suivante attend qu\'on les voie', $t['next'] >= 12);
check('sans cartes dans la main : refusé', (function () { $x = table([0 => 1000, 1 => 1000]); return poker_show($x, 0, 1) !== null; })());
poker_tick($t, max($t['next'], 7 + POKER_PAUSE));
check('main suivante : le bouton tourne', !$t['hand']['over'] && $t['dealer'] === 1 && $t['hand']['n'] === 2);

echo "Poker : emotes\n";
$t = table([0 => 1000, 1 => 1000]);
check('emote inconnue refusée', poker_emote($t, 0, '<script>', 1) !== null);
check('emote', poker_emote($t, 0, 'lol', 1) === null && poker_view($t, 101, 2)['seats'][0]['emote']['e'] === 'lol');
check('pas en rafale', poker_emote($t, 0, 'gg', 1.5) !== null && poker_emote($t, 0, 'gg', 1 + POKER_EMOTE_WAIT) === null);
check('chaque emote a son numéro, pour rejouer la même', poker_view($t, 101, 3)['seats'][0]['emote']['k'] === 2);
check('elle disparaît après quelques secondes', poker_view($t, 101, 3 + POKER_EMOTE_SHOW)['seats'][0]['emote'] === null);
check('place vide : pas d\'emote', poker_emote($t, 3, 'lol', 9) !== null);
poker_leave($t, 0, 10);
poker_sit($t, 0, 200, 'Autre', 1000, 10);
check('l\'emote du joueur parti ne passe pas au suivant', poker_emote($t, 1, 'eyes', 10) === null && ($t['emotes'][0]['t'] = 10) && poker_view($t, 101, 10)['seats'][0]['emote'] === null);

echo "Poker : abattage et pots annexes\n";
$t = table([0 => 100, 1 => 300, 2 => 300]);
// donneur 0 : ordre de distribution 1, 2, 0
poker_deal($t, 1, deck_for(['Ks Kd', '2c 7d', 'As Ad'], '3h 8h Jd 4s 9c'));
check('à trois : blindes après le donneur, le suivant parle', $t['hand']['sb'] === 1 && $t['hand']['bb'] === 2 && $t['hand']['turn'] === 0);
poker_act($t, 0, 'allin', 0, 2);
poker_act($t, 1, 'allin', 0, 2);
poker_act($t, 2, 'call', 0, 2);
$v = poker_view($t, 102, 2);
check('tout le monde à tapis : pas encore de tableau, les jeux sont retournés', !$t['hand']['over'] && $t['hand']['board'] === [] && $v['runout'] && $v['turn'] === null && $v['seats'][0]['cards'] === ['As', 'Ad'] && $v['seats'][1]['cards'] === ['Ks', 'Kd'], $v['seats']);
check('pendant le déroulé, personne ne joue', poker_act($t, 2, 'check', 0, 2) !== null && poker_tick($t, 2 + POKER_RUNOUT - .1) === [] && $t['hand']['board'] === []);
poker_tick($t, 2 + POKER_RUNOUT);
check('puis le flop seul', !$t['hand']['over'] && count($t['hand']['board']) === 3 && poker_view($t, 102, 5)['seats'][0]['hand'] === 'Paire');
poker_tick($t, 2 + 2 * POKER_RUNOUT);
check('puis la turn', !$t['hand']['over'] && count($t['hand']['board']) === 4);
poker_tick($t, 2 + 3 * POKER_RUNOUT);
check('puis la river, et on laisse le temps de la voir', !$t['hand']['over'] && count($t['hand']['board']) === 5);
poker_tick($t, 2 + 4 * POKER_RUNOUT);
check('puis l\'abattage', $t['hand']['over'] && count($t['hand']['board']) === 5 && $t['hand']['result']['reveal'] && !poker_view($t, 102, 20)['runout']);
check('la main suivante attend la pause après le résultat', $t['next'] === 2 + 4 * POKER_RUNOUT + POKER_PAUSE);
check('pot principal au meilleur, pot annexe au deuxième', $t['seats'][0]['stack'] === 300 && $t['seats'][1]['stack'] === 400 && $t['seats'][2]['stack'] === 0, array_column($t['seats'], 'stack'));
check('aucun jeton créé ni perdu', chips_total($t) === 700);
check('deux pots annoncés', count($t['hand']['result']['pots']) === 2 && $t['hand']['result']['pots'][0]['amount'] === 300 && $t['hand']['result']['pots'][1]['amount'] === 400);
$v = poker_view($t, 102, 3);
check('abattage : on voit les cartes des autres', $v['seats'][0]['cards'] === ['As', 'Ad'] && $v['seats'][1]['cards'] === ['Ks', 'Kd'] && $v['seats'][0]['hand'] === 'Paire');
check('abattage : rien à montrer pour ceux qui sont déjà visibles', $v['show'] === null || $v['show'] === 'now');

$t = table([0 => 1000, 1 => 1000, 2 => 1000]);
poker_deal($t, 1, deck_for(['Ks Kd', '2c 7d', 'As Ad'], '3h 8h Jd 4s 9c'));
check('main en cours : choisir de montrer à la fin', poker_show($t, 1, 2) === null && poker_view($t, 101, 2)['show'] === 'on');
check('pendant la main, rien ne se voit', poker_view($t, 100, 2)['seats'][1]['cards'] === [null, null]);
check('un deuxième clic annule', poker_show($t, 1, 2) === null && poker_view($t, 101, 2)['show'] === 'off');
poker_show($t, 1, 2);
poker_act($t, 0, 'call', 0, 2);
poker_act($t, 1, 'fold', 0, 2);
check('couché, toujours caché pendant la main', poker_view($t, 102, 2)['seats'][1]['cards'] === []);
poker_act($t, 2, 'check', 0, 2);
foreach ([1, 2, 3] as $street) { for ($k = 0; $k < 2 && !$t['hand']['over']; $k++) poker_act($t, $t['hand']['turn'], 'check', 0, 3); }
$v = poker_view($t, 100, 4);
check('fin de main : ses cartes sont montrées toutes seules', $t['hand']['over'] && $v['seats'][1]['cards'] === $t['hand']['p'][1]['cards'] && $v['seats'][1]['shown'], $v['seats'][1]);
check('abattage : les cartes déjà visibles ne se montrent pas en plus', $v['show'] === null && empty($t['hand']['p'][0]['shown']));
check('couché, on voit quand même sa combinaison', poker_view($t, 101, 4)['mine'] === 'Paire' && poker_view($t, 101, 4)['seats'][1]['cards'] === ['Ks', 'Kd']);
$t = table([0 => 1000, 1 => 1000, 2 => 1000]);
poker_deal($t, 1, deck_for(['8c 8d', 'Ks Kd', 'As Ad'], '3h 8h Jd 4s 9c'));
poker_act($t, 0, 'call', 0, 2);
poker_act($t, 1, 'fold', 0, 2);
poker_act($t, 2, 'check', 0, 2);
check('couché après le flop : sa combinaison suit le tableau', !$t['hand']['over'] && count($t['hand']['board']) === 3 && poker_view($t, 101, 3)['mine'] === 'Brelan' && poker_view($t, 101, 3)['seats'][1]['cards'] === ['8c', '8d']);

$t = table([0 => 100, 1 => 300, 2 => 300]);
poker_deal($t, 1, deck_for(['Ks Kd', '2c 7d', 'As Ad'], '3h 8h Jd 4s 9c'));
poker_act($t, 0, 'allin', 0, 2);
poker_act($t, 1, 'allin', 0, 2);
poker_act($t, 2, 'call', 0, 2);
check('joueur à zéro jeton : pas de main suivante sans lui', (poker_tick($t, 100) || true) && (poker_tick($t, 100 + POKER_PAUSE) || true) && count($t['hand']['p']) === 2);

$t = table([0 => 500, 1 => 500, 2 => 500]);
poker_deal($t, 1, deck_for(['2c 3d', '2d 3c', 'Kh Qh'], 'As Ks Qs Js Ts'));
poker_act($t, 0, 'call', 0, 2); poker_act($t, 1, 'call', 0, 2); poker_act($t, 2, 'check', 0, 2);
foreach ([1, 2, 0] as $street) { for ($k = 0; $k < 3 && !$t['hand']['over']; $k++) poker_act($t, $t['hand']['turn'], 'check', 0, 3); }
check('quinte royale sur le tableau : partage à trois', $t['hand']['over'] && array_column($t['seats'], 'stack') === [500, 500, 500], array_column($t['seats'], 'stack'));

// Cartes fermées dans l'ordre de distribution : sièges 1, 2, puis 0 (le donneur).
$t = table([0 => 500, 1 => 500, 2 => 500], 5, 10);
poker_deal($t, 1, deck_for(['Ah Kd', 'Ac Kc', '5c 6d'], '2s 7h 9d Js 4c'));
poker_act($t, 0, 'fold', 0, 2); poker_act($t, 1, 'raise', 25, 2); poker_act($t, 2, 'call', 0, 2);
while (!$t['hand']['over']) poker_act($t, $t['hand']['turn'], 'check', 0, 3);
check('même main : pot partagé', array_column($t['seats'], 'stack') === [500, 500, 500] && $t['hand']['result']['won'] === [1 => 25, 2 => 25], [array_column($t['seats'], 'stack'), $t['hand']['result']['won']]);

$t = table([0 => 500, 1 => 500, 2 => 500], 5, 10);
poker_deal($t, 1, deck_for(['5c 6d', 'Ah Kd', 'Ac Kc'], '2s 7h 9d Js 4c'));
poker_act($t, 0, 'raise', 25, 2); poker_act($t, 1, 'fold', 0, 2); poker_act($t, 2, 'call', 0, 2);
while (!$t['hand']['over']) poker_act($t, $t['hand']['turn'], 'check', 0, 3);
check('pot impair (55) : le jeton en trop au premier après le donneur', $t['hand']['result']['won'] === [2 => 28, 0 => 27] && array_column($t['seats'], 'stack') === [502, 495, 503], [array_column($t['seats'], 'stack'), $t['hand']['result']['won']]);

echo "Poker : temps et départs\n";
$t = table([0 => 1000, 1 => 1000, 2 => 1000], 5, 10, 1000);
poker_deal($t, 1000, deck_for(['2c 3d', 'Ah Kd', 'Ac Kc'], '2s 7h 9d Js 4c'));
poker_tick($t, 1000 + POKER_TURN + 1);
check('trop lent avec une mise à suivre : couché', $t['hand']['p'][0]['folded'] && $t['seats'][0]['miss'] === 1 && $t['hand']['turn'] === 1);
poker_act($t, 1, 'call', 0, 1032);
poker_tick($t, 1032 + POKER_TURN + 1);
check('trop lent sans mise à suivre : parle', !$t['hand']['p'][2]['folded'] && $t['hand']['street'] === 1);
$t2 = $t;
$back = poker_leave($t2, 2, 1100);
check('quitter hors de son tour : rend le tapis, la main continue', $back === 990 && $t2['seats'][2] === null && $t2['hand']['over'] && $t2['seats'][1]['stack'] === 1010, [$back, $t2['seats']]);
$t3 = table([0 => 1000, 1 => 1000, 2 => 1000, 3 => 1000]);
poker_deal($t3, 0, deck_for(['2c 3d', 'Ah Kd', 'Ac Kc', '5d 5h'], '2s 7h 9d Js 4c'));
$turn = $t3['hand']['turn'];
$deadline = $t3['hand']['deadline'];
poker_leave($t3, 0, 5);
check('un autre part : le tour et le temps ne changent pas', $t3['hand']['turn'] === $turn && $t3['hand']['deadline'] === $deadline && !$t3['hand']['over']);
check('siège d\'un joueur parti bloqué jusqu\'à la fin de la main', poker_sit($t3, 0, 999, 'X', 100, 6) !== null);
$t = table([0 => 1000, 1 => 1000]);
$t['seats'][0]['miss'] = POKER_MISSES - 1;
poker_deal($t, 0, deck_for(['2c 3d', 'Ah Kd'], '2s 7h 9d Js 4c'));
poker_tick($t, POKER_TURN + 1);
check('temps dépassés d\'affilée : absent', $t['seats'][0]['away'] && $t['hand']['over']);
poker_tick($t, 100);
check('pas de main avec un seul joueur présent', $t['hand']['n'] === 1);
$t['seats'][1]['seen'] = 2000;
$out = poker_tick($t, POKER_GONE + 10);
check('absent depuis longtemps : levé de table avec son tapis', $out === [[100, 995]] && $t['seats'][0] === null, $out);

echo "Poker : parties au hasard\n";
mt_srand(7);
$stuck = 0; $bad = 0; $hands = 0;
for ($game = 0; $game < 60; $game++) {
    $n = mt_rand(2, 6);
    $stacks = [];
    foreach (array_rand(array_flip(range(0, 5)), $n) as $i) $stacks[$i] = mt_rand(1, 40) * 25;
    $t = table($stacks, 5, 10);
    $sum = chips_total($t);
    $now = 0.0;
    for ($h = 0; $h < 15; $h++) {
        $now += POKER_PAUSE + 1;
        poker_tick($t, $now);
        if (!poker_active($t)) break;
        $hands++;
        for ($k = 0; $k < 200 && poker_active($t); $k++) {
            $now += 1;
            $s = $t['hand']['turn'];
            if ($s === null) { $now += POKER_RUNOUT; poker_tick($t, $now); continue; } // tout le monde à tapis : le tableau se déroule
            if (mt_rand(0, 30) === 0) { $now += POKER_TURN + 1; poker_tick($t, $now); continue; }
            $v = poker_view($t, $t['seats'][$s]['u'], $now);
            $c = $v['can'];
            $do = ['fold', 'check', 'call', 'call', 'raise', 'allin'][mt_rand(0, 5)];
            $to = $c && $c['raise'] ? mt_rand($c['min'], $c['max']) : 0;
            if (poker_act($t, $s, $do, $to, $now) !== null && poker_act($t, $s, 'call', 0, $now) !== null && poker_act($t, $s, 'check', 0, $now) !== null) poker_act($t, $s, 'fold', 0, $now);
            foreach ($t['seats'] as $x) if ($x && $x['stack'] < 0) $bad++;
            if (chips_total($t) !== $sum) { $bad++; break 2; }
        }
        if (poker_active($t)) $stuck++;
        foreach ($t['seats'] as $i => $x) if ($x) { $t['seats'][$i]['away'] = false; $t['seats'][$i]['seen'] = $now; }
    }
}
check("$hands mains jouées au hasard : aucune bloquée", $stuck === 0, $stuck);
check('jetons toujours au complet, jamais négatifs', $bad === 0, $bad);

echo "Blackjack à plusieurs\n";
/** Table avec des joueurs assis : [siège => membre]. Les membres s'appellent J1, J2… */
function bjtable(array $who, float $now = 0): array
{
    $t = bjt_new(5, 500);
    foreach ($who as $seat => $u) bjt_sit($t, $seat, $u, "J$u", $now);
    return $t;
}
/** Ce que la table a rendu à chacun, puis vide la file. */
function paid(array &$t): array
{
    $out = [];
    foreach ($t['pay'] as $p) $out[$p['u']] = ($out[$p['u']] ?? 0) + $p['n'];
    $t['pay'] = [];
    return $out;
}
$filler = ' 2c 2d 2h 2s 3c 3d 3h 4c 4d 4h 5c 5d 5h';

$t = bjtable([0 => 1, 2 => 2]);
bjt_bet($t, 0, 10, 0);
check('une mise ouvre les mises', $t['phase'] === 'bet' && $t['deadline'] == BJT_BET);
// ordre : J1, J2, croupier, J1, J2, croupier, puis les cartes tirées
$t['bets'][2] = 20;
bjt_deal($t, 1, drawn('Ts 8s 9h 9d 8h 7c 3s Td Th 6c' . $filler));
check('distribution : J1 commence', $t['phase'] === 'play' && $t['turn'] === 0 && bj_total($t['p'][0]['hands'][0]['cards'])[0] === 19);
$v = bjt_view($t, 2, 1);
check('la carte cachée du croupier ne se voit pas', $v['dealer'] === ['9h', null] && $v['dealerTotal'] === 9 && $v['can'] === null);
check('pas de coup hors de son tour', bjt_act($t, 2, 'hit', 1) !== null);
bjt_act($t, 0, 'stand', 2);
check('J1 reste : à J2', $t['turn'] === 2 && bjt_view($t, 2, 2)['can'] === ['hit' => 0, 'stand' => 0, 'double' => 20, 'split' => 20]);
bjt_act($t, 2, 'split', 3);
check('J2 sépare : deux mains, la première continue', count($t['p'][2]['hands']) === 2 && $t['p'][2]['at'] === 0 && $t['p'][2]['hands'][0]['cards'] === ['8s', '3s'] && $t['p'][2]['hands'][1]['cards'] === ['8h', 'Td']);
bjt_act($t, 2, 'double', 4);
check('J2 double la première main (21)', $t['p'][2]['hands'][0]['bet'] === 40 && $t['p'][2]['at'] === 1 && $t['turn'] === 2);
bjt_act($t, 2, 'stand', 5);
check('le croupier tire et saute', $t['phase'] === 'done' && $t['dealer'] === ['9h', '7c', '6c']);
check('chacun est payé', paid($t) === [1 => 20, 2 => 120]);
check('résultat visible pendant la pause', bjt_view($t, 1, 6)['seats'][2]['net'] === 60 && bjt_view($t, 1, 6)['dealer'] === ['9h', '7c', '6c']);
bjt_tick($t, 5 + BJT_PAUSE);
check('après la pause, sans mise : la table attend', $t['phase'] === 'idle' && $t['p']);

$t = bjtable([1 => 1]);
$t['bets'][1] = 10;
bjt_deal($t, 0, drawn('Ts Ah 9s Kh' . $filler));
check('blackjack du croupier : fini tout de suite', $t['phase'] === 'done' && $t['p'][1]['hands'][0]['result'] === 'lose' && paid($t) === []);

$t = bjtable([1 => 1, 3 => 2]);
$t['bets'] = [1 => 10, 3 => 10];
bjt_deal($t, 0, drawn('As 9s 9h Kh 7s 7c 5d' . $filler));
check('blackjack du joueur : payé 3 contre 2 sans jouer', $t['p'][1]['at'] === 1 && $t['turn'] === 3);
bjt_act($t, 3, 'stand', 1);
check('le croupier tire pour l\'autre joueur', $t['dealer'] === ['9h', '7c', '5d'] && paid($t) === [1 => 25]);

$t = bjtable([0 => 1, 1 => 2]);
$t['bets'] = [0 => 10];
bjt_deal($t, 0, drawn('Ts 9h 8s 7c 9d' . $filler));
check('seul celui qui a misé reçoit des cartes', array_keys($t['p']) === [0]);
bjt_tick($t, BJT_TURN - 1);
check('pas encore trop tard', $t['phase'] === 'play');
bjt_tick($t, BJT_TURN + 1);
check('trop lent : il reste, le croupier saute', $t['phase'] === 'done' && in_array('J1 tarde et reste à 18.', $t['log'], true) && paid($t) === [1 => 20]);

$t = bjtable([0 => 1, 1 => 2]);
$t['shoe'] = drawn('Ts 9h 8s 7c 9d 6h' . str_repeat($filler, 6)); // pas d'as : personne n'a de blackjack, la main reste ouverte
bjt_bet($t, 0, 50, 0);
check('l\'autre n\'a pas misé : on attend', $t['phase'] === 'bet');
bjt_bet($t, 1, 30, 2);
check('tout le monde a misé : on distribue', $t['phase'] === 'play' && array_keys($t['p']) === [0, 1]);
check('pas de mise pendant la main', bjt_bet_error($t, 0, 10) !== null);
check('pas de place prise par un autre pendant la main', bjt_sit($t, 0, 3, 'J3', 3) !== null && bjt_sit($t, 4, 3, 'J3', 3) === null);
bjt_leave($t, $t['turn'], 4);
check('celui qui part laisse la parole', $t['turn'] === 1 || $t['phase'] === 'done');

$t = bjtable([0 => 1, 1 => 2]);
bjt_bet($t, 0, 50, 0);
bjt_leave($t, 0, 1);
check('partir avant la donne rend la mise', paid($t) === [1 => 50] && $t['phase'] === 'idle');
bjt_bet($t, 1, 20, 2);
check('seul à table : distribué tout de suite', $t['n'] === 1);
check('limites de mise', bjt_bet_error(bjtable([0 => 1]), 0, 4) !== null && bjt_bet_error(bjtable([0 => 1]), 0, 501) !== null && bjt_bet_error(bjtable([0 => 1]), 0, 5) === null);
$t = bjtable([0 => 1, 1 => 2]);
bjt_bet($t, 0, 20, 0);
bjt_bet($t, 0, 0, 1);
check('retirer sa mise', !$t['bets'] && $t['phase'] === 'idle');
$t = bjtable([0 => 1, 1 => 2]);
bjt_bet($t, 1, 20, 0);
$t['seats'][1]['seen'] = 0;
$t['deadline'] = 1e9; // les mises restent ouvertes
$t['seats'][0]['seen'] = BJT_GONE;
bjt_tick($t, BJT_GONE + 1);
check('parti sans prévenir : levé de table, mise rendue', $t['seats'][1] === null && paid($t) === [2 => 20] && $t['seats'][0] !== null);

// Au hasard : chaque mise et chaque coup sont pris au joueur, chaque gain lui est rendu ; on vérifie le compte de chacun.
$rounds = 0; $stuck = 0; $wrong = 0;
for ($game = 0; $game < 40; $game++) {
    $who = [];
    foreach ((array) array_rand(array_flip(range(0, BJT_SEATS - 1)), mt_rand(1, BJT_SEATS)) as $i) $who[$i] = $i + 1;
    $t = bjtable($who);
    $now = 0.0;
    for ($r = 0; $r < 25; $r++) {
        $out = []; // jetons sortis de la poche de chacun
        foreach ($who as $seat => $u) if (mt_rand(0, 4)) { $n = mt_rand(1, 100) * 5; $out[$u] = $n; bjt_bet($t, $seat, $n, $now); }
        if ($t['phase'] === 'idle') continue; // personne n'a misé
        $now += BJT_BET + 1;
        bjt_tick($t, $now);
        for ($k = 0; $k < 60 && $t['phase'] === 'play'; $k++) {
            $s = $t['turn'];
            $now += 1;
            if (mt_rand(0, 25) === 0) { $now += BJT_TURN; bjt_tick($t, $now); continue; }
            $can = bjt_view($t, $t['seats'][$s]['u'], $now)['can'];
            $do = array_rand($can);
            $out[$t['seats'][$s]['u']] += $can[$do];
            if (bjt_act($t, $s, $do, $now) !== null) $wrong++;
        }
        $settled = in_array($t['phase'], ['done', 'idle'], true) && $t['p'];
        foreach ($t['p'] as $x) foreach ($x['hands'] as $h) if (!isset($h['result'])) $settled = false;
        if (!$settled) { $stuck++; break; }
        $rounds++;
        $back = paid($t);
        foreach ($t['p'] as $x) {
            $natural = count($x['hands']) === 1 && bj_natural($x['hands'][0]['cards']);
            $expect = 0;
            foreach ($x['hands'] as $h) $expect += bj_outcome($h, $natural, $t['dealer'])[1];
            if (array_sum(array_column($x['hands'], 'bet')) !== $out[$x['u']] || ($back[$x['u']] ?? 0) !== $expect) $wrong++;
        }
        if (bj_total($t['dealer'])[0] < 17 && array_filter($t['p'], function ($x) { return bj_total($x['hands'][0]['cards'])[0] <= 21 && !(count($x['hands']) === 1 && bj_natural($x['hands'][0]['cards'])); }) && !bj_natural($t['dealer'])) $wrong++;
        $now += BJT_PAUSE;
        bjt_tick($t, $now);
        foreach ($t['seats'] as $i => $x) if ($x) $t['seats'][$i]['seen'] = $now;
    }
}
check("$rounds mains à plusieurs au hasard : aucune bloquée", $stuck === 0, $stuck);
check('mises, coups et gains au jeton près', $wrong === 0, $wrong);

echo "Boutique\n";
$ids = [];
foreach (SHOP as $slot => [, $items]) foreach ($items as $id => $it) { $ids[] = $id; if (count($it) !== 4 || $it[1] < 1 || strlen($id) > 30) check("objet bien décrit : $id", false, $it); }
check('chaque objet a un nom unique', count($ids) === count(array_unique($ids)));
check('retrouver un objet', shop_item('titre-requin') === ['titre', 'Requin', 4000, 'Tu sens le sang dans l\'eau.', 'Requin'] && shop_item('nimporte') === null);
check('le pack débloque des emotes qui n\'écrasent pas les autres', !array_intersect_key(POKER_EMOTES, POKER_EMOTES_PACK) && count(POKER_EMOTES_PACK) === 6);
check('nom affiché sans danger', shop_name('<b>x</b>', ['color' => 'or', 'title' => 'Requin']) === '<span class="nc-or">&lt;b&gt;x&lt;/b&gt;</span> <span class="mtitle">Requin</span>');

echo "Screamers\n";
foreach (SCREAMERS as $k => $sc) if (count($sc) !== 4 || $sc[1] < 1) check("screamer complet : $k", false, $sc);
$t = poker_new(5, 10);
check('une table neuve en prend un', scream_error($t, 'sleepy_leo', 100.0) === null && poker_view($t, 1, 100.0)['scream'] === null);
check('screamer inconnu', scream_error($t, 'nope', 100.0) !== null);
scream_add($t, 'sleepy_leo', 'Bran', 100.0);
$v = poker_view($t, 1, 102.0)['scream'];
check('la table le montre', $v['k'] === 'sleepy_leo' && $v['by'] === 'Bran' && $v['age'] == 2 && $v['wait'] === SCREAM_TABLE_WAIT - 2, $v);
check('la table souffle', scream_error($t, 'sleepy_leo', 110.0 + SCREAM_TABLE_WAIT - 20) === 'La table vient d\'en prendre un : encore 10 s.', scream_error($t, 'sleepy_leo', 110.0 + SCREAM_TABLE_WAIT - 20));
check('puis repart', scream_error($t, 'sleepy_leo', 100.0 + SCREAM_TABLE_WAIT) === null);
scream_add($t, 'sleepy_leo', 'Arya', 300.0);
check('chaque screamer a son numéro', poker_view($t, 1, 300.0)['scream']['id'] !== $v['id']);
$b = bjt_new(5, 250);
scream_add($b, 'sleepy_leo', 'Bran', 10.0);
check('aussi au blackjack', bjt_view($b, 1, 11.0)['scream']['by'] === 'Bran');
check('délais lisibles', scream_wait_text(35) === '35 s' && scream_wait_text(245) === '4 min 05 s');

echo "Tables des rooms : une place de plus\n";
$t7 = poker_new(5, 10, 7);
check('7 sièges au poker', count($t7['seats']) === 7 && poker_sit($t7, 6, 1, 'A', 1000, 0.0) === null && poker_sit($t7, 7, 2, 'B', 1000, 0.0) !== null);
check('ordre autour d\'une table à 7', poker_order(5, [0, 3, 6]) === [6, 0, 3] && poker_order(6, [0, 3, 6]) === [0, 3, 6] && poker_order(2, [6, 0, 3]) === [3, 6, 0]);
$t = table([0 => 1000, 3 => 1000, 6 => 1000], 5, 10, 0, 7);
poker_deal($t, 1, deck_for(['As Ks', '2c 7d', '9h 9d'], '3h 8h Jd 4s 9c'));
check('une main à 7 sièges : donneur, blindes, parole', $t['dealer'] === 0 && $t['hand']['sb'] === 3 && $t['hand']['bb'] === 6 && $t['hand']['turn'] === 0, $t['hand']);
$before = chips_total($t);
poker_act($t, 0, 'fold', 0, 2);
poker_act($t, 3, 'fold', 0, 3);
check('le siège 6 gagne les blindes', $t['hand']['over'] && $t['seats'][6]['stack'] === 1005 && chips_total($t) === $before);
$b6 = bjt_new(5, 250, 6);
check('6 places au blackjack', count($b6['seats']) === 6 && bjt_sit($b6, 5, 1, 'A', 0.0) === null && bjt_sit($b6, 6, 2, 'B', 0.0) !== null);
check('les autres tables gardent leurs places', count(poker_new(5, 10)['seats']) === POKER_SEATS && count(bjt_new(5, 250)['seats']) === BJT_SEATS);
require_once __DIR__ . '/../app/casino_rooms.php';
check('une place de plus dans les rooms', table_seats('poker', 3) === POKER_SEATS + 1 && table_seats('blackjack', 1) === BJT_SEATS + 1 && table_seats('poker', 2) === POKER_SEATS + 1 && table_seats('blackjack', 4) === BJT_SEATS + 1 && table_seats('poker', 9) === POKER_SEATS && table_seats('blackjack', 9) === BJT_SEATS);
check('rooms par palier de mises', room_of('poker', 1)['key'] === 'petites' && room_of('poker', 3)['key'] === 'petites' && room_of('blackjack', 3)['key'] === 'petites' && room_of('roulette', 1)['key'] === 'petites' && room_of('mur', 1)['key'] === 'petites'
    && room_of('poker', 2)['key'] === 'grosses' && room_of('poker', 4)['key'] === 'grosses' && room_of('blackjack', 4)['key'] === 'grosses' && room_of('roulette', 2)['key'] === 'grosses' && room_of('mur', 2)['key'] === 'grosses' && room_of('poker', 9) === null);
$ids = [];
foreach (CASINO_ROOMS as $r) foreach (['poker', 'blackjack', 'roulette', 'mur'] as $g) foreach ($r[$g] as $id) $ids[] = "$g $id";
check('chaque table dans une seule room', count($ids) === count(array_unique($ids)) && count($ids) === 12);
$rt = ['poker' => [['sb' => 25, 'bb' => 50, 'players' => ['A']], ['sb' => 5, 'bb' => 10, 'players' => ['B', 'A']]], 'blackjack' => [['min' => 5, 'max' => 250, 'players' => []]], 'roulette' => [['min' => 1, 'max' => 500, 'players' => ['C']]], 'mur' => []];
check('bornes d\'une room', room_range_text($rt) === 'Blindes 5/10 à 25/50 · mises de 1 à 500 jetons', room_range_text($rt));
check('joueurs d\'une room, sans doublon', room_players($rt) === ['A', 'B', 'C']);
check('trois croupiers au choix, chacun avec son dessin', array_keys(CASINO_DEALERS) === ['dreamybull', 'bibi', 'octavor']
    && !array_filter(CASINO_DEALERS, function ($d) { return !is_file(__DIR__ . '/../public/assets/croupiers/' . $d['image'] . '.svg'); }));

echo "Roulette à plusieurs\n";
$r = rlt_new(1, 500);
check('table au repos', $r['phase'] === 'idle' && rlt_view($r, 1, 0.0)['n'] === null);
check('mise refusée hors des bornes', is_string(rlt_check($r, ['red' => 600])) && is_string(rlt_check($r, ['nope' => 5])) && is_string(rlt_check($r, ['red' => -1])));
[$b1, $tot1] = rlt_check($r, ['red' => 10, 'n7' => 5, 'black' => 0]);
check('mise nettoyée', $b1 === ['red' => 10, 'n7' => 5] && $tot1 === 15);
rlt_bet($r, 1, 'Alice', $b1, $tot1, 100.0);
check('la première mise ouvre le tour', $r['phase'] === 'bet' && $r['deadline'] === 100.0 + RLT_BET);
rlt_bet($r, 2, 'Bran', ['black' => 20], 20, 105.0);
check('le chrono ne repart pas', $r['deadline'] === 100.0 + RLT_BET);
$v = rlt_view($r, 1, 106.0);
check('chacun voit ses mises et la table', (array) $v['mine'] === ['red' => 10, 'n7' => 5] && $v['mineTotal'] === 15 && count($v['players']) === 2 && $v['n'] === null && $v['left'] == RLT_BET - 6);
rlt_tick($r, 100.0 + RLT_BET, 7);
check('rien ne va plus : la bille part', $r['phase'] === 'spin' && rlt_view($r, 1, 100.0 + RLT_BET)['n'] === 7 && !$r['pay']);
check('plus de mise pendant que ça tourne', is_string(rlt_check($r, ['red' => 5])));
rlt_tick($r, 100.0 + RLT_BET + RLT_SPIN, 7);
$pays = array_column($r['pay'], 'n', 'u');
check('7 rouge : plein et rouge payés, noir perdu', $r['phase'] === 'done' && $pays === [1 => 10 * 2 + 5 * 36] && $r['res'][2]['win'] === 0 && $r['hist'] === [7]);
$v = rlt_view($r, 1, 100.0 + RLT_BET + RLT_SPIN + 1);
check('les résultats se voient', $v['res'] === ['name' => 'Alice', 'bet' => 15, 'win' => 200] && count($v['players']) === 2 && $v['players'][1]['win'] === 0 && (array) $v['last'] === ['red' => 10, 'n7' => 5]);
rlt_tick($r, 100.0 + RLT_BET + RLT_SPIN + RLT_PAUSE, 7);
check('puis la table attend la prochaine mise', $r['phase'] === 'idle' && !$r['bets']);
rlt_bet($r, 2, 'Bran', ['odd' => 5], 5, 200.0);
rlt_bet($r, 2, 'Bran', [], 0, 201.0);
check('retirer sa seule mise referme le tour', $r['phase'] === 'idle' && !$r['bets']);
$r2 = rlt_new(1, 500);
rlt_seen($r2, 3, 'Arya', 0.0);
check('présents : ceux qui regardent', rlt_players($r2, 10.0) === ['Arya'] && rlt_players($r2, 10.0 + RLT_HERE) === []);

echo "Succès\n";
$known = true;
foreach (ACH_STEPS as $steps) foreach ($steps as $k) $known = $known && isset(ACHIEVEMENTS[$k]);
foreach (ACH_WEALTH as $k) $known = $known && isset(ACHIEVEMENTS[$k]);
foreach (ACHIEVEMENTS as [$g]) $known = $known && isset(ACH_GROUPS[$g]);
check('catalogue : paliers et rayons connus', $known);
check('chaque succès rapporte des jetons', array_keys(ACH_CHIPS) == array_keys(ACHIEVEMENTS) && min(ACH_CHIPS) > 0);
check('clés courtes (colonne de 20)', max(array_map('strlen', array_keys(ACHIEVEMENTS))) <= 20);
check('palier passé', ach_steps('ruine', 2, 3) === ['ruine-3'] && ach_steps('ruine', 0, 1) === ['ruine'] && ach_steps('blackjack', 9, 10) === ['bj-dix']);
check('palier pas encore atteint ou déjà passé', ach_steps('ruine', 3, 4) === [] && ach_steps('blackjack', 1, 2) === []);
check('progression', ach_goal('ruine-3') === ['ruine', 3] && ach_goal('ruine') === null && ach_goal('riche-20k') === ['solde', 20000] && ach_goal('don') === null);
check('fortune', ach_wealth(4999) === [] && ach_wealth(25000) === ['riche-5k', 'riche-20k']);

$s = bj_deal(10, drawn('As 9c Kd 7h'));
check('blackjack servi : compté', $s['over'] && ach_bj($s['hands']) === ['keys' => [], 'count' => ['blackjack' => 1]], ach_bj($s['hands']));
$h = function (string $c, string $res, bool $doubled = false) { return ['cards' => cards($c), 'bet' => 10, 'doubled' => $doubled, 'result' => $res]; };
check('sauté à 22 pile', ach_bj([$h('Kd 5c 7h', 'bust')])['keys'] === ['bj-22'] && ach_bj([$h('Kd 5c 8h', 'bust')])['keys'] === []);
check('cinq cartes gagnantes', ach_bj([$h('2c 3d 4h 2s 5c', 'win')])['keys'] === ['bj-cinq'] && ach_bj([$h('2c 3d 4h 2s 5c', 'lose')])['keys'] === []);
check('double gagné', ach_bj([$h('5c 6d Th', 'win', true)])['keys'] === ['bj-double'] && ach_bj([$h('5c 6d 2h', 'lose', true)])['keys'] === []);
check('séparation : les deux mains gagnées', ach_bj([$h('8c Th', 'win'), $h('8d 9s', 'win')])['keys'] === ['bj-split'] && ach_bj([$h('8c Th', 'win'), $h('8d 7s', 'lose')])['keys'] === []);

check('roulette : plein', ach_roulette(['n7' => 5, 'red' => 10], 7, 200) === ['keys' => [], 'count' => ['plein' => 1]]);
check('roulette : zéro en plein et jackpot', ach_roulette(['n0' => 200], 0, 7200) === ['keys' => ['rl-zero', 'rl-gros'], 'count' => ['plein' => 1]]);
check('roulette : rien de spécial', ach_roulette(['red' => 10, 'n8' => 5], 7, 20) === ['keys' => [], 'count' => []]);

/** Joue la main jusqu'à l'abattage en suivant puis en parlant. */
function showdown(array &$t): void
{
    for ($k = 0; $k < 20 && !$t['hand']['over']; $k++) {
        $s = $t['hand']['turn'];
        poker_act($t, $s, $t['hand']['bet'] > $t['hand']['p'][$s]['bet'] ? 'call' : 'check', 0, 3);
    }
}
/** Le joueur qui a cette carte. */
function holder(array $t, string $card): int { foreach ($t['hand']['p'] as $p) if (in_array($card, $p['cards'], true)) return $p['u']; return 0; }

$t = table([0 => 100, 1 => 300, 2 => 300]);
poker_deal($t, 1, deck_for(['Ks Kd', '2c 7d', 'As Ad'], '3h 8h Jd 4s 9c'));
poker_act($t, 0, 'allin', 0, 2); poker_act($t, 1, 'allin', 0, 2); poker_act($t, 2, 'call', 0, 2);
poker_tick($t, 100);
$a = ach_poker($t['hand']);
check('poker : pots gagnés à tapis', $a[holder($t, 'As')] === ['keys' => ['pk-tapis'], 'count' => ['pot' => 1]] && $a[holder($t, 'Ks')]['count'] === ['pot' => 1] && !isset($a[holder($t, '2c')]), $a);

$t = table([0 => 1000, 1 => 1000]);
poker_deal($t, 1, deck_for(['9h Th', '2c 7d'], 'Jh Qh Kh 4s 2d'));
showdown($t);
$a = ach_poker($t['hand']);
check('poker : quinte flush', in_array('pk-quinte', $a[holder($t, '9h')]['keys'], true) && !in_array('pk-royale', $a[holder($t, '9h')]['keys'], true), $a);

$t = table([0 => 1000, 1 => 1000]);
poker_deal($t, 1, deck_for(['Ah Th', '2c 7d'], 'Jh Qh Kh 4s 2d'));
showdown($t);
$a = ach_poker($t['hand']);
check('poker : quinte flush royale', array_values(array_intersect(['pk-quinte', 'pk-royale'], $a[holder($t, 'Ah')]['keys'])) === ['pk-quinte', 'pk-royale'], $a);

$t = table([0 => 1000, 1 => 1000]);
poker_deal($t, 1, deck_for(['8d 8s', 'Kc Kd'], 'Ks Kh 8c 3d 9s'));
showdown($t);
$a = ach_poker($t['hand']);
check('poker : carré, et bad beat pour le full', in_array('pk-carre', $a[holder($t, 'Kc')]['keys'], true) && $a[holder($t, '8d')]['keys'] === ['pk-badbeat'], $a);

$t = table([0 => 500, 1 => 500, 2 => 500]);
poker_deal($t, 1, deck_for(['2c 3d', '2d 3c', 'Kh Qh'], 'As Ks Qs Js Ts'));
showdown($t);
check('poker : la quinte royale du tableau ne compte pour personne', $t['hand']['over'] && ach_poker($t['hand']) === [], ach_poker($t['hand']));

$t = table([0 => 1000, 1 => 1000]);
poker_deal($t, 1, deck_for(['2c 7d', 'Ah Kd'], '3h 8h Jd 4s 9c'));
poker_act($t, $t['hand']['turn'], 'call', 0, 2);
poker_act($t, $t['hand']['turn'], 'check', 0, 2); // flop
$bluffer = holder($t, '2c');
$seat = null;
foreach ($t['hand']['p'] as $i => $p) if ($p['u'] === $bluffer) $seat = $i;
if ($t['hand']['turn'] !== $seat) poker_act($t, $t['hand']['turn'], 'check', 0, 3);
poker_act($t, $seat, 'raise', 50, 3);
poker_act($t, $t['hand']['turn'], 'fold', 0, 3);
$a = ach_poker($t['hand']);
check('poker : coup de bluff avec une carte haute', $t['hand']['over'] && !$t['hand']['result']['reveal'] && $a[$bluffer] === ['keys' => ['pk-bluff'], 'count' => ['pot' => 1]], $a);

echo "Le Mur\n";
check('le Mur tombe d\'entrée quand le tirage est bas', mur_point(0.0) === 100 && mur_point(0.02) === 100);
check('×2 tiré une fois sur deux, moins l\'avantage', mur_point(0.516) === 200 && mur_point(0.5) === 194);
check('pas plus haut que le plafond', mur_point(0.9999999999) === MUR_TOP);
check('×2 vers 7,7 s, et le temps d\'une hauteur la redonne', mur_at(mur_time(200)) === 200 && abs(mur_time(200) - 7.70) < 0.01 && mur_at(0) === 100);
// Sur un grand nombre de tirages réguliers, on récupère environ 97 % de sa mise, quelle que soit la hauteur visée.
foreach ([150, 200, 500, 1000] as $aim) {
    $back = 0;
    for ($i = 0; $i < 100000; $i++) if (mur_point(($i + 0.5) / 100000) >= $aim) $back += $aim;
    check("en visant " . mur_fmt($aim) . ", la maison garde ~3 %", abs($back / 100000 / 100 - 0.97) < 0.01, $back / 100000 / 100);
}
$m = mur_new(1, 500);
check('mise hors des bornes refusée', mur_bet_error($m, 600, 0) !== null && mur_bet_error($m, 10, 100) !== null && mur_bet_error($m, 10, 0) === null && mur_bet_error($m, 10, 250) === null);
mur_bet($m, 1, 'Alice', 100, 0, 100.0);
mur_bet($m, 2, 'Bran', 50, 150, 101.0);
mur_bet($m, 3, 'Arya', 20, 400, 102.0);
check('la première mise ouvre le décompte', $m['phase'] === 'bet' && $m['deadline'] === 100.0 + MUR_BET);
mur_tick($m, 105.0);
check('encore des mises avant le départ', $m['phase'] === 'bet' && mur_bet_error($m, 10, 0) === null);
mur_tick($m, 100.0 + MUR_BET, 0.516); // le Mur tombera à ×2,00
$s = 100.0 + MUR_BET;
check('départ : la hauteur de la chute reste secrète', $m['phase'] === 'climb' && $m['x'] === 200 && mur_view($m, 1, $s + 1)['x'] === null && $m['round'] === 1);
check('plus de mise pendant la montée', mur_bet_error($m, 10, 0) !== null);
mur_tick($m, $s + mur_time(140));
check('pas encore d\'encaissement automatique à ×1,40', $m['bets'][2]['out'] === null);
mur_tick($m, $s + mur_time(160));
check('Bran descend tout seul à ×1,50 pile, même vu plus tard', $m['bets'][2]['out'] === 150 && $m['bets'][2]['win'] === 75 && $m['pay'] === [['u' => 2, 'n' => 75, 'note' => 'descendu à ×1,50']]);
$m['pay'] = [];
check('on ne descend pas deux fois', mur_cashout($m, 2, $s + mur_time(170)) !== null);
check('sans mise, rien à encaisser', mur_cashout($m, 9, $s + mur_time(170)) !== null);
$err = mur_cashout($m, 1, $s + mur_time(180) + 0.001);
check('Alice descend à la main à ×1,80', $err === null && $m['bets'][1]['out'] === 180 && $m['pay'][0]['n'] === 180, [$err, $m['bets'][1]]);
$m['pay'] = [];
mur_tick($m, $s + mur_time(200) + 0.05);
check('le Mur tombe à ×2,00 : Arya, accrochée pour ×4, perd', $m['phase'] === 'fall' && $m['res'][3]['out'] === null && $m['res'][3]['win'] === 0 && !$m['pay'] && $m['hist'] === [200]);
check('la chute se voit, avec les résultats', mur_view($m, 3, $s + 21)['x'] === 200 && mur_view($m, 3, $s + 21)['mine']['out'] === null && count(mur_view($m, 1, $s + 21)['players']) === 3);
check('trop tard pour descendre', mur_cashout($m, 3, $s + 21) !== null);
check('même mise retenue, avec la hauteur automatique', $m['last'][2] === ['bet' => 50, 'auto' => 150]);
mur_tick($m, $s + mur_time(200) + 0.05 + MUR_PAUSE);
check('après la pause, la table attend une mise', $m['phase'] === 'idle' && !$m['bets']);
// Encaissement automatique à la hauteur exacte de la chute : gagné. Et un Mur qui tombe d'entrée.
$m = mur_new(1, 500);
mur_bet($m, 1, 'Alice', 10, 200, 0.0);
mur_tick($m, (float) MUR_BET, 0.516);
mur_tick($m, MUR_BET + 30.0);
check('descendre pile à la hauteur de la chute, c\'est gagné', $m['phase'] === 'fall' && $m['res'][1]['out'] === 200 && $m['pay'][0]['n'] === 20);
$m = mur_new(1, 500);
mur_bet($m, 1, 'Alice', 10, 101, 0.0);
mur_tick($m, (float) MUR_BET, 0.0);
check('le Mur qui tombe d\'entrée emporte tout le monde', $m['phase'] === 'fall' && $m['x'] === 100 && $m['res'][1]['out'] === null && !$m['pay']);
check('pas de mise pendant la pause', mur_bet_error($m, 10, 0) !== null);
check('succès du Mur', ach_mur(1000, 2000, 10, 100)['keys'] === ['mur-10'] && ach_mur(null, 1500, 10, 0)['keys'] === ['mur-chute'] && ach_mur(10000, 10000, 500, 50000)['keys'] === ['mur-10', 'mur-100', 'mur-gros'] && ach_mur(150, 900, 10, 15)['keys'] === []);

echo "Chat des tables\n";
check('espaces resserrés', table_chat_clean("  Salut \n\t  toi  ") === 'Salut toi');
check('message vide', table_chat_clean(" \n ") === '');
check('coupé à la longueur permise', mb_strlen(table_chat_clean(str_repeat('é', 500))) === TABLE_CHAT_LEN);

echo "Roue du jour\n";
check('de 50 à 500 jetons', min(WHEEL) === 50 && max(WHEEL) === 500);
$seen = [];
for ($i = 0; $i < 2000; $i++) $seen[wheel_pick()] = true;
check('toutes les cases peuvent sortir', count($seen) === count(WHEEL) && min(array_keys($seen)) === 0 && max(array_keys($seen)) === count(WHEEL) - 1);

echo "Aides de la banque\n";
check('cashback : rien sans perte', cashback_amount(0) === 0 && cashback_amount(-500) === 0);
check('cashback : 15 % arrondi en dessous', cashback_amount(1000) === 150 && cashback_amount(99) === 14);
check('cashback : plafonné', cashback_amount(1000000) === CASHBACK_MAX && cashback_amount(PHP_INT_MAX) === CASHBACK_MAX);
check('cashback : poker et paris exclus', !in_array('poker', CASHBACK_GAMES, true) && !in_array('pari', CASHBACK_GAMES, true));
check('coup de pouce : remonte à 500', pouce_gain(0) === POUCE_TO && pouce_gain(99) === POUCE_TO - 99);
check('coup de pouce : pas au-delà du seuil', pouce_gain(POUCE_BELOW) === null && pouce_gain(50, 60) === null);

echo "Plinko\n";
foreach (PLINKO_RISKS as $k => [$name, $xs]) {
    check("$name : une case de plus que de rangées, symétrique", count($xs) === PLINKO_ROWS + 1 && $xs === array_reverse($xs));
    $back = 0;
    for ($s = 0; $s <= PLINKO_ROWS; $s++) {
        $c = 1;
        for ($i = 0; $i < $s; $i++) $c = $c * (PLINKO_ROWS - $i) / ($i + 1);
        $back += $c * $xs[$s];
    }
    $back /= 100 * 2 ** PLINKO_ROWS;
    check("$name : la maison garde un peu (entre 1 et 3 %)", $back > 0.97 && $back < 0.99, $back);
    check("$name : les bords paient le plus, le centre le moins", $xs[0] === max($xs) && $xs[intdiv(PLINKO_ROWS, 2)] === min($xs) && min($xs) < 100);
}
check('la case est le nombre de rebonds à droite', plinko_ball('neige', 10, array_fill(0, PLINKO_ROWS, 0))['slot'] === 0 && plinko_ball('neige', 10, array_fill(0, PLINKO_ROWS, 1))['slot'] === PLINKO_ROWS && plinko_ball('neige', 10, [1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0])['slot'] === 6);
check('gain arrondi en dessous', plinko_win('blizzard', 5, 6) === 1 && plinko_win('neige', 3, 4) === 3 && plinko_win('hiver', 7, 0) === 1400);
check('gain maximal sans dépasser un entier 32 bits', PLINKO_MAX * max(PLINKO_RISKS['hiver'][1]) * PLINKO_BALLS < 2147483647);
$p = plinko_path();
check('un chemin : une direction par rangée', count($p) === PLINKO_ROWS && !array_diff($p, [0, 1]));
$seen = [];
for ($i = 0; $i < 4000; $i++) $seen[array_sum(plinko_path())] = true;
check('le centre et ses voisines sortent', isset($seen[5], $seen[6], $seen[7]));
check('lancers refusés', plinko_error('tempete', 10, 1) !== null && plinko_error('neige', 0, 1) !== null && plinko_error('neige', PLINKO_MAX + 1, 1) !== null && plinko_error('neige', 10, 0) !== null && plinko_error('neige', 10, PLINKO_BALLS + 1) !== null && plinko_error('neige', false, 1) !== null);
check('lancer accepté', plinko_error('hiver', PLINKO_MIN, 1) === null && plinko_error('neige', PLINKO_MAX, PLINKO_BALLS) === null);
check('multiplicateurs à la française', plinko_fmt(20000) === '×200' && plinko_fmt(60) === '×0,6' && plinko_fmt(110) === '×1,1' && plinko_fmt(100) === '×1');
check('couleur des cases', plinko_tier(20) === 'low' && plinko_tier(100) === 'mid' && plinko_tier(800) === 'high' && plinko_tier(20000) === 'top');
$edge = plinko_ball('hiver', 50, array_fill(0, PLINKO_ROWS, 1));
$mid = plinko_ball('hiver', 50, [1, 0, 1, 0, 1, 0, 1, 0, 1, 0, 1, 0]);
check('succès : le ×200 en Long Hiver', ach_plinko('hiver', [$mid, $edge], 100, $edge['win'] + $mid['win']) === ['keys' => ['pl-bord', 'pl-hiver', 'pl-gros'], 'count' => ['billes' => 2]]);
check('succès : un bord en Neige, sans le ×200', ach_plinko('neige', [plinko_ball('neige', 10, array_fill(0, PLINKO_ROWS, 0))], 10, 100)['keys'] === ['pl-bord']);
check('succès : rien au centre, mais les billes comptent', ach_plinko('blizzard', [$mid, $mid, $mid], 30, 9) === ['keys' => [], 'count' => ['billes' => 3]]);
check('mille billes', ach_steps('billes', 995, 1005) === ['pl-mille'] && ach_goal('pl-mille') === ['billes', 1000]);

echo "Tables actives\n";
$pk = poker_new(5, 10, 7);
check('poker vide : personne', table_live('poker', $pk, 0.0)['people'] === []);
$pk['seats'][2] = ['u' => 7, 'name' => 'Léo', 'stack' => 500];
check('poker, un seul joueur : attend un adversaire', table_live('poker', $pk, 0.0) === ['people' => [7 => 'Léo'], 'status' => 'Attend un adversaire', 'live' => false]);
$pk['seats'][5] = ['u' => 3, 'name' => 'Martin', 'stack' => 500];
$pk['hand'] = ['street' => 1, 'over' => false];
check('poker : le flop est en cours', table_live('poker', $pk, 0.0)['status'] === 'Flop' && table_live('poker', $pk, 0.0)['live'] && count(table_live('poker', $pk, 0.0)['people']) === 2);
$pk['hand']['over'] = true;
check('poker : entre deux mains', table_live('poker', $pk, 0.0)['status'] === 'Entre deux mains' && !table_live('poker', $pk, 0.0)['live']);
$bj = bjt_new(10, 500, 6);
$bj['seats'][0] = ['u' => 4, 'name' => 'Dreamybull'];
$bj['phase'] = 'play';
check('blackjack : main en cours', table_live('blackjack', $bj, 0.0) === ['people' => [4 => 'Dreamybull'], 'status' => 'Main en cours', 'live' => true]);
$rl = rlt_new(10, 1000);
$rl['here'] = [5 => ['name' => 'Ancien', 't' => 100.0], 6 => ['name' => 'Présent', 't' => 190.0]];
$rl['bets'] = [8 => ['name' => 'Parieur', 'bets' => [], 'total' => 10]];
$rl['phase'] = 'bet';
check('roulette : présents récents et parieurs, mises ouvertes', table_live('roulette', $rl, 200.0) === ['people' => [6 => 'Présent', 8 => 'Parieur'], 'status' => 'Mises ouvertes', 'live' => false]);
$mu = mur_new(10, 1000);
$mu['bets'] = [9 => ['name' => 'Grimpeur', 'bet' => 10, 'auto' => null, 'out' => null, 'win' => 0]];
$mu['phase'] = 'climb';
check('le Mur monte', table_live('mur', $mu, 0.0)['status'] === 'Le Mur monte' && table_live('mur', $mu, 0.0)['live']);
$mu['phase'] = 'idle';
check('table au repos : attend les mises', table_live('mur', $mu, 0.0)['status'] === 'Attend les mises');

echo "\nParis entre membres\n";
check('pari : question et deux réponses', bet_clean('  Qui  gagne ? ', ['Lui', ' Elle ', '', '  ']) === [null, 'Qui gagne ?', ['Lui', 'Elle']]);
check('pari : une seule réponse refusée', bet_clean('Qui gagne ?', ['Lui', ''])[0] !== null);
check('pari : question vide refusée', bet_clean(' ', ['A', 'B'])[0] !== null);
check('pari : doublon refusé, majuscules ignorées', bet_clean('Qui ?', ['Oui', 'OUI'])[0] !== null);
check('pari : trop de réponses refusé', bet_clean('Qui ?', range('a', 'i'))[0] !== null && bet_clean('Qui ?', range('a', 'h'))[0] === null);
check('pari : réponse trop longue refusée', bet_clean('Qui ?', ['A', str_repeat('é', BET_OPTION_MAX + 1)])[0] !== null);
check('pari : une réponse non texte est ignorée', bet_clean('Qui ?', ['A', ['x'], 'B'])[2] === ['A', 'B']);
$st = [['opt' => 0, 'amount' => 100], ['opt' => 1, 'amount' => 300], ['opt' => 0, 'amount' => 100], ['opt' => 7, 'amount' => 50]];
check('pari : pot par réponse (réponse inconnue ignorée)', bet_pools($st, 3) === [200, 300, 0]);
check('pari : cotes', bet_odds([200, 300, 0]) === [2.5, 500 / 300, null]);
check('pari : affichage des cotes', fmt_odds(2.5) === '×2,50' && fmt_odds(500 / 300) === '×1,66' && fmt_odds(null) === '—' && fmt_odds(1.0) === '×1,00');
check('pari : aperçu du gain', bet_preview([200, 300], 0, 100) === 200 && bet_preview([0, 0], 1, 50) === 50 && bet_preview([200, 300], 1, 0) === 0 && bet_preview([200, 300], 5, 10) === 0);
$pay = bet_payouts([['opt' => 0, 'amount' => 100], ['opt' => 1, 'amount' => 300], ['opt' => 0, 'amount' => 100]], 0);
check('pari : les gagnants se partagent le pot', $pay === [250, 0, 250], $pay);
$pay = bet_payouts([['opt' => 0, 'amount' => 1], ['opt' => 0, 'amount' => 1], ['opt' => 0, 'amount' => 1], ['opt' => 1, 'amount' => 7]], 0);
check('pari : arrondis, le pot tombe juste', array_sum($pay) === 10 && $pay[3] === 0 && max($pay) - min(array_slice($pay, 0, 3)) <= 1 && $pay[0] === 4, $pay);
$pay = bet_payouts([['opt' => 0, 'amount' => 10], ['opt' => 1, 'amount' => 20]], 2);
check('pari : personne sur la bonne réponse, tout le monde remboursé', $pay === [10, 20], $pay);
$pay = bet_payouts([['opt' => 1, 'amount' => 40]], 1);
check('pari : seul parieur, il récupère sa mise', $pay === [40], $pay);
$pay = bet_payouts([['opt' => 0, 'amount' => 3], ['opt' => 0, 'amount' => 7], ['opt' => 1, 'amount' => 5], ['opt' => 2, 'amount' => 4]], 0);
check('pari : 3 et 7 se partagent 19', $pay === [6, 13, 0, 0], $pay);
$big = [];
for ($i = 0; $i < 7; $i++) $big[] = ['opt' => $i % 2, 'amount' => 13000000 + $i * 777];
$pay = bet_payouts($big, 1);
check('pari : gros pot (Pi en 32 bits), le total reste exact', array_sum($pay) === array_sum(array_column($big, 'amount')) && is_int($pay[1]), array_sum($pay));
check('pari : état selon la fin des mises', bet_state('open', '2026-01-01 10:00:00', strtotime('2026-01-01 10:00:00')) === 'closed' && bet_state('open', '2026-01-01 10:00:00', strtotime('2026-01-01 09:59:00')) === 'open' && bet_state('open', null, 0) === 'open' && bet_state('won', null, 0) === 'won');

echo $fails ? "\n$fails test(s) raté(s).\n" : "\nTout est bon.\n";
exit($fails ? 1 : 0);
