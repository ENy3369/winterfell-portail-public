<?php
$my = (int) me()['id'];
$row = one('SELECT id, name, state FROM casino_tables WHERE id = ?', [(int) $params[0]]);
if (!$row) abort(404, 'Cette table n\'existe pas');
$t = json_decode($row['state'], true);
$w = wallet($my);
$room = room_of('poker', (int) $row['id']);
layout_start($row['name'], ['class' => 'casino pokerpage' . ($room ? ' room-' . $room['key'] : '')]); ?>
<p class="crumb"><?= $room ? '<a href="/casino/room/' . $room['key'] . '">' . e($room['name']) . '</a>' : '<a href="/casino/poker">Poker</a>' ?></p>
<div class="head"><h1><?= e($row['name']) ?></h1><p class="purse"><strong data-purse><?= fmt_chips((int) $w['chips']) ?></strong> jetons hors table</p><?= gift_box('poker', (int) $row['id']) ?></div>
<section id="poker" data-id="<?= (int) $row['id'] ?>" data-player="<?= e(me()['username']) ?>" data-min="<?= $t['bb'] * POKER_BUYIN[0] ?>" data-max="<?= $t['bb'] * POKER_BUYIN[1] ?>" data-turn="<?= POKER_TURN ?>" data-emotes="<?= e(json_encode(POKER_EMOTES + POKER_EMOTES_PACK, JSON_UNESCAPED_UNICODE)) ?>" data-locked="<?= shop_has($my, 'emotes-chambreur') ? '' : e(implode(' ', array_keys(POKER_EMOTES_PACK))) ?>" data-screamers="<?= e(json_encode(SCREAMERS, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-scream-show="<?= SCREAM_SHOW ?>" data-elsewhere="<?= $w['table_id'] !== null && (int) $w['table_id'] !== (int) $row['id'] ? (int) $w['table_id'] : '' ?>">
  <div class="pgrid">
  <div class="pcenter">
  <?= dealer_pick() . dealer_boxes() ?>
  <div class="ptable" data-n="<?= count($t['seats']) ?>">
    <div class="felt">
      <p class="pot" data-pot></p>
      <div class="cards community" data-board></div>
      <p class="mine" data-mine></p>
    </div>
    <?php for ($i = 0; $i < count($t['seats']); $i++): ?><div class="pseat" data-seat="<?= $i ?>"></div><?php endfor; ?>
  </div>
  <div class="controls" data-controls></div>
  <p class="hint" data-hint role="status"></p>
  <div class="cols">
    <section><h2>Dernières actions</h2><ol class="plog" data-log></ol></section>
    <section><h2>Ma place</h2><div data-me><p class="muted">Chargement de la table…</p></div><p class="muted">Blindes <?= $t['sb'] ?> / <?= $t['bb'] ?>. Cave de <?= fmt_chips($t['bb'] * POKER_BUYIN[0]) ?> à <?= fmt_chips($t['bb'] * POKER_BUYIN[1]) ?> jetons.</p><p><a href="#aide">Les combinaisons et les règles</a></p></section>
  </div>
  </div>
  <aside class="pside pside-ladder" id="aide" aria-label="Les combinaisons"><?php poker_aide_ladder(true); ?></aside>
  <aside class="pside pside-rules" aria-label="Les règles"><?php poker_aide_rules(); ?></aside>
  </div>
  <dialog class="crop buyin" data-buyin aria-label="S'asseoir">
    <form method="dialog">
      <h2>S'asseoir</h2>
      <p class="muted" data-buyin-text></p>
      <label>Jetons à poser sur la table<input type="number" name="chips" step="1" inputmode="numeric" required></label>
      <input type="range" name="slide" step="1" aria-label="Jetons à poser">
      <div class="actions"><button class="btn primary" value="ok">S'asseoir</button><button class="btn" value="" formnovalidate>Annuler</button></div>
    </form>
  </dialog>
</section>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
