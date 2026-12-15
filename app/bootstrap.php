<?php
declare(strict_types=1);

define('APP', __DIR__);
date_default_timezone_set('Europe/Paris');
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');

$GLOBALS['config'] = require APP . '/../config/config.php';
// Clés R2 : dans config.php ou dans leur propre fichier, écrit par l'installation.
if (is_file(APP . '/../config/r2.php')) $GLOBALS['config']['r2'] = require APP . '/../config/r2.php';

require APP . '/helpers.php';
require APP . '/auth.php';
require APP . '/files.php';
require APP . '/html.php';
require APP . '/quiz.php';
require APP . '/games.php';
require APP . '/casino_rules.php';
require APP . '/casino_shop.php';
require APP . '/casino_ach.php';
require APP . '/casino.php';
require APP . '/casino_histo.php';
require APP . '/casino_paris.php';
require APP . '/casino_rooms.php';
require APP . '/poker_aide.php';
require APP . '/layout.php';

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $e) {
        error_log((string) $e);
        while (ob_get_level()) ob_end_clean();
        if (!headers_sent()) http_response_code(500);
        if (wants_json()) { echo json_encode(['error' => 'Erreur du serveur.']); return; }
        echo '<!doctype html><meta charset="utf-8"><title>Erreur</title><link rel="stylesheet" href="/assets/app.css"><main class="wrap"><h1>Le serveur a trébuché</h1><p>L\'erreur est enregistrée. <a href="/">Revenir à l\'accueil</a></p></main>';
    });

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    $r2 = r2_origin() ? ' ' . r2_origin() : ''; // vidéos lues sur R2 et envoyées par l'admin
    header("Content-Security-Policy: default-src 'self'; media-src 'self'$r2; connect-src 'self'$r2; script-src 'self'; style-src 'self' https://fonts.googleapis.com; style-src-attr 'unsafe-inline'; font-src https://fonts.gstatic.com; img-src 'self' data: blob: https:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");

    session_name('winterfell');
    session_set_cookie_params([
        'lifetime' => 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(),
    ]);
    ini_set('session.gc_maxlifetime', (string) (30 * 86400));
    ini_set('session.use_strict_mode', '1');
    session_save_path(storage('sessions'));
    ini_set('session.gc_probability', '1'); // Debian le désactive par défaut
    ini_set('session.gc_divisor', '200');
    session_start();
}
