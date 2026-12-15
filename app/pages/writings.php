<?php
$items = all("SELECT w.id, w.title, w.content, w.published_at, w.created_at, u.username, (SELECT COUNT(*) FROM comments c WHERE c.project_id = w.id) AS n FROM writer_projects w JOIN users u ON u.id = w.user_id WHERE w.status = 'published' ORDER BY COALESCE(w.published_at, w.created_at) DESC");
layout_start('Écrits'); ?>
<div class="head"><h1>Écrits</h1><?php if (has_badge('Ecrivain')): ?><span class="actions"><a class="btn" href="/ecrits/mes-textes">Mes textes</a><a class="btn primary" href="/ecrits/nouveau">Écrire</a></span><?php endif; ?></div>
<?php if (!$items): ?><p class="muted">Aucun texte publié.</p><?php endif; ?>
<ul class="texts"><?php foreach ($items as $w): ?><li><a href="/ecrits/<?= (int) $w['id'] ?>"><h2><?= e($w['title']) ?></h2><p><?= e(excerpt($w['content'])) ?></p><small>Par <?= e($w['username']) ?> · <?= when($w['published_at'] ?? $w['created_at']) ?><?= $w['n'] ? ' · ' . plural((int) $w['n'], 'commentaire') : '' ?></small></a></li><?php endforeach; ?></ul>
<?php layout_end();
