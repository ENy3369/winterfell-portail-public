<?php
$v = one('SELECT v.*, s.title AS season FROM videos v JOIN seasons s ON s.id = v.season_id WHERE v.id = ?', [(int) $params[0]]);
if (!$v) abort(404, 'Vidéo introuvable');
$list = all('SELECT * FROM videos WHERE season_id = ? ORDER BY id', [$v['season_id']]);
$next = $list[array_search($v['id'], array_column($list, 'id')) + 1] ?? null;
layout_start($v['title'] . ', ' . $v['season']); ?>
<p class="crumb"><a href="/videos/<?= (int) $v['season_id'] ?>"><?= e($v['season']) ?></a></p>
<?php if ($src = video_src($v)): ?><video class="player" controls playsinline preload="metadata"<?= has_thumb($v) ? ' poster="/media/thumb/' . (int) $v['id'] . '"' : '' ?> src="<?= e($src) ?>"></video>
<?php else: ?><p class="flash err">Le fichier de cette vidéo a disparu du serveur.</p><?php endif; ?>
<div class="head"><h1><?= e($v['title']) ?></h1><?php if ($next): ?><a class="btn" href="/video/<?= (int) $next['id'] ?>">Suivant : <?= e($next['title']) ?></a><?php endif; ?></div>
<?php if (count($list) > 1): ?><section><h2><?= e($v['season']) ?></h2><div class="videos"><?php foreach ($list as $o) if ($o['id'] !== $v['id']) echo video_card($o); ?></div></section><?php endif; ?>
<?php layout_end();
