<?php
declare(strict_types=1);

const QUIZ_SECONDS = 30; // temps pour répondre
const QUIZ_REVEAL = 6;   // temps d'affichage de la bonne réponse

function quiz_session(int $id): ?array
{
    return one('SELECT s.*, q.title, q.user_id AS creator_id, q.total_questions, TIMESTAMPDIFF(SECOND, s.timer_started_at, NOW()) AS elapsed,
        (SELECT COUNT(*) FROM quiz_session_questions x WHERE x.session_id = s.id) AS total
        FROM quiz_sessions s JOIN quizzes q ON q.id = s.quiz_id WHERE s.id = ?', [$id]);
}
function quiz_status(array $s): string { return $s['finished_at'] || !$s['is_active'] ? 'finished' : ($s['timer_started_at'] ? 'running' : 'waiting'); }
function quiz_join(int $session, int $user): void { run('INSERT IGNORE INTO quiz_participants (session_id, user_id) VALUES (?, ?)', [$session, $user]); }
function quiz_participant(int $session, int $user) { return val('SELECT id FROM quiz_participants WHERE session_id = ? AND user_id = ?', [$session, $user]); }
function quiz_code(): string
{
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sans I, O, 0 ni 1
    do { $c = ''; for ($i = 0; $i < 6; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)]; } while (val('SELECT 1 FROM quiz_sessions WHERE code = ?', [$c]) || val('SELECT 1 FROM quizzes WHERE code = ?', [$c]));
    return $c;
}

/** Même tirage de questions pour tous les joueurs. */
function quiz_start(array $s): void
{
    db()->beginTransaction();
    $ok = run('UPDATE quiz_sessions SET timer_started_at = NOW(), started_at = NOW(), current_question_index = 0 WHERE id = ? AND timer_started_at IS NULL AND is_active = 1', [$s['id']])->rowCount();
    if ($ok) {
        $ids = all('SELECT id FROM questions ORDER BY RAND() LIMIT ' . max(1, (int) $s['total_questions']));
        foreach ($ids as $i => $q) run('INSERT INTO quiz_session_questions (session_id, position, question_id) VALUES (?, ?, ?)', [$s['id'], $i, $q['id']]);
    }
    db()->commit();
}

/** Fait avancer la partie. La condition sur l'index évite qu'un double appel saute une question. */
function quiz_tick(array $s): array
{
    if (quiz_status($s) !== 'running' || (int) $s['elapsed'] < QUIZ_SECONDS + QUIZ_REVEAL) return $s;
    $i = (int) $s['current_question_index'];
    if ($i + 1 >= (int) $s['total']) run('UPDATE quiz_sessions SET finished_at = NOW(), is_active = 0 WHERE id = ? AND current_question_index = ?', [$s['id'], $i]);
    else run('UPDATE quiz_sessions SET current_question_index = ?, timer_started_at = NOW() WHERE id = ? AND current_question_index = ?', [$i + 1, $s['id'], $i]);
    return quiz_session((int) $s['id']);
}
function quiz_question(array $s): ?array
{
    return one('SELECT q.* FROM quiz_session_questions x JOIN questions q ON q.id = x.question_id WHERE x.session_id = ? AND x.position = ?', [$s['id'], $s['current_question_index']]);
}
function quiz_scores(int $session): array
{
    return all('SELECT u.id, u.username, u.profile_picture, COALESCE(SUM(a.answer = q.correct_option), 0) AS score
        FROM quiz_participants p JOIN users u ON u.id = p.user_id
        LEFT JOIN participant_answers a ON a.participant_id = p.id LEFT JOIN questions q ON q.id = a.question_id
        WHERE p.session_id = ? GROUP BY p.id, u.id, u.username, u.profile_picture ORDER BY score DESC, u.username', [$session]);
}
function quiz_state(array $s, int $user): array
{
    $status = quiz_status($s);
    $out = ['status' => $status, 'players' => all('SELECT u.username FROM quiz_participants p JOIN users u ON u.id = p.user_id WHERE p.session_id = ? ORDER BY p.id', [$s['id']])];
    if ($status === 'running') {
        $q = quiz_question($s); $pid = quiz_participant((int) $s['id'], $user); $elapsed = (int) $s['elapsed'];
        $reveal = $elapsed >= QUIZ_SECONDS;
        $out += [
            'index' => (int) $s['current_question_index'], 'total' => (int) $s['total'],
            'question' => $q['question_text'], 'options' => ['A' => $q['option_a'], 'B' => $q['option_b'], 'C' => $q['option_c'], 'D' => $q['option_d']],
            'mine' => $pid ? (val('SELECT answer FROM participant_answers WHERE participant_id = ? AND question_id = ?', [$pid, $q['id']]) ?: null) : null,
            'playing' => (bool) $pid,
            'left' => max(0, $reveal ? QUIZ_SECONDS + QUIZ_REVEAL - $elapsed : QUIZ_SECONDS - $elapsed),
            'correct' => $reveal ? $q['correct_option'] : null, // jamais envoyée avant la fin du temps
        ];
    }
    return $out;
}
