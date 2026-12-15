<?php
$my = (int) me()['id'];
session_write_close();
$s = quiz_session((int) $params[0]);
if (!$s) json_out(['error' => 'Partie introuvable.'], 404);
$s = quiz_tick($s);
if (is_post()) {
    $pid = quiz_participant((int) $s['id'], $my);
    $a = post('answer');
    if (!$pid) json_out(['error' => 'Tu ne joues pas cette partie.'], 403);
    if (quiz_status($s) !== 'running' || (int) post('index') !== (int) $s['current_question_index'] || (int) $s['elapsed'] >= QUIZ_SECONDS) json_out(['error' => 'Trop tard pour cette question.'], 409);
    if (!in_array($a, ['A', 'B', 'C', 'D'], true)) json_out(['error' => 'Réponse invalide.'], 400);
    $q = quiz_question($s);
    run('INSERT IGNORE INTO participant_answers (participant_id, question_id, answer) VALUES (?, ?, ?)', [$pid, $q['id'], $a]); // la première réponse compte
    // Tout le monde a répondu : on montre la bonne réponse sans attendre.
    $done = (int) val('SELECT COUNT(*) FROM participant_answers a JOIN quiz_participants p ON p.id = a.participant_id WHERE p.session_id = ? AND a.question_id = ?', [$s['id'], $q['id']]);
    if ($done >= (int) val('SELECT COUNT(*) FROM quiz_participants WHERE session_id = ?', [$s['id']]))
        run('UPDATE quiz_sessions SET timer_started_at = NOW() - INTERVAL ' . QUIZ_SECONDS . ' SECOND WHERE id = ? AND current_question_index = ?', [$s['id'], $s['current_question_index']]);
    $s = quiz_session((int) $s['id']);
}
json_out(quiz_state($s, $my));
