<?php
// Un pari, par son code : la page qu'on partage. On y mise ; son créateur (ou un admin) ferme les mises,
// désigne la bonne réponse ou annule.
$my = (int) me()['id'];
$code = $params[0];
if (is_post()) {
    $do = post('do');
    if ($do === 'bet') {
        $err = bet_place($my, $code, (int) post('opt', '-1'), (int) post('amount'));
        $b = bet_get($code);
        if (!$err && $b) $_SESSION['bet_last'] = (int) post('amount'); // pour préremplir la prochaine mise
        flash($err ?? 'Mise enregistrée : ' . fmt_chips((int) post('amount')) . ' jetons sur « ' . ($b['options'][(int) post('opt')] ?? '') . ' ».', $err ? 'err' : 'ok');
    } elseif ($do === 'close') {
        $err = bet_close($code);
        flash($err ?? 'Les mises sont fermées. Reste à désigner la bonne réponse.', $err ? 'err' : 'ok');
    } elseif ($do === 'settle') {
        $err = bet_settle($code, (int) post('winner', '-1'));
        flash($err ?? 'Pari réglé : le pot est versé aux gagnants.', $err ? 'err' : 'ok');
    } elseif ($do === 'void') {
        $err = bet_void($code);
        flash($err ?? 'Pari annulé : chacun a récupéré sa mise.', $err ? 'err' : 'ok');
    }
    redirect(bet_url($code));
}

$b = bet_get($code);
if (!$b) abort(404, 'Ce pari n\'existe pas (ou plus)');
$stakes = bet_stakes($b['id']);
$pools = bet_pools($stakes, count($b['options']));
$odds = bet_odds($pools);
$pot = array_sum($pools);
$judge = bet_can_judge($b);
$state = $b['state'];
$chips = chips($my);
$myStakes = array_fill(0, count($b['options']), 0);
$myBack = null;
foreach ($stakes as $s) if ($s['user_id'] === $my) { $myStakes[$s['opt']] += $s['amount']; $myBack = ($myBack ?? 0) + (int) $s['payout']; }
$bettors = [];
foreach ($stakes as $s) $bettors[$s['opt']][] = $s;
$people = count(array_unique(array_column($stakes, 'user_id')));
$link = bet_full_url($code);
$last = (int) ($_SESSION['bet_last'] ?? 0);
$stateText = [
    'open' => $b['closes_at'] ? 'Mises ouvertes jusqu\'au ' . date('d/m à H:i', strtotime($b['closes_at'])) . ' (encore ' . bet_left($b['closes_at']) . ')' : 'Mises ouvertes',
    'closed' => 'Mises fermées : on attend que ' . ($b['user_id'] === $my ? 'tu désignes' : e($b['username'] ?? 'le créateur') . ' désigne') . ' la bonne réponse',
    'won' => $b['settled_at'] ? 'Réglé le ' . date('d/m à H:i', strtotime($b['settled_at'])) : 'Réglé',
    'void' => 'Annulé : chacun a récupéré sa mise',
    'dust' => 'Arrêté par « Bite the dust » : les mises ont disparu avec le reste',
][$state];

layout_start($b['question'], ['class' => 'casino betpage']); ?>
<p class="crumb"><a href="/casino">Casino</a> · <a href="/casino/paris">Paris</a></p>
<div class="head"><h1><?= e($b['question']) ?></h1><p class="purse"><strong data-purse><?= fmt_chips($chips) ?></strong> jetons</p></div>
<p class="betmeta">
  <span class="tag<?= $state === 'open' ? ' ok' : '' ?>" data-bet-state><?= $stateText ?></span>
  <small>Lancé par <?= $b['username'] !== null ? '<a href="/membres/' . $b['user_id'] . '">' . e($b['username']) . '</a>' : 'un ancien membre' ?> <?= when($b['created_at']) ?><?= $b['listed'] ? '' : ' · 🔗 sur invitation' ?></small>
</p>
<?php if ($b['details'] !== ''): ?><p class="betdetails"><?= nl2br(e($b['details'])) ?></p><?php endif; ?>

<div class="betpot"><span>Pot</span><strong data-bet-pot><?= fmt_chips($pot) ?></strong><small data-bet-people><?= plural($people, 'parieur') ?></small></div>

<form method="post" class="betform" data-betform data-pools="<?= e(json_encode($pools)) ?>" data-chips="<?= $chips ?>" data-code="<?= e($code) ?>" data-v="<?= e(bet_version($b, $stakes)) ?>"<?= in_array($state, ['open', 'closed'], true) ? ' data-live' : '' ?>><?= csrf_field() ?>
  <input type="hidden" name="do" value="bet">
  <ul class="betopts-view">
    <?php foreach ($b['options'] as $i => $o):
      $share = $pot ? $pools[$i] / $pot * 100 : 0;
      $isWin = $state === 'won' && $b['winner'] === $i; ?>
    <li class="betopt<?= $isWin ? ' win' : ($state === 'won' ? ' lose' : '') ?>">
      <label>
        <?php if ($state === 'open'): ?><input type="radio" name="opt" value="<?= $i ?>" required><?php endif; ?>
        <span class="olabel"><?= $isWin ? '🏆 ' : '' ?><?= e($o) ?></span>
        <span class="odds" data-odds="<?= $i ?>" title="Cote : ce que rapporte 1 jeton misé si cette réponse gagne"><?= fmt_odds($odds[$i]) ?></span>
        <span class="obar" aria-hidden="true"><span data-bar="<?= $i ?>" style="width: <?= round($share, 1) ?>%"></span></span>
        <small class="opool"><span data-pool="<?= $i ?>"><?= fmt_chips($pools[$i]) ?></span> jetons<?= $myStakes[$i] ? ' · <strong>dont ' . fmt_chips($myStakes[$i]) . ' à toi</strong>' : '' ?></small>
      </label>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($state === 'open'): ?>
  <div class="betstake">
    <label>Ta mise<input type="number" name="amount" min="1" max="<?= max(1, min($chips, BET_POOL_MAX)) ?>" step="1" required inputmode="numeric" value="<?= $last && $last <= $chips ? $last : '' ?>" data-bet-amount></label>
    <div class="giftquick" data-bet-quick hidden>
      <?php foreach ([10, 50, 100, 500, 1000] as $n): ?><button type="button" class="btn small" data-add="<?= $n ?>">+<?= fmt_chips($n) ?></button><?php endforeach; ?>
      <button type="button" class="btn small" data-all>Tapis</button>
    </div>
    <p class="hint" data-bet-preview role="status">Choisis une réponse et ta mise : la page te dira ce que tu toucherais.</p>
    <button class="btn primary">Parier</button>
  </div>
  <p class="muted small">Une mise ne se reprend pas. Tu peux miser plusieurs fois, et sur plusieurs réponses. Si personne n'a misé sur la bonne réponse, tout le monde est remboursé.</p>
  <?php endif; ?>
</form>
<p class="betfresh" data-bet-fresh hidden>De nouvelles mises sont arrivées. <a href="<?= bet_url($code) ?>">Actualiser</a></p>

<?php if ($myBack !== null && in_array($state, ['won', 'void'], true)): $myIn = array_sum($myStakes); $net = $myBack - $myIn; ?>
<p class="flash <?= $net >= 0 ? 'ok' : 'err' ?> betresult"><?= $state === 'void' ? 'Tu as récupéré tes ' . fmt_chips($myIn) . ' jetons.' : ($net > 0 ? 'Gagné ! Tu as touché ' . fmt_chips($myBack) . ' jetons pour ' . fmt_chips($myIn) . ' misés (+' . fmt_chips($net) . ').' : ($net === 0 ? 'Tu as récupéré ta mise : ' . fmt_chips($myBack) . ' jetons.' : 'Perdu : tes ' . fmt_chips($myIn) . ' jetons sont partis aux gagnants.')) ?></p>
<?php endif; ?>

<section class="panel betshare" aria-labelledby="partager-titre">
  <h2 id="partager-titre">Inviter à parier</h2>
  <p class="muted">Envoie ce lien (Discord, SMS, chat…) : tout membre qui l'ouvre peut miser<?= $state === 'open' ? '' : ', tant que les mises sont ouvertes' ?>.</p>
  <div class="inline grow sharelink">
    <input readonly value="<?= e($link) ?>" aria-label="Lien du pari" data-bet-link>
    <button type="button" class="btn small" data-copy hidden>Copier le lien</button>
    <button type="button" class="btn small" data-share hidden data-title="<?= e($b['question']) ?>">Partager…</button>
  </div>
</section>

<?php if ($judge && in_array($state, ['open', 'closed'], true)): ?>
<section class="panel betjudge" aria-labelledby="trancher-titre">
  <h2 id="trancher-titre"><?= $b['user_id'] === $my ? 'Ton pari' : 'Arbitrage (admin)' ?></h2>
  <?php if ($state === 'open'): ?>
  <p><?= action_button(bet_url($code), 'Fermer les mises maintenant', ['do' => 'close'], 'Fermer les mises ? Plus personne ne pourra parier.', 'btn small') ?></p>
  <?php endif; ?>
  <form method="post" class="inline" data-confirm="Valider ce résultat ? Le pot sera versé aux gagnants, impossible à défaire."><?= csrf_field() ?>
    <input type="hidden" name="do" value="settle">
    <label class="sr" for="winner">Bonne réponse</label>
    <select name="winner" id="winner" required><option value="">La bonne réponse est…</option><?php foreach ($b['options'] as $i => $o): ?><option value="<?= $i ?>"><?= e($o) ?></option><?php endforeach; ?></select>
    <button class="btn primary small">Régler le pari</button>
  </form>
  <p class="hint">Régler ferme aussi les mises. Tranche honnêtement : tout le monde voit qui a misé quoi.</p>
  <p><?= action_button(bet_url($code), 'Annuler et rembourser tout le monde', ['do' => 'void'], 'Annuler le pari ? Chacun récupère sa mise.', 'link danger') ?></p>
</section>
<?php endif; ?>

<section aria-labelledby="parieurs-titre">
  <h2 id="parieurs-titre">Les mises</h2>
  <?php if (!$stakes): ?><p class="muted">Personne n'a encore misé. <?= $state === 'open' ? 'À toi d\'ouvrir le bal !' : '' ?></p>
  <?php else: ?>
  <?php foreach ($b['options'] as $i => $o): if (empty($bettors[$i])) continue; ?>
  <h3 class="bethead"><?= e($o) ?> <small class="muted"><?= fmt_odds($odds[$i]) ?></small></h3>
  <ul class="list ledger">
    <?php foreach ($bettors[$i] as $s): ?>
    <li<?= $s['user_id'] === $my ? ' class="me"' : '' ?>><?= $s['username'] !== null ? avatar($s, 'sm') : '' ?><span class="grow"><?= $s['username'] !== null ? '<a href="/membres/' . $s['user_id'] . '">' . e($s['username']) . '</a>' : 'Ancien membre' ?><br><small><?= when($s['at']) ?></small></span>
      <strong><?= fmt_chips($s['amount']) ?></strong>
      <?php if ($state === 'won'): ?><span class="<?= $s['payout'] > 0 ? 'on' : 'muted' ?>"><?= $s['payout'] > 0 ? '→ ' . fmt_chips($s['payout']) : 'perdu' ?></span><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endforeach; ?>
  <?php endif; ?>
</section>
<script src="<?= asset('paris.js') ?>" defer></script>
<?php layout_end();
