<?php
// Succès du casino : les miens (/casino/succes) ou ceux d'un membre (/casino/succes/N).
$my = (int) me()['id'];
if (is_post()) {
    // Réclamer la récompense d'un succès, ou toutes d'un coup.
    $key = (string) post('ach');
    $got = ach_claim($my, $key === 'tout' ? array_keys(ach_unclaimed($my)) : [$key]);
    flash($got ? '+' . fmt_chips($got) . ' jetons réclamés !' : 'Rien à réclamer.', $got ? 'ok' : 'err');
    redirect('/casino/succes' . ($key !== 'tout' && isset(ACHIEVEMENTS[$key]) ? '#' . $key : ''));
}
$id = isset($params[0]) ? (int) $params[0] : $my;
$who = one('SELECT id, username FROM users WHERE id = ? AND is_approved = 1', [$id]);
if (!$who) abort(404, 'Membre introuvable');
$mine = $id === $my;
$have = ach_of($id);
$progress = ach_progress($id);
$holders = ach_holders();
$members = max(1, (int) val('SELECT COUNT(*) FROM casino_wallets w JOIN users u ON u.id = w.user_id WHERE u.is_approved = 1'));
$total = count(ACHIEVEMENTS);
$got = count(array_intersect_key($have, ACHIEVEMENTS));
$unclaimed = $mine ? ach_unclaimed($my) : [];

layout_start($mine ? 'Mes succès' : 'Succès de ' . $who['username'], ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a><?php if (!$mine): ?> · <a href="/membres/<?= $id ?>"><?= e($who['username']) ?></a><?php endif; ?></p>
<div class="head"><h1><?= $mine ? 'Mes succès' : 'Succès de ' . e($who['username']) ?></h1><p class="purse"><strong><?= $got ?></strong> sur <?= $total ?></p></div>
<div class="achbar" role="progressbar" aria-label="Succès débloqués" aria-valuemin="0" aria-valuemax="<?= $total ?>" aria-valuenow="<?= $got ?>"><span style="width: <?= round($got / $total * 100, 1) ?>%"></span></div>
<?php if ($mine): ?><p class="muted">Ils se débloquent en jouant, et une notification te prévient. Chacun rapporte des jetons, une seule fois : réclame-les ici. Les succès restent, même après un refill ou un « Bite the dust ».</p>
<?php if ($unclaimed): ?><div class="achclaim">
  <p><span aria-hidden="true">🎁</span> <strong><?= fmt_chips(array_sum($unclaimed)) ?> jetons</strong> à réclamer, pour <?= plural(count($unclaimed), 'succès', 'succès') ?>.</p>
  <?= action_button('/casino/succes', 'Tout réclamer', ['ach' => 'tout'], null, 'btn primary') ?>
</div><?php endif; ?>
<?php else: ?><p class="muted"><a href="/casino/succes">Voir les miens</a></p><?php endif; ?>

<?php foreach (ACH_GROUPS as $group => $label): ?>
<section class="shelf">
  <h2><?= e($label) ?></h2>
  <ul class="achs">
    <?php foreach (ACHIEVEMENTS as $key => [$g, $icon, $name, $how]): if ($g !== $group) continue;
        $at = $have[$key] ?? null;
        $goal = ach_goal($key);
        $n = $holders[$key] ?? 0; ?>
    <li class="ach<?= $at ? ' got' : '' ?>" id="<?= e($key) ?>">
      <span class="achicon" aria-hidden="true"><?= $icon ?></span>
      <div>
        <h3><?= e($name) ?><?php if (!$at): ?><span class="sr"> (pas encore débloqué)</span><?php endif; ?></h3>
        <p class="muted"><?= e($how) ?></p>
        <p class="achmeta">
          <?php if (isset($unclaimed[$key])): ?><?= action_button('/casino/succes', 'Réclamer +' . fmt_chips($unclaimed[$key]), ['ach' => $key], null, 'btn primary small') ?>
          <?php elseif (ACH_CHIPS[$key] ?? 0): ?><span class="tag achprize<?= $at ? ' done' : '' ?>" title="<?= $at ? 'Déjà réclamés' : 'À réclamer une fois le succès débloqué' ?>">+<?= fmt_chips(ACH_CHIPS[$key]) ?> jetons</span><?php endif; ?>
          <?php if ($at): ?><span class="tag ok">Débloqué le <?= date('d/m/Y', strtotime($at)) ?></span>
          <?php elseif ($goal): [$stat, $step] = $goal; ?><span class="tag"><?= fmt_chips(min($step, $progress[$stat] ?? 0)) ?> / <?= fmt_chips($step) ?></span>
          <?php endif; ?>
          <small><?= $n ? ($n === 1 ? '1 membre' : $n . ' membres') . ' · ' . round(min(100, $n / $members * 100)) . ' %' : 'Personne pour l\'instant' ?></small>
        </p>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
<?php layout_end();
