<?php
$my = (int) me()['id'];
$history = $_SESSION['roulette'] ?? [];
layout_start('Roulette', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Roulette</h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box() ?></div>
<section id="roulette" data-wheel="<?= e(json_encode(ROULETTE_WHEEL)) ?>" data-red="<?= e(json_encode(ROULETTE_RED)) ?>" data-me="<?= e(me()['username']) ?>">
  <div class="rdealer">
    <?= dealer_pick() ?>
    <?= dealer_boxes() ?>
  </div>
  <div class="reel" aria-hidden="true"><div class="strip" data-strip></div></div>
  <p class="outcome" data-outcome role="status">Pose tes jetons sur le tapis, puis lance la bille.</p>
  <div class="board" data-board><?= roulette_board() ?></div>
  <div class="betbar">
    <fieldset class="chipset"><legend class="sr">Valeur du jeton</legend><?php foreach ([1, 5, 25, 100, 500] as $i => $v): ?><label class="chip v<?= $v ?>"><input type="radio" name="chip" value="<?= $v ?>"<?= $i === 1 ? ' checked' : '' ?>><span><b><?= $v ?></b></span></label><?php endforeach; ?></fieldset>
    <p class="betsum">Mise <strong data-total>0</strong></p>
    <div class="actions"><button type="button" class="btn" data-clear>Effacer</button><button type="button" class="btn" data-double>Doubler</button><button type="button" class="btn primary" data-spin>Lancer la bille</button></div>
  </div>
  <p class="hint">Un clic pose un jeton, un clic droit (ou un appui long) retire la mise de la case. Les mises restent sur le tapis d'un tour à l'autre.</p>
  <h2>Derniers numéros</h2>
  <ol class="history" data-history><?php foreach ($history as $n): ?><li class="<?= roulette_color((int) $n) ?>"><?= (int) $n ?></li><?php endforeach; ?></ol>
</section>
<?php $tables = rlt_tables(); if ($tables): ?>
<section class="together">
  <h2>À plusieurs</h2>
  <p class="lead">Une seule roue pour toute la table : chacun mise pendant <?= RLT_BET ?> secondes, puis la bille part pour tout le monde.</p>
  <ul class="list tables">
  <?php foreach ($tables as $t): ?>
    <li>
      <span class="grow"><strong><?= e($t['name']) ?></strong><?php $r = room_of('roulette', $t['id']); if ($r): ?> <a class="tag" href="/casino/room/<?= $r['key'] ?>"><?= e($r['name']) ?></a><?php endif; ?><br><small>Mise totale de <?= fmt_chips($t['min']) ?> à <?= fmt_chips($t['max']) ?> jetons par tour</small></span>
      <span class="grow"><?= $t['players'] ? e(implode(', ', $t['players'])) : '<span class="muted">Personne</span>' ?></span>
      <a class="btn" href="/casino/roulette/<?= $t['id'] ?>">Voir la table</a>
    </li>
  <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
