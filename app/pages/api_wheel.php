<?php
// Roue du jour : le serveur tire la case, la page fait tourner la roue jusqu'à elle.
if (!is_post()) abort(405, 'Méthode non permise.');
$my = (int) me()['id'];
$seg = wheel_spin($my);
if ($seg === null) json_out(['error' => 'Tu as déjà tourné la roue aujourd\'hui. Reviens demain !'], 409);
json_out(['seg' => $seg, 'gain' => WHEEL[$seg], 'chips' => chips($my)]);
