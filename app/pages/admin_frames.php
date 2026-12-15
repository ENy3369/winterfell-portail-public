<?php
$titles = episode_videos();
if (is_post()) {
    if (post('do') === 'open' && episode_ready()) { touch(storage('frames') . '/ouvert'); flash('Le jeu est ouvert à tous les membres.'); }
    if (post('do') === 'close') { @unlink(storage('frames') . '/ouvert'); flash('Le jeu est fermé aux membres.'); }
    if (post('do') === 'drop') {
        $n = 0;
        foreach ((array) ($_POST['drop'] ?? []) as $d) {
            if (is_string($d) && preg_match('~^(\d+)/([a-f0-9]{16}\.jpg)$~D', $d, $m) && drop_frame((int) $m[1], $m[2])) $n++;
        }
        flash($n ? plural($n, 'image retirée', 'images retirées') . ' du jeu.' : 'Coche d\'abord les images à retirer.', $n ? 'ok' : 'err');
    }
    redirect('/admin/jeu');
}
$stills = episode_todo();
$total = 0;
foreach ($titles as $id => $t) $total += count(frames($id));
layout_start('Images du jeu'); ?>
<h1>Images du jeu</h1>
<nav class="tabs" aria-label="Administration"><a href="/admin">Membres</a><a href="/admin/videos">Vidéos</a><a href="/admin/questions">Questions du quiz</a><a href="/admin/jeu" aria-current="page">Devine l'épisode</a></nav>
<div class="panel"><p><?= episode_open() ? 'Le jeu est ouvert à tous les membres.' : 'Le jeu est fermé : seuls les admins peuvent y jouer. Trie les images ci-dessous, puis ouvre-le.' ?></p>
<div class="actions"><?php if (episode_open()) echo action_button('/admin/jeu', 'Fermer le jeu', ['do' => 'close'], null, 'btn'); elseif (episode_ready()) echo action_button('/admin/jeu', 'Ouvrir le jeu', ['do' => 'open'], 'Ouvrir le jeu à tous les membres ?', 'btn primary'); ?><?php if (episode_ready()): ?><a class="btn" href="/jeux/episode">Essayer le jeu</a><?php endif; ?></div></div>
<?php if ($stills): ?><div class="panel" id="stills" data-todo="<?= e(json_encode($stills)) ?>"><h2>Images de « Devine l'épisode »</h2><p><?= plural(count($stills), 'vidéo') ?> sans assez d'images. Ton navigateur va en prendre <?= EPISODE_FRAMES ?> dans chacune ; garde cette page ouverte.</p><button class="btn primary" type="button">Créer les images</button><p class="hint" role="status"></p></div><?php endif; ?>
<?php if ($total): ?>
<form method="post" class="sort" data-confirm="Retirer définitivement les images cochées ?"><?= csrf_field() ?><input type="hidden" name="do" value="drop">
<p class="lead"><?= plural($total, 'image') ?>. Touche celles que tu ne veux pas dans le jeu, puis retire-les.</p>
<?php foreach ($titles as $id => $title): if (!($f = frames($id))) continue; ?>
<h2><?= e($title) ?></h2>
<div class="stills"><?php foreach ($f as $i => $name): ?><label><input type="checkbox" name="drop[]" value="<?= $id . '/' . $name ?>"><img src="/admin/jeu/<?= $id . '/' . $name ?>" alt="Image <?= $i + 1 ?> de <?= e($title) ?>" loading="lazy"><span><?= $i + 1 ?></span></label><?php endforeach; ?></div>
<?php endforeach; ?>
<p class="dropbar"><button class="btn primary">Retirer les images cochées</button></p>
</form>
<?php endif; layout_end();
