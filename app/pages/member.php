<?php
$u = one('SELECT *, last_active >= NOW() - INTERVAL 2 MINUTE AS online FROM users WHERE id = ? AND is_approved = 1', [(int) $params[0]]);
if (!$u) abort(404, 'Membre introuvable');
$texts = all("SELECT id, title FROM writer_projects WHERE user_id = ? AND status = 'published' ORDER BY id DESC", [$u['id']]);
$msgs = (int) val('SELECT COUNT(*) FROM chat_messages WHERE user_id = ?', [$u['id']]);
$achs = array_intersect_key(ach_of((int) $u['id']), ACHIEVEMENTS);
layout_start($u['username']); ?>
<article class="profile">
  <img class="banner" src="<?= $u['banner'] ? '/media/img/' . e($u['banner']) : '/assets/banniere.jpg' ?>" alt="">
  <div class="id"><?= avatar($u, 'xl') ?><div class="grow"><h1><?= e($u['username']) ?></h1><p class="tags"><?php if ($u['is_admin']): ?><span class="tag red">Admin</span><?php endif; foreach (badge_names($u) as $b): ?><span class="tag"><?= e($b) ?></span><?php endforeach; ?><span class="muted"><?= $u['online'] ? 'En ligne' : ($u['last_active'] ? 'Vu ' . when($u['last_active']) : 'Jamais connecté') ?> · <?= plural($msgs, 'message') ?> dans le chat</span></p></div>
  <?php if ((int) $u['id'] === (int) me()['id']): ?><a class="btn" href="/profil">Modifier</a><?php endif; ?></div>
  <p class="bio"><?= trim((string) $u['bio']) !== '' ? nl2br(e($u['bio'])) : '<span class="muted">Pas encore de bio.</span>' ?></p>
  <h2 class="achhead">Succès du casino <a href="/casino/succes/<?= (int) $u['id'] ?>"><?= count($achs) ?> sur <?= count(ACHIEVEMENTS) ?></a></h2>
  <?php if ($achs): ?><ul class="achchips"><?php foreach (array_reverse($achs, true) as $k => $at): [, $icon, $name, $how] = ACHIEVEMENTS[$k]; ?><li title="<?= e($how) ?> (le <?= date('d/m/Y', strtotime($at)) ?>)"><span aria-hidden="true"><?= $icon ?></span> <?= e($name) ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="muted">Aucun succès pour l'instant.</p><?php endif; ?>
  <?php if ($texts): ?><h2>Ses écrits</h2><ul class="list"><?php foreach ($texts as $t): ?><li><a href="/ecrits/<?= (int) $t['id'] ?>"><?= e($t['title']) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
</article>
<?php layout_end();
