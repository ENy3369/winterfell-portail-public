<?php
declare(strict_types=1);

const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
const VIDEO_TYPES = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov']; // acceptés dans le chat
const MEDIA_NAME = '/^[a-f0-9]{24}\.(jpg|png|gif|webp|mp4|webm|mov)$/D';

class UploadError extends RuntimeException {}

function uploaded(string $field): ?array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > config('max_upload')) throw new UploadError('Fichier trop lourd : ' . size(config('max_upload')) . ' maximum.');
    if ($f['error'] !== UPLOAD_ERR_OK) throw new UploadError("L'envoi a été interrompu, réessaie.");
    return $f;
}

/** Type lu dans le contenu, jamais dans le nom ; nom choisi par le serveur. */
function image_ext(string $path): ?string
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    return isset(IMAGE_TYPES[$mime]) && @getimagesize($path) ? IMAGE_TYPES[$mime] : null;
}
function video_ext(string $path): ?string { return VIDEO_TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($path)] ?? null; }
function save_image(string $field, bool $videoToo = false): ?string
{
    $f = uploaded($field);
    if (!$f) return null;
    $ext = image_ext($f['tmp_name']);
    if ($ext && $f['size'] > 15 * 1024 * 1024) throw new UploadError('Image trop lourde : 15 Mo maximum.');
    if (!$ext && $videoToo) $ext = video_ext($f['tmp_name']);
    if (!$ext) throw new UploadError($videoToo ? 'Seules les images et les vidéos MP4, WebM ou MOV sont acceptées.' : 'Ce fichier n\'est pas une image JPG, PNG, GIF ou WebP.');
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], storage('images') . '/' . $name)) throw new RuntimeException('move_uploaded_file');
    return $name;
}
function delete_image(?string $name): void
{
    if ($name && preg_match(MEDIA_NAME, $name)) @unlink(storage('images') . '/' . $name);
}

/** Chemin d'une vidéo gardée sur le Pi ; null pour une vidéo sur R2 ou un fichier disparu. */
function video_path(string $filePath): ?string
{
    if (r2_key($filePath) !== null) return null;
    $root = realpath(config('videos'));
    $p = realpath($root . '/' . preg_replace('~^videos/~', '', $filePath));
    return $root && $p && is_file($p) && strpos($p, $root . DIRECTORY_SEPARATOR) === 0 ? $p : null;
}
/** Vidéo lisible : sur R2 (sans vérifier à chaque page) ou présente sur le Pi. */
function video_available(string $filePath): bool { return (r2_key($filePath) !== null && r2()) || video_path($filePath) !== null; }
/** Adresse à donner au lecteur : lien signé R2, ou fichier servi par le Pi. */
function video_src(array $v): ?string
{
    $key = r2_key($v['file_path']);
    if ($key !== null) return r2() ? r2_url('GET', $key) : null;
    return video_path($v['file_path']) ? '/media/video/' . (int) $v['id'] : null;
}

/* ---- Cloudflare R2 : les vidéos y sont privées, le site donne des liens signés valables quelques heures ---- */
const R2_PREFIX = 'r2/';
const R2_VIDEO = '/\.(mp4|webm|m4v)$/iD';

/** Réglages R2, ou null si config.php n'en a pas : les vidéos restent alors servies par le Pi. */
function r2(): ?array
{
    $c = $GLOBALS['config']['r2'] ?? null;
    if (!is_array($c) || empty($c['account_id']) || empty($c['access_key']) || empty($c['secret_key']) || empty($c['bucket'])) return null;
    return $c + ['endpoint' => 'https://' . $c['account_id'] . '.r2.cloudflarestorage.com'];
}
function r2_origin(): ?string { $c = r2(); return $c ? rtrim($c['endpoint'], '/') : null; }
function r2_key(string $filePath): ?string
{
    if (strpos($filePath, R2_PREFIX) !== 0) return null;
    $key = substr($filePath, strlen(R2_PREFIX));
    return r2_key_ok($key) ? $key : null;
}
function r2_key_ok(string $key): bool { return $key !== '' && strlen($key) <= 200 && !preg_match('~[\x00-\x1f\x7f\\\\]|(^|/)\.\.?(/|$)~', $key); }

/**
 * Lien signé (AWS Signature V4, « presigned URL »), sans bibliothèque.
 * Pour une lecture, l'heure de signature est arrondie à l'heure : le lien reste le même pendant une heure,
 * et le navigateur peut réutiliser ce qu'il a déjà chargé. Il reste valable au moins 6 heures.
 */
function r2_url(string $method, string $key = '', array $query = [], ?int $ttl = null): string
{
    $c = r2();
    if (!$c) throw new RuntimeException('R2 non configuré');
    $now = time();
    if ($ttl === null) { $now -= $now % 3600; $ttl = 7 * 3600; }
    $uri = '/' . rawurlencode($c['bucket']) . ($key === '' ? '' : '/' . implode('/', array_map('rawurlencode', explode('/', $key))));
    return aws_presign($method, rtrim($c['endpoint'], '/'), $uri, $query, $c['access_key'], $c['secret_key'], 'auto', $ttl, $now);
}
function aws_presign(string $method, string $endpoint, string $uri, array $query, string $id, string $secret, string $region, int $ttl, int $now): string
{
    $host = parse_url($endpoint, PHP_URL_HOST);
    $date = gmdate('Ymd\THis\Z', $now);
    $scope = substr($date, 0, 8) . "/$region/s3/aws4_request";
    $query += ['X-Amz-Algorithm' => 'AWS4-HMAC-SHA256', 'X-Amz-Credential' => "$id/$scope", 'X-Amz-Date' => $date, 'X-Amz-Expires' => (string) $ttl, 'X-Amz-SignedHeaders' => 'host'];
    ksort($query, SORT_STRING);
    $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    $canonical = "$method\n$uri\n$qs\nhost:$host\n\nhost\nUNSIGNED-PAYLOAD";
    $toSign = "AWS4-HMAC-SHA256\n$date\n$scope\n" . hash('sha256', $canonical);
    $k = 'AWS4' . $secret;
    foreach ([substr($date, 0, 8), $region, 's3', 'aws4_request'] as $part) $k = hash_hmac('sha256', $part, $k, true);
    return "https://$host$uri?$qs&X-Amz-Signature=" . hash_hmac('sha256', $toSign, $k);
}
/** Appel direct à R2 depuis le Pi (liste, suppression) : [code HTTP, réponse]. */
function r2_call(string $method, string $url): array
{
    $ctx = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 15]]);
    $body = @file_get_contents($url, false, $ctx);
    $code = isset($http_response_header[0]) && preg_match('~^HTTP/\S+ (\d{3})~', $http_response_header[0], $m) ? (int) $m[1] : 0;
    return [$code, (string) $body];
}
/** Vidéos présentes dans le bucket : clé => taille. Null si R2 ne répond pas. */
function r2_list(): ?array
{
    $out = []; $token = null;
    do {
        [$code, $xml] = r2_call('GET', r2_url('GET', '', ['list-type' => '2'] + ($token !== null ? ['continuation-token' => $token] : []), 300));
        if ($code !== 200) { error_log("R2 : liste refusée ($code) " . substr($xml, 0, 300)); return null; }
        preg_match_all('~<Contents>.*?<Key>(.*?)</Key>.*?<Size>(\d+)</Size>.*?</Contents>~s', $xml, $m, PREG_SET_ORDER);
        foreach ($m as $o) {
            $key = html_entity_decode($o[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            if (r2_key_ok($key) && preg_match(R2_VIDEO, $key)) $out[$key] = (int) $o[2];
        }
        $token = preg_match('~<NextContinuationToken>(.*?)</NextContinuationToken>~s', $xml, $t) ? html_entity_decode($t[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
    } while ($token !== null);
    return $out;
}
function r2_delete(string $key): bool
{
    [$code] = r2_call('DELETE', r2_url('DELETE', $key, [], 300));
    return $code === 204 || $code === 200;
}

function purge_expired_files(): int
{
    $n = 0;
    foreach (all('SELECT id, filename FROM files WHERE expires_at < NOW()') as $f) { delete_file($f); $n++; }
    return $n;
}
function delete_file(array $f): void
{
    run('DELETE FROM shared_files WHERE file_id = ?', [$f['id']]);
    run('DELETE FROM files WHERE id = ?', [$f['id']]);
    if (preg_match('/^[a-f0-9]{32}$/', $f['filename'])) @unlink(storage('files') . '/' . $f['filename']);
}

/** Envoie un fichier privé, avec lecture partielle pour avancer dans les vidéos. */
function send_file(string $path, string $mime, ?string $downloadAs = null, int $cache = 86400): void
{
    if (!is_file($path)) abort(404, 'Fichier introuvable');
    session_write_close();
    while (ob_get_level()) ob_end_clean();
    set_time_limit(0);
    $size = filesize($path); $start = 0; $end = $size - 1;
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header("Cache-Control: private, max-age=$cache");
    if ($downloadAs !== null) {
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($downloadAs));
    }
    if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') $start = max(0, $size - (int) $m[2]);
        else { $start = (int) $m[1]; if ($m[2] !== '') $end = min($end, (int) $m[2]); }
        if ($start > $end) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
    $h = fopen($path, 'rb');
    fseek($h, $start);
    for ($left = $end - $start + 1; $left > 0 && !feof($h) && !connection_aborted(); $left -= strlen($buf)) {
        $buf = fread($h, min(262144, $left));
        if ($buf === false || $buf === '') break;
        echo $buf;
        flush();
    }
    exit;
}
