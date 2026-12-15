<?php
if (is_post()) {
    require_admin();
    if (post('delete')) run('DELETE FROM updates WHERE id = ?', [(int) post('delete')]);
    elseif (post('note') !== '') { run('INSERT INTO updates (note, created_at) VALUES (?, NOW())', [post('note')]); flash('Annonce publiée.'); }
    redirect('/');
}
$latest = all('SELECT v.*, s.title AS season FROM videos v JOIN seasons s ON s.id = v.season_id ORDER BY v.id DESC LIMIT 5');
$hero = array_shift($latest);
$online = online_users();
$chat = all('SELECT c.message, c.created_at, u.username, u.profile_picture FROM chat_messages c JOIN users u ON u.id = c.user_id ORDER BY c.id DESC LIMIT 3');
$every = isset($_GET['annonces']);
$notes = all('SELECT * FROM updates ORDER BY created_at DESC, id DESC LIMIT ' . ($every ? 200 : 4));
$more = !$every && count($notes) > 3;
if ($more) array_pop($notes);
layout_start('Accueil', ['class' => 'home']); ?>
<section class="hero">
  <h1>Winterfell</h1>
  <p class="motto">All my homies hate Winterfell</p>
  <p class="actions"><?php if ($hero): ?><a class="btn primary" href="/video/<?= (int) $hero['id'] ?>">Regarder « <?= e($hero['title']) ?> »</a><?php endif; ?><a class="btn" href="/chat">Ouvrir le chat</a></p>
</section>
<section>
  <div class="head"><h2>Derniers ajouts</h2><a href="/videos">Toutes les vidéos</a></div>
  <div class="videos"><?php foreach ($latest as $v) echo video_card($v); ?></div>
</section>
<div class="cols">
  <section>
    <h2>Annonces</h2>
    <?php if (is_admin()): ?><form method="post" class="row"><?= csrf_field() ?><label class="sr" for="note">Nouvelle annonce</label><input class="grow" id="note" name="note" required placeholder="Écrire une annonce"><button class="btn">Publier</button></form><?php endif; ?>
    <?php if (!$notes): ?><p class="muted">Aucune annonce pour l'instant.</p><?php endif; ?>
    <ul class="notes"><?php foreach ($notes as $n): ?><li><p><?= nl2br(e($n['note'])) ?></p><small><?= when($n['created_at']) ?><?php if (is_admin()) echo ' ' . action_button('/', 'Supprimer', ['delete' => $n['id']], 'Supprimer cette annonce ?'); ?></small></li><?php endforeach; ?></ul>
    <?php if ($more): ?><a href="/?annonces=toutes">Voir toutes les annonces</a><?php endif; ?>
  </section>
  <div>
    <section>
      <h2>En ligne</h2>
      <ul class="people"><?php foreach ($online as $u): ?><li><a href="/membres/<?= (int) $u['id'] ?>"><?= avatar($u, 'sm') ?><?= e($u['username']) ?></a></li><?php endforeach; ?></ul>
    </section>
    <section>
      <h2>Dans le chat</h2>
      <?php if (!$chat): ?><p class="muted">Personne n'a encore parlé.</p><?php endif; ?>
      <ul class="peek"><?php foreach (array_reverse($chat) as $c): ?><li><?= avatar($c, 'sm') ?><p><strong><?= e($c['username']) ?></strong> <small><?= when($c['created_at']) ?></small><br><?= e((string) $c['message'] !== '' ? mb_strimwidth($c['message'], 0, 120, '…') : 'a envoyé un média') ?></p></li><?php endforeach; ?></ul>
      <a href="/chat">Répondre</a>
    </section>
  </div>
</div>
<?php layout_end();
