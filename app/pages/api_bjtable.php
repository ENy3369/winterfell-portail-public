<?php
$my = (int) me()['id'];
$name = me()['username'];
$id = (int) $params[0];
session_write_close(); // la table est interrogée chaque seconde : ne pas bloquer les autres onglets
$do = is_post() ? post('do') : 'look';
$chat = $do === 'chat'; // un message au chat : la table, elle, ne bouge pas
if ($chat) $do = 'look';

$out = bjt_update($id, function (array &$t, float $now, array $row) use ($my, $name, $do) {
    $seat = bjt_seat_of($t, $my);
    if ($seat !== null && $now - $t['seats'][$seat]['seen'] > 10) $t['seats'][$seat]['seen'] = $now; // encore là
    $err = null;
    if ($do === 'sit') {
        $err = $seat !== null ? 'Tu es déjà assis ici.' : bjt_sit($t, (int) post('seat'), $my, $name, $now);
    } elseif ($seat === null) {
        if ($do !== 'look') $err = 'Tu n\'es pas assis à cette table.';
    } elseif ($do === 'scream') {
        $err = scream_buy($t, $my, $name, (string) post('k'), $row['name'], $now);
    } elseif ($do === 'leave') {
        bjt_leave($t, $seat, $now);
    } elseif ($do === 'bet') {
        $amount = max(0, (int) post('bet'));
        if (!($err = bjt_bet_error($t, $seat, $amount))) {
            $delta = $amount - ($t['bets'][$seat] ?? 0); // on ne prend (ou ne rend) que la différence avec la mise déjà posée
            if ($delta > 0 && !chips_move($my, -$delta, 'blackjack', 'mise à ' . $row['name'])) $err = 'Tu n\'as pas assez de jetons pour cette mise.';
            else {
                if ($delta < 0) chips_move($my, -$delta, 'blackjack', 'mise reprise à ' . $row['name']);
                bjt_bet($t, $seat, $amount, $now);
            }
        }
    } elseif (in_array($do, ['hit', 'stand', 'double', 'split'], true)) {
        $cost = bjt_cost($t, $seat, $do);
        if ($cost === null) $err = 'Ce coup n\'est pas permis maintenant.';
        elseif ($cost && !chips_move($my, -$cost, 'blackjack', ($do === 'double' ? 'double à ' : 'séparation à ') . $row['name'])) $err = 'Il te faut ' . fmt_chips($cost) . ' jetons de plus pour ça.';
        else $err = bjt_act($t, $seat, $do, $now);
    } elseif ($do !== 'look') $err = 'Action inconnue.';
    return ['error' => $err, 'table' => bjt_view($t, $my, $now)];
});
$out['table']['seats'] = seat_pics($out['table']['seats']);
$out['purse'] = chips($my);
if ($chat) $out['error'] = table_chat_post('blackjack', $id, me(), (string) ($_POST['text'] ?? ''));
$out['chat'] = table_chat('blackjack', $id);
if ($out['error']) json_out($out, 409);
unset($out['error']);
json_out($out);
