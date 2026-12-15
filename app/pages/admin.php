<?php
$my = (int) me()['id'];
if (is_post()) {
    $u = one('SELECT * FROM users WHERE id = ?', [(int) post('id')]);
    if (!$u) abort(404, 'Membre introuvable');
    $id = (int) $u['id'];
    $do = post('do');
    if ($do === 'approve') { run('UPDATE users SET is_approved = 1 WHERE id = ?', [$id]); flash($u['username'] . ' peut maintenant se connecter.'); }
    if ($do === 'reject') { run('DELETE FROM users WHERE id = ? AND is_approved = 0', [$id]); flash('Demande refusée.'); }
    if ($do === 'password' && $id !== $my) {
        $tmp = substr(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), 0, 12);
        set_password($id, $tmp);
        flash('Mot de passe provisoire de ' . $u['username'] . ' : ' . $tmp . ' (affiché une seule fois)');
    }
    if ($do === 'rights') {
        $b = array_values(array_intersect(array_keys(BADGES), (array) ($_POST['badges'] ?? [])));
        $other = array_diff(badges($u), array_keys(BADGES)); // garde un badge ajouté à la main en base
        run('UPDATE users SET badges = ?, is_muted = ?, is_admin = ? WHERE id = ?', [implode(',', array_merge($b, $other)), post('muted') ? 1 : 0, $id === $my || post('admin') ? 1 : 0, $id]);
        flash('Droits de ' . $u['username'] . ' enregistrés.');
    }
    if ($do === 'delete' && $id !== $my) {
        if (post('retyped') !== $u['username']) flash('Pseudo mal retapé : le compte de ' . $u['username'] . ' n\'a pas été supprimé.', 'err');
        elseif (!delete_account($id)) flash($u['username'] . ' est assis à une table de poker : réessaie une fois la table quittée (les absents sont levés automatiquement).', 'err');
        else flash('Compte de ' . $u['username'] . ' supprimé, avec ses messages, écrits, fichiers et jetons.');
    }
    redirect('/admin');
}
$wait = all('SELECT id, username, created_at FROM users WHERE is_approved = 0 ORDER BY id');
$users = all('SELECT * FROM users WHERE is_approved = 1 ORDER BY username');
layout_start('Admin'); ?>
<h1>Admin</h1>
<nav class="tabs" aria-label="Administration"><a href="/admin" aria-current="page">Membres</a><a href="/admin/videos">Vidéos</a><a href="/admin/questions">Questions du quiz</a><a href="/admin/jeu">Devine l'épisode</a></nav>
<h2>Demandes d'accès</h2>
<?php if (!$wait): ?><p class="muted">Aucune demande en attente.</p><?php endif; ?>
<ul class="list"><?php foreach ($wait as $u): ?><li><div class="grow"><strong><?= e($u['username']) ?></strong> <small><?= when($u['created_at']) ?></small></div><?= action_button('/admin', 'Accepter', ['id' => $u['id'], 'do' => 'approve'], null, 'btn small primary') ?><?= action_button('/admin', 'Refuser', ['id' => $u['id'], 'do' => 'reject'], 'Refuser et supprimer cette demande ?', 'link danger') ?></li><?php endforeach; ?></ul>
<h2>Membres</h2>
<ul class="list"><?php foreach ($users as $u): $self = (int) $u['id'] === $my; ?><li><?= avatar($u, 'sm') ?><a class="grow" href="/membres/<?= (int) $u['id'] ?>"><strong><?= e($u['username']) ?></strong></a>
  <form method="post" class="inline checks"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="rights">
    <?php foreach (BADGES as $b => $label): ?><label><input type="checkbox" name="badges[]" value="<?= $b ?>"<?= in_array($b, badges($u), true) ? ' checked' : '' ?>><?= $label ?></label><?php endforeach; ?>
    <label><input type="checkbox" name="muted" value="1"<?= $u['is_muted'] ? ' checked' : '' ?>>Muet</label><label><input type="checkbox" name="admin" value="1"<?= $u['is_admin'] ? ' checked' : '' ?><?= $self ? ' disabled' : '' ?>>Admin</label><button class="btn small">Enregistrer</button></form>
  <?php if (!$self): echo action_button('/admin', 'Nouveau mot de passe', ['id' => $u['id'], 'do' => 'password'], 'Remplacer le mot de passe de ' . $u['username'] . ' ?'); ?>
  <form method="post" action="/admin" class="inline" data-retype="<?= e($u['username']) ?>" data-ask="<?= e('Supprimer définitivement le compte de ' . $u['username'] . ' ? Ses messages du chat, écrits, commentaires, fichiers, quiz et jetons seront effacés, sans retour possible. Tape son pseudo pour confirmer :') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="do" value="delete"><input type="hidden" name="retyped" value=""><button class="link danger">Supprimer le compte</button></form>
  <?php endif; ?></li><?php endforeach; ?></ul>
<?php layout_end();
