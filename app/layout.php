<?php
declare(strict_types=1);

function nav_link(string $href, string $label, string $extra = ''): string
{
    $p = path();
    $on = $p === $href || strpos($p, $href . '/') === 0 || ($href === '/videos' && strpos($p, '/video/') === 0);
    return '<a href="' . $href . '"' . ($on ? ' aria-current="page"' : '') . '>' . e($label) . $extra . '</a>';
}
/** Bouton « N en ligne » de l'en-tête et sa liste ; app.js le tient à jour à chaque ping. */
function online_widget(): string
{
    $me = (int) me()['id'];
    $all = online_users();
    $others = array_values(array_filter($all, function ($u) use ($me) { return (int) $u['id'] !== $me; }));
    $faces = '';
    foreach (array_slice($others ?: $all, 0, 3) as $u) $faces .= avatar($u, 'xs');
    $list = '';
    foreach ($all as $u) $list .= '<li><a href="/membres/' . (int) $u['id'] . '">' . avatar($u, 'sm') . '<span>' . e($u['username']) . ((int) $u['id'] === $me ? ' <small>(toi)</small>' : '') . '</span></a></li>';
    $n = count($all);
    return '<div class="online" data-online>'
        . '<button type="button" class="online-btn" aria-expanded="false" aria-controls="enligne" title="Membres en ligne">'
        . '<span class="faces" data-online-faces>' . $faces . '</span><span class="dot" aria-hidden="true"></span><span data-online-count>' . $n . '</span><span class="lbl"> en ligne</span></button>'
        . '<div class="online-pop" id="enligne" hidden><p class="online-head">En ligne</p><ul data-online-list>' . $list . '</ul></div></div>';
}
function asset(string $f): string { return '/assets/' . $f . '?v=' . substr((string) @filemtime(APP . '/../public/assets/' . $f), -6); }

/** Options : class (classe du <main>), bare (sans menu). */
function layout_start(string $title, array $o = []): void
{
    $me = me();
    header('Cache-Control: private, no-cache');
    ?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf" content="<?= csrf() ?>">
<meta name="theme-color" content="#101b26">
<title><?= e($title) ?> · Winterfell</title>
<link rel="icon" href="/assets/logo.ico">
<link rel="manifest" href="/manifest.json">
<link rel="apple-touch-icon" href="/assets/app/icone-apple-180.png">
<meta name="apple-mobile-web-app-title" content="Winterfell">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Alegreya+Sans:ital,wght@0,400;0,500;0,700;1,400&amp;family=Grenze:wght@600&amp;family=Grenze+Gotisch:wght@600&amp;display=swap">
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body<?= $me ? ' data-me="' . (int) $me['id'] . '"' : '' ?>>
<a class="skip" href="#contenu">Aller au contenu</a>
<?php if ($me && empty($o['bare'])): ?>
<header class="top">
  <a class="brand" href="/"><img src="/assets/loup.png" alt="" width="34" height="34">Winterfell</a>
  <button class="burger" type="button" aria-expanded="false" aria-controls="menu">Menu<span class="count" data-unread hidden></span></button>
  <nav id="menu" aria-label="Menu principal">
    <?= nav_link('/videos', 'Vidéos') ?>
    <?= nav_link('/chat', 'Chat', '<span class="count" data-unread hidden></span>') ?>
    <?= nav_link('/quiz', 'Quiz') ?>
    <?php if (episode_allowed()) echo nav_link('/jeux', 'Jeux'); ?>
    <?= nav_link('/casino', 'Casino') ?>
    <?= nav_link('/ecrits', 'Écrits') ?>
    <?= nav_link('/minecraft', 'Minecraft') ?>
    <?= nav_link('/martin', 'Martin') ?>
    <?= nav_link('/fichiers', 'Fichiers') ?>
    <?= nav_link('/membres', 'Membres') ?>
    <?php if (is_admin()) echo nav_link('/admin', 'Admin'); ?>
    <button class="link install" type="button" data-install hidden>Installer l'app</button>
    <span class="who">
      <a href="/membres/<?= (int) $me['id'] ?>" title="Mon profil"><?= avatar($me, 'sm') ?><span><?= e($me['username']) ?></span></a>
      <form method="post" action="/deconnexion"><?= csrf_field() ?><button class="link">Quitter</button></form>
    </span>
  </nav>
  <?= online_widget() ?>
</header>
<?php endif; ?>
<main id="contenu" class="wrap <?= e($o['class'] ?? '') ?>">
<?php foreach (take_flash() as [$type, $msg]): ?><p class="flash <?= e($type) ?>" role="status"><?= e($msg) ?></p><?php endforeach;
}
function layout_end(): void { echo "\n</main>\n</body>\n</html>"; }

/** Petit formulaire à un bouton (suppression, publication…). */
function action_button(string $url, string $label, array $fields = [], ?string $confirm = null, string $class = 'link'): string
{
    $h = '<form method="post" action="' . e($url) . '" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="' . e($class) . '">' . e($label) . '</button></form>';
}
function has_thumb(array $v): bool { return is_file(storage('thumbs') . '/' . (int) $v['id'] . '.jpg'); }
function video_card(array $v): string
{
    $id = (int) $v['id'];
    return '<a class="video" href="/video/' . $id . '"><span class="thumb">'
        . (has_thumb($v) ? '<img src="/media/thumb/' . $id . '" alt="" loading="lazy">' : '<img class="ph" src="/assets/loup.png" alt="">')
        . '</span><strong>' . e($v['title']) . '</strong>' . (isset($v['season']) ? '<small>' . e($v['season']) . '</small>' : '') . '</a>';
}
