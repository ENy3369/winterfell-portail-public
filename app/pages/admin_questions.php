<?php
if (is_post()) {
    if (post('delete')) {
        // Une question déjà jouée reste nécessaire aux anciens scores.
        if (val('SELECT 1 FROM quiz_session_questions WHERE question_id = ?', [(int) post('delete')])) flash('Cette question a déjà servi dans une partie : modifie-la plutôt que de la supprimer.', 'err');
        else { run('DELETE FROM questions WHERE id = ?', [(int) post('delete')]); flash('Question supprimée.'); }
        redirect('/admin/questions');
    }
    $v = [post('question_text'), post('option_a'), post('option_b'), post('option_c'), post('option_d'), post('correct_option')];
    if (in_array('', $v, true) || !in_array($v[5], ['A', 'B', 'C', 'D'], true)) flash('Remplis la question et les quatre réponses.', 'err');
    elseif (post('id')) { run('UPDATE questions SET question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_option=? WHERE id=?', array_merge($v, [(int) post('id')])); flash('Question modifiée.'); }
    else { run('INSERT INTO questions (question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?,?,?,?,?,?)', $v); flash('Question ajoutée.'); }
    redirect('/admin/questions');
}
$q = isset($_GET['id']) ? one('SELECT * FROM questions WHERE id = ?', [(int) $_GET['id']]) : null;
$list = all('SELECT * FROM questions ORDER BY id DESC');
layout_start('Questions du quiz'); ?>
<h1>Questions du quiz</h1>
<nav class="tabs" aria-label="Administration"><a href="/admin">Membres</a><a href="/admin/videos">Vidéos</a><a href="/admin/questions" aria-current="page">Questions du quiz</a><a href="/admin/jeu">Devine l'épisode</a></nav>
<form method="post" action="/admin/questions" class="panel grid"><?= csrf_field() ?><h2 class="full"><?= $q ? 'Modifier la question' : 'Ajouter une question' ?></h2><input type="hidden" name="id" value="<?= $q ? (int) $q['id'] : '' ?>">
  <label class="full">Question<input name="question_text" required value="<?= e($q['question_text'] ?? '') ?>"></label>
  <?php foreach (['a', 'b', 'c', 'd'] as $o): ?><label>Réponse <?= strtoupper($o) ?><input name="option_<?= $o ?>" required maxlength="255" value="<?= e($q["option_$o"] ?? '') ?>"></label><?php endforeach; ?>
  <label>Bonne réponse<select name="correct_option"><?php foreach (['A', 'B', 'C', 'D'] as $o): ?><option<?= ($q['correct_option'] ?? '') === $o ? ' selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></label>
  <p class="full actions"><button class="btn primary"><?= $q ? 'Enregistrer' : 'Ajouter' ?></button><?php if ($q): ?><a href="/admin/questions">Annuler</a><?php endif; ?></p></form>
<h2><?= plural(count($list), 'question') ?></h2>
<ul class="list"><?php foreach ($list as $x): ?><li><div class="grow"><strong><?= e($x['question_text']) ?></strong><br><small><?= e($x['correct_option'] . ' : ' . ($x['option_' . strtolower($x['correct_option'])] ?? '')) ?></small></div><a href="?id=<?= (int) $x['id'] ?>">Modifier</a><?= action_button('/admin/questions', 'Supprimer', ['delete' => $x['id']], 'Supprimer cette question ?', 'link danger') ?></li><?php endforeach; ?></ul>
<?php layout_end();
