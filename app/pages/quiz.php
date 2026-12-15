<?php
$my = (int) me()['id'];
$bank = (int) val('SELECT COUNT(*) FROM questions');
$sizes = array_values(array_filter([5, 10, 15, 20, 30], function ($n) use ($bank) { return $n <= $bank; })) ?: ($bank ? [$bank] : []);
if (is_post()) {
    if (post('do') === 'join') {
        $s = one('SELECT id FROM quiz_sessions WHERE code = ? AND is_active = 1', [strtoupper(post('code'))]);
        if (!$s) { flash('Aucune partie en cours avec ce code.', 'err'); redirect('/quiz'); }
        quiz_join((int) $s['id'], $my);
        redirect('/quiz/' . (int) $s['id']);
    }
    $title = mb_substr(post('title'), 0, 120);
    $n = (int) post('n');
    if ($title === '' || !in_array($n, $sizes, true)) { flash('Donne un titre et choisis un nombre de questions.', 'err'); redirect('/quiz'); }
    $code = quiz_code();
    run('INSERT INTO quizzes (user_id, title, code, total_questions) VALUES (?, ?, ?, ?)', [$my, $title, $code, $n]);
    run('INSERT INTO quiz_sessions (quiz_id, code, is_active) VALUES (?, ?, 1)', [(int) db()->lastInsertId(), $code]);
    $id = (int) db()->lastInsertId();
    quiz_join($id, $my);
    redirect("/quiz/$id");
}
$open = all('SELECT s.code, s.timer_started_at, q.title, u.username FROM quiz_sessions s JOIN quizzes q ON q.id = s.quiz_id JOIN users u ON u.id = q.user_id WHERE s.is_active = 1 ORDER BY s.id DESC');
$past = all('SELECT s.id, s.finished_at, q.title FROM quiz_sessions s JOIN quizzes q ON q.id = s.quiz_id WHERE s.finished_at IS NOT NULL AND EXISTS (SELECT 1 FROM quiz_session_questions x WHERE x.session_id = s.id) ORDER BY s.finished_at DESC LIMIT 10');
layout_start('Quiz'); ?>
<div class="head"><h1>Quiz</h1><?php if (is_admin()): ?><a class="btn" href="/admin/questions">Gérer les questions</a><?php endif; ?></div>
<div class="cols even">
  <form method="post" class="panel"><?= csrf_field() ?><input type="hidden" name="do" value="join"><h2>Rejoindre une partie</h2><label>Code à 6 caractères<input class="code" name="code" maxlength="6" required autocomplete="off" autocapitalize="characters"></label><button class="btn primary">Rejoindre</button></form>
  <?php if ($sizes): ?><form method="post" class="panel"><?= csrf_field() ?><input type="hidden" name="do" value="create"><h2>Créer une partie</h2><label>Titre<input name="title" required maxlength="120"></label><label>Nombre de questions<small><?= plural($bank, 'question disponible', 'questions disponibles') ?></small><select name="n"><?php foreach ($sizes as $n): ?><option<?= $n === 10 ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label><button class="btn">Créer</button></form>
  <?php else: ?><p class="panel">Aucune question en réserve : un admin doit en ajouter avant de jouer.</p><?php endif; ?>
</div>
<?php if ($open): ?><h2>Parties ouvertes</h2><ul class="list"><?php foreach ($open as $s): ?><li><div class="grow"><strong><?= e($s['title']) ?></strong><br><small>Par <?= e($s['username']) ?> · <?= $s['timer_started_at'] ? 'en cours' : 'en attente de joueurs' ?></small></div><?= action_button('/quiz', 'Rejoindre', ['do' => 'join', 'code' => $s['code']], null, 'btn small') ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($past): ?><h2>Derniers résultats</h2><ul class="list"><?php foreach ($past as $s): ?><li><a class="grow" href="/quiz/<?= (int) $s['id'] ?>"><strong><?= e($s['title']) ?></strong></a><small><?= when($s['finished_at']) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
<?php layout_end();
