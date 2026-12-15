<?php
$u = me();
$id = (int) $u['id'];
if (is_post()) {
    if (post('form') === 'password') {
        $old = is_string($_POST['old'] ?? null) ? $_POST['old'] : '';
        $new = is_string($_POST['new'] ?? null) ? $_POST['new'] : '';
        if (too_many('password', (string) $id, 8, 40)) flash('Trop d\'essais. Attends 15 minutes.', 'err');
        elseif (!password_ok($old, $u['password'])) { count_attempt('password', (string) $id); flash('Le mot de passe actuel est faux.', 'err'); }
        elseif (mb_strlen($new) < 8) flash('Nouveau mot de passe : 8 caractères minimum.', 'err');
        else { $u['password'] = set_password($id, $new); sign_in($u); flash('Mot de passe changé. Tes autres appareils sont déconnectés.'); }
        redirect('/profil');
    }
    try {
        $name = post('username');
        if ($name !== $u['username'] && !preg_match('/^[\p{L}\p{N}_. \-]{3,30}$/u', $name)) throw new UploadError('Pseudo : 3 à 30 lettres, chiffres, espaces, points ou tirets.');
        if (val('SELECT 1 FROM users WHERE username = ? AND id <> ?', [$name, $id])) throw new UploadError('Ce pseudo est déjà pris.');
        foreach (['profile_picture', 'banner'] as $f) if ($new = save_image($f)) { run("UPDATE users SET $f = ? WHERE id = ?", [$new, $id]); delete_image($u[$f]); }
        run('UPDATE users SET username = ?, bio = ? WHERE id = ?', [$name, mb_substr(post('bio'), 0, 2000), $id]);
        flash('Profil mis à jour.');
        redirect("/membres/$id");
    } catch (UploadError $x) { flash($x->getMessage(), 'err'); redirect('/profil'); }
}
layout_start('Modifier mon profil', ['class' => 'narrow']); ?>
<h1>Modifier mon profil</h1>
<form method="post" enctype="multipart/form-data" class="panel"><?= csrf_field() ?>
  <label>Pseudo<input name="username" required maxlength="50" value="<?= e($u['username']) ?>"></label>
  <label>Bio<textarea name="bio" rows="4" maxlength="2000"><?= e($u['bio']) ?></textarea></label>
  <?php foreach ([['profile_picture', 'Photo de profil', 1, 512], ['banner', 'Bannière', 3, 1500]] as [$f, $label, $ratio, $width]): ?>
  <fieldset class="pic" data-ratio="<?= $ratio ?>" data-width="<?= $width ?>" data-gif="<?= asset('gif.js') ?>"><legend><?= $label ?></legend>
    <img class="<?= $f === 'banner' ? 'banner' : 'avatar xl' ?>" <?= $u[$f] ? 'src="/media/img/' . e($u[$f]) . '"' : 'hidden' ?> alt="<?= $label ?> : aperçu">
    <div class="actions"><label class="btn file">Choisir une image<input type="file" name="<?= $f ?>" accept="image/*"></label><button type="button" class="btn" data-recrop hidden>Recadrer</button></div>
    <p class="muted" role="status" hidden></p>
  </fieldset>
  <?php endforeach; ?>
  <button class="btn primary">Enregistrer</button>
</form>
<h2>Mot de passe</h2>
<form method="post" class="panel"><?= csrf_field() ?><input type="hidden" name="form" value="password">
  <label>Mot de passe actuel<input type="password" name="old" autocomplete="current-password" required></label>
  <label>Nouveau mot de passe<small>8 caractères minimum</small><input type="password" name="new" autocomplete="new-password" minlength="8" required></label>
  <button class="btn">Changer le mot de passe</button>
</form>
<?php layout_end();
