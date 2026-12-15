<?php
$my = (int) me()['id'];
$row = one('SELECT * FROM casino_mur_tables WHERE id = ?', [(int) $params[0]]);
if (!$row) abort(404, 'Cette table n\'existe pas');
$t = json_decode($row['state'], true);
$room = room_of('mur', (int) $row['id']);
layout_start($row['name'], ['class' => 'casino' . ($room ? ' room-' . $room['key'] : '')]); ?>
<p class="crumb"><?= $room ? '<a href="/casino/room/' . $room['key'] . '">' . e($room['name']) . '</a>' : '<a href="/casino/mur">Le Mur</a>' ?></p>
<div class="head"><h1><?= e($row['name']) ?></h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box('mur', (int) $row['id']) ?></div>
<section id="murtable" data-id="<?= (int) $row['id'] ?>" data-min="<?= $t['min'] ?>" data-max="<?= $t['max'] ?>" data-rate="<?= MUR_RATE ?>" data-bet="<?= MUR_BET ?>" data-me="<?= e(me()['username']) ?>" data-screamers="<?= e(json_encode(SCREAMERS, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-scream-show="<?= SCREAM_SHOW ?>">
  <div class="rltop">
    <?= dealer_pick() . dealer_boxes() ?>
    <p class="bstatus" data-status role="status">Chargement de la table…</p>
    <div class="ptimer rltimer" aria-hidden="true"><span></span></div>
  </div>
  <div class="murwall" data-wall>
    <canvas data-canvas aria-hidden="true"></canvas>
    <p class="murx" data-x aria-live="off">×1,00</p>
    <p class="murmsg" data-msg></p>
  </div>
  <ol class="murhist" data-history aria-label="Dernières chutes"></ol>
  <form class="betbar murbar" data-form>
    <label>Ma mise<input type="number" name="bet" min="<?= $t['min'] ?>" max="<?= $t['max'] ?>" step="1" value="<?= min($t['max'], max($t['min'], 10)) ?>" inputmode="numeric" required></label>
    <label>Descendre tout seul à<input type="text" name="auto" placeholder="à la main" inputmode="decimal" autocomplete="off" size="8"></label>
    <div class="actions">
      <button class="btn primary" data-place>Miser</button>
      <button type="button" class="btn" data-again>Même mise</button>
      <button type="button" class="btn" data-take hidden>Retirer ma mise</button>
    </div>
    <button type="button" class="btn murcash" data-cash hidden>Descendre</button>
  </form>
  <p class="hint" data-hint role="status"></p>
  <div class="cols">
    <section><h2>Sur le Mur</h2><ul class="rlplayers murplayers" data-players></ul></section>
    <section><h2>Dernières actions</h2><ol class="plog" data-log></ol></section>
  </div>
  <p class="muted">Mise de <?= fmt_chips($t['min']) ?> à <?= fmt_chips($t['max']) ?> jetons par montée, prise dans ton porte-monnaie ; tu peux la changer ou la retirer jusqu'au départ, <?= MUR_BET ?> secondes après la première mise de la table. Pendant la montée, <strong>Descendre</strong> (ou la touche Espace) encaisse ta mise fois le multiplicateur. La hauteur automatique (par exemple 2 ou 3,5) te fait descendre toute seule, même si ta connexion lâche.</p>
</section>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
