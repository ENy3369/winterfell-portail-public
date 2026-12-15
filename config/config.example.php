<?php
// Copier ce fichier en config.php et remplir. config.php ne doit jamais être publié.
return [
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=winterfell;charset=utf8mb4',
        'user' => 'winterfell',
        'pass' => 'A_REMPLIR',
    ],
    'storage'    => __DIR__ . '/../storage',
    'videos'     => __DIR__ . '/../storage/videos',
    // Cloudflare (offre gratuite) refuse les envois de plus de 100 Mo.
    'max_upload' => 95 * 1024 * 1024,
    'file_days'  => 3,
    // Vidéos sur Cloudflare R2 (voir README). Laisser vide pour garder les vidéos sur le Pi.
    'r2' => [
        'account_id' => '',  // ID du compte, visible dans R2 > Vue d'ensemble
        'access_key' => '',  // jeton d'API R2 « Lecture et écriture d'objets », limité au bucket
        'secret_key' => '',
        'bucket'     => 'winterfell-videos',
        // 'endpoint' => 'https://ID_DU_COMPTE.eu.r2.cloudflarestorage.com', // seulement pour un bucket en juridiction UE
    ],
    'captcha'    => ['question' => 'Une question dont seul le groupe connaît la réponse ?', 'answer' => '0'],
];
