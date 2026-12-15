<?php
// Historique des jetons : courbes des fortunes de tous les membres, puis mon bilan et tous mes mouvements.
// Adresse : /casino/historique?periode=30j&jeu=blackjack&avant=1234 (tout est facultatif ; 7 jours par défaut).
$my = (int) me()['id'];
$period = isset(HISTO_PERIODS[$_GET['periode'] ?? '']) ? $_GET['periode'] : '7j';
$game = isset(CASINO_GAMES[$_GET['jeu'] ?? '']) ? $_GET['jeu'] : '';
$before = max(0, (int) ($_GET['avant'] ?? 0));
$day0 = histo_day0($period);
histo_sync(); // les résumés rattrapent casino_log
$url = function (array $set) use ($period, $game) {
    $q = array_filter(array_merge(['periode' => $period === '7j' ? '' : $period, 'jeu' => $game], $set), 'strlen');
    return '/casino/historique' . ($q ? '?' . http_build_query($q) : '');
};

$curves = histo_curves($day0, $my);
$games = histo_games($my, $day0);
$rec = histo_records($my, $day0);
[$moves, $next] = histo_moves($my, $day0, $game, $before);
$days = [];
foreach ($moves as $m) $days[substr($m['at'], 0, 10)][] = $m;
$dayTotals = histo_day_totals($my, array_keys($days), $game);
$mine = null;
foreach ($curves['members'] as $m) if ($m['me']) $mine = $m;
$during = ['jour' => "aujourd'hui", '7j' => 'sur les 7 derniers jours', '30j' => 'sur les 30 derniers jours', 'tout' => 'depuis le début'][$period];

// Données des courbes pour histo.js : noms en clair (le script les place avec textContent).
$chart = ['from' => $curves['from'], 'to' => $curves['to'], 'resets' => $curves['resets'], 'members' => array_map(function ($m) {
    return ['id' => $m['id'], 'name' => $m['name'], 'me' => $m['me'], 'slot' => $m['slot'], 'pts' => $m['pts']];
}, $curves['members'])];

layout_start('Historique des jetons', ['class' => 'casino histo']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Historique des jetons</h1><p class="purse"><strong><?= fmt_chips(chips($my)) ?></strong> jetons</p></div>
<nav class="tabs" aria-label="Période">
  <?php foreach (HISTO_PERIODS as $k => [$name]): ?><a href="<?= e($url(['periode' => $k === '7j' ? '' : $k])) ?>"<?= $k === $period ? ' aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach; ?>
</nav>

<section class="panel" aria-labelledby="courbe-titre">
  <h2 id="courbe-titre">Courbe des fortunes</h2>
  <?php if ($curves['members']): ?>
  <div class="hchart" data-histo="<?= e(json_encode($chart)) ?>">
    <p class="muted hnojs">Active JavaScript pour voir la courbe ; le tableau ci-dessous donne les mêmes chiffres.</p>
  </div>
  <div class="hlegend" data-histo-legend role="group" aria-label="Membres : touche un nom pour suivre sa courbe"></div>
  <p class="hint">Le porte-monnaie de chacun, <?= e($during) ?>, sans les jetons posés à une table de poker ni misés sur un pari en cours.<?= $curves['resets'] ? ' Les traits pointillés marquent les « Bite the dust ».' : '' ?></p>
  <div class="tablewrap">
  <table class="htable">
    <caption class="sr">Fortunes <?= e($during) ?></caption>
    <thead><tr><th scope="col">Membre</th><th scope="col">Au début</th><th scope="col">Maintenant</th><th scope="col">Écart</th><th scope="col" class="hhi">Plus haut</th></tr></thead>
    <tbody>
    <?php foreach ($curves['members'] as $m): $d = $m['last'] - $m['first']; ?>
      <tr<?= $m['me'] ? ' class="me"' : '' ?>><th scope="row"><span class="hkey s<?= (int) $m['slot'] ?>" aria-hidden="true"></span><a href="/membres/<?= (int) $m['id'] ?>"><?= e($m['name']) ?></a></th><td><?= fmt_chips($m['first']) ?></td><td><?= fmt_chips($m['last']) ?></td><td class="<?= $d > 0 ? 'on' : ($d < 0 ? 'off' : 'muted') ?>"><?= histo_signed($d) ?></td><td class="hhi"><?= fmt_chips($m['high']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php else: ?><p class="muted">Personne n'a encore joué.</p><?php endif; ?>
</section>

<div class="cols">
<section aria-labelledby="bilan-titre">
  <h2 id="bilan-titre">Mon bilan par jeu</h2>
  <?php if ($games): ?>
  <div class="tablewrap">
  <table class="htable">
    <caption class="sr">Mon bilan par jeu, <?= e($during) ?></caption>
    <thead><tr><th scope="col">Jeu</th><th scope="col">Sorti</th><th scope="col">Rentré</th><th scope="col">Bilan</th></tr></thead>
    <tbody>
    <?php foreach ($games as $g): ?>
      <tr><th scope="row"><a href="<?= e($url(['jeu' => $g['game']])) ?>#coups"><?= e(CASINO_GAMES[$g['game']] ?? $g['game']) ?></a> <small><?= plural($g['n'], 'mouvement') ?></small></th><td><?= $g['sortie'] ? fmt_chips($g['sortie']) : '–' ?></td><td><?= $g['entree'] ? fmt_chips($g['entree']) : '–' ?></td><td class="<?= $g['net'] > 0 ? 'on' : ($g['net'] < 0 ? 'off' : 'muted') ?>"><strong><?= histo_signed($g['net']) ?></strong></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th scope="row">Total</th><td><?= fmt_chips(array_sum(array_column($games, 'sortie'))) ?></td><td><?= fmt_chips(array_sum(array_column($games, 'entree'))) ?></td><td><strong><?= histo_signed(array_sum(array_column($games, 'net'))) ?></strong></td></tr></tfoot>
  </table>
  </div>
  <p class="hint">« Sorti » : mises, caves, achats et dons. « Rentré » : gains, mises rendues, cadeaux. Au blackjack, la mise sort puis le gain rentre, en deux mouvements.</p>
  <?php else: ?><p class="muted">Aucun mouvement <?= e($during) ?>.</p><?php endif; ?>
</section>
<section aria-labelledby="records-titre">
  <h2 id="records-titre">Mes records</h2>
  <?php if ($rec['hi'] !== null): ?>
  <dl class="hrecords">
    <div><dt>Plus haut</dt><dd><?= fmt_chips($rec['hi']) ?></dd></div>
    <div><dt>Plus bas</dt><dd><?= fmt_chips($rec['lo']) ?></dd></div>
    <?php if ($rec['best']): ?><div><dt>Meilleure journée</dt><dd class="<?= $rec['best']['n'] > 0 ? 'on' : 'off' ?>"><?= histo_signed($rec['best']['n']) ?></dd><dd><small><?= e(histo_day_label($rec['best']['d'])) ?></small></dd></div><?php endif; ?>
    <?php if ($rec['worst']): ?><div><dt>Pire journée</dt><dd class="<?= $rec['worst']['n'] > 0 ? 'on' : 'off' ?>"><?= histo_signed($rec['worst']['n']) ?></dd><dd><small><?= e(histo_day_label($rec['worst']['d'])) ?></small></dd></div><?php endif; ?>
  </dl>
  <?php if ($mine): ?><p class="hint">Ton porte-monnaie est passé de <?= fmt_chips($mine['first']) ?> à <?= fmt_chips($mine['last']) ?> jetons <?= e($during) ?>.</p><?php endif; ?>
  <?php else: ?><p class="muted">Aucun mouvement <?= e($during) ?>.</p><?php endif; ?>
</section>
</div>

<section id="coups" aria-labelledby="coups-titre">
  <div class="head"><h2 id="coups-titre">Tous mes mouvements</h2>
    <form method="get" class="inline" action="/casino/historique#coups">
      <?php if ($period !== '7j'): ?><input type="hidden" name="periode" value="<?= e($period) ?>"><?php endif; ?>
      <label>Jeu <select name="jeu" data-autosubmit><option value="">Tous</option><?php foreach (CASINO_GAMES as $k => $name): ?><option value="<?= e($k) ?>"<?= $k === $game ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
      <button class="btn small" data-autosubmit-btn>Filtrer</button>
    </form>
  </div>
  <?php if ($moves): ?>
  <?php foreach ($days as $day => $list): $t = $dayTotals[$day] ?? 0; ?>
  <h3 class="hday"><span><?= e(histo_day_label($day)) ?></span><span class="<?= $t > 0 ? 'on' : ($t < 0 ? 'off' : 'muted') ?>"><?= histo_signed($t) ?></span></h3>
  <ul class="list ledger">
    <?php foreach ($list as $l): ?><li><span class="grow"><?= e(CASINO_GAMES[$l['game']] ?? $l['game']) ?><?= $l['note'] !== '' ? ' <small>' . e($l['note']) . '</small>' : '' ?><br><small><?= date('H:i', strtotime($l['at'])) ?> · solde <?= fmt_chips((int) $l['balance']) ?></small></span><strong class="<?= $l['delta'] > 0 ? 'on' : 'muted' ?>"><?= histo_signed((int) $l['delta']) ?></strong></li><?php endforeach; ?>
  </ul>
  <?php endforeach; ?>
  <p class="hpager"><?php if ($before): ?><a class="btn small" href="<?= e($url([])) ?>#coups">Les plus récents</a><?php endif; ?><?php if ($next): ?><a class="btn small" href="<?= e($url(['avant' => (string) $next])) ?>#coups">Plus anciens →</a><?php endif; ?></p>
  <?php else: ?><p class="muted">Aucun mouvement <?= $game ? '« ' . e(CASINO_GAMES[$game]) . ' » ' : '' ?><?= e($during) ?>.</p><?php endif; ?>
</section>
<script src="<?= asset('histo.js') ?>" defer></script>
<?php layout_end();
