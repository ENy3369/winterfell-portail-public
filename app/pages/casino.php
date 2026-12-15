<?php
$my = (int) me()['id'];
if (is_post() && post('do') === 'reset') {
    if (!is_admin()) abort(403, 'Réservé aux admins.');
    $n = casino_reset();
    flash('Bite the dust : ' . plural($n, 'membre') . ' ' . ($n > 1 ? 'repartent' : 'repart') . ' avec ' . fmt_chips(CASINO_START) . ' jetons.', 'ok');
    redirect('/casino');
}
if (is_post() && post('do') === 'cashback') {
    $gain = cashback_claim($my);
    flash($gain ? 'Cashback : +' . fmt_chips($gain) . ' jetons.' : 'Pas de cashback à réclamer aujourd\'hui.', $gain ? 'ok' : 'err');
    redirect('/casino');
}
if (is_post() && post('do') === 'pouce') {
    $gain = pouce_claim($my);
    $why = ['used' => 'Tu as déjà eu ton coup de pouce aujourd\'hui. Reviens demain !', 'seated' => 'Lève-toi d\'abord de ta table de poker.', 'no' => 'Le coup de pouce est pour ceux qui ont moins de ' . fmt_chips(POUCE_BELOW) . ' jetons.'];
    flash($gain ? 'Coup de pouce : te revoilà à ' . fmt_chips(POUCE_TO) . ' jetons.' : ($why[pouce_state($my)] ?? 'Pas de coup de pouce pour l\'instant.'), $gain ? 'ok' : 'err');
    redirect('/casino');
}
if (is_post()) {
    // Sans JS : le formulaire part en page entière (avec JS, casino.js l'envoie à /api/casino/don).
    $amount = (int) post('amount');
    $to = $_POST['to'] ?? [];
    $err = chips_give($my, is_array($to) ? $to : [$to], $amount, is_admin() && post('bank') === '1', $names);
    flash($err ?? gift_done($amount, $names), $err ? 'err' : 'ok');
    redirect('/casino');
}
$mine = chips($my);
$rows = fortunes();
$looks = shop_looks(array_column($rows, 'id'));
$log = all('SELECT * FROM casino_log WHERE user_id = ? ORDER BY id DESC LIMIT 12', [$my]);
$giftFields = gift_fields();
$seated = array_sum(array_map(function ($t) { return count($t['players']); }, poker_tables()));
// Prochain refill : lundi prochain à minuit (heure de Paris). Le compte à rebours part du nombre de secondes donné ici.
$refillAt = strtotime(week_start() . ' +7 days');
$refillLeft = max(0, $refillAt - time());
$months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$refillDay = 'lundi ' . date('j', $refillAt) . ' ' . $months[(int) date('n', $refillAt) - 1] . ' à minuit';
$seatedHere = wallet($my)['table_id'] !== null;
// Roue du jour : la case tirée aujourd'hui (null : pas encore tourné) et les secondes jusqu'à minuit, heure de Paris.
$wheelSeg = wheel_today($my);
$wheelLeft = max(1, strtotime('tomorrow') - time());
$wheelWait = floor($wheelLeft / 3600) . ' h ' . floor($wheelLeft % 3600 / 60) . ' min';
// Aides de la banque : le cashback d'hier (null : déjà réclamé aujourd'hui) et l'état du coup de pouce.
$cashback = cashback_due($my);
$pouce = pouce_state($my);
layout_start('Casino', ['class' => 'casino lobbypage']); ?>
<div class="head"><h1>Casino</h1><p class="purse"><strong data-purse><?= fmt_chips($mine) ?></strong> jetons</p></div>
<div class="lobby">
<aside class="livetables" aria-labelledby="live-titre">
  <h2 id="live-titre"><span class="dot" aria-hidden="true"></span>Tables actives</h2>
  <div data-live-tables aria-live="polite"><?= active_tables_html() ?></div>
</aside>
<div class="lobby-main">
<div class="bonus">
<section class="refill" aria-labelledby="refill-titre">
  <h2 id="refill-titre">Prochain refill</h2>
  <p class="countdown" data-refill="<?= $refillLeft ?>"><span data-refill-text><?= $refillLeft >= 86400 ? floor($refillLeft / 86400) . ' j ' : '' ?><?= floor($refillLeft % 86400 / 3600) ?> h <?= floor($refillLeft % 3600 / 60) ?> min</span></p>
  <p class="when"><?= e($refillDay) ?></p>
  <p class="mine"><?php if ($mine >= CASINO_REFILL): ?>Tu as <?= fmt_chips($mine) ?> jetons : le refill ne te concerne pas, il ne remonte que ceux qui sont sous <?= fmt_chips(CASINO_REFILL) ?>.<?php elseif ($seatedHere): ?>Tu remonteras à <?= fmt_chips(CASINO_REFILL) ?> jetons, une fois levé de ta table de poker.<?php else: ?>Tu remonteras à <?= fmt_chips(CASINO_REFILL) ?> jetons, soit <strong>+<?= fmt_chips(CASINO_REFILL - $mine) ?></strong>.<?php endif; ?></p>
</section>
<section class="wheel" aria-labelledby="roue-titre" data-wheel data-next="<?= $wheelLeft ?>"<?= $wheelSeg !== null ? ' data-seg="' . $wheelSeg . '"' : '' ?>>
  <div class="wdisc">
    <svg viewBox="-110 -110 220 220" role="img" aria-label="Roue du jour : <?= e(implode(', ', WHEEL)) ?> jetons">
      <circle r="106" class="wrim"/>
      <g class="wspin" data-wheel-disc<?= $wheelSeg !== null ? ' style="transform: rotate(' . -360 / count(WHEEL) * $wheelSeg . 'deg)"' : '' ?>>
        <?php $n = count(WHEEL); $step = 360 / $n; foreach (WHEEL as $i => $v):
          $a = deg2rad($i * $step - $step / 2); $b = deg2rad($i * $step + $step / 2);
          $p = sprintf('M0 0L%.2f %.2fA98 98 0 0 1 %.2f %.2fZ', 98 * sin($a), -98 * cos($a), 98 * sin($b), -98 * cos($b)); ?>
        <path d="<?= $p ?>" class="wseg <?= $v === max(WHEEL) ? 'top' : ($i % 2 ? 'b' : 'a') ?><?= $i === $wheelSeg ? ' won' : '' ?>" data-i="<?= $i ?>"/>
        <text transform="rotate(<?= $i * $step ?>) translate(0 -68)" class="wnum<?= $v === max(WHEEL) ? ' top' : '' ?>"><?= $v ?></text>
        <?php endforeach; ?>
      </g>
      <circle r="18" class="whub"/><image href="/assets/jetons/or.svg" x="-15" y="-15" width="30" height="30"/>
      <path d="M-9 -110L9 -110L0 -88Z" class="wneedle"/>
    </svg>
  </div>
  <div class="winfo">
    <h2 id="roue-titre">Bonus du jour</h2>
    <?php if ($wheelSeg === null): ?>
    <p class="wtext" data-wheel-text role="status">Un tour gratuit par jour : de 50 à 500 jetons, pour toi.</p>
    <button type="button" class="btn primary" data-wheel-spin>Tourner la roue</button>
    <?php else: ?>
    <p class="wtext" data-wheel-text role="status">Aujourd'hui, la roue t'a donné <strong>+<?= fmt_chips(WHEEL[$wheelSeg]) ?></strong> jetons.</p>
    <?php endif; ?>
    <p class="wnext" data-wheel-next<?= $wheelSeg === null ? ' hidden' : '' ?>>Prochain tour dans <span data-wheel-wait><?= $wheelWait ?></span>, à minuit.</p>
  </div>
</section>
<section class="aide<?= $cashback && $cashback['gain'] ? ' ready' : '' ?>" aria-labelledby="cashback-titre">
  <h2 id="cashback-titre"><span aria-hidden="true">💸</span> Cashback</h2>
  <?php if ($cashback === null): ?>
  <p>Réclamé aujourd'hui. Le prochain sera prêt demain, à minuit.</p>
  <?php elseif ($cashback['gain']): ?>
  <p>Hier, la banque t'a pris <strong><?= fmt_chips($cashback['loss']) ?></strong> jetons. Elle t'en rend <?= CASHBACK_RATE ?> %.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="cashback"><button class="btn primary">Réclamer +<?= fmt_chips($cashback['gain']) ?></button></form>
  <?php else: ?>
  <p>Rien à réclamer : tu n'as rien perdu contre la banque hier.</p>
  <?php endif; ?>
  <p class="note">Chaque jour, la banque rend <?= CASHBACK_RATE ?> % de ce que tu as perdu la veille à la roulette, au blackjack, au Mur et au Plinko (jusqu'à <?= fmt_chips(CASHBACK_MAX) ?>). Le poker et les paris n'en font pas partie : là, tu perds contre les autres membres.</p>
</section>
<section class="aide<?= $pouce === 'ok' ? ' ready' : '' ?>" aria-labelledby="pouce-titre">
  <h2 id="pouce-titre"><span aria-hidden="true">🤝</span> Coup de pouce</h2>
  <?php if ($pouce === 'ok'): ?>
  <p>Presque à sec ? La banque te remonte à <strong><?= fmt_chips(POUCE_TO) ?></strong> jetons.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="pouce"><button class="btn primary">Remonter à <?= fmt_chips(POUCE_TO) ?></button></form>
  <?php elseif ($pouce === 'used'): ?>
  <p>Utilisé aujourd'hui. Le prochain sera possible demain, à minuit.</p>
  <?php elseif ($pouce === 'seated'): ?>
  <p>Tu y as droit, mais lève-toi d'abord de ta table de poker.</p>
  <?php else: ?>
  <p>Tu as de quoi jouer : il n'est pas pour toi aujourd'hui.</p>
  <?php endif; ?>
  <p class="note">Une fois par jour, qui a moins de <?= fmt_chips(POUCE_BELOW) ?> jetons (mises sur les paris en cours comprises) remonte à <?= fmt_chips(POUCE_TO) ?>.</p>
</section>
</div>
<section class="vitrine" aria-labelledby="vitrine-titre">
  <h2 id="vitrine-titre">Les jetons de Winterfell</h2>
  <p>Frappés pour la maison : le loup gravé dans l'or, le nom du château sur la tranche. Tes gains se dépensent à la <a href="/casino/boutique">boutique</a>.</p>
  <ul>
    <?php foreach ([1, 5, 25, 100, 500, 1000] as $v): ?><li><img src="/assets/jetons/<?= $v ?>.svg" alt="Jeton de <?= $v ?>" width="96" height="96"><span><?= fmt_chips($v) ?></span></li><?php endforeach; ?>
    <li class="gold"><img src="/assets/jetons/or.svg" alt="Jeton d'or de Winterfell" width="96" height="96"><span>Le jeton d'or</span></li>
  </ul>
</section>
<a class="shoplink" href="/casino/boutique"><span class="glyph" aria-hidden="true">🛍️</span><span><strong>La boutique</strong><small>Cadres d'avatar, titres, pseudos en couleur, emotes : dépense tes gains, et que toute la table le voie.</small></span><span class="go" aria-hidden="true">→</span></a>
<?php $achGot = count(array_intersect_key(ach_of($my), ACHIEVEMENTS)); $achGift = array_sum(ach_unclaimed($my)); ?>
<a class="shoplink achlink" href="/casino/succes"><span class="glyph" aria-hidden="true">🏆</span><span><strong>Succès <span class="muted">· <?= $achGot ?> sur <?= count(ACHIEVEMENTS) ?></span><?php if ($achGift): ?> <span class="achgift">· 🎁 <?= fmt_chips($achGift) ?> jetons à réclamer</span><?php endif; ?></strong><small>Premier blackjack, quinte flush, ruiné trois fois… Tout ce que tu as débloqué, et ce qu'il te reste.</small></span><span class="go" aria-hidden="true">→</span></a>
<?php try { $betsOpen = count(bets_for($my, false)); $betsJudge = bets_to_judge($my); } catch (PDOException $e) { $betsOpen = $betsJudge = 0; } // tables pas encore créées ?>
<a class="shoplink betlink" href="/casino/paris"><span class="glyph" aria-hidden="true">🎯</span><span><strong>Paris entre membres <span class="muted">· <?= $betsOpen ? plural($betsOpen, 'pari') . ' en cours' : 'aucun en cours' ?></span><?php if ($betsJudge): ?> <span class="achgift">· ⚖️ <?= plural($betsJudge, 'pari') ?> à trancher</span><?php endif; ?></strong><small>Crée ton pari, envoie le lien, et que chacun mise sur la bonne réponse. Les cotes suivent les mises.</small></span><span class="go" aria-hidden="true">→</span></a>
<h2>Les rooms</h2>
<div class="rooms">
<?php foreach (CASINO_ROOMS as $key => $room): $rt = room_tables($room); $n = count(room_players($rt)); ?>
  <a class="room room-<?= $key ?>" href="/casino/room/<?= $key ?>">
    <span class="roomchip"><img src="/assets/jetons/<?= (int) $room['chip'] ?>.svg" alt="" width="112" height="112"><span><?= fmt_chips($room['chip']) ?></span></span>
    <span class="rinfo"><strong><?= e($room['name']) ?></strong><small><?= e(room_range_text($rt)) ?></small><small class="rwho"><?= $n ? plural($n, 'joueur') . ' en ce moment' : 'Personne pour l\'instant' ?></small></span>
  </a>
<?php endforeach; ?>
</div>
<h2>Tous les jeux</h2>
<div class="games">
  <a class="game" href="/casino/roulette"><span class="glyph red" aria-hidden="true">◉</span><strong>Roulette</strong><small>Européenne, un seul zéro. Un numéro plein paie 35 fois la mise.</small></a>
  <a class="game" href="/casino/blackjack"><span class="glyph" aria-hidden="true">♠</span><strong>Blackjack</strong><small>Contre le croupier, seul ou à plusieurs, ou pour le plaisir sans jetons. Le blackjack paie 3 contre 2.</small></a>
  <a class="game" href="/casino/mur"><span class="glyph" aria-hidden="true">❄</span><strong>Le Mur</strong><small>Tout le monde grimpe ensemble, le multiplicateur monte. Descends avant que le Mur tombe.</small></a>
  <a class="game" href="/casino/plinko"><span class="glyph gold" aria-hidden="true">▼</span><strong>Plinko</strong><small>La bille dévale les clous de glace. Au centre on perd un peu, au bord on gagne jusqu'à ×200.</small></a>
  <a class="game" href="/casino/poker"><span class="glyph red" aria-hidden="true">♥</span><strong>Poker</strong><small>Texas Hold'em entre membres. <?= $seated ? plural($seated, 'joueur') . ' à table en ce moment.' : 'Personne à table pour l\'instant.' ?></small></a>
</div>
<div class="cols">
  <section id="fortunes">
    <div class="head"><h2>Fortunes</h2><a href="/casino/historique">Courbe des fortunes →</a></div>
    <?php if ($rows): ?><ol class="scores ranks"><?php foreach ($rows as $r): ?><li<?= (int) $r['id'] === $my ? ' class="me"' : '' ?>><span class="place"><?= (int) $r['place'] ?></span><?= avatar($r, 'sm' . (isset($looks[$r['id']]['frame']) ? ' fr-' . $looks[$r['id']]['frame'] : '')) ?><a class="grow" href="/membres/<?= (int) $r['id'] ?>"><?= shop_name($r['username'], $looks[$r['id']] ?? []) ?></a><strong><?= fmt_chips($r['total']) ?></strong></li><?php endforeach; ?></ol>
    <?php else: ?><p class="muted">Personne n'a encore joué.</p><?php endif; ?>
  </section>
  <div>
    <section>
      <h2>Faire un don</h2>
      <?php if ($giftFields !== ''): ?>
      <form method="post" class="gift" data-gift-form><?= csrf_field() ?>
        <?= $giftFields ?>
        <button class="btn primary" data-gift-send>Donner</button>
      </form>
      <?php else: ?><p class="muted">Aucun autre membre à qui donner.</p><?php endif; ?>
    </section>
    <?php if (is_admin()): ?>
    <section class="dust">
      <h2>Bite the dust</h2>
      <p>Remet tout le casino à zéro : chaque membre repart avec <?= fmt_chips(CASINO_START) ?> jetons, les tables de poker et de blackjack sont vidées, les paris en cours arrêtés, et les jetons posés ou misés disparaissent. Impossible à annuler.</p>
      <form method="post" data-confirm="Remettre les jetons de tout le monde à <?= fmt_chips(CASINO_START) ?> ? Les tables seront vidées. Impossible à annuler." data-retype="BITE THE DUST" data-ask="Pour confirmer, tape BITE THE DUST"><?= csrf_field() ?><input type="hidden" name="do" value="reset"><input type="hidden" name="retyped" value="">
        <button class="btn danger">Bite the dust</button>
      </form>
    </section>
    <?php endif; ?>
    <section>
      <div class="head"><h2>Mes derniers coups</h2><a href="/casino/historique#coups">Tout l'historique →</a></div>
      <ul class="list ledger"><?php foreach ($log as $l): ?><li><span class="grow"><?= e(CASINO_GAMES[$l['game']] ?? $l['game']) ?><?= $l['note'] !== '' ? ' <small>' . e($l['note']) . '</small>' : '' ?><br><small><?= when($l['at']) ?></small></span><strong class="<?= $l['delta'] > 0 ? 'on' : 'muted' ?>"><?= ($l['delta'] > 0 ? '+' : '−') . fmt_chips(abs((int) $l['delta'])) ?></strong></li><?php endforeach; ?></ul>
    </section>
  </div>
</div>
</div>
</div>
<script src="<?= asset('casino.js') ?>" defer></script>
<?php layout_end();
