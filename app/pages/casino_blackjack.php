<?php
$my = (int) me()['id'];
$prev = json_decode((string) val("SELECT state FROM game_plays WHERE user_id = ? AND game = 'blackjack' ORDER BY id DESC LIMIT 1", [$my]), true)['hands'][0] ?? null;
$tables = bjt_tables();
$last = $prev ? intdiv((int) $prev['bet'], $prev['doubled'] ? 2 : 1) : 25; // la dernière mise, sans le doublement
layout_start('Blackjack', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Blackjack</h1><p class="purse"><strong data-purse><?= fmt_chips(chips($my)) ?></strong> jetons</p><?= gift_box() ?></div>
<section id="blackjack" data-min="<?= BJ_MIN ?>" data-funmax="<?= BJ_FUN_MAX ?>" data-me="<?= e(me()['username']) ?>">
  <div class="felt">
    <div class="seat">
      <?= dealer_pick() ?>
      <?= dealer_boxes() ?>
      <p class="bjname"><span data-dname>Croupier</span> <span class="total" data-dtotal></span></p><div class="cards" data-dealer></div>
    </div>
    <p class="funtag" data-funtag hidden>Pour le plaisir · aucun jeton en jeu</p>
    <p class="outcome" data-outcome role="status"></p>
    <div class="hands" data-hands></div>
  </div>
  <form class="betbar" data-betting>
    <label class="stakebox">Mise<input type="number" name="bet" min="<?= BJ_MIN ?>" step="1" value="<?= max(BJ_MIN, $last) ?>" inputmode="numeric" required></label>
    <div class="actions"><?php foreach ([5, 25, 100] as $v): ?><button type="button" class="chipbtn" data-add="<?= $v ?>" title="Ajouter <?= $v ?> à la mise"><img src="/assets/jetons/<?= $v ?>.svg" alt=""><b>+<?= $v ?></b></button><?php endforeach; ?><button type="button" class="btn small" data-add="x2">×2</button><button type="button" class="btn small" data-add="half">÷2</button></div>
    <label class="funbox" title="Mêmes règles et même croupier, avec une mise fictive : tes jetons ne bougent pas."><input type="checkbox" data-fun>Pour le plaisir, sans jetons</label>
    <button class="btn primary">Distribuer <kbd>Espace</kbd></button>
  </form>
  <p class="funscore" data-funscore hidden></p>
  <div class="actions play" data-actions hidden>
    <button type="button" class="btn primary" data-do="hit">Carte <kbd>C</kbd></button>
    <button type="button" class="btn" data-do="stand">Rester <kbd>R</kbd></button>
    <button type="button" class="btn" data-do="double">Doubler <kbd>D</kbd></button>
    <button type="button" class="btn" data-do="split">Séparer <kbd>S</kbd></button>
  </div>
  <p class="hint" data-hint role="status"></p>
  <details class="rules"><summary>Règles</summary><p>Six jeux, battus à chaque main. Le croupier tire jusqu'à 17 et reste sur tous les 17. Le blackjack paie 3 contre 2, une main gagnante 1 contre 1, l'égalité rend la mise. Tu peux doubler sur tes deux premières cartes (même après avoir séparé) et séparer une fois une paire ; deux as séparés reçoivent une seule carte chacun.</p><p>« Pour le plaisir » : les mêmes règles avec une mise fictive. Tes jetons ne bougent pas, et ces mains ne comptent ni pour les succès, ni pour l'historique, ni pour le cashback.</p></details>
</section>
<?php if ($tables): ?>
<section class="together">
  <h2>À plusieurs</h2>
  <p class="lead">Jusqu'à <?= max(array_column($tables, 'seats')) ?> joueurs face au même croupier. Chacun joue sa main contre lui, à son tour : on peut tous gagner.</p>
  <ul class="list tables">
  <?php foreach ($tables as $t): ?>
    <li>
      <span class="grow"><strong><?= e($t['name']) ?></strong><?php $r = room_of('blackjack', $t['id']); if ($r): ?> <a class="tag" href="/casino/room/<?= $r['key'] ?>"><?= e($r['name']) ?></a><?php endif; ?><br><small>Mise de <?= fmt_chips($t['min']) ?> à <?= fmt_chips($t['max']) ?> jetons</small></span>
      <span class="grow"><?= $t['players'] ? e(implode(', ', $t['players'])) : '<span class="muted">Table vide</span>' ?><br><small><?= count($t['players']) ?> sur <?= $t['seats'] ?></small></span>
      <a class="btn<?= in_array(me()['username'], $t['players'], true) ? ' primary' : '' ?>" href="/casino/blackjack/<?= $t['id'] ?>"><?= in_array(me()['username'], $t['players'], true) ? 'Revenir à ma place' : 'Voir la table' ?></a>
    </li>
  <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
