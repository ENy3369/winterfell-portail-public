<?php
$s = quiz_session((int) $params[0]);
if (!$s) abort(404, 'Partie introuvable');
$s = quiz_tick($s);
$status = quiz_status($s);
$url = '/quiz/' . (int) $s['id'];
$host = (int) $s['creator_id'] === (int) me()['id'] || is_admin();
if (is_post()) {
    if (!$host) abort(403, 'Seul le créateur peut faire ça');
    if (post('do') === 'start' && $status === 'waiting') quiz_start($s);
    if (post('do') === 'stop' && $status !== 'finished') run('UPDATE quiz_sessions SET is_active = 0, finished_at = NOW() WHERE id = ?', [$s['id']]);
    redirect($url);
}
layout_start($s['title'], ['class' => 'narrow']); ?>
<p class="crumb"><a href="/quiz">Quiz</a></p>
<h1><?= e($s['title']) ?></h1>
<?php if ($status === 'finished'): $scores = quiz_scores((int) $s['id']); $top = (int) ($scores[0]['score'] ?? 0); ?>
  <p class="lead"><?= $s['total'] ? 'Résultats sur ' . plural((int) $s['total'], 'question') : 'Partie annulée avant le départ.' ?></p>
  <?php if ($s['total']): ?><ol class="scores"><?php foreach ($scores as $p): ?><li<?= $top && (int) $p['score'] === $top ? ' class="win"' : '' ?>><?= avatar($p, 'sm') ?><span class="grow"><?= e($p['username']) ?></span><strong><?= (int) $p['score'] ?></strong></li><?php endforeach; ?></ol><?php endif; ?>
  <a class="btn" href="/quiz">Retour aux quiz</a>
<?php else: ?>
  <div id="quiz" data-id="<?= (int) $s['id'] ?>" data-status="<?= $status ?>" data-seconds="<?= QUIZ_SECONDS ?>">
  <?php if ($status === 'waiting'): ?>
    <div class="sign"><p>Code de la partie</p><p class="clock"><?= e($s['code']) ?></p></div>
    <h2>Joueurs</h2><ul class="people" data-players></ul>
    <?php if ($host): ?><div class="actions"><?= action_button($url, 'Lancer la partie', ['do' => 'start'], null, 'btn primary') ?><?= action_button($url, 'Annuler', ['do' => 'stop'], 'Annuler cette partie ?', 'btn') ?></div><?php else: ?><p class="muted">En attente du créateur de la partie.</p><?php endif; ?>
  <?php else: ?>
    <p class="qhead"><span data-progress></span><span data-timer></span></p>
    <progress data-bar max="<?= QUIZ_SECONDS ?>" value="<?= QUIZ_SECONDS ?>" aria-hidden="true"></progress>
    <h2 class="question" data-question aria-live="polite"></h2>
    <div class="options" data-options></div>
    <p class="hint" data-hint role="status"></p>
    <?php if ($host) echo action_button($url, 'Arrêter la partie', ['do' => 'stop'], 'Arrêter la partie pour tout le monde ?'); ?>
  <?php endif; ?>
  </div>
<?php endif; layout_end();
