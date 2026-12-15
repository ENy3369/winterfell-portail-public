<?php
declare(strict_types=1);

/* Succès du casino : le catalogue, et ce que chaque partie débloque. Rien ici ne touche à la base (testé par tests/casino.php) ;
   l'enregistrement est dans casino.php (fonctions ach_*). */

const ACH_GROUPS = ['blackjack' => 'Blackjack', 'poker' => 'Poker', 'roulette' => 'Roulette', 'mur' => 'Le Mur', 'plinko' => 'Plinko', 'casino' => 'Le casino'];

/** clé => [rayon, icône, nom, comment l'obtenir] */
const ACHIEVEMENTS = [
    'bj-premier' => ['blackjack', '♠️', 'Premier blackjack', 'Recevoir un as et une figure (ou un 10) d\'entrée.'],
    'bj-dix' => ['blackjack', '🃏', 'Abonné au 21', 'Recevoir 10 blackjacks.'],
    'bj-double' => ['blackjack', '✌️', 'Quitte ou double', 'Gagner une main doublée.'],
    'bj-split' => ['blackjack', '🪓', 'Diviser pour régner', 'Séparer une paire et gagner les deux mains.'],
    'bj-cinq' => ['blackjack', '🖐️', 'Cinq cartes', 'Gagner une main de cinq cartes ou plus.'],
    'bj-22' => ['blackjack', '😬', 'Un de trop', 'Sauter à 22 pile.'],

    'pk-pot' => ['poker', '🍺', 'Premier pot', 'Remporter un pot au poker.'],
    'pk-50' => ['poker', '🏆', 'Pilier de taverne', 'Remporter 50 pots.'],
    'pk-bluff' => ['poker', '🎭', 'Coup de bluff', 'Faire coucher tout le monde après le flop avec une simple carte haute.'],
    'pk-tapis' => ['poker', '🔥', 'Tapis gagnant', 'Remporter un pot en étant à tapis.'],
    'pk-gros' => ['poker', '💰', 'Gros pot', 'Remporter 5 000 jetons en une main.'],
    'pk-carre' => ['poker', '🧱', 'Carré', 'Abattre un carré.'],
    'pk-quinte' => ['poker', '🌈', 'Quinte flush', 'Abattre une quinte flush.'],
    'pk-royale' => ['poker', '👑', 'Quinte flush royale', 'Du 10 à l\'as, dans la même couleur.'],
    'pk-badbeat' => ['poker', '💀', 'Bad beat', 'Perdre à l\'abattage avec un full ou mieux.'],

    'rl-plein' => ['roulette', '🎯', 'En plein', 'Gagner sur un numéro seul.'],
    'rl-zero' => ['roulette', '🟢', 'Zéro pointé', 'Gagner en plein sur le 0.'],
    'rl-gros' => ['roulette', '🎰', 'Jackpot', 'Gagner 5 000 jetons en un tour de roue.'],

    'mur-10' => ['mur', '🧗', 'Haute voltige', 'Descendre du Mur à ×10 ou plus.'],
    'mur-100' => ['mur', '❄️', 'Au sommet du Mur', 'Descendre du Mur à ×100 ou plus.'],
    'mur-gros' => ['mur', '🏔️', 'Avalanche', 'Gagner 5 000 jetons en une montée.'],
    'mur-chute' => ['mur', '🪂', 'Tombé de haut', 'Rester accroché quand le Mur tombe au-delà de ×10.'],

    'pl-bord' => ['plinko', '🌨️', 'Tout au bord', 'Envoyer une bille dans une case du bord, au Plinko.'],
    'pl-hiver' => ['plinko', '🐺', 'L\'hiver est venu', 'Toucher le ×200 en Long Hiver.'],
    'pl-gros' => ['plinko', '❄️', 'Tempête de neige', 'Gagner 5 000 jetons en un lancer de Plinko.'],
    'pl-mille' => ['plinko', '⛄', 'Mille flocons', 'Lâcher 1 000 billes au Plinko.'],

    'ruine' => ['casino', '🪦', 'Fauché', 'Tomber à moins de 5 jetons.'],
    'ruine-3' => ['casino', '🥀', 'Ruiné 3 fois', 'Tomber à moins de 5 jetons, trois fois.'],
    'ruine-10' => ['casino', '📅', 'Vivement lundi', 'Tomber à moins de 5 jetons, dix fois.'],
    'riche-5k' => ['casino', '🪙', 'Ça commence à compter', 'Avoir 5 000 jetons.'],
    'riche-20k' => ['casino', '🏰', 'Seigneur', 'Avoir 20 000 jetons.'],
    'riche-100k' => ['casino', '🐺', 'Le Loup de Winterfell', 'Avoir 100 000 jetons.'],
    'don' => ['casino', '🎁', 'Généreux', 'Faire un don à un membre.'],
    'boutique' => ['casino', '🛍️', 'Premier achat', 'Acheter un objet à la boutique.'],
    'screamer' => ['casino', '📢', 'Jump scare', 'Lancer un screamer à une table.'],
];

/**
 * Ce que rapporte chaque succès, en jetons, une seule fois : le joueur les réclame sur la page des succès (depuis le 15/12/2026,
 * y compris pour les succès débloqués avant). Plus c'est rare, plus ça rapporte.
 */
const ACH_CHIPS = [
    'bj-premier' => 100, 'bj-dix' => 500, 'bj-double' => 100, 'bj-split' => 250, 'bj-cinq' => 250, 'bj-22' => 100,
    'pk-pot' => 100, 'pk-50' => 1000, 'pk-bluff' => 250, 'pk-tapis' => 250, 'pk-gros' => 500, 'pk-carre' => 500, 'pk-quinte' => 1500, 'pk-royale' => 5000, 'pk-badbeat' => 500,
    'rl-plein' => 100, 'rl-zero' => 500, 'rl-gros' => 500,
    'mur-10' => 250, 'mur-100' => 1000, 'mur-gros' => 500, 'mur-chute' => 250,
    'pl-bord' => 250, 'pl-hiver' => 1000, 'pl-gros' => 500, 'pl-mille' => 500,
    'ruine' => 100, 'ruine-3' => 250, 'ruine-10' => 500,
    'riche-5k' => 250, 'riche-20k' => 500, 'riche-100k' => 2000,
    'don' => 100, 'boutique' => 100, 'screamer' => 100,
];

/** Les succès qui se comptent : compteur => [palier => succès]. */
const ACH_STEPS = [
    'blackjack' => [1 => 'bj-premier', 10 => 'bj-dix'],
    'pot' => [1 => 'pk-pot', 50 => 'pk-50'],
    'plein' => [1 => 'rl-plein'],
    'billes' => [1000 => 'pl-mille'],
    'ruine' => [1 => 'ruine', 3 => 'ruine-3', 10 => 'ruine-10'],
];
const ACH_WEALTH = [5000 => 'riche-5k', 20000 => 'riche-20k', 100000 => 'riche-100k'];
const ACH_BIG = 5000;  // gain d'un « gros pot » ou d'un « jackpot »
const ACH_BROKE = 5;   // sous ce solde, on ne peut plus rien jouer (mise minimum du blackjack)

/** Les succès dont le compteur vient de passer un palier, en allant de $from à $to. */
function ach_steps(string $stat, int $from, int $to): array
{
    $out = [];
    foreach (ACH_STEPS[$stat] ?? [] as $step => $key) if ($from < $step && $to >= $step) $out[] = $key;
    return $out;
}
/** Le compteur d'un succès qui se compte et son palier : [compteur, palier], ou null. */
function ach_goal(string $key): ?array
{
    foreach (ACH_STEPS as $stat => $steps) if (($step = array_search($key, $steps, true)) !== false && $step > 1) return [$stat, $step];
    foreach (ACH_WEALTH as $step => $k) if ($k === $key) return ['solde', $step];
    return null;
}
/** Les succès de fortune atteints avec ce solde. */
function ach_wealth(int $balance): array
{
    return array_values(array_filter(ACH_WEALTH, function ($step) use ($balance) { return $balance >= $step; }, ARRAY_FILTER_USE_KEY));
}

/** Ce que débloque une main de blackjack réglée : ['keys' => [...], 'count' => [compteur => n]]. */
function ach_bj(array $hands): array
{
    $keys = [];
    $count = [];
    if (count($hands) === 1 && ($hands[0]['result'] ?? '') === 'blackjack') $count['blackjack'] = 1;
    foreach ($hands as $h) {
        $win = in_array($h['result'] ?? '', ['win', 'blackjack'], true);
        if ($win && count($h['cards']) >= 5) $keys[] = 'bj-cinq';
        if ($win && !empty($h['doubled'])) $keys[] = 'bj-double';
        if (bj_total($h['cards'])[0] === 22) $keys[] = 'bj-22';
    }
    if (count($hands) === 2 && ($hands[0]['result'] ?? '') === 'win' && ($hands[1]['result'] ?? '') === 'win') $keys[] = 'bj-split';
    return ['keys' => array_values(array_unique($keys)), 'count' => $count];
}

/** Ce que débloque un tour de roulette pour un joueur : ses mises, le numéro sorti, ce que la roue lui rend. */
function ach_roulette(array $bets, int $n, int $win): array
{
    $keys = [];
    $count = [];
    foreach ($bets as $bet => $amount) if ($amount > 0 && preg_match('/^n\d+$/D', (string) $bet) && roulette_return((string) $bet, $n) === 36) {
        $count['plein'] = 1;
        if ($n === 0) $keys[] = 'rl-zero';
    }
    if ($win - array_sum($bets) >= ACH_BIG) $keys[] = 'rl-gros';
    return ['keys' => $keys, 'count' => $count];
}

/** Ce que débloque une montée du Mur : la hauteur où le joueur est descendu (null : tombé), celle de la chute, sa mise, ce qu'il récupère. */
function ach_mur(?int $out, int $x, int $bet, int $win): array
{
    $keys = [];
    if ($out !== null && $out >= 1000) $keys[] = 'mur-10';
    if ($out !== null && $out >= 10000) $keys[] = 'mur-100';
    if ($win - $bet >= ACH_BIG) $keys[] = 'mur-gros';
    if ($out === null && $x >= 1000) $keys[] = 'mur-chute';
    return ['keys' => $keys, 'count' => []];
}

/**
 * Ce que débloque une main de poker finie, pour chaque joueur : [membre => ['keys' => [...], 'count' => [...]]].
 * Une main que le tapis donne à tout le monde (carré ou quinte sur le board) ne compte pas.
 */
function ach_poker(array $hand): array
{
    $res = $hand['result'] ?? null;
    if (!$res) return [];
    $board = $hand['board'];
    $boardScore = count($board) === 5 ? poker_best($board)['score'] : -1;
    $out = [];
    foreach ($hand['p'] as $i => $p) {
        $won = (int) ($res['won'][$i] ?? 0);
        $net = $won - $p['total'];
        $keys = [];
        $count = [];
        if ($net > 0) {
            $count['pot'] = 1;
            if ($p['allin']) $keys[] = 'pk-tapis';
            if ($won >= ACH_BIG) $keys[] = 'pk-gros';
        }
        if (!$p['folded'] && $res['reveal']) {
            $best = poker_best(array_merge($p['cards'], $board));
            if ($best['score'] !== $boardScore) {
                if ($best['cat'] === 7) $keys[] = 'pk-carre';
                if ($best['cat'] === 8) $keys[] = 'pk-quinte';
                if ($best['name'] === 'Quinte flush royale') $keys[] = 'pk-royale';
                if ($best['cat'] >= 6 && $net < 0) $keys[] = 'pk-badbeat';
            }
        }
        if (!$p['folded'] && !$res['reveal'] && $net > 0 && count($board) >= 3 && poker_best(array_merge($p['cards'], $board))['cat'] === 0) $keys[] = 'pk-bluff';
        if ($keys || $count) $out[$p['u']] = ['keys' => $keys, 'count' => $count];
    }
    return $out;
}

/** Ce que débloque un lancer de Plinko : le risque, les billes (plinko_ball), la mise totale et ce qui revient. */
function ach_plinko(string $risk, array $balls, int $bet, int $win): array
{
    $keys = [];
    foreach ($balls as $b) if ($b['slot'] === 0 || $b['slot'] === PLINKO_ROWS) {
        $keys[] = 'pl-bord';
        if ($risk === 'hiver') $keys[] = 'pl-hiver';
    }
    if ($win - $bet >= ACH_BIG) $keys[] = 'pl-gros';
    return ['keys' => array_values(array_unique($keys)), 'count' => ['billes' => count($balls)]];
}
