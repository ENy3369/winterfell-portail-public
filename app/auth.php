<?php
declare(strict_types=1);

const BADGES = ['Ecrivain' => 'Écrivain', 'Conseil' => 'Conseil']; // nom en base => nom affiché

/** Le membre connecté, relu en base à chaque requête : un droit retiré l'est tout de suite. */
function me(): ?array
{
    static $me = false;
    if ($me === false) {
        $id = $_SESSION['uid'] ?? null;
        $me = $id ? one('SELECT * FROM users WHERE id = ? AND is_approved = 1', [$id]) : null;
        // Un changement de mot de passe déconnecte les autres appareils.
        if ($me && !hash_equals($_SESSION['pw'] ?? '', pw_mark($me['password']))) $me = null;
    }
    return $me;
}
function pw_mark(string $hash): string { return substr(hash('sha256', $hash), 0, 16); }
function is_admin(): bool { return (bool) (me()['is_admin'] ?? false); }
function badges(array $u): array { return array_values(array_filter(array_map('trim', explode(',', (string) $u['badges'])))); }
function badge_names(array $u): array { return array_map(function ($b) { return BADGES[$b] ?? $b; }, badges($u)); }
function has_badge(string $b): bool { return me() && in_array(strtolower($b), array_map('strtolower', badges(me())), true); }

function require_login(): void
{
    if (me()) return;
    if (wants_json()) json_out(['error' => 'Connecte-toi.'], 401);
    if (!is_post()) $_SESSION['next'] = $_SERVER['REQUEST_URI'];
    redirect('/connexion');
}
function require_admin(): void { if (!is_admin()) abort(403, 'Réservé aux admins'); }

/** Les anciens mots de passe (SHA-256) sont enveloppés dans du bcrypt, préfixe "legacy:". */
function password_ok(string $pass, string $stored): bool
{
    if (strpos($stored, 'legacy:') === 0) return password_verify(hash('sha256', $pass), substr($stored, 7));
    return password_verify($pass, $stored);
}
function sign_in(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['pw'] = pw_mark($user['password']);
    unset($_SESSION['csrf']);
}
function set_password(int $id, string $pass): string
{
    $h = password_hash($pass, PASSWORD_DEFAULT);
    run('UPDATE users SET password = ? WHERE id = ?', [$h, $id]);
    return $h;
}

/**
 * Supprime un membre et tout ce qui lui appartient : messages, écrits, commentaires, fichiers, quiz créés, casino.
 * Les mandats qu'il a émis restent (documents officiels), sans auteur. Refuse si le membre est assis au poker,
 * pour ne pas laisser ses jetons sur la table. Rend false dans ce cas.
 */
function delete_account(int $id): bool
{
    $images = $files = [];
    // Le casino ou un jeu peut ne pas encore être installé sur ce serveur : on saute les tables absentes.
    $has = array_flip(array_column(all('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 'TABLE_NAME'));
    $sessions = 'SELECT s.id FROM quiz_sessions s JOIN quizzes q ON q.id = s.quiz_id WHERE q.user_id = ?';
    $steps = [ // [table visée, requête, paramètres], dans l'ordre : ce qui dépend d'une ligne part avant elle
        // Quiz qu'il a lancés, avec leurs parties ; puis ses participations aux quiz des autres.
        ['participant_answers', "DELETE FROM participant_answers WHERE participant_id IN (SELECT id FROM quiz_participants WHERE user_id = ? OR session_id IN ($sessions))", [$id, $id]],
        ['quiz_participants', "DELETE FROM quiz_participants WHERE user_id = ? OR session_id IN ($sessions)", [$id, $id]],
        ['quiz_session_questions', "DELETE FROM quiz_session_questions WHERE session_id IN ($sessions)", [$id]],
        ['quiz_sessions', 'DELETE FROM quiz_sessions WHERE quiz_id IN (SELECT id FROM quizzes WHERE user_id = ?)', [$id]],
        ['quizzes', 'DELETE FROM quizzes WHERE user_id = ?', [$id]],
        ['comments', 'DELETE FROM comments WHERE user_id = ? OR project_id IN (SELECT id FROM writer_projects WHERE user_id = ?)', [$id, $id]],
        ['writer_projects', 'DELETE FROM writer_projects WHERE user_id = ?', [$id]],
        ['chat_messages', 'DELETE FROM chat_messages WHERE user_id = ?', [$id]],
        ['shared_files', 'DELETE FROM shared_files WHERE shared_by = ? OR shared_with = ? OR file_id IN (SELECT id FROM files WHERE user_id = ?)', [$id, $id, $id]],
        ['files', 'DELETE FROM files WHERE user_id = ?', [$id]],
        ['game_plays', 'DELETE FROM game_plays WHERE user_id = ?', [$id]],
        ['casino_log', 'DELETE FROM casino_log WHERE user_id = ?', [$id]],
        ['casino_curve', 'DELETE FROM casino_curve WHERE user_id = ?', [$id]],
        ['casino_days', 'DELETE FROM casino_days WHERE user_id = ?', [$id]],
        ['casino_wallets', 'DELETE FROM casino_wallets WHERE user_id = ?', [$id]],
        ['casino_ach', 'DELETE FROM casino_ach WHERE user_id = ?', [$id]],
        ['casino_stats', 'DELETE FROM casino_stats WHERE user_id = ?', [$id]],
        ['mandats', 'UPDATE mandats SET cree_par = NULL WHERE cree_par = ?', [$id]],
    ];
    db()->beginTransaction();
    try {
        if (isset($has['casino_wallets']) && val('SELECT table_id FROM casino_wallets WHERE user_id = ? FOR UPDATE', [$id])) { db()->rollBack(); return false; }
        $u = one('SELECT profile_picture, banner FROM users WHERE id = ? FOR UPDATE', [$id]);
        if (!$u) { db()->rollBack(); return true; }
        $images = array_merge([$u['profile_picture'], $u['banner']], array_column(all('SELECT image_path FROM chat_messages WHERE user_id = ? AND image_path IS NOT NULL', [$id]), 'image_path'));
        $files = array_column(all('SELECT filename FROM files WHERE user_id = ?', [$id]), 'filename');
        // Ses paris pas encore réglés sont annulés et remboursés ; ses mises sur ceux des autres restent dans leur pot.
        if (isset($has['casino_bets'])) bets_of_deleted($id);
        foreach ($steps as [$table, $sql, $args]) if (isset($has[$table])) run($sql, $args);
        run('DELETE FROM users WHERE id = ?', [$id]);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    // Les fichiers sur disque ne partent qu'une fois la base à jour. Les images collées dans les écrits
    // sont partagées entre textes (même image = même fichier) : on les laisse.
    foreach ($images as $img) delete_image($img);
    foreach ($files as $f) if (preg_match('/^[a-f0-9]{32}$/', $f)) @unlink(storage('files') . '/' . $f);
    return true;
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($ip, ['127.0.0.1', '::1'], true)) return $ip;
    // Les tunnels (Cloudflare, Tailscale) arrivent en local. Ils ajoutent la vraie adresse à la fin de X-Forwarded-For ;
    // ce qui précède, ou un CF-Connecting-IP envoyé par le lien Tailscale, peut être inventé par le visiteur.
    $via = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    foreach ([trim(end($via)), $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''] as $real) if (filter_var($real, FILTER_VALIDATE_IP)) return $real;
    return $ip;
}
function too_many(string $action, string $name, int $perName, int $perIp): bool
{
    run('DELETE FROM login_attempts WHERE at < NOW() - INTERVAL 15 MINUTE');
    return (int) val('SELECT COUNT(*) FROM login_attempts WHERE action = ? AND ip = ? AND name = ?', [$action, client_ip(), mb_substr($name, 0, 50)]) >= $perName
        || (int) val('SELECT COUNT(*) FROM login_attempts WHERE action = ? AND ip = ?', [$action, client_ip()]) >= $perIp;
}
function count_attempt(string $action, string $name): void { run('INSERT INTO login_attempts (action, ip, name) VALUES (?, ?, ?)', [$action, client_ip(), mb_substr($name, 0, 50)]); }
