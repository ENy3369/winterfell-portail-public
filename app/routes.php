<?php
declare(strict_types=1);

// [URL, page, accès] : "public" = sans connexion, "admin" = admins, sinon membres connectés.
$routes = [
    ['/', 'home'],
    ['/connexion', 'login', 'public'],
    ['/inscription', 'register', 'public'],
    ['/deconnexion', 'logout', 'public'],
    ['/videos', 'videos'],
    ['/videos/(\d+)', 'videos'],
    ['/video/(\d+)', 'video'],
    ['/chat', 'chat'],
    ['/membres', 'members'],
    ['/membres/(\d+)', 'member'],
    ['/profil', 'profile'],
    ['/fichiers', 'files'],
    ['/ecrits', 'writings'],
    ['/ecrits/mes-textes', 'writings_mine'],
    ['/ecrits/nouveau', 'writing_edit'],
    ['/ecrits/(\d+)', 'writing'],
    ['/ecrits/(\d+)/modifier', 'writing_edit'],
    ['/martin', 'martin'],
    ['/quiz', 'quiz'],
    ['/quiz/(\d+)', 'quiz_live'],
    ['/jeux', 'games'],
    ['/jeux/episode', 'game_episode'],
    ['/casino', 'casino'],
    ['/casino/roulette', 'casino_roulette'],
    ['/casino/roulette/(\d+)', 'casino_rltable'],
    ['/casino/mur', 'casino_mur'],
    ['/casino/mur/(\d+)', 'casino_murtable'],
    ['/casino/plinko', 'casino_plinko'],
    ['/casino/boutique', 'casino_shop'],
    ['/casino/historique', 'casino_histo'],
    ['/casino/succes', 'casino_succes'],
    ['/casino/succes/(\d+)', 'casino_succes'],
    ['/casino/room/([a-z]+)', 'casino_room'],
    ['/casino/blackjack', 'casino_blackjack'],
    ['/casino/blackjack/(\d+)', 'casino_bjtable'],
    ['/casino/poker', 'casino_poker'],
    ['/casino/poker/(\d+)', 'casino_table'],
    ['/casino/paris', 'casino_paris'],
    ['/casino/paris/([a-z0-9]{8})', 'casino_pari'],
    ['/minecraft', 'minecraft'],
    ['/minecraft/mandats', 'mandates'],
    ['/admin', 'admin', 'admin'],
    ['/admin/videos', 'admin_videos', 'admin'],
    ['/admin/questions', 'admin_questions', 'admin'],
    ['/admin/jeu', 'admin_frames', 'admin'],
    ['/admin/jeu/(\d+)/([a-f0-9]{16}\.jpg)', 'admin_frame', 'admin'],
    ['/api/ping', 'api_ping'],
    ['/api/chat', 'api_chat'],
    ['/api/quiz/(\d+)', 'api_quiz'],
    ['/api/jeux/episode', 'api_episode'],
    ['/api/jeux/episode/(\d+)', 'api_episode'],
    ['/api/casino/don', 'api_gift'],
    ['/api/casino/roue', 'api_wheel'],
    ['/api/casino/roulette', 'api_roulette'],
    ['/api/casino/roulette/(\d+)', 'api_rltable'],
    ['/api/casino/mur/(\d+)', 'api_murtable'],
    ['/api/casino/plinko', 'api_plinko'],
    ['/api/casino/tables', 'api_tables'],
    ['/api/casino/blackjack', 'api_blackjack'],
    ['/api/casino/blackjack/(\d+)', 'api_bjtable'],
    ['/api/casino/poker/(\d+)', 'api_poker'],
    ['/api/casino/paris/([a-z0-9]{8})', 'api_pari'],
    ['/api/miniature/(\d+)', 'api_thumb', 'admin'],
    ['/api/image-jeu/(\d+)', 'api_frame', 'admin'],
    ['/api/envoi-r2', 'api_r2', 'admin'],
    ['/media/(img|thumb|video|file|doc)/([\w.\-]+)', 'media'],
];

// Anciens liens, encore dans les favoris ou sur Discord.
$old = [
    '/index.php' => '/', '/login.php' => '/connexion', '/register.php' => '/inscription', '/chat.php' => '/chat', '/martin.php' => '/martin',
    '/upload.php' => '/fichiers', '/files.php' => '/fichiers', '/shared.php' => '/fichiers', '/quiz.php' => '/quiz', '/quiz/index.php' => '/quiz',
    '/writer' => '/ecrits', '/writer/index.php' => '/ecrits', '/minecraft/index.php' => '/minecraft', '/minecraft/constitutions.php' => '/minecraft',
    '/minecraft/view_mandat.php' => '/minecraft/mandats', '/admin_approvals.php' => '/admin',
];
$id = (int) ($_GET['id'] ?? $_GET['user'] ?? 0);
if ($id) $old += ['/saison.php' => "/videos/$id", '/profil.php' => "/membres/$id", '/writer/view.php' => "/ecrits/$id"];
else $old += ['/profil.php' => '/profil'];

(function () use ($routes, $old) {
    $p = path();
    if ($p !== '/') $p = rtrim($p, '/') ?: '/';
    if (isset($old[$p])) redirect($old[$p]);
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) abort(405, 'Méthode refusée');
    foreach ($routes as $r) {
        if (!preg_match('~^' . $r[0] . '$~D', $p, $params)) continue;
        $access = $r[2] ?? 'member';
        if ($access !== 'public') require_login();
        if ($access === 'admin') require_admin();
        if (is_post()) check_csrf();
        array_shift($params);
        require APP . '/pages/' . $r[1] . '.php';
        return;
    }
    require_login();
    abort(404, "Cette page n'existe pas");
})();
