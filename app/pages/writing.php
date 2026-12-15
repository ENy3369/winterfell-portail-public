<?php
$my = (int) me()['id'];
$w = one('SELECT w.*, u.username FROM writer_projects w JOIN users u ON u.id = w.user_id WHERE w.id = ?', [(int) $params[0]]);
if (!$w || ($w['status'] !== 'published' && (int) $w['user_id'] !== $my)) abort(404, 'Texte introuvable');
if (is_post()) {
    if (post('delete')) run('DELETE FROM comments WHERE id = ? AND project_id = ? AND (user_id = ? OR ? = 1)', [(int) post('delete'), $w['id'], $my, is_admin() ? 1 : 0]);
    elseif (me()['is_muted']) flash('Un admin t\'a rendu muet.', 'err');
    elseif (post('text') !== '') run('INSERT INTO comments (project_id, user_id, comment_text) VALUES (?, ?, ?)', [$w['id'], $my, mb_substr(post('text'), 0, 4000)]);
    redirect('/ecrits/' . (int) $w['id'] . '#commentaires');
}
$coms = all('SELECT c.*, u.username, u.profile_picture FROM comments c JOIN users u ON u.id = c.user_id WHERE c.project_id = ? ORDER BY c.id', [$w['id']]);
layout_start($w['title'], ['class' => 'reading']); ?>
<article>
  <p class="crumb"><a href="/ecrits">Écrits</a></p>
  <h1><?= e($w['title']) ?></h1>
  <p class="muted">Par <a href="/membres/<?= (int) $w['user_id'] ?>"><?= e($w['username']) ?></a> · <?= $w['status'] === 'published' ? when($w['published_at'] ?? $w['created_at']) : 'brouillon, visible par toi seul' ?><?php if ((int) $w['user_id'] === $my && has_badge('Ecrivain')): ?> · <a href="/ecrits/<?= (int) $w['id'] ?>/modifier">Modifier</a><?php endif; ?></p>
  <div class="prose"><?= $w['content'] /* nettoyé par clean_html() à l'enregistrement */ ?></div>
</article>
<section id="commentaires">
  <h2><?= $coms ? plural(count($coms), 'commentaire') : 'Commentaires' ?></h2>
  <ul class="peek"><?php foreach ($coms as $c): ?><li><?= avatar($c, 'sm') ?><p class="grow"><a href="/membres/<?= (int) $c['user_id'] ?>"><strong><?= e($c['username']) ?></strong></a> <small><?= when($c['created_at']) ?></small><br><?= nl2br(e($c['comment_text'])) ?></p><?php if ((int) $c['user_id'] === $my || is_admin()) echo action_button('/ecrits/' . (int) $w['id'], 'Supprimer', ['delete' => $c['id']], 'Supprimer ce commentaire ?', 'link danger'); ?></li><?php endforeach; ?></ul>
  <form method="post"><?= csrf_field() ?><label>Ton commentaire<textarea name="text" rows="3" required maxlength="4000"></textarea></label><button class="btn">Commenter</button></form>
</section>
<?php layout_end();
