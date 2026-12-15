<?php
$my = (int) me()['id'];
$history = $_SESSION['plinko'] ?? [];
$risks = array_map(function ($r) { return ['name' => $r[0], 'x' => $r[1]]; }, PLINKO_RISKS);
layout_start('Plinko', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Plinko</h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box() ?></div>
<section id="plinko" data-risks="<?= e(json_encode($risks)) ?>" data-rows="<?= PLINKO_ROWS ?>" data-min="<?= PLINKO_MIN ?>" data-max="<?= PLINKO_MAX ?>">
  <div class="plboard">
    <canvas data-board role="img" aria-label="Le plateau : <?= PLINKO_ROWS ?> rangées de clous de glace, et les cases en bas"></canvas>
    <ol class="plslots" data-slots aria-label="Multiplicateurs des cases, de gauche à droite"><?php foreach (PLINKO_RISKS['blizzard'][1] as $x): ?><li class="<?= plinko_tier($x) ?>"><?= e(plinko_fmt($x)) ?></li><?php endforeach; ?></ol>
  </div>
  <p class="outcome" data-outcome role="status">Choisis ta mise et lâche la bille du haut du Mur.</p>
  <div class="plbar">
    <fieldset class="plrisk"><legend>Risque</legend><?php foreach (PLINKO_RISKS as $k => [$name, $xs]): ?><label><input type="radio" name="risk" value="<?= $k ?>"<?= $k === 'blizzard' ? ' checked' : '' ?>><span><?= e($name) ?><small>jusqu'à <?= e(plinko_fmt(max($xs))) ?></small></span></label><?php endforeach; ?></fieldset>
    <label class="plbet">Mise par bille
      <span class="plbetrow"><button type="button" class="btn small" data-half aria-label="Diviser la mise par deux">½</button><input type="number" name="bet" min="<?= PLINKO_MIN ?>" max="<?= PLINKO_MAX ?>" step="1" value="10" inputmode="numeric" required><button type="button" class="btn small" data-twice aria-label="Doubler la mise">×2</button></span>
    </label>
    <fieldset class="plballs"><legend>Billes</legend><?php foreach ([1, 5, PLINKO_BALLS] as $i => $n): ?><label><input type="radio" name="balls" value="<?= $n ?>"<?= $i === 0 ? ' checked' : '' ?>><span><?= $n ?></span></label><?php endforeach; ?></fieldset>
    <button type="button" class="btn primary pldrop" data-drop>Lâcher la bille</button>
  </div>
  <p class="hint">Espace ou Entrée lâche aussi. Tu peux relancer pendant que les billes tombent.</p>
  <h2>Dernières billes</h2>
  <ol class="plhist" data-history><?php foreach ($history as $x): ?><li class="<?= plinko_tier((int) $x) ?>"><?= e(plinko_fmt((int) $x)) ?></li><?php endforeach; ?></ol>
</section>
<section class="together">
  <h2>Comment ça marche</h2>
  <ul>
    <li>La bille tombe à travers <?= PLINKO_ROWS ?> rangées de clous de glace. À chaque clou, elle part à gauche ou à droite, une chance sur deux.</li>
    <li>La case où elle s'arrête multiplie ta mise. Le centre revient le plus souvent ; les bords, presque jamais (2 fois sur 4 096), mais ils paient gros.</li>
    <li><strong>Neige</strong> rend souvent un peu, <strong>Long Hiver</strong> rend rarement mais jusqu'à ×200. Sur la durée, la maison garde moins de 2 % des mises.</li>
    <li>De <?= fmt_chips(PLINKO_MIN) ?> à <?= fmt_chips(PLINKO_MAX) ?> jetons par bille, jusqu'à <?= PLINKO_BALLS ?> billes d'un coup. Le serveur tire le chemin de chaque bille avant qu'elle ne parte.</li>
  </ul>
</section>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
