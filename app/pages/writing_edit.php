<?php
if (!has_badge('Ecrivain')) abort(403, 'Réservé aux écrivains');
$my = (int) me()['id'];
$w = null;
$error = '';
if (isset($params[0])) {
    $w = one('SELECT * FROM writer_projects WHERE id = ? AND user_id = ?', [(int) $params[0], $my]);
    if (!$w) abort(404, 'Texte introuvable');
}
$title = $w['title'] ?? '';
$content = $w['content'] ?? '';
if (is_post()) {
    $title = mb_substr(post('title'), 0, 250);
    $content = clean_html(post('content'));
    if ($title === '') $error = 'Donne un titre à ton texte.';
    elseif (excerpt($content) === '' && strpos($content, '<img') === false) $error = 'Ton texte est vide.';
    else {
        if ($w) run('UPDATE writer_projects SET title = ?, content = ? WHERE id = ?', [$title, $content, $w['id']]);
        else run('INSERT INTO writer_projects (user_id, title, content) VALUES (?, ?, ?)', [$my, $title, $content]);
        $id = $w ? (int) $w['id'] : (int) db()->lastInsertId();
        if (post('publish')) { run("UPDATE writer_projects SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = ?", [$id]); flash('Texte publié.'); }
        else flash('Texte enregistré.');
        redirect("/ecrits/$id");
    }
}
$draft = !$w || $w['status'] !== 'published';
layout_start($w ? 'Modifier un texte' : 'Nouveau texte', ['class' => 'reading']); ?>
<h1><?= $w ? 'Modifier le texte' : 'Nouveau texte' ?></h1>
<?php if ($error): ?><p class="flash err" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" id="editor"><?= csrf_field() ?>
  <label>Titre<input name="title" required maxlength="250" value="<?= e($title) ?>"></label>
  <div class="toolbar" role="toolbar" aria-label="Mise en forme">
    <button type="button" data-cmd="formatBlock" data-arg="h2">Titre</button><button type="button" data-cmd="formatBlock" data-arg="p">Texte</button>
    <button type="button" data-cmd="bold"><b>Gras</b></button><button type="button" data-cmd="italic"><i>Italique</i></button>
    <button type="button" data-cmd="insertUnorderedList">Liste</button><button type="button" data-cmd="formatBlock" data-arg="blockquote">Citation</button>
    <button type="button" data-cmd="justifyCenter">Centrer</button><button type="button" data-link>Lien</button>
    <label class="file">Image<input type="file" accept="image/*" data-image></label>
  </div>
  <div class="prose edit" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Contenu"><?= $content ?></div>
  <textarea name="content" hidden><?= e($content) ?></textarea>
  <p class="actions"><button class="btn<?= $draft ? '' : ' primary' ?>"><?= $draft ? 'Enregistrer le brouillon' : 'Enregistrer' ?></button><?php if ($draft): ?><button class="btn primary" name="publish" value="1">Publier</button><?php endif; ?></p>
</form>
<?php layout_end();
