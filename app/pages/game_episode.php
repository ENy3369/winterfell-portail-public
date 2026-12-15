<?php
if (!episode_allowed()) abort(404, 'Ce jeu n\'est pas encore ouvert');
$my = (int) me()['id'];
$ready = episode_ready();
$all = ($_GET['classement'] ?? '') === 'toujours';
$rows = ranking('episode', $all ? null : week_start());
layout_start('Devine l\'épisode'); ?>
<div class="head"><h1>Devine l'épisode</h1><?php if (is_admin()): ?><a class="btn" href="/admin/jeu">Trier les images</a><?php endif; ?></div>
<?php if (!episode_open()): ?><p class="flash">Le jeu est fermé : seuls les admins voient cette page. Trie les images, puis ouvre-le aux membres.</p><?php endif; ?>
<div class="cols">
<section id="episode" data-seconds="<?= EPISODE_SECONDS ?>"<?= is_admin() ? ' data-admin' : '' ?>>
  <?php if ($ready): ?>
  <div class="panel" data-intro><p><?= EPISODE_ROUNDS ?> images tirées de nos vidéos, quatre réponses possibles et <?= EPISODE_SECONDS ?> secondes pour chacune. Plus tu réponds vite, plus tu marques.</p><button type="button" class="btn primary" data-start>Jouer</button><p class="hint" role="status"></p></div>
  <div data-game hidden>
    <p class="qhead"><span data-progress></span><span data-score></span></p>
    <progress data-bar max="<?= EPISODE_SECONDS ?>" value="<?= EPISODE_SECONDS ?>" aria-label="Temps restant"></progress>
    <div class="still"><img data-still alt="De quelle vidéo vient cette image ?"></div>
    <div class="options" data-options></div>
    <p class="hint" data-hint role="status"></p>
  </div>
  <div data-end hidden></div>
  <?php else: ?><p class="panel">Les images du jeu ne sont pas encore prêtes.<?php if (is_admin()): ?> <a href="/admin/jeu">Les créer</a><?php endif; ?></p><?php endif; ?>
</section>
<section id="classement">
  <h2>Classement</h2>
  <nav class="tabs" aria-label="Période"><a href="/jeux/episode"<?= $all ? '' : ' aria-current="page"' ?>>Cette semaine</a><a href="/jeux/episode?classement=toujours"<?= $all ? ' aria-current="page"' : '' ?>>Depuis toujours</a></nav>
  <?php if ($rows): ?><ol class="scores ranks"><?php foreach ($rows as $r): ?><li<?= (int) $r['id'] === $my ? ' class="me"' : '' ?>><span class="place"><?= (int) $r['place'] ?></span><?= avatar($r, 'sm') ?><a class="grow" href="/membres/<?= (int) $r['id'] ?>"><?= e($r['username']) ?></a><span><strong><?= (int) $r['best'] ?></strong><small><?= plural((int) $r['plays'], 'partie') ?></small></span></li><?php endforeach; ?></ol>
  <?php else: ?><p class="muted"><?= $all ? 'Personne n\'a encore joué.' : 'Personne n\'a joué cette semaine. La première place est libre.' ?></p><?php endif; ?>
</section>
</div>
<script src="<?= asset('episode.js') ?>" defer></script>
<?php layout_end();
