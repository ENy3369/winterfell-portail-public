<?php
$key = $params[0];
$room = CASINO_ROOMS[$key] ?? null;
if (!$room) abort(404, 'Cette room n\'existe pas');
$my = (int) me()['id'];
$w = wallet($my);
$tables = room_tables($room);
$me = me()['username'];
layout_start($room['name'], ['class' => 'casino room-' . $key]); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<section class="roomhead">
  <div class="roomchip"><img src="/assets/jetons/<?= (int) $room['chip'] ?>.svg" alt="" width="160" height="160"><span><?= fmt_chips($room['chip']) ?></span></div>
  <div>
    <h1><?= e($room['name']) ?></h1>
    <p class="lead"><?= e($room['motto']) ?></p>
    <p class="rrange"><?= e(room_range_text($tables)) ?>. À chaque table, tu choisis ton croupier : <?= e(implode(' ou ', array_column(CASINO_DEALERS, 'name'))) ?>.</p>
    <p class="purse"><strong data-purse><?= fmt_chips((int) $w['chips']) ?></strong> jetons <?= gift_box() ?></p>
  </div>
</section>
<?php
// Le nom de chaque jeu, son symbole, et la ligne qui décrit une table.
$games = [
    'poker' => ['Poker', '♥', true, function ($t) { return "Texas Hold'em, blindes {$t['sb']} / {$t['bb']}."; }],
    'blackjack' => ['Blackjack', '♠', false, function ($t) { return 'Mise de ' . fmt_chips($t['min']) . ' à ' . fmt_chips($t['max']) . ' jetons.'; }],
    'roulette' => ['Roulette', '◉', true, function ($t) { return 'Une roue pour toute la table, mise totale de ' . fmt_chips($t['min']) . ' à ' . fmt_chips($t['max']) . ' jetons par tour.'; }],
    'mur' => ['Le Mur', '❄', false, function ($t) { return 'Toute la table grimpe le même Mur : descends avant qu\'il tombe. Mise de ' . fmt_chips($t['min']) . ' à ' . fmt_chips($t['max']) . ' jetons.'; }],
];
foreach ($games as $game => [$label, $glyph, $red, $line]): if (!$tables[$game]) continue; ?>
<h2 class="roomgame"><?= $label ?></h2>
<div class="roomtables">
<?php foreach ($tables[$game] as $t): $here = in_array($me, $t['players'], true); ?>
  <a class="game rtable" href="/casino/<?= $game ?>/<?= $t['id'] ?>">
    <span class="glyph<?= $red ? ' red' : '' ?>" aria-hidden="true"><?= $glyph ?></span><strong><?= e($t['name']) ?></strong>
    <small><?= e($line($t)) ?> <?= $t['players'] ? e(implode(', ', $t['players'])) . ' à table.' : 'Personne à table.' ?></small>
<?php if (isset($t['seats'])): ?>
    <span class="seats" aria-label="<?= plural(count($t['players']), 'place prise', 'places prises') ?> sur <?= $t['seats'] ?>"><?= str_repeat('<i class="on"></i>', count($t['players'])) . str_repeat('<i></i>', $t['seats'] - count($t['players'])) ?></span>
<?php endif; ?>
    <span class="btn<?= $here && isset($t['seats']) ? ' primary' : '' ?>"><?= $here && isset($t['seats']) ? 'Revenir à ma place' : 'Rejoindre la table' ?></span>
  </a>
<?php endforeach; ?>
</div>
<?php endforeach; ?>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
