<?php
// État d'un pari pour sa page ouverte (paris.js) : pot, mises par réponse et cotes, pour les mettre à jour sans recharger.
session_write_close();
$b = bet_get($params[0]);
if (!$b) json_out(['error' => 'Ce pari n\'existe pas.'], 404);
$stakes = bet_stakes($b['id']);
$pools = bet_pools($stakes, count($b['options']));
json_out([
    'v' => bet_version($b, $stakes),
    'state' => $b['state'],
    'pools' => $pools,
    'odds' => array_map('fmt_odds', bet_odds($pools)),
    'pot' => fmt_chips(array_sum($pools)),
    'people' => plural(count(array_unique(array_column($stakes, 'user_id'))), 'parieur'),
]);
