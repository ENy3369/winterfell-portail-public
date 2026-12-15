<?php
$my = (int) me()['id'];
$name = me()['username'];
$id = (int) $params[0];
session_write_close(); // la table est interrogée chaque seconde : ne pas bloquer les autres onglets
$do = is_post() ? post('do') : 'look';
$chat = $do === 'chat'; // un message au chat : la table, elle, ne bouge pas
if ($chat) $do = 'look';
$amount = (int) post('chips');

$out = poker_update($id, function (array &$t, float $now, array $row) use ($my, $name, $do, $amount, $id) {
    $seat = poker_seat_of($t, $my);
    $min = $t['bb'] * POKER_BUYIN[0];
    $max = $t['bb'] * POKER_BUYIN[1];
    if ($seat !== null && $now - $t['seats'][$seat]['seen'] > 10) $t['seats'][$seat]['seen'] = $now; // encore là
    $err = null;
    if ($do === 'sit') {
        $w = wallet($my);
        if ($seat !== null) $err = 'Tu es déjà assis ici.';
        elseif ($w['table_id'] !== null && (int) $w['table_id'] !== $id) $err = 'Lève-toi d\'abord de l\'autre table.';
        elseif ($amount < min($min, (int) $w['chips']) || $amount > $max || $amount < $t['bb']) $err = 'Pose entre ' . fmt_chips($min) . ' et ' . fmt_chips($max) . ' jetons.';
        else {
            $try = $t; // on ne débite qu'une place libre
            if (!($err = poker_sit($try, (int) post('seat'), $my, $name, $amount, $now))) {
                if (!chips_move($my, -$amount, 'poker', 'cave à ' . $row['name'])) $err = 'Tu n\'as pas assez de jetons.';
                else { $t = $try; run('UPDATE casino_wallets SET table_id = ? WHERE user_id = ?', [$id, $my]); }
            }
        }
    } elseif ($seat === null) {
        if ($do !== 'look') $err = 'Tu n\'es pas assis à cette table.';
    } elseif ($do === 'leave') {
        poker_cash_out($my, poker_leave($t, $seat, $now), $row['name']);
    } elseif ($do === 'rebuy') {
        $s = $t['seats'][$seat];
        if (poker_in_hand($t, $seat)) $err = 'Attends la fin de la main.';
        elseif ($amount < 1 || $s['stack'] + $amount > $max) $err = 'Ton tapis ne peut pas dépasser ' . fmt_chips($max) . ' jetons.';
        elseif (!chips_move($my, -$amount, 'poker', 'recave à ' . $row['name'])) $err = 'Tu n\'as pas assez de jetons.';
        else { $t['seats'][$seat]['stack'] += $amount; poker_say($t, "$name recave de $amount jetons."); }
    } elseif ($do === 'back') {
        $t['seats'][$seat]['away'] = false;
        $t['seats'][$seat]['miss'] = 0;
        poker_say($t, "$name est de retour.");
    } elseif ($do === 'emote') {
        $e = (string) post('e');
        $err = isset(POKER_EMOTES_PACK[$e]) && !shop_has($my, 'emotes-chambreur') ? 'Cette emote est dans le Pack Chambreur de la boutique.' : poker_emote($t, $seat, $e, $now);
    } elseif ($do === 'scream') {
        $err = scream_buy($t, $my, $name, (string) post('k'), $row['name'], $now);
    } elseif ($do === 'show') {
        $err = poker_show($t, $seat, $now);
    } elseif ($do !== 'look') {
        $err = poker_act($t, $seat, $do, (int) post('to'), $now);
    }
    return ['error' => $err, 'table' => poker_view($t, $my, $now)];
});
$out['table']['seats'] = seat_pics($out['table']['seats']);
// Les jetons hors table changent quand on s'assoit, se lève ou recave.
$out['purse'] = chips($my);
if ($chat) $out['error'] = table_chat_post('poker', $id, me(), (string) ($_POST['text'] ?? ''));
$out['chat'] = table_chat('poker', $id);
if ($out['error']) json_out($out, 409);
unset($out['error']);
json_out($out);
