<?php
// Un don fait sans recharger la page (dialogue des pages de jeu et formulaire de /casino) : la même somme à un ou plusieurs membres.
if (!is_post()) abort(405, 'Méthode non permise.');
$my = (int) me()['id'];
$to = $_POST['to'] ?? [];
$to = is_array($to) ? $to : [$to];
$amount = (int) post('amount');
$bank = is_admin() && post('bank') === '1';
$err = chips_give($my, $to, $amount, $bank, $names);
if ($err) json_out(['error' => $err], 409);
// Depuis une table : la table le voit dans son chat.
$game = post('game');
$table = (int) post('table');
$tables = ['poker' => 'casino_tables', 'blackjack' => 'casino_bj_tables', 'roulette' => 'casino_rl_tables', 'mur' => 'casino_mur_tables'];
if (!$bank && isset($tables[$game]) && val("SELECT COUNT(*) FROM {$tables[$game]} WHERE id = ?", [$table]))
    table_chat_post($game, $table, me(), '🎁 donne ' . fmt_chips($amount) . ' jetons ' . (count($names) > 1 ? 'à chacun : ' : 'à ') . names_list($names) . '.');
$chips = chips($my);
json_out(['msg' => gift_done($amount, $names), 'chips' => $chips, 'hint' => gift_hint(gift_spare($my)), 'spare' => gift_spare($my)]);
