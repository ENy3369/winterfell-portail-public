<?php
$my = (int) me()['id'];

// Pour le plaisir : mêmes règles, mais la main vit dans la session. Aucun jeton ne bouge, rien n'entre au journal,
// aux succès ni au cashback. Le bilan des mains jouées est gardé à côté, pour l'afficher.
if (($_GET['fun'] ?? '') === '1' || post('fun') === '1') {
    $s = $_SESSION['bj_fun'] ?? null;
    $score = $_SESSION['bj_fun_score'] ?? ['win' => 0, 'push' => 0, 'lose' => 0];
    if (!is_post()) json_out(['hand' => $s && !$s['over'] ? bj_view($s) : null, 'chips' => chips($my), 'score' => $score]);
    $do = post('do');
    if ($do === 'deal') {
        if ($s && !$s['over']) json_out(['error' => 'Finis d\'abord la main en cours.'], 409);
        $bet = (int) post('bet');
        if ($bet < BJ_MIN || $bet > BJ_FUN_MAX) json_out(['error' => 'Mise entre ' . BJ_MIN . ' et ' . fmt_chips(BJ_FUN_MAX) . ' jetons, même pour de faux.'], 409);
        $s = bj_deal($bet);
    } else {
        if (!$s || $s['over']) json_out(['error' => 'Aucune main en cours.'], 409);
        if (bj_cost($s, $do) === null) json_out(['error' => 'Ce coup n\'est pas permis maintenant.'], 409);
        bj_act($s, $do);
    }
    if ($s['over']) {
        unset($s['shoe']);
        $net = $s['paid'] - array_sum(array_column($s['hands'], 'bet'));
        $score[$net > 0 ? 'win' : ($net < 0 ? 'lose' : 'push')]++;
        $_SESSION['bj_fun_score'] = $score;
    }
    $_SESSION['bj_fun'] = $s;
    json_out(['hand' => bj_view($s), 'chips' => chips($my), 'score' => $score]);
}

if (!is_post()) {
    $s = val("SELECT state FROM game_plays WHERE user_id = ? AND game = 'blackjack' AND finished_at IS NULL ORDER BY id DESC LIMIT 1", [$my]);
    json_out(['hand' => $s ? bj_view(json_decode($s, true)) : null, 'chips' => chips($my)]);
}
$do = post('do');
$out = bj_update($my, function (?array &$s) use ($my, $do) {
    if ($do === 'deal') {
        if ($s) return ['error' => 'Finis d\'abord la main en cours.'];
        $bet = (int) post('bet');
        if ($bet < BJ_MIN) return ['error' => 'Mise au moins ' . BJ_MIN . ' jetons.'];
        if (!chips_move($my, -$bet, 'blackjack', 'mise')) return ['error' => 'Tu n\'as pas assez de jetons pour cette mise.'];
        $s = bj_deal($bet);
        return ['hand' => bj_view($s)];
    }
    if (!$s) return ['error' => 'Aucune main en cours.'];
    $cost = bj_cost($s, $do);
    if ($cost === null) return ['error' => 'Ce coup n\'est pas permis maintenant.'];
    if ($cost && !chips_move($my, -$cost, 'blackjack', $do === 'double' ? 'double' : 'séparation')) return ['error' => 'Il te faut ' . fmt_chips($cost) . ' jetons de plus pour ça.'];
    bj_act($s, $do);
    return ['hand' => bj_view($s)];
});
if (isset($out['error'])) json_out($out, 409);
json_out($out + ['chips' => chips($my)]);
