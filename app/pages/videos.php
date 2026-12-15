<?php
$seasons = all("SELECT s.id, s.title, COUNT(v.id) AS n FROM seasons s LEFT JOIN videos v ON v.season_id = s.id GROUP BY s.id, s.title ORDER BY s.title LIKE 'Saison%' DESC, s.title");
$only = isset($params[0]) ? (int) $params[0] : null;
if ($only !== null && !in_array($only, array_map('intval', array_column($seasons, 'id')), true)) abort(404, 'Saison introuvable');
$by = [];
foreach (all('SELECT * FROM videos ORDER BY id') as $v) $by[$v['season_id']][] = $v;
layout_start('Vidéos'); ?>
<h1>Vidéos</h1>
<nav class="tabs" aria-label="Saisons"><a href="/videos"<?= $only ? '' : ' aria-current="page"' ?>>Tout</a><?php foreach ($seasons as $s): ?><a href="/videos/<?= (int) $s['id'] ?>"<?= $only === (int) $s['id'] ? ' aria-current="page"' : '' ?>><?= e($s['title']) ?></a><?php endforeach; ?></nav>
<?php foreach ($seasons as $s): if (($only && $only !== (int) $s['id']) || (!$only && !$s['n'])) continue; ?>
<section>
  <div class="head"><h2><?= e($s['title']) ?></h2><span class="muted"><?= plural((int) $s['n'], 'vidéo') ?></span></div>
  <?php if (!$s['n']): ?><p class="muted">Rien ici pour l'instant.</p><?php endif; ?>
  <div class="videos"><?php foreach ($by[$s['id']] ?? [] as $v) echo video_card($v); ?></div>
</section>
<?php endforeach; layout_end();
