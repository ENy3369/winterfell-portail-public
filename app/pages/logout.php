<?php
if (is_post()) {
    if (me()) run("UPDATE users SET status = 'offline', last_active = NOW() - INTERVAL 5 MINUTE WHERE id = ?", [me()['id']]);
    $_SESSION = [];
    session_regenerate_id(true);
}
redirect('/connexion');
