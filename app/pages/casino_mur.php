<?php
$my = (int) me()['id'];
$tables = mur_tables();
layout_start('Le Mur', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Le Mur</h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box() ?></div>
<p class="lead">Toute la table grimpe le même Mur de glace. Plus on monte, plus le multiplicateur grimpe : ×2, ×5, ×20… Descends quand tu veux, tu récupères ta mise fois le multiplicateur. Mais le Mur finit toujours par tomber, et ceux qui sont encore accrochés perdent leur mise.</p>
<ul class="list tables">
<?php foreach ($tables as $t): ?>
  <li>
    <span class="grow"><strong><?= e($t['name']) ?></strong><?php $r = room_of('mur', $t['id']); if ($r): ?> <a class="tag" href="/casino/room/<?= $r['key'] ?>"><?= e($r['name']) ?></a><?php endif; ?><br><small>Mise de <?= fmt_chips($t['min']) ?> à <?= fmt_chips($t['max']) ?> jetons par montée</small></span>
    <span class="grow"><?= $t['players'] ? e(implode(', ', $t['players'])) : '<span class="muted">Personne</span>' ?></span>
    <a class="btn" href="/casino/mur/<?= $t['id'] ?>">Rejoindre la table</a>
  </li>
<?php endforeach; ?>
</ul>
<?php if (!$tables): ?><p class="muted">Aucune table. Un admin doit lancer <code>php bin/update.php</code>.</p><?php endif; ?>
<section class="together">
  <h2>Comment ça marche</h2>
  <ul>
    <li>Les mises sont ouvertes <?= MUR_BET ?> secondes à partir de la première. Puis tout le monde part en même temps.</li>
    <li>Le multiplicateur monte de plus en plus vite : ×2 en 8 secondes environ, ×10 vers 26 secondes.</li>
    <li>Clique sur <strong>Descendre</strong> (ou appuie sur Espace) pour encaisser à la hauteur où tu es. Tu peux aussi régler une hauteur où descendre tout seul : elle marche même si ta connexion lâche.</li>
    <li>Personne ne sait où le Mur va tomber : la hauteur est tirée au départ et gardée par le serveur. Il passe ×2 une fois sur deux environ, ×10 une fois sur dix, et il lui arrive de tomber d'entrée (×1,00).</li>
  </ul>
</section>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
