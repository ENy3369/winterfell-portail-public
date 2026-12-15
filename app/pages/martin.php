<?php
$s = one('SELECT * FROM martin_stats LIMIT 1');
if (!$s) { run('INSERT INTO martin_stats (count, last_reset) VALUES (0, NOW())'); $s = one('SELECT * FROM martin_stats LIMIT 1'); }
if (is_post()) {
    if (post('delete')) {
        require_admin();
        if (run('DELETE FROM martin_dingueries WHERE id = ?', [(int) post('delete')])->rowCount()) run('UPDATE martin_stats SET count = GREATEST(count - 1, 0)');
    } else {
        run('INSERT INTO martin_dingueries (phrase, date) VALUES (?, NOW())', [mb_substr(post('phrase'), 0, 1000) ?: 'Une dinguerie a été dite.']);
        run('UPDATE martin_stats SET count = count + 1, last_reset = NOW()');
        flash('C\'est noté. Le chrono repart à zéro.');
    }
    redirect('/martin');
}
$list = all('SELECT * FROM martin_dingueries ORDER BY date DESC, id DESC');
layout_start("Dingueries d'Martin", ['class' => 'narrow']); ?>
<h1>Dingueries d'Martin</h1>
<div class="sign"><p>Temps passé sans dinguerie</p><p class="clock" data-since="<?= max(0, time() - strtotime($s['last_reset'])) ?>">…</p><p><?= plural((int) $s['count'], 'dinguerie') ?> au compteur</p></div>
<form method="post" class="row"><?= csrf_field() ?><label class="grow">Qu'est-ce qu'il a dit cette fois ?<input name="phrase" maxlength="1000"></label><button class="btn primary">Ajouter</button></form>
<ul class="notes"><?php foreach ($list as $d): ?><li><p>« <?= e($d['phrase']) ?> »</p><small><?= when($d['date']) ?><?php if (is_admin()) echo ' ' . action_button('/martin', 'Supprimer', ['delete' => $d['id']], 'Supprimer cette dinguerie ?'); ?></small></li><?php endforeach; ?></ul>
<?php layout_end();
