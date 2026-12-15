<?php
// Paris entre membres : la liste (ouverts, à régler, terminés) et le formulaire pour en créer un.
$my = (int) me()['id'];
if (is_post()) {
    $opts = $_POST['opt'] ?? [];
    [$err, $code] = bet_create($my, post('question'), post('details'), is_array($opts) ? $opts : [], post('closes'), post('listed') === '1');
    if ($err) {
        flash($err, 'err');
        $_SESSION['bet_draft'] = ['question' => post('question'), 'details' => post('details'), 'opt' => is_array($opts) ? array_values(array_filter($opts, 'is_string')) : [], 'closes' => post('closes'), 'listed' => post('listed') === '1'];
        redirect('/casino/paris#creer');
    }
    flash('Pari créé ! Envoie le lien à ceux que tu veux faire parier.');
    redirect(bet_url($code));
}
$draft = $_SESSION['bet_draft'] ?? ['question' => '', 'details' => '', 'opt' => ['Oui', 'Non'], 'closes' => '', 'listed' => true];
unset($_SESSION['bet_draft']);
$draftOpts = array_pad(array_slice($draft['opt'], 0, BET_OPTS_MAX), 4, '');

$open = bets_for($my, false);
$done = bets_for($my, true, 20);
$judge = array_values(array_filter($open, function ($b) use ($my) { return $b['user_id'] === $my && $b['state'] === 'closed'; }));
$open = array_values(array_filter($open, function ($b) use ($my) { return !($b['user_id'] === $my && $b['state'] === 'closed'); }));
$mine = chips($my);

/** Une ligne de la liste des paris. */
$row = function (array $b) use ($my): string {
    $state = [
        'open' => $b['closes_at'] ? 'Ferme dans ' . bet_left($b['closes_at']) : 'Ouvert',
        'closed' => 'Mises fermées, résultat attendu',
        'won' => 'Gagnant : ' . ($b['options'][$b['winner']] ?? '?'),
        'void' => 'Annulé, remboursé',
        'dust' => 'Arrêté par « Bite the dust »',
    ][$b['state']];
    $me = '';
    if ($b['mine']) {
        $me = 'Ta mise : ' . fmt_chips($b['mine']);
        if ($b['mine_back'] !== null && $b['state'] !== 'dust') {
            $net = $b['mine_back'] - $b['mine'];
            $me .= $b['state'] === 'void' ? '' : ($net > 0 ? ' · <strong class="on">+' . fmt_chips($net) . '</strong>' : ($net < 0 ? ' · perdu' : ' · rendu'));
        }
    }
    return '<li class="betrow state-' . $b['state'] . '"><a href="' . bet_url($b['code']) . '">'
        . '<strong>' . e($b['question']) . '</strong>'
        . '<small>' . ($b['user_id'] === $my ? 'Ton pari' : 'Par ' . e($b['username'] ?? 'un ancien membre')) . ' · ' . plural(count($b['options']), 'réponse') . ($b['listed'] ? '' : ' · <span title="Visible seulement avec le lien">🔗 sur invitation</span>') . '</small>'
        . '</a><span class="betnums"><span class="tag' . ($b['state'] === 'open' ? ' ok' : '') . '">' . e($state) . '</span>'
        . '<small>Pot : <strong>' . fmt_chips($b['pot']) . '</strong> · ' . plural($b['bettors'], 'parieur') . '</small>'
        . ($me ? '<small>' . $me . '</small>' : '') . '</span></li>';
};

layout_start('Paris', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Paris entre membres</h1><p class="purse"><strong data-purse><?= fmt_chips($mine) ?></strong> jetons</p></div>
<p class="lead">Pose une question, propose les réponses, envoie le lien : chacun mise sur la réponse qu'il croit juste. Toutes les mises vont dans un pot, que les gagnants se partagent au prorata. La cote d'une réponse, c'est le pot divisé par ce qui est misé dessus : elle bouge à chaque mise, comme au PMU.</p>

<?php if ($judge): ?>
<section class="panel betjudge" aria-labelledby="regler-titre">
  <h2 id="regler-titre">⚖️ À toi de trancher</h2>
  <p class="muted">Les mises sont fermées : désigne la bonne réponse pour que les gagnants touchent le pot.</p>
  <ul class="betlist"><?php foreach ($judge as $b) echo $row($b); ?></ul>
</section>
<?php endif; ?>

<div class="cols">
<section aria-labelledby="ouverts-titre">
  <h2 id="ouverts-titre">En cours</h2>
  <?php if ($open): ?><ul class="betlist"><?php foreach ($open as $b) echo $row($b); ?></ul>
  <?php else: ?><p class="muted">Aucun pari en cours. Lance le premier !</p><?php endif; ?>
  <?php if ($done): ?>
  <h2>Terminés</h2>
  <ul class="betlist"><?php foreach ($done as $b) echo $row($b); ?></ul>
  <?php endif; ?>
</section>

<section class="panel" id="creer" aria-labelledby="creer-titre">
  <h2 id="creer-titre">Créer un pari</h2>
  <form method="post" class="betnew" data-betnew><?= csrf_field() ?>
    <label>La question<input name="question" required maxlength="<?= BET_QUESTION_MAX ?>" placeholder="Qui arrive en retard samedi ?" value="<?= e($draft['question']) ?>"></label>
    <fieldset class="betopts">
      <legend>Les réponses possibles <small>(de 2 à <?= BET_OPTS_MAX ?>)</small></legend>
      <div class="presets" data-presets hidden>
        <button type="button" class="btn small" data-preset="Oui|Non">Oui / Non</button>
        <button type="button" class="btn small" data-preset="Avant|Pile à l'heure|Après">Avant / À l'heure / Après</button>
        <button type="button" class="btn small" data-preset="">Vider</button>
      </div>
      <ol data-opts>
        <?php foreach ($draftOpts as $i => $o): ?><li><input name="opt[]" maxlength="<?= BET_OPTION_MAX ?>" aria-label="Réponse <?= $i + 1 ?>" placeholder="Réponse <?= $i + 1 ?>" value="<?= e($o) ?>"<?= $i < 2 ? ' required' : '' ?>></li><?php endforeach; ?>
      </ol>
      <button type="button" class="btn small" data-opt-add hidden>+ Ajouter une réponse</button>
    </fieldset>
    <label>Précisions <small>Facultatif : règles, comment on tranche en cas de doute…</small><textarea name="details" rows="2" maxlength="<?= BET_DETAILS_MAX ?>"><?= e($draft['details']) ?></textarea></label>
    <label>Fin des mises <small>Facultatif : sinon, tu fermes les mises toi-même.</small><input type="datetime-local" name="closes" value="<?= e($draft['closes']) ?>" min="<?= date('Y-m-d\TH:i', time() + 120) ?>"></label>
    <div class="checks"><label><input type="checkbox" name="listed" value="1"<?= $draft['listed'] ? ' checked' : '' ?>> Afficher dans la liste des paris</label></div>
    <p class="hint">Décoché, seuls ceux qui ont le lien le trouvent. Tu pourras aussi miser sur ton propre pari ; c'est toi qui désigneras la bonne réponse, sous les yeux de tous.</p>
    <button class="btn primary">Créer le pari</button>
  </form>
</section>
</div>
<script src="<?= asset('paris.js') ?>" defer></script>
<?php layout_end();
