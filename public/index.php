<?php
// Point d'entrée unique : toutes les URL passent ici, sauf les fichiers de /assets.
if (PHP_SAPI === 'cli-server') {
    $f = realpath(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if ($f && is_file($f) && strpos($f, __DIR__ . DIRECTORY_SEPARATOR . 'assets') === 0) return false;
}
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/routes.php';
