<?php
if (!has_badge('Ecrivain')) abort(403, 'Réservé aux écrivains');
$my = (int) me()['id'];
if (is_post()) {
    $w = one('SELECT id FROM writer_projects WHERE id = ? AND user_id = ?', [(int) post('id'), $my]);
    if (!$w) abort(404, 'Texte introuvable');
    if (post('do') === 'publish') { run("UPDATE writer_projects SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = ?", [$w['id']]); flash('Texte publié.'); }
    if (post('do') === 'unpublish') { run("UPDATE writer_projects SET status = 'draft' WHERE id = ?", [$w['id']]); flash('Texte remis en brouillon.'); }
    if (post('do') === 'delete') { run('DELETE FROM comments WHERE project_id = ?', [$w['id']]); run('DELETE FROM writer_projects WHERE id = ?', [$w['id']]); flash('Texte supprimé.'); }
    redirect('/ecrits/mes-textes');
}
$items = all('SELECT id, title, status, updated_at FROM writer_projects WHERE user_id = ? ORDER BY updated_at DESC', [$my]);
layout_start('Mes textes'); ?>
<p class="crumb"><a href="/ecrits">Écrits</a></p>
<div class="head"><h1>Mes textes</h1><a class="btn primary" href="/ecrits/nouveau">Écrire</a></div>
<?php if (!$items): ?><p class="muted">Tu n'as encore rien écrit.</p><?php endif; ?>
<ul class="list"><?php foreach ($items as $w): $pub = $w['status'] === 'published'; ?>
  <li><div class="grow"><a href="/ecrits/<?= (int) $w['id'] ?>"><strong><?= e($w['title']) ?></strong></a><br><small><?= $pub ? 'Publié' : 'Brouillon' ?> · modifié <?= when($w['updated_at']) ?></small></div>
  <a href="/ecrits/<?= (int) $w['id'] ?>/modifier">Modifier</a>
  <?= action_button('/ecrits/mes-textes', $pub ? 'Dépublier' : 'Publier', ['id' => $w['id'], 'do' => $pub ? 'unpublish' : 'publish']) ?>
  <?= action_button('/ecrits/mes-textes', 'Supprimer', ['id' => $w['id'], 'do' => 'delete'], 'Supprimer ce texte et ses commentaires ?', 'link danger') ?></li>
<?php endforeach; ?></ul>
<?php layout_end();
