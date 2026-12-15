<?php
declare(strict_types=1);

function config(string $key) { return $GLOBALS['config'][$key]; }

function storage(string $sub): string
{
    $dir = config('storage') . '/' . $sub;
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    return $dir;
}

/* ---- Base de données ---- */
function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $c = config('db');
        $pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'"); // suit l'heure d'été
    }
    return $pdo;
}
function run(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function all(string $sql, array $args = []): array { return run($sql, $args)->fetchAll(); }
function one(string $sql, array $args = []): ?array { return run($sql, $args)->fetch() ?: null; }
function val(string $sql, array $args = []) { return run($sql, $args)->fetchColumn(); }

/* ---- Requête et réponse ---- */
function is_https(): bool { return ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }
function path(): string { return rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'); }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function wants_json(): bool { return strpos(path(), '/api/') === 0; }
function post(string $k, string $default = ''): string { $v = $_POST[$k] ?? $default; return is_string($v) ? trim($v) : $default; }
function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function redirect(string $to): void { header('Location: ' . $to, true, 303); exit; }
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function abort(int $code, string $msg): void
{
    if (wants_json()) json_out(['error' => $msg], $code);
    http_response_code($code);
    layout_start($msg);
    echo '<div class="empty"><h1>' . e($msg) . '</h1><p><a class="btn" href="/">Revenir à l\'accueil</a></p></div>';
    layout_end();
    exit;
}

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/* ---- Protection des formulaires (CSRF) ---- */
function csrf(): string { return $_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(20)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }
function check_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF'] ?? ($_POST['_csrf'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf(), $sent)) {
        $tooBig = !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !isset($_SERVER['HTTP_X_CSRF']);
        abort($tooBig ? 413 : 403, $tooBig ? 'Fichier trop lourd pour le serveur' : 'Formulaire expiré : recharge la page et réessaie');
    }
}

/* ---- Affichage ---- */
function when(?string $date): string
{
    if (!$date) return 'jamais';
    $t = strtotime($date); $d = time() - $t;
    if ($d >= 0 && $d < 60) return "à l'instant";
    if ($d >= 0 && $d < 3600) return 'il y a ' . intdiv($d, 60) . ' min';
    if (date('Y-m-d', $t) === date('Y-m-d')) return "aujourd'hui à " . date('H:i', $t);
    $m = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return date('j', $t) . ' ' . $m[(int) date('n', $t)] . ' ' . date('Y', $t);
}
function size(int $b): string { return $b >= 1 << 30 ? round($b / (1 << 30), 1) . ' Go' : ($b >= 1 << 20 ? round($b / (1 << 20)) . ' Mo' : max(1, (int) round($b / 1024)) . ' Ko'); }
function plural(int $n, string $one, ?string $many = null): string { return $n . ' ' . ($n > 1 ? ($many ?? $one . 's') : $one); }
function avatar(array $u, string $class = ''): string
{
    $pic = $u['profile_picture'] ?? null;
    return $pic
        ? '<img class="avatar ' . $class . '" src="/media/img/' . e($pic) . '" alt="" loading="lazy">'
        : '<span class="avatar ' . $class . '" aria-hidden="true">' . e(mb_strtoupper(mb_substr($u['username'], 0, 1))) . '</span>';
}
/** Membres actifs ces 2 dernières minutes, soi compris (le ping passe toutes les 5 s). */
function online_users(): array
{
    return all('SELECT id, username, profile_picture FROM users WHERE is_approved = 1 AND (id = ? OR last_active >= NOW() - INTERVAL 2 MINUTE) ORDER BY username', [(int) me()['id']]);
}
/** La même liste pour le JavaScript (bandeau « En ligne » de l'en-tête). */
function online_json(): array
{
    return array_map(function ($u) { return ['id' => (int) $u['id'], 'name' => $u['username'], 'pic' => $u['profile_picture']]; }, online_users());
}
