<?php
$my = (int) me()['id'];
$name = me()['username'];
$id = (int) $params[0];
session_write_close(); // la table est interrogée plusieurs fois par seconde pendant la montée : ne pas bloquer les autres onglets
$do = is_post() ? post('do') : 'look';
$chat = $do === 'chat'; // un message au chat : la table, elle, ne bouge pas
if ($chat) $do = 'look';

$out = mur_update($id, function (array &$t, float $now, array $row) use ($my, $name, $do) {
    rlt_seen($t, $my, $name, $now);
    $err = null;
    if ($do === 'bet') {
        // Le joueur envoie sa mise du tour ; on ne prend (ou ne rend) que la différence avec ce qu'il avait déjà posé.
        $amount = max(0, (int) post('bet'));
        $auto = max(0, (int) post('auto'));
        $err = mur_bet_error($t, $amount, $auto);
        if (!$err) {
            $delta = $amount - ($t['bets'][$my]['bet'] ?? 0);
            if ($delta > 0 && !chips_move($my, -$delta, 'mur', 'mise à ' . $row['name'])) $err = 'Tu n\'as pas assez de jetons pour cette mise.';
            else {
                if ($delta < 0) chips_move($my, -$delta, 'mur', 'mise reprise à ' . $row['name']);
                mur_bet($t, $my, $name, $amount, $auto, $now);
            }
        }
    } elseif ($do === 'cash') {
        $err = mur_cashout($t, $my, $now);
    } elseif ($do === 'scream') {
        $err = scream_buy($t, $my, $name, (string) post('k'), $row['name'], $now);
    } elseif ($do !== 'look') $err = 'Action inconnue.';
    return ['error' => $err, 'table' => mur_view($t, $my, $now)];
});
$out['purse'] = chips($my);
if ($chat) $out['error'] = table_chat_post('mur', $id, me(), (string) ($_POST['text'] ?? ''));
$out['chat'] = table_chat('mur', $id);
if ($out['error']) json_out($out, 409);
unset($out['error']);
json_out($out);
