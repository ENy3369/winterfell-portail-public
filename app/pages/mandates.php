<?php
$council = has_badge('Conseil') || is_admin();
$fields = ['destinateur' => 'Joueur concerné', 'emetteur' => "Pseudo de l'émetteur", 'fonction_emetteur' => "Fonction de l'émetteur", 'motif' => 'Motif de la perquisition'];
if (is_post()) {
    if (!$council) abort(403, 'Réservé au Conseil');
    if (post('delete')) { run('DELETE FROM mandats WHERE id = ?', [(int) post('delete')]); flash('Mandat supprimé.'); redirect('/minecraft/mandats'); }
    $days = (int) post('duree');
    $at = DateTime::createFromFormat('Y-m-d\TH:i', post('emission'));
    foreach ($fields as $k => $l) if (post($k) === '') { flash("Champ à remplir : $l.", 'err'); redirect('/minecraft/mandats'); }
    if (!$at || $days < 1 || $days > 365) { flash('Vérifie la date et la durée (1 à 365 jours).', 'err'); redirect('/minecraft/mandats'); }
    do { $code = 'WF-' . strtoupper(bin2hex(random_bytes(3))); } while (val('SELECT 1 FROM mandats WHERE code = ?', [$code]));
    run('INSERT INTO mandats (code, destinateur, emis_le, emetteur, fonction_emetteur, motif, notes, duree, cree_par) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$code, mb_substr(post('destinateur'), 0, 100), $at->format('Y-m-d H:i:00'), mb_substr(post('emetteur'), 0, 100), mb_substr(post('fonction_emetteur'), 0, 100), mb_substr(post('motif'), 0, 5000), mb_substr(post('notes'), 0, 5000), $days, me()['id']]);
    flash("Mandat émis. Son code : $code");
    redirect('/minecraft/mandats?code=' . $code);
}
$code = is_string($_GET['code'] ?? null) ? strtoupper(trim($_GET['code'])) : '';
$m = $code !== '' ? one('SELECT *, emis_le + INTERVAL duree DAY AS fin, NOW() < emis_le + INTERVAL duree DAY AS actif FROM mandats WHERE code = ?', [$code]) : null;
layout_start('Mandats'); ?>
<p class="crumb"><a href="/minecraft">Minecraft</a></p>
<h1>Mandats</h1>
<form class="row"><label class="grow">Code du mandat<input name="code" required value="<?= e($code) ?>"></label><button class="btn">Vérifier</button></form>
<?php if ($code !== '' && !$m): ?><p class="flash err">Aucun mandat ne porte ce code. N'ouvre pas.</p><?php endif; ?>
<?php if ($m): ?><article class="parchment"><img src="/assets/sceau.png" alt="Sceau de Winterfell" width="120"><h2>Mandat de perquisition</h2><p><?= e($m['code']) ?> · <?= $m['actif'] ? 'valable jusqu\'au ' . date('d/m/Y à H:i', strtotime($m['fin'])) : 'expiré depuis le ' . date('d/m/Y', strtotime($m['fin'])) ?></p>
  <dl><dt>Visant</dt><dd><?= e($m['destinateur']) ?></dd><dt>Émis le</dt><dd><?= date('d/m/Y à H:i', strtotime($m['emis_le'])) ?></dd><dt>Par</dt><dd><?= e($m['emetteur']) ?>, <?= e($m['fonction_emetteur']) ?></dd><dt>Motif</dt><dd><?= nl2br(e($m['motif'])) ?></dd><?php if ($m['notes']): ?><dt>Biens ou zones visés</dt><dd><?= nl2br(e($m['notes'])) ?></dd><?php endif; ?></dl></article><?php endif; ?>
<?php if ($council): $list = all('SELECT id, code, destinateur, NOW() < emis_le + INTERVAL duree DAY AS actif FROM mandats ORDER BY id DESC'); ?>
<h2>Émettre un mandat</h2>
<form method="post" class="panel grid"><?= csrf_field() ?>
  <label>Joueur concerné<input name="destinateur" required maxlength="100"></label><label>Émis le<input type="datetime-local" name="emission" required value="<?= date('Y-m-d\TH:i') ?>"></label>
  <label>Pseudo de l'émetteur<input name="emetteur" required maxlength="100" value="<?= e(me()['username']) ?>"></label><label>Fonction de l'émetteur<input name="fonction_emetteur" required maxlength="100"></label>
  <label>Durée, en jours<input type="number" name="duree" min="1" max="365" value="3" required></label>
  <label class="full">Motif de la perquisition<textarea name="motif" rows="3" required></textarea></label><label class="full">Biens ou zones visés, notes<textarea name="notes" rows="2"></textarea></label>
  <p class="full actions"><button class="btn primary">Émettre le mandat</button><a href="/media/doc/mandat" target="_blank">Modèle PDF vierge</a></p>
</form>
<h2>Mandats émis</h2><?php if (!$list): ?><p class="muted">Aucun mandat.</p><?php endif; ?>
<ul class="list"><?php foreach ($list as $x): ?><li><a class="grow" href="?code=<?= e($x['code']) ?>"><strong><?= e($x['code']) ?></strong> · <?= e($x['destinateur']) ?></a><small><?= $x['actif'] ? 'En cours' : 'Expiré' ?></small><?= action_button('/minecraft/mandats', 'Supprimer', ['delete' => $x['id']], 'Supprimer ce mandat ?', 'link danger') ?></li><?php endforeach; ?></ul>
<?php endif; layout_end();
