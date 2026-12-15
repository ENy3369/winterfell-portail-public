<?php
session_write_close();
$my = (int) me()['id'];
if (is_post()) {
    if (post('delete')) {
        require_admin();
        $m = one('SELECT * FROM chat_messages WHERE id = ?', [(int) post('delete')]);
        if ($m) { run('DELETE FROM chat_messages WHERE id = ?', [$m['id']]); delete_image($m['image_path']); }
        json_out(['ok' => true]);
    }
    if (me()['is_muted']) json_out(['error' => 'Un admin t\'a rendu muet.'], 403);
    if ((int) val('SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND created_at > NOW() - INTERVAL 10 SECOND', [$my]) >= 8) json_out(['error' => 'Doucement, attends quelques secondes.'], 429);
    try { $img = save_image('image', true); } catch (UploadError $x) { json_out(['error' => $x->getMessage()], 400); }
    $text = mb_substr(post('message'), 0, 4000);
    if ($text === '' && !$img) json_out(['error' => 'Écris un message ou ajoute un fichier.'], 400);
    run('INSERT INTO chat_messages (user_id, message, image_path, created_at) VALUES (?, ?, ?, NOW())', [$my, $text, $img]);
    json_out(['ok' => true]);
}
$after = (int) ($_GET['after'] ?? 0);
$before = (int) ($_GET['before'] ?? 0);
$sql = 'SELECT c.id, c.user_id, c.message, c.image_path, c.created_at, u.username, u.profile_picture, u.is_admin FROM chat_messages c JOIN users u ON u.id = c.user_id WHERE ';
$rows = $after ? all($sql . 'c.id > ? ORDER BY c.id LIMIT 200', [$after]) : array_reverse(all($sql . 'c.id < ? ORDER BY c.id DESC LIMIT 50', [$before ?: 2147483647]));
if (!$before) run("UPDATE users SET last_chat_check = NOW(), last_active = NOW(), status = 'online' WHERE id = ?", [$my]);
json_out([
    'messages' => array_map(function ($m) {
        return ['id' => (int) $m['id'], 'user' => (int) $m['user_id'], 'name' => $m['username'], 'pic' => $m['profile_picture'], 'admin' => (bool) $m['is_admin'], 'text' => (string) $m['message'], 'image' => $m['image_path'], 'at' => when($m['created_at'])];
    }, $rows),
    // Permet de retirer chez tout le monde un message supprimé par un admin.
    'recent' => array_map('intval', array_column(all('SELECT id FROM chat_messages ORDER BY id DESC LIMIT 300'), 'id')),
    // Le chat n'appelle pas /api/ping : il rafraîchit lui-même la liste « En ligne » de l'en-tête.
    'online' => $before ? null : online_json(),
]);
