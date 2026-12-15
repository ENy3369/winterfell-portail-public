<?php
$my = (int) me()['id'];
$w = wallet($my);
$tables = poker_tables();
layout_start('Poker', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Poker</h1><p class="purse"><strong><?= fmt_chips((int) $w['chips']) ?></strong> jetons</p><?= gift_box() ?></div>
<p class="lead">Texas Hold'em sans limite, jusqu'à <?= $tables ? max(array_column($tables, 'seats')) : POKER_SEATS ?> joueurs par table. Tu poses une partie de tes jetons en t'asseyant et tu récupères ton tapis en te levant. <?= POKER_TURN ?> secondes pour jouer ; au-delà, ta main est passée ou couchée.</p>
<ul class="list tables">
<?php foreach ($tables as $t): $here = (int) $w['table_id'] === $t['id']; ?>
  <li>
    <span class="grow"><strong><?= e($t['name']) ?></strong><?php $r = room_of('poker', $t['id']); if ($r): ?> <a class="tag" href="/casino/room/<?= $r['key'] ?>"><?= e($r['name']) ?></a><?php endif; ?><br><small>Blindes <?= $t['sb'] ?> / <?= $t['bb'] ?> · cave de <?= fmt_chips($t['bb'] * POKER_BUYIN[0]) ?> à <?= fmt_chips($t['bb'] * POKER_BUYIN[1]) ?> jetons</small></span>
    <span class="grow"><?= $t['players'] ? e(implode(', ', $t['players'])) : '<span class="muted">Table vide</span>' ?><br><small><?= count($t['players']) ?> sur <?= $t['seats'] ?></small></span>
    <a class="btn<?= $here ? ' primary' : '' ?>" href="/casino/poker/<?= $t['id'] ?>"><?= $here ? 'Revenir à ma place' : 'Voir la table' ?></a>
  </li>
<?php endforeach; ?>
</ul>
<?php if (!$tables): ?><p class="muted">Aucune table. Un admin doit lancer <code>php bin/update.php</code>.</p><?php endif; ?>
<?php poker_aide(); ?>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
