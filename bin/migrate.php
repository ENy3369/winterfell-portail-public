<?php
// Met la base et les fichiers de l'ancien site au nouveau format. Peut être relancé sans risque.
// Usage : php bin/migrate.php /chemin/de/l/ancien/site
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
$old = rtrim($argv[1] ?? '', '/');
if (!is_dir("$old/uploads")) { fwrite(STDERR, "Indique le dossier de l'ancien site.\n"); exit(1); }

$idx = function (string $t, string $i) { return (bool) val('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1', [$t, $i]); };

db()->exec("CREATE TABLE IF NOT EXISTS login_attempts (id INT AUTO_INCREMENT PRIMARY KEY, action VARCHAR(12) NOT NULL, ip VARCHAR(45) NOT NULL, name VARCHAR(50) NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (action, ip, at)) DEFAULT CHARSET=utf8mb4");
db()->exec("CREATE TABLE IF NOT EXISTS quiz_session_questions (session_id INT NOT NULL, position INT NOT NULL, question_id INT NOT NULL, PRIMARY KEY (session_id, position), KEY (question_id)) DEFAULT CHARSET=utf8mb4");
db()->exec("CREATE TABLE IF NOT EXISTS mandats (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, destinateur VARCHAR(100) NOT NULL, emis_le DATETIME NOT NULL, emetteur VARCHAR(100) NOT NULL, fonction_emetteur VARCHAR(100) NOT NULL, motif TEXT NOT NULL, notes TEXT, duree INT NOT NULL, cree_par INT NULL) DEFAULT CHARSET=utf8mb4");
if (!$idx('quiz_participants', 'uniq_player')) {
    db()->exec('DELETE a FROM quiz_participants a JOIN quiz_participants b ON a.session_id = b.session_id AND a.user_id = b.user_id AND a.id > b.id');
    db()->exec('ALTER TABLE quiz_participants ADD UNIQUE KEY uniq_player (session_id, user_id)');
}
if (!$idx('participant_answers', 'uniq_answer')) db()->exec('ALTER TABLE participant_answers ADD UNIQUE KEY uniq_answer (participant_id, question_id)');

$n = 0;
foreach (all('SELECT id, password FROM users') as $u) if (preg_match('/^[a-f0-9]{64}$/i', $u['password'])) { run('UPDATE users SET password = ? WHERE id = ?', ['legacy:' . password_hash(strtolower($u['password']), PASSWORD_DEFAULT), $u['id']]); $n++; }
echo "Mots de passe renforcés : $n\n";

$n = $lost = 0;
foreach ([['users', 'profile_picture'], ['users', 'banner'], ['chat_messages', 'image_path']] as [$t, $c])
    foreach (all("SELECT id, $c AS p FROM $t WHERE $c LIKE 'uploads/%'") as $r) {
        $src = "$old/uploads/" . basename($r['p']);
        $ext = is_file($src) ? (image_ext($src) ?? ($t === 'chat_messages' ? video_ext($src) : null)) : null;
        $new = $ext ? bin2hex(random_bytes(12)) . ".$ext" : null;
        if ($new) { copy($src, storage('images') . "/$new"); $n++; } else $lost++;
        run("UPDATE $t SET $c = ? WHERE id = ?", [$new, $r['id']]);
    }
echo "Images reprises : $n (introuvables ou invalides : $lost)\n";

foreach (all('SELECT id, content, updated_at FROM writer_projects') as $w) {
    $c = clean_html((string) $w['content']);
    if ($c === $w['content']) continue;
    run('UPDATE writer_projects SET content = ?, updated_at = ? WHERE id = ?', [$c, $w['updated_at'], $w['id']]);
    echo "Texte {$w['id']} nettoyé : ", size(strlen($w['content'])), ' -> ', size(strlen($c)), ', mots ', str_word_count(strip_tags($w['content'])), ' -> ', str_word_count(strip_tags($c)), "\n";
}
$done = storage('migration') . '/une-seule-fois';
if (!is_file($done)) {
    // Les anciens commentaires étaient échappés avant l'enregistrement.
    foreach (all('SELECT id, comment_text FROM comments') as $c) run('UPDATE comments SET comment_text = ? WHERE id = ?', [htmlspecialchars_decode($c['comment_text'], ENT_QUOTES), $c['id']]);
    echo 'Anciennes parties de quiz bloquées, refermées : ', run('UPDATE quiz_sessions SET is_active = 0 WHERE is_active = 1')->rowCount(), "\n";
    touch($done);
}
foreach (['Constitution_Winterfell.pdf', 'Mandat.pdf'] as $d) if (is_file("$old/assets/$d")) copy("$old/assets/$d", storage('docs') . "/$d");
echo "Terminé.\n";
