<?php
$root = realpath(config('videos'));
$found = [];
if ($root) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $found['videos/' . substr($f->getPathname(), strlen($root) + 1)] = $f->getSize();
// Fichiers du bucket R2 : envoyés depuis cette page, ou déposés à la main dans le tableau de bord Cloudflare.
$r2 = r2();
$r2files = $r2 ? r2_list() : [];
foreach ($r2files ?? [] as $key => $sz) $found[R2_PREFIX . $key] = $sz;
$free = array_diff_key($found, array_flip(array_column(all('SELECT file_path FROM videos'), 'file_path')));
ksort($free);
if (is_post()) {
    $title = mb_substr(post('title'), 0, 100);
    $do = post('do');
    if ($do === 'season' && $title !== '') { run('INSERT INTO seasons (title) VALUES (?)', [$title]); flash('Saison ajoutée.'); }
    if ($do === 'add') {
        if ($title === '' || !isset($free[post('file')]) || !val('SELECT 1 FROM seasons WHERE id = ?', [(int) post('season')])) flash('Choisis un fichier, une saison et un titre.', 'err');
        else { run('INSERT INTO videos (season_id, title, file_path) VALUES (?, ?, ?)', [(int) post('season'), $title, post('file')]); flash('Vidéo ajoutée. Crée sa miniature ci-dessous.'); }
    }
    if ($do === 'replace') { // nouveau fichier pour une vidéo existante : titre, miniature et images du jeu restent
        $old = val('SELECT file_path FROM videos WHERE id = ?', [(int) post('id')]);
        if ($old === false || r2_key(post('file')) === null || !isset($free[post('file')])) flash("Le fichier envoyé n'a pas été trouvé sur R2.", 'err');
        else {
            run('UPDATE videos SET file_path = ? WHERE id = ?', [post('file'), (int) post('id')]);
            if (($k = r2_key((string) $old)) !== null) r2_delete($k);
            flash('Fichier remplacé. La vidéo est maintenant lue depuis R2.' . (r2_key((string) $old) === null ? " L'ancien fichier reste sur le Pi : tu peux le supprimer." : ''));
        }
    }
    if ($do === 'rename' && $title !== '') { run('UPDATE videos SET title = ? WHERE id = ?', [$title, (int) post('id')]); flash('Titre modifié.'); }
    if ($do === 'remove') {
        $fp = (string) val('SELECT file_path FROM videos WHERE id = ?', [(int) post('id')]);
        run('DELETE FROM videos WHERE id = ?', [(int) post('id')]);
        @unlink(storage('thumbs') . '/' . (int) post('id') . '.jpg');
        delete_frames((int) post('id'));
        // Sur R2, la place gratuite est comptée : le fichier part avec la vidéo.
        if (($k = r2_key($fp)) === null) flash('Vidéo retirée du site. Le fichier reste sur le serveur.');
        elseif (r2() && r2_delete($k)) flash('Vidéo retirée du site et supprimée de R2.');
        else flash("Vidéo retirée du site, mais R2 n'a pas supprimé le fichier : supprime-le dans Cloudflare.", 'err');
    }
    redirect('/admin/videos');
}
$seasons = all('SELECT * FROM seasons ORDER BY title');
$videos = all('SELECT v.*, s.title AS season FROM videos v JOIN seasons s ON s.id = v.season_id ORDER BY s.title, v.id');
$missing = [];
$stills = count(episode_todo());
foreach ($videos as $v) {
    if (!video_available($v['file_path'])) continue;
    if (!has_thumb($v)) $missing[] = (int) $v['id'];
}
$r2used = array_sum($r2files ?? []);
$seasonSelect = '<label>Saison<select name="season" required>' . implode('', array_map(fn ($s) => '<option value="' . (int) $s['id'] . '">' . e($s['title']) . '</option>', $seasons)) . '</select></label>';
$where = fn (string $fp) => r2_key($fp) !== null ? 'R2' : 'Pi';
layout_start('Gérer les vidéos'); ?>
<h1>Gérer les vidéos</h1>
<nav class="tabs" aria-label="Administration"><a href="/admin">Membres</a><a href="/admin/videos" aria-current="page">Vidéos</a><a href="/admin/questions">Questions du quiz</a><a href="/admin/jeu">Devine l'épisode</a></nav>
<?php if ($r2 && $r2files === null): ?><p class="flash err">R2 ne répond pas : vérifie les clés dans config.php. Les vidéos sur R2 sont peut-être marquées « fichier manquant » à tort.</p><?php endif; ?>
<?php if ($missing): ?><div class="panel" id="thumbs" data-ids="<?= e(json_encode($missing)) ?>"><h2>Miniatures</h2><p><?= plural(count($missing), 'vidéo') ?> sans miniature. Ton navigateur va prendre une image dans chacune ; garde cette page ouverte.</p><button class="btn primary" type="button">Créer les miniatures</button><p class="hint" role="status"></p></div><?php endif; ?>
<?php if ($stills): ?><p class="panel"><?= plural($stills, 'vidéo') ?> sans assez d'images pour « Devine l'épisode ». <a href="/admin/jeu">Créer les images</a></p><?php endif; ?>
<div class="cols even">
<?php if ($r2): ?>
<form method="post" class="panel" data-r2><?= csrf_field() ?><input type="hidden" name="do" value="add"><input type="hidden" name="file" value="">
<h2>Envoyer une vidéo</h2>
<p class="muted">Le fichier part directement de ton ordinateur vers R2, sans passer par le Pi. MP4 en 720p conseillé (voir <code>bin/encoder-videos.ps1</code>). <?= $r2used ? size($r2used) : '0 Mo' ?> utilisés sur les 10 Go gratuits.</p>
<label>Fichier vidéo<input type="file" name="upload" accept="video/mp4,video/webm,.mp4,.m4v,.webm" required></label>
<?= $seasonSelect ?><label>Titre<input name="title" required maxlength="100"></label>
<progress value="0" max="1" hidden></progress><p class="hint" role="status"></p>
<button class="btn primary">Envoyer et ajouter</button></form>
<?php endif; ?>
<form method="post" class="panel"><?= csrf_field() ?><input type="hidden" name="do" value="add"><h2><?= $r2 ? 'Ajouter un fichier déjà en ligne' : 'Ajouter une vidéo' ?></h2><?php if ($free): ?><label>Fichier présent <?= $r2 ? 'sur le Pi ou sur R2' : 'sur le serveur' ?><select name="file"><?php foreach ($free as $f => $sz): ?><option value="<?= e($f) ?>"><?= e($where($f) . ' · ' . preg_replace('~^(videos|r2)/~', '', $f)) ?> (<?= size($sz) ?>)</option><?php endforeach; ?></select></label><?= $seasonSelect ?><label>Titre<input name="title" required maxlength="100"></label><button class="btn">Ajouter</button><?php else: ?><p class="muted">Tous les fichiers <?= $r2 ? 'du Pi et de R2' : 'du dossier vidéos' ?> sont déjà sur le site.<?= $r2 ? '' : ' Copie le nouveau fichier sur le Pi, puis reviens ici.' ?></p><?php endif; ?></form>
<form method="post" class="panel"><?= csrf_field() ?><input type="hidden" name="do" value="season"><h2>Ajouter une saison</h2><label>Nom<input name="title" required maxlength="100"></label><button class="btn">Ajouter</button></form>
</div>
<h2>Vidéos en ligne</h2>
<ul class="list"><?php foreach ($videos as $v): $onR2 = r2_key($v['file_path']) !== null; ?><li><form method="post" class="inline grow"><?= csrf_field() ?><input type="hidden" name="do" value="rename"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><input name="title" aria-label="Titre" value="<?= e($v['title']) ?>" required maxlength="100"><button class="btn small">Renommer</button></form><small><?= e($v['season']) ?><?= $r2 ? ' · ' . $where($v['file_path']) : '' ?><?= isset($found[$v['file_path']]) ? ' · ' . size($found[$v['file_path']]) : ' · fichier manquant' ?></small><?php if ($r2): ?><form method="post" class="inline" data-r2="replace" data-confirm-upload="<?= e($onR2 ? 'Remplacer le fichier de « ' . $v['title'] . ' » sur R2 ?' : 'Envoyer ce fichier sur R2 pour « ' . $v['title'] . ' » ? La vidéo sera ensuite lue depuis R2.') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="replace"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><input type="hidden" name="file" value=""><label class="btn small file"><?= $onR2 ? 'Remplacer' : 'Envoyer sur R2' ?><input type="file" name="upload" accept="video/mp4,video/webm,.mp4,.m4v,.webm"></label><span class="hint" role="status"></span></form><?php endif; ?><?= action_button('/admin/videos', 'Retirer', ['do' => 'remove', 'id' => $v['id']], $onR2 ? 'Retirer cette vidéo du site ? Son fichier sera aussi supprimé de R2.' : 'Retirer cette vidéo du site ?', 'link danger') ?></li><?php endforeach; ?></ul>
<?php layout_end();
