<?php
$my = (int) me()['id'];
$name = me()['username'];
$id = (int) $params[0];
session_write_close(); // la table est interrogée chaque seconde : ne pas bloquer les autres onglets
$do = is_post() ? post('do') : 'look';
$chat = $do === 'chat'; // un message au chat : la table, elle, ne bouge pas
if ($chat) $do = 'look';

$out = rlt_update($id, function (array &$t, float $now, array $row) use ($my, $name, $do) {
    rlt_seen($t, $my, $name, $now);
    $err = null;
    if ($do === 'bet') {
        // Le joueur envoie toutes ses mises du tour ; on ne prend (ou ne rend) que la différence avec ce qu'il avait déjà posé.
        $check = rlt_check($t, json_decode((string) ($_POST['bets'] ?? ''), true));
        if (is_string($check)) $err = $check;
        else {
            [$bets, $total] = $check;
            $delta = $total - ($t['bets'][$my]['total'] ?? 0);
            if ($delta > 0 && !chips_move($my, -$delta, 'roulette', 'mise à ' . $row['name'])) $err = 'Tu n\'as pas assez de jetons pour cette mise.';
            else {
                if ($delta < 0) chips_move($my, -$delta, 'roulette', 'mise reprise à ' . $row['name']);
                rlt_bet($t, $my, $name, $bets, $total, $now);
            }
        }
    } elseif ($do === 'scream') {
        $err = scream_buy($t, $my, $name, (string) post('k'), $row['name'], $now);
    } elseif ($do !== 'look') $err = 'Action inconnue.';
    return ['error' => $err, 'table' => rlt_view($t, $my, $now)];
});
$out['purse'] = chips($my);
if ($chat) $out['error'] = table_chat_post('roulette', $id, me(), (string) ($_POST['text'] ?? ''));
$out['chat'] = table_chat('roulette', $id);
if ($out['error']) json_out($out, 409);
unset($out['error']);
json_out($out);
