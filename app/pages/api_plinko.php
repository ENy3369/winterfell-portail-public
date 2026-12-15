<?php
// Plinko : le serveur tire le chemin de chaque bille, la page la fait rebondir de clou en clou jusqu'à sa case.
if (!is_post()) abort(405, 'Méthode refusée');
$my = (int) me()['id'];
$risk = post('risk');
$bet = filter_var(post('bet'), FILTER_VALIDATE_INT);
$n = filter_var(post('balls', '1'), FILTER_VALIDATE_INT);
if ($err = plinko_error($risk, $bet, $n)) json_out(['error' => $err], 400);
$balls = [];
for ($i = 0; $i < $n; $i++) $balls[] = plinko_ball($risk, $bet, plinko_path());
$total = $bet * $n;
$win = array_sum(array_column($balls, 'win'));
$note = ($n > 1 ? "$n billes × " . fmt_chips($bet) : 'Mise ' . fmt_chips($bet)) . ', ' . PLINKO_RISKS[$risk][0] . ' : ' . implode(' ', array_map(function ($b) { return plinko_fmt($b['x']); }, $balls));
// Un seul mouvement par lancer : le gain moins la mise. Le plancher $win revient à exiger d'avoir la mise.
if (!chips_move($my, $win - $total, 'plinko', $note, $win)) json_out(['error' => 'Tu n\'as pas assez de jetons pour ce lancer.'], 409);
ach_apply($my, ach_plinko($risk, $balls, $total, $win));
ach_ruin_check($my);
$_SESSION['plinko'] = array_slice(array_merge(array_reverse(array_column($balls, 'x')), $_SESSION['plinko'] ?? []), 0, 16);
json_out(['balls' => $balls, 'bet' => $total, 'win' => $win, 'chips' => chips($my)]);
