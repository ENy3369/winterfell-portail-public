<?php
if (!is_post()) abort(405, 'Méthode refusée');
$my = (int) me()['id'];
$bets = json_decode(post('bets'), true);
if (!is_array($bets) || !$bets) json_out(['error' => 'Pose au moins un jeton sur le tapis.'], 400);
if (count($bets) > ROULETTE_MAX_BETS) json_out(['error' => 'Trop de cases misées.'], 400);
$total = 0;
foreach ($bets as $bet => $amount) {
    if (!is_int($amount) || $amount < 1 || $amount > 1e9 || roulette_return((string) $bet, 0) === null) json_out(['error' => 'Mise invalide.'], 400);
    $total += $amount;
}
$n = random_int(0, 36);
$win = 0;
foreach ($bets as $bet => $amount) $win += $amount * roulette_return((string) $bet, $n);
$color = ['red' => 'rouge', 'black' => 'noir', 'green' => 'vert'][roulette_color($n)];
// Un seul mouvement par tour : le gain moins la mise. Le plancher $win revient à exiger d'avoir la mise.
if (!chips_move($my, $win - $total, 'roulette', "$n $color, misé " . fmt_chips($total), $win)) json_out(['error' => 'Tu n\'as pas assez de jetons pour cette mise.'], 409);
ach_apply($my, ach_roulette($bets, $n, $win));
ach_ruin_check($my);
$_SESSION['roulette'] = array_slice(array_merge([$n], $_SESSION['roulette'] ?? []), 0, 14);
json_out(['n' => $n, 'color' => roulette_color($n), 'win' => $win, 'bet' => $total, 'chips' => chips($my)]);
