<?php
// Appelé par toutes les pages sauf le chat : présence, nombre de non lus et nouveaux messages à afficher.
session_write_close();
$my = me()['id'];
$read = me()['last_chat_check'] ?? '2000-01-01';
run("UPDATE users SET last_active = NOW(), status = 'online' WHERE id = ?", [$my]);
$after = isset($_GET['after']) ? (int) $_GET['after'] : null;
$last = (int) val('SELECT MAX(id) FROM chat_messages');
$new = $after === null || $after >= $last ? [] : all('SELECT c.id, c.message, c.image_path, u.username, u.profile_picture FROM chat_messages c JOIN users u ON u.id = c.user_id WHERE c.id > ? AND c.id <= ? AND c.user_id <> ? AND c.created_at >= ? ORDER BY c.id DESC LIMIT 3', [$after, $last, $my, $read]);
json_out([
    'unread' => (int) val('SELECT COUNT(*) FROM chat_messages WHERE user_id <> ? AND created_at > ?', [$my, $read]),
    'last' => $last,
    'ach' => ach_unseen((int) $my), // succès du casino tout juste débloqués
    'online' => online_json(),
    'messages' => array_map(function ($m) {
        $text = trim((string) $m['message']);
        $media = preg_match('/\.(mp4|webm|mov)$/', (string) $m['image_path']) ? 'une vidéo' : 'une image';
        return ['id' => (int) $m['id'], 'name' => $m['username'], 'pic' => $m['profile_picture'], 'text' => $text !== '' ? mb_strimwidth($text, 0, 200, '…') : "a envoyé $media"];
    }, array_reverse($new)),
]);
