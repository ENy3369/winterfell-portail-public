<?php
$my = (int) me()['id'];
$row = one('SELECT id, name, state FROM casino_bj_tables WHERE id = ?', [(int) $params[0]]);
if (!$row) abort(404, 'Cette table n\'existe pas');
$t = json_decode($row['state'], true);
$room = room_of('blackjack', (int) $row['id']);
layout_start($row['name'], ['class' => 'casino' . ($room ? ' room-' . $room['key'] : '')]); ?>
<p class="crumb"><?= $room ? '<a href="/casino/room/' . $room['key'] . '">' . e($room['name']) . '</a>' : '<a href="/casino/blackjack">Blackjack</a>' ?></p>
<div class="head"><h1><?= e($row['name']) ?></h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box('blackjack', (int) $row['id']) ?></div>
<section id="bjtable" data-id="<?= (int) $row['id'] ?>" data-player="<?= e(me()['username']) ?>" data-min="<?= $t['min'] ?>" data-max="<?= $t['max'] ?>" data-turn="<?= BJT_TURN ?>" data-bet="<?= BJT_BET ?>" data-screamers="<?= e(json_encode(SCREAMERS, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-scream-show="<?= SCREAM_SHOW ?>">
  <div class="btable">
    <div class="bdealer">
      <?= dealer_pick() . dealer_boxes() ?>
      <p class="bjname"><span data-dname>Croupier</span> <span class="total" data-dtotal hidden></span></p>
      <div class="cards" data-dealer></div>
      <p class="bstatus" data-status role="status"></p>
      <p class="brule">Le blackjack paie 3 contre 2 · Le croupier reste sur 17</p>
    </div>
    <div class="bseats" data-n="<?= count($t['seats']) ?>"><?php for ($i = 0; $i < count($t['seats']); $i++): ?><div class="bseat" data-seat="<?= $i ?>"></div><?php endfor; ?></div>
  </div>
  <div class="controls" data-controls></div>
  <p class="hint" data-hint role="status"></p>
  <div class="cols">
    <section><h2>Dernières actions</h2><ol class="plog" data-log></ol></section>
    <section><h2>Ma place</h2><div data-me><p class="muted">Chargement de la table…</p></div><p class="muted">Mise de <?= fmt_chips($t['min']) ?> à <?= fmt_chips($t['max']) ?> jetons, prise dans ton porte-monnaie quand tu la poses. <?= BJT_BET ?> secondes pour miser après la première mise, <?= BJT_TURN ?> secondes pour jouer ta main : au-delà, tu restes.</p></section>
  </div>
</section>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
