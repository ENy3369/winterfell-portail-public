<?php
// Outils R2 en ligne de commande, pour passer beaucoup de vidéos sur R2 sans l'admin.
//   php bin/r2.php url NOM.mp4        lien signé d'envoi (6 h) : affiche « r2/CLÉ URL »
//   php bin/r2.php associer ID r2/CLÉ  la vidéo ID est désormais lue depuis R2 (titre, miniature et images du jeu gardés)
//   php bin/r2.php liste               fichiers présents dans le bucket
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
if (!r2()) { fwrite(STDERR, "R2 n'est pas configuré.\n"); exit(1); }
[$cmd, $a, $b] = array_pad(array_slice($argv, 1), 3, '');

if ($cmd === 'url') {
    if (!preg_match(R2_VIDEO, $a, $m)) { fwrite(STDERR, "Nom de vidéo .mp4 ou .webm attendu.\n"); exit(1); }
    $key = bin2hex(random_bytes(12)) . '.' . (strtolower($m[1]) === 'webm' ? 'webm' : 'mp4');
    echo R2_PREFIX . $key, ' ', r2_url('PUT', $key, [], 6 * 3600), "\n";
    exit;
}
if ($cmd === 'associer') {
    $old = val('SELECT file_path FROM videos WHERE id = ?', [(int) $a]);
    $key = r2_key($b);
    if ($old === false || $key === null) { fwrite(STDERR, "Vidéo $a introuvable ou clé invalide.\n"); exit(1); }
    $list = r2_list();
    if ($list === null || !isset($list[$key])) { fwrite(STDERR, "Le fichier $b n'est pas sur R2.\n"); exit(1); }
    run('UPDATE videos SET file_path = ? WHERE id = ?', [$b, (int) $a]);
    if (($k = r2_key((string) $old)) !== null && $k !== $key) r2_delete($k);
    echo "Vidéo $a : $old -> $b (" . size($list[$key]) . ")\n";
    exit;
}
if ($cmd === 'liste') {
    foreach (r2_list() ?? [] as $k => $s) echo R2_PREFIX . $k, ' ', size($s), "\n";
    exit;
}
fwrite(STDERR, "Usage : php bin/r2.php url NOM.mp4 | associer ID r2/CLÉ | liste\n");
exit(1);
