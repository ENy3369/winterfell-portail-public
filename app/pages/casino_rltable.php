<?php
$my = (int) me()['id'];
$row = one('SELECT * FROM casino_rl_tables WHERE id = ?', [(int) $params[0]]);
if (!$row) abort(404, 'Cette table n\'existe pas');
$t = json_decode($row['state'], true);
$room = room_of('roulette', (int) $row['id']);
layout_start($row['name'], ['class' => 'casino' . ($room ? ' room-' . $room['key'] : '')]); ?>
<p class="crumb"><?= $room ? '<a href="/casino/room/' . $room['key'] . '">' . e($room['name']) . '</a>' : '<a href="/casino/roulette">Roulette</a>' ?></p>
<div class="head"><h1><?= e($row['name']) ?></h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box('roulette', (int) $row['id']) ?></div>
<section id="rltable" data-id="<?= (int) $row['id'] ?>" data-min="<?= $t['min'] ?>" data-max="<?= $t['max'] ?>" data-spin="<?= RLT_SPIN ?>" data-bet="<?= RLT_BET ?>" data-me="<?= e(me()['username']) ?>" data-wheel="<?= e(json_encode(ROULETTE_WHEEL)) ?>" data-red="<?= e(json_encode(ROULETTE_RED)) ?>" data-screamers="<?= e(json_encode(SCREAMERS, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-scream-show="<?= SCREAM_SHOW ?>">
  <div class="rltop">
    <?= dealer_pick() . dealer_boxes() ?>
    <p class="bstatus" data-status role="status">Chargement de la table…</p>
    <div class="ptimer rltimer" aria-hidden="true"><span></span></div>
  </div>
  <div class="reel" aria-hidden="true"><div class="strip" data-strip></div></div>
  <p class="outcome" data-outcome role="status"></p>
  <div class="board" data-board><?= roulette_board() ?></div>
  <div class="betbar">
    <fieldset class="chipset"><legend class="sr">Valeur du jeton</legend><?php foreach ([1, 5, 25, 100, 500] as $i => $v): ?><label class="chip v<?= $v ?>"><input type="radio" name="chip" value="<?= $v ?>"<?= $i === 1 ? ' checked' : '' ?>><span><b><?= $v ?></b></span></label><?php endforeach; ?></fieldset>
    <p class="betsum">Ma mise <strong data-total>0</strong> <small class="muted" data-sent></small></p>
    <div class="actions"><button type="button" class="btn" data-clear>Effacer</button><button type="button" class="btn" data-double>Doubler</button><button type="button" class="btn" data-again>Même mise</button></div>
  </div>
  <p class="hint" data-hint role="status"></p>
  <div class="cols">
    <section><h2>À la table</h2><ul class="rlplayers" data-players></ul><h2>Derniers numéros</h2><ol class="history" data-history></ol></section>
    <section><h2>Dernières actions</h2><ol class="plog" data-log></ol></section>
  </div>
  <p class="muted">Un clic pose un jeton, un clic droit (ou un appui long) retire la mise de la case. Tes mises partent toutes seules et se prennent dans ton porte-monnaie : tu peux les changer jusqu'à « Rien ne va plus », <?= RLT_BET ?> secondes après la première mise de la table. Mise totale de <?= fmt_chips($t['min']) ?> à <?= fmt_chips($t['max']) ?> jetons par tour.</p>
</section>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
