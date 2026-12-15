<?php
declare(strict_types=1);

/* Mini-jeux. Le serveur choisit les questions, mesure le temps et compte les points : la page ne connaît jamais la réponse à l'avance. */

const EPISODE_ROUNDS = 10;
const EPISODE_SECONDS = 15;
const EPISODE_GRACE = 2;   // marge pour une connexion lente
const EPISODE_FRAMES = 12; // images prises dans chaque vidéo
const FRAME_NAME = '/^[a-f0-9]{16}\.jpg$/D';

function frames(int $video): array
{
    $dir = config('storage') . "/frames/$video";
    return is_dir($dir) ? array_values(preg_grep(FRAME_NAME, scandir($dir))) : [];
}
function frame_path(int $video, string $name): string { return config('storage') . "/frames/$video/$name"; }
/** Retire une image choisie par un admin ; la vidéo est alors notée comme triée, pour ne pas en reproposer d'autres. */
function drop_frame(int $video, string $name): bool { return @unlink(frame_path($video, $name)) && touch(config('storage') . "/frames/$video/trie"); }
function delete_frames(int $video): void
{
    foreach (frames($video) as $f) @unlink(frame_path($video, $f));
    @unlink(config('storage') . "/frames/$video/trie");
    @rmdir(config('storage') . "/frames/$video");
}

function episode_videos(): array
{
    $out = [];
    foreach (all('SELECT v.id, CONCAT(s.title, " · ", v.title) AS label FROM videos v JOIN seasons s ON s.id = v.season_id') as $v) $out[(int) $v['id']] = $v['label'];
    return $out;
}
/** Le jeu reste réservé aux admins tant que l'un d'eux n'a pas trié les images et ouvert le jeu. */
function episode_open(): bool { return is_file(config('storage') . '/frames/ouvert'); }
function episode_allowed(): bool { return is_admin() || episode_open(); }
function episode_ready(): bool { return count(array_filter(array_keys(episode_videos()), 'frames')) >= 4; }

/** Vidéos à qui il manque des images : id => nombre à prendre. */
function episode_todo(): array
{
    $todo = [];
    foreach (all('SELECT id, file_path FROM videos') as $v) if (($n = count(frames((int) $v['id']))) < EPISODE_FRAMES / 2 && !is_file(config('storage') . "/frames/{$v['id']}/trie") && video_available($v['file_path'])) $todo[(int) $v['id']] = EPISODE_FRAMES - $n;
    return $todo;
}

/** Crée une partie ; chaque vidéo ne sort qu'une fois. Les parties abandonnées du joueur sont effacées. */
function episode_start(int $user): int
{
    $all = array_keys(episode_videos());
    $pool = array_values(array_filter($all, 'frames'));
    shuffle($pool);
    $rounds = [];
    foreach (array_slice($pool, 0, EPISODE_ROUNDS) as $v) {
        $others = array_values(array_diff($all, [$v]));
        shuffle($others);
        $options = array_merge([$v], array_slice($others, 0, 3));
        shuffle($options);
        $f = frames($v);
        $rounds[] = ['video' => $v, 'frame' => $f[random_int(0, count($f) - 1)], 'options' => $options, 'shown' => null, 'choice' => null, 'points' => 0];
    }
    run("DELETE FROM game_plays WHERE user_id = ? AND game = 'episode' AND finished_at IS NULL", [$user]);
    run("INSERT INTO game_plays (user_id, game, state) VALUES (?, 'episode', ?)", [$user, json_encode(['at' => 0, 'rounds' => $rounds])]);
    return (int) db()->lastInsertId();
}

/** Lit la partie du joueur en la verrouillant, laisse $change la modifier, puis l'enregistre. */
function episode_update(int $id, int $user, callable $change)
{
    db()->beginTransaction();
    try {
        $p = one("SELECT * FROM game_plays WHERE id = ? AND user_id = ? AND game = 'episode' FOR UPDATE", [$id, $user]);
        if (!$p) { db()->rollBack(); abort(404, 'Cette partie n\'existe plus. Relance une partie.'); }
        $s = json_decode($p['state'], true);
        $before = $s;
        $out = $change($s);
        if ($s !== $before) {
            run('UPDATE game_plays SET state = ?, score = ? WHERE id = ?', [json_encode($s), array_sum(array_column($s['rounds'], 'points')), $id]);
            if ($s['at'] >= count($s['rounds'])) run('UPDATE game_plays SET finished_at = NOW() WHERE id = ? AND finished_at IS NULL', [$id]);
        }
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** 100 points pour une bonne réponse immédiate, 50 à la dernière seconde, 0 si elle est fausse ou en retard. */
function episode_points(bool $right, float $elapsed): int
{
    if (!$right || $elapsed > EPISODE_SECONDS + EPISODE_GRACE) return 0;
    return 50 + (int) round(50 * (1 - min(1, max(0, $elapsed - 1) / EPISODE_SECONDS)));
}

function week_start(): string { return date('Y-m-d 00:00:00', strtotime('monday this week')); }

/** Meilleur score de chaque membre ; les ex æquo partagent leur place. */
function ranking(string $game, ?string $since = null): array
{
    $rows = all('SELECT u.id, u.username, u.profile_picture, MAX(g.score) AS best, COUNT(*) AS plays FROM game_plays g JOIN users u ON u.id = g.user_id WHERE g.game = ? AND g.finished_at >= ? AND g.score > 0 AND u.is_approved = 1 GROUP BY u.id, u.username, u.profile_picture ORDER BY best DESC, u.username', [$game, $since ?? '2000-01-01']);
    foreach ($rows as $i => &$r) $r['place'] = $i && $rows[$i - 1]['best'] === $r['best'] ? $rows[$i - 1]['place'] : $i + 1;
    return $rows;
}
