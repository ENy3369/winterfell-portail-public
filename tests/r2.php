<?php
// Vérifie la signature des liens R2, puis (si config.php contient R2) que le bucket répond.
// Usage, sur le Pi : php tests/r2.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';

// Exemple officiel AWS (« Authenticating Requests: Using Query Parameters »).
$url = aws_presign('GET', 'https://examplebucket.s3.amazonaws.com', '/test.txt', [], 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1', 86400, 1369353600);
$ok = substr($url, -64) === 'aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404';
echo ($ok ? '  ok   ' : '  RATÉ ') . "signature identique à l'exemple AWS\n";
if (!r2()) { echo "  --   R2 non configuré dans config.php\n"; exit($ok ? 0 : 1); }

$list = r2_list();
echo ($list !== null ? '  ok   ' : '  RATÉ ') . 'R2 répond' . ($list !== null ? ' : ' . count($list) . ' vidéo(s), ' . size(array_sum($list) ?: 1) : ' (voir le journal d\'erreurs Apache/PHP)') . "\n";
if (!ini_get('allow_url_fopen')) echo "  RATÉ allow_url_fopen est désactivé dans PHP\n";
exit($ok && $list !== null ? 0 : 1);
