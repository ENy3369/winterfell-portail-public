<?php
$users = all('SELECT *, COALESCE(last_active >= NOW() - INTERVAL 2 MINUTE, 0) AS online FROM users WHERE is_approved = 1 ORDER BY online DESC, username');
layout_start('Membres'); ?>
<div class="head"><h1>Membres</h1><span class="muted"><?= count($users) ?> inscrits</span></div>
<ul class="members"><?php foreach ($users as $u): $role = $u['is_admin'] ? 'Admin' : (implode(', ', badge_names($u)) ?: 'Membre'); ?><li><a href="/membres/<?= (int) $u['id'] ?>"><?= avatar($u) ?><span><strong><?= e($u['username']) ?></strong><small><?= e($role) ?><?= $u['online'] ? ' · <b class="on">en ligne</b>' : '' ?></small></span></a></li><?php endforeach; ?></ul>
<?php layout_end();
