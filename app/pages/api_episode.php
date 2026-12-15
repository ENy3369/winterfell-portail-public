<?php
$my = (int) me()['id'];
if (!episode_allowed()) abort(403, 'Ce jeu n\'est pas encore ouvert.');
$labels = episode_videos();
$show = function (array $s) use ($labels): ?array {
    $r = $s['rounds'][$s['at']] ?? null;
    return $r ? ['n' => $s['at'], 'options' => array_map(function ($id) use ($labels) { return ['id' => $id, 'label' => $labels[$id] ?? 'Vidéo retirée']; }, $r['options'])] : null;
};

if (!isset($params[0])) {
    if (!is_post()) abort(405, 'Méthode refusée');
    if (!episode_ready()) json_out(['error' => 'Les images du jeu ne sont pas encore prêtes.'], 409);
    $id = episode_start($my);
    $s = json_decode(val('SELECT state FROM game_plays WHERE id = ?', [$id]), true);
    json_out(['play' => $id, 'total' => count($s['rounds']), 'round' => $show($s)]);
}
$id = (int) $params[0];

// Image de la question : le chrono part au premier affichage.
if (!is_post()) {
    $n = (int) ($_GET['n'] ?? -1);
    $file = episode_update($id, $my, function (array &$s) use ($n) {
        if ($n < 0 || $n > $s['at'] || !isset($s['rounds'][$n])) return null;
        $r = &$s['rounds'][$n];
        if ($n === $s['at']) {
            if (!is_file(frame_path($r['video'], $r['frame'])) && ($f = frames($r['video']))) $r['frame'] = $f[array_rand($f)]; // retirée entre-temps
            if ($r['shown'] === null) $r['shown'] = microtime(true);
        }
        return frame_path($r['video'], $r['frame']);
    });
    if (!$file) abort(404, 'Image introuvable');
    send_file($file, 'image/jpeg', null, 0);
}

$n = (int) post('n', '-1');
if (post('do') === 'drop') {
    require_admin();
    $gone = episode_update($id, $my, function (array &$s) use ($n) {
        return $n >= 0 && $n < $s['at'] && isset($s['rounds'][$n]) && drop_frame($s['rounds'][$n]['video'], $s['rounds'][$n]['frame']);
    });
    json_out($gone ? ['ok' => true] : ['error' => 'Cette image est déjà retirée.'], $gone ? 200 : 404);
}

$now = microtime(true);
$choice = (int) post('choice');
$out = episode_update($id, $my, function (array &$s) use ($n, $choice, $now, $show) {
    if ($n !== $s['at'] || !isset($s['rounds'][$n])) return null;
    $r = &$s['rounds'][$n];
    if ($r['shown'] === null) return null;
    $r['choice'] = in_array($choice, $r['options'], true) ? $choice : 0;
    $r['points'] = episode_points($r['choice'] === $r['video'], $now - $r['shown']);
    $s['at']++;
    return ['correct' => $r['video'], 'points' => $r['points'], 'late' => $now - $r['shown'] > EPISODE_SECONDS + EPISODE_GRACE, 'score' => array_sum(array_column($s['rounds'], 'points')), 'round' => $show($s)];
});
if (!$out) json_out(['error' => 'Cette question est déjà passée.'], 409);
if (!$out['round']) {
    $best = (int) val("SELECT MAX(score) FROM game_plays WHERE user_id = ? AND game = 'episode' AND finished_at IS NOT NULL AND id <> ?", [$my, $id]);
    $out['record'] = $out['score'] > $best;
    $out['best'] = max($best, $out['score']);
}
json_out($out);
