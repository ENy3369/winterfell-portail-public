<?php
purge_expired_files();
$my = (int) me()['id'];
if (is_post()) {
    try {
        if (post('delete')) {
            $f = one('SELECT * FROM files WHERE id = ? AND user_id = ?', [(int) post('delete'), $my]);
            if ($f) { delete_file($f); flash('Fichier supprimé.'); }
        } elseif (post('share')) {
            $f = one('SELECT * FROM files WHERE id = ? AND user_id = ?', [(int) post('share'), $my]);
            $to = one('SELECT id, username FROM users WHERE id = ? AND is_approved = 1', [(int) post('to')]);
            if ($f && $to && (int) $to['id'] !== $my) {
                if (!val('SELECT 1 FROM shared_files WHERE file_id = ? AND shared_with = ?', [$f['id'], $to['id']])) run('INSERT INTO shared_files (file_id, shared_by, shared_with) VALUES (?, ?, ?)', [$f['id'], $my, $to['id']]);
                flash('Partagé avec ' . $to['username'] . '.');
            } else flash('Choisis un membre avec qui partager.', 'err');
        } elseif ($f = uploaded('file')) {
            if (disk_free_space(storage('files')) - $f['size'] < 1 << 30) throw new UploadError('Le serveur manque de place, préviens un admin.');
            $name = bin2hex(random_bytes(16)); // sans extension : le serveur ne peut jamais l'exécuter
            if (!move_uploaded_file($f['tmp_name'], storage('files') . '/' . $name)) throw new RuntimeException('move_uploaded_file');
            run('INSERT INTO files (user_id, filename, original_name, uploaded_at, expires_at) VALUES (?, ?, ?, NOW(), NOW() + INTERVAL ' . (int) config('file_days') . ' DAY)', [$my, $name, mb_substr(basename($f['name']), 0, 200)]);
            flash('Fichier déposé. Il sera supprimé dans ' . config('file_days') . ' jours.');
        } else flash('Choisis un fichier à déposer.', 'err');
    } catch (UploadError $x) { flash($x->getMessage(), 'err'); }
    redirect('/fichiers');
}
$files = all("SELECT f.*, (SELECT GROUP_CONCAT(u.username SEPARATOR ', ') FROM shared_files s JOIN users u ON u.id = s.shared_with WHERE s.file_id = f.id) AS shared FROM files f WHERE f.user_id = ? ORDER BY f.id DESC", [$my]);
$recv = all('SELECT f.*, u.username AS owner FROM shared_files s JOIN files f ON f.id = s.file_id JOIN users u ON u.id = f.user_id WHERE s.shared_with = ? ORDER BY s.id DESC', [$my]);
$people = all('SELECT id, username FROM users WHERE is_approved = 1 AND id <> ? ORDER BY username', [$my]);
layout_start('Fichiers'); ?>
<h1>Fichiers</h1>
<p class="lead">Dépose un fichier pour le récupérer ailleurs ou le passer à un membre. Il disparaît au bout de <?= (int) config('file_days') ?> jours.</p>
<form method="post" enctype="multipart/form-data" class="panel row"><?= csrf_field() ?>
  <label class="grow">Fichier<small><?= size(config('max_upload')) ?> maximum</small><input type="file" name="file" required data-max="<?= (int) config('max_upload') ?>"></label><button class="btn primary">Déposer</button>
</form>
<h2>Mes fichiers</h2>
<?php if (!$files): ?><p class="muted">Tu n'as rien déposé.</p><?php endif; ?>
<ul class="list"><?php foreach ($files as $f): ?>
  <li><div class="grow"><a href="/media/file/<?= (int) $f['id'] ?>"><strong><?= e($f['original_name']) ?></strong></a><br><small>Expire le <?= date('d/m à H:i', strtotime($f['expires_at'])) ?><?= $f['shared'] ? ' · partagé avec ' . e($f['shared']) : '' ?></small></div>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="share" value="<?= (int) $f['id'] ?>"><select name="to" aria-label="Partager avec" required><option value="">Partager avec…</option><?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['username']) ?></option><?php endforeach; ?></select><button class="btn small">Partager</button></form>
    <?= action_button('/fichiers', 'Supprimer', ['delete' => $f['id']], 'Supprimer ce fichier ?', 'link danger') ?></li>
<?php endforeach; ?></ul>
<h2>Partagés avec moi</h2>
<?php if (!$recv): ?><p class="muted">Personne ne t'a passé de fichier.</p><?php endif; ?>
<ul class="list"><?php foreach ($recv as $f): ?><li><div class="grow"><a href="/media/file/<?= (int) $f['id'] ?>"><strong><?= e($f['original_name']) ?></strong></a><br><small>De <?= e($f['owner']) ?> · expire le <?= date('d/m à H:i', strtotime($f['expires_at'])) ?></small></div></li><?php endforeach; ?></ul>
<?php layout_end();
