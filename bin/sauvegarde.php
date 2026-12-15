<?php
// Sauvegarde de la base et des fichiers des membres sur R2, dans le dossier sauvegardes/ du bucket.
// Lancé chaque nuit par cron (voir README, « Sauvegardes »), sous www-data.
//   php bin/sauvegarde.php               fait la sauvegarde du jour, puis retire les anciennes
//   php bin/sauvegarde.php liste         sauvegardes présentes sur R2
//   php bin/sauvegarde.php lien NOM      lien de téléchargement d'une sauvegarde, valable 1 heure
// Gardées : les 14 dernières nuits, et le 1er de chacun des 6 derniers mois.
// Pas sauvegardés : les vidéos (trop lourdes, les originaux sont ailleurs), les fichiers déposés (3 jours) et les sessions.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';

const SAUV_PREFIX = 'sauvegardes/';
const SAUV_NOM = '/^winterfell-(\d{4})-(\d{2})-(\d{2})\.tar\.gz$/D';
const SAUV_DOSSIERS = ['images', 'docs', 'thumbs', 'frames'];
const SAUV_NUITS = 14;
const SAUV_MOIS = 6;

function stop(string $msg): void { fwrite(STDERR, "Sauvegarde : $msg\n"); exit(1); }

/** Sauvegardes présentes sur R2 : nom => taille, de la plus récente à la plus ancienne. */
function sauvegardes(): array
{
    $out = []; $token = null;
    do {
        $q = ['list-type' => '2', 'prefix' => SAUV_PREFIX] + ($token !== null ? ['continuation-token' => $token] : []);
        [$code, $xml] = r2_call('GET', r2_url('GET', '', $q, 300));
        if ($code !== 200) stop("R2 refuse la liste ($code) " . substr($xml, 0, 200));
        preg_match_all('~<Contents>.*?<Key>(.*?)</Key>.*?<Size>(\d+)</Size>.*?</Contents>~s', $xml, $m, PREG_SET_ORDER);
        foreach ($m as $o) {
            $nom = substr(html_entity_decode($o[1], ENT_QUOTES | ENT_XML1, 'UTF-8'), strlen(SAUV_PREFIX));
            if (preg_match(SAUV_NOM, $nom)) $out[$nom] = (float) $o[2];
        }
        $token = preg_match('~<NextContinuationToken>(.*?)</NextContinuationToken>~s', $xml, $t) ? html_entity_decode($t[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
    } while ($token !== null);
    krsort($out, SORT_STRING);
    return $out;
}

/** Noms à supprimer : tout sauf les SAUV_NUITS plus récentes et les SAUV_MOIS derniers « 1er du mois ». */
function a_retirer(array $noms): array
{
    rsort($noms, SORT_STRING);
    $garde = array_slice($noms, 0, SAUV_NUITS);
    $premiers = array_values(array_filter($noms, function ($n) { return preg_match(SAUV_NOM, $n, $m) && $m[3] === '01'; }));
    $garde = array_merge($garde, array_slice($premiers, 0, SAUV_MOIS));
    return array_values(array_diff($noms, $garde));
}

function lancer(string $cmd): void
{
    exec($cmd . ' 2>&1', $sortie, $code);
    if ($code !== 0) stop("échec de « " . strtok($cmd, ' ') . " » ($code) : " . implode(' ', array_slice($sortie, -5)));
}

if (!r2()) stop("R2 n'est pas configuré.");
[$cmd, $arg] = array_pad(array_slice($argv, 1), 2, '');

if ($cmd === 'liste') {
    foreach (sauvegardes() as $nom => $taille) echo $nom, ' ', size((int) $taille), "\n";
    exit;
}
if ($cmd === 'lien') {
    if (!preg_match(SAUV_NOM, $arg)) stop('nom attendu : winterfell-AAAA-MM-JJ.tar.gz (voir « liste »).');
    echo r2_url('GET', SAUV_PREFIX . $arg, [], 3600), "\n";
    exit;
}
if ($cmd !== '') stop('usage : php bin/sauvegarde.php [liste | lien NOM]');

$debut = microtime(true);
$db = $GLOBALS['config']['db'];
$dsn = [];
foreach (explode(';', preg_replace('/^mysql:/', '', $db['dsn'])) as $p) if (strpos($p, '=') !== false) { [$k, $v] = explode('=', $p, 2); $dsn[trim($k)] = trim($v); }
if (empty($dsn['dbname'])) stop('dbname absent du dsn de config.php.');

$tmp = sys_get_temp_dir() . '/winterfell-sauvegarde-' . bin2hex(random_bytes(6));
if (!mkdir($tmp, 0700)) stop("impossible de créer $tmp");
register_shutdown_function(function () use ($tmp) { exec('rm -rf ' . escapeshellarg($tmp)); });

// Identifiants de la base dans un fichier lisible par nous seuls, pas sur la ligne de commande.
$ident = "[client]\nuser=\"" . addcslashes($db['user'], "\\\"") . "\"\npassword=\"" . addcslashes($db['pass'], "\\\"") . "\"\n";
if (!empty($dsn['host']) && $dsn['host'] !== 'localhost') $ident .= 'host="' . addcslashes($dsn['host'], "\\\"") . "\"\n";
if (!empty($dsn['port'])) $ident .= 'port=' . (int) $dsn['port'] . "\n";
if (!empty($dsn['unix_socket'])) $ident .= 'socket="' . addcslashes($dsn['unix_socket'], "\\\"") . "\"\n";
file_put_contents("$tmp/client.cnf", $ident);
chmod("$tmp/client.cnf", 0600);

$dump = trim((string) shell_exec('command -v mariadb-dump || command -v mysqldump'));
if ($dump === '') stop('ni mariadb-dump ni mysqldump sur cette machine.');
lancer(escapeshellarg($dump) . ' --defaults-extra-file=' . escapeshellarg("$tmp/client.cnf")
    . ' --single-transaction --quick --routines --default-character-set=utf8mb4 --result-file=' . escapeshellarg("$tmp/base.sql") . ' ' . escapeshellarg($dsn['dbname']));
unlink("$tmp/client.cnf");
if (filesize("$tmp/base.sql") < 1000) stop('le dump de la base est presque vide.');

$nom = 'winterfell-' . date('Y-m-d') . '.tar.gz';
$storage = realpath(config('storage'));
$dossiers = array_values(array_filter(SAUV_DOSSIERS, function ($d) use ($storage) { return is_dir("$storage/$d"); }));
lancer('tar -czf ' . escapeshellarg("$tmp/$nom") . ' -C ' . escapeshellarg($tmp) . ' base.sql'
    . ($dossiers ? ' -C ' . escapeshellarg($storage) . ' ' . implode(' ', array_map('escapeshellarg', $dossiers)) : ''));
$taille = filesize("$tmp/$nom");
if ($taille === false || $taille > 1900 * 1024 * 1024) stop('archive illisible ou plus grosse que 1,9 Go (limite du PHP 32 bits).');

// Envoi : PUT sur un lien signé, le fichier lu au fil de l'eau.
$f = fopen("$tmp/$nom", 'rb');
$ch = curl_init(r2_url('PUT', SAUV_PREFIX . $nom, [], 3600));
curl_setopt_array($ch, [
    CURLOPT_UPLOAD => true, CURLOPT_INFILE => $f, CURLOPT_INFILESIZE => $taille,
    CURLOPT_HTTPHEADER => ['Content-Type: application/gzip'], CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 1800,
]);
$rep = (string) curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);
fclose($f);
if ($code !== 200) stop("R2 refuse l'envoi ($code) $err " . substr($rep, 0, 200));

// Vérifie qu'elle est bien arrivée, avec la bonne taille, avant de toucher aux anciennes.
$liste = sauvegardes();
if (!isset($liste[$nom]) || (int) $liste[$nom] !== $taille) stop("$nom n'apparaît pas sur R2 avec la bonne taille : anciennes sauvegardes gardées.");
$retirees = [];
foreach (a_retirer(array_keys($liste)) as $vieux) if (r2_delete(SAUV_PREFIX . $vieux)) $retirees[] = $vieux;

printf("OK %s : %s (base %s, %s), %d sauvegarde(s) sur R2%s, en %d s\n", $nom, size($taille), size((int) filesize("$tmp/base.sql")),
    $dossiers ? implode(', ', $dossiers) : 'aucun dossier', count($liste) - count($retirees), $retirees ? ', retirée(s) : ' . implode(', ', $retirees) : '', (int) (microtime(true) - $debut));
