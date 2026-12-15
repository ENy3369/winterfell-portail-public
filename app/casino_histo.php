<?php
declare(strict_types=1);

/* Historique des jetons (/casino/historique) : les courbes des fortunes de tous les membres, le bilan par jeu
   et la liste complète de ses propres mouvements.

   casino_log grossit de milliers de lignes par jour, et le Pi met plus de 100 ms à en relire 5 000 : les courbes
   et les bilans viennent donc de deux résumés, mis à jour par histo_sync() avec les seules lignes nouvelles.
   - casino_curve : le porte-monnaie de chaque membre à la fin de chaque tranche de temps où il a bougé,
     à plusieurs finesses (HISTO_RES : 5 minutes, 1 heure, 3 heures, 1 jour).
   - casino_days : par membre, par jour (heure de Paris) et par jeu, le nombre de mouvements, ce qui est sorti
     du porte-monnaie, ce qui y est entré, et le plus haut et le plus bas du solde.
   Une ligne de casino_log résumée passe à histo = 1. Une ligne écrite dans une transaction encore ouverte
   (tables à plusieurs) n'est pas encore visible : elle reste à 0 et sera prise la fois suivante.
   « balance » est le porte-monnaie juste après le mouvement, sans les jetons posés à une table de poker
   ni misés sur un pari en cours. */

// Clé dans l'adresse => [libellé, jours ; 0 = depuis le début]. Les périodes partent de minuit, comme casino_days.
const HISTO_PERIODS = ['jour' => ["Aujourd'hui", 1], '7j' => ['7 jours', 7], '30j' => ['30 jours', 30], 'tout' => ['Tout', 0]];
const HISTO_RES = [300, 3600, 10800, 86400]; // finesses de casino_curve, en secondes
const HISTO_PAGE = 50;     // mouvements par page
const HISTO_COLORS = 8;    // courbes en couleur ; les autres membres restent en gris
const HISTO_BATCH = 2000;  // lignes de casino_log résumées par transaction

/** Met les résumés à jour avec les lignes de casino_log pas encore prises. Sans effet si un autre appel le fait déjà. */
function histo_sync(): void
{
    if (!(int) val("SELECT GET_LOCK('winterfell_histo', 0)")) return;
    try {
        do {
            $rows = all('SELECT id, user_id, game, delta, balance, at, UNIX_TIMESTAMP(at) t FROM casino_log WHERE histo = 0 ORDER BY id LIMIT ' . HISTO_BATCH);
            if (!$rows) break;
            $curve = $days = [];
            foreach ($rows as $r) {
                $id = (int) $r['id']; $u = (int) $r['user_id']; $t = (int) $r['t']; $bal = (int) $r['balance']; $delta = (int) $r['delta'];
                foreach (HISTO_RES as $res) {
                    $k = "$res|$u|" . intdiv($t, $res);
                    if (!isset($curve[$k]) || $curve[$k][5] < $id) $curve[$k] = [$res, intdiv($t, $res), $u, $t, $bal, $id];
                }
                $k = $u . '|' . substr($r['at'], 0, 10) . '|' . $r['game'];
                $d = $days[$k] ?? [$u, substr($r['at'], 0, 10), $r['game'], 0, 0, 0, $bal, $bal];
                $d[3]++;
                if ($delta < 0) $d[4] -= $delta; else $d[5] += $delta;
                $d[6] = max($d[6], $bal);
                $d[7] = min($d[7], $bal);
                $days[$k] = $d;
            }
            db()->beginTransaction();
            try {
                // Une ligne plus ancienne (arrivée en retard) ne remplace pas la fin de tranche déjà connue.
                foreach (array_chunk(array_values($curve), 400) as $chunk)
                    run('INSERT INTO casino_curve (res, b, user_id, t, balance, log_id) VALUES ' . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?)'))
                        . ' ON DUPLICATE KEY UPDATE t = IF(VALUES(log_id) > log_id, VALUES(t), t), balance = IF(VALUES(log_id) > log_id, VALUES(balance), balance), log_id = GREATEST(log_id, VALUES(log_id))', array_merge(...$chunk));
                foreach (array_chunk(array_values($days), 400) as $chunk)
                    run('INSERT INTO casino_days (user_id, d, game, n, sortie, entree, hi, lo) VALUES ' . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?)'))
                        . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n), sortie = sortie + VALUES(sortie), entree = entree + VALUES(entree), hi = GREATEST(hi, VALUES(hi)), lo = LEAST(lo, VALUES(lo))', array_merge(...$chunk));
                foreach (array_chunk(array_column($rows, 'id'), 500) as $ids)
                    run('UPDATE casino_log SET histo = 1 WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
                db()->commit();
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                throw $e;
            }
        } while (count($rows) === HISTO_BATCH);
    } finally {
        val("SELECT RELEASE_LOCK('winterfell_histo')");
    }
}

/** Premier jour de la période (« AAAA-MM-JJ »), null pour tout. */
function histo_day0(string $period): ?string
{
    $n = HISTO_PERIODS[$period][1] ?? 0;
    return $n ? date('Y-m-d', strtotime('today -' . ($n - 1) . ' days')) : null;
}

/**
 * Les courbes : pour chaque membre, son porte-monnaie au fil de la période (un point par tranche où il a bougé),
 * précédé de ce qu'il avait au début. Les membres sont triés par solde final ; $me et les plus riches ont une
 * couleur (« slot » de 1 à HISTO_COLORS, attribué dans l'ordre des id pour qu'un membre garde sa couleur quand
 * le classement bouge), les autres 0 (gris). « high » : le plus haut de la période, mouvement par mouvement.
 */
function histo_curves(?string $day0, int $me): array
{
    $to = time();
    $first = $day0 ?? val('SELECT MIN(d) FROM casino_days'); // « tout » : depuis minuit le premier jour connu
    $from = $first ? strtotime((string) $first) : $to - 3600;
    $span = $to - $from;
    $res = $span <= 1.5 * 86400 ? 300 : ($span <= 10 * 86400 ? 3600 : ($span <= 45 * 86400 ? 10800 : 86400));
    $b0 = intdiv($from, $res);

    $names = [];
    foreach (all('SELECT u.id, u.username FROM casino_wallets w JOIN users u ON u.id = w.user_id WHERE u.is_approved = 1') as $u) $names[(int) $u['id']] = $u['username'];
    $pts = [];
    foreach ($names as $id => $name) {
        $v = val('SELECT balance FROM casino_curve WHERE res = ? AND user_id = ? AND b < ? ORDER BY b DESC LIMIT 1', [$res, $id, $b0]);
        if ($v !== false) $pts[$id] = [[$from, (int) $v]];
    }
    foreach (all('SELECT user_id, t, balance FROM casino_curve WHERE res = ? AND b >= ? ORDER BY user_id, b', [$res, $b0]) as $r) {
        $id = (int) $r['user_id'];
        if (!isset($names[$id])) continue;
        // Une tranche qui commence avant la période : son solde est celui du début.
        $p = [max($from, (int) $r['t']), (int) $r['balance']];
        if (isset($pts[$id]) && end($pts[$id])[0] === $p[0]) array_pop($pts[$id]);
        $pts[$id][] = $p;
    }
    // Un membre arrivé pendant la période : sa courbe part de son tout premier mouvement (le capital de départ),
    // pas de la fin de sa première tranche.
    foreach ($pts as $id => $p) {
        if ($p[0][0] === $from) continue;
        $r = one('SELECT UNIX_TIMESTAMP(at) t, balance FROM casino_log WHERE user_id = ? AND at >= FROM_UNIXTIME(?) ORDER BY id LIMIT 1', [$id, $from]);
        if ($r && (int) $r['t'] <= $p[0][0]) array_unshift($pts[$id], [(int) $r['t'], (int) $r['balance']]);
    }
    $high = [];
    $sql = 'SELECT user_id, MAX(hi) hi FROM casino_days' . ($day0 ? ' WHERE d >= ?' : '') . ' GROUP BY user_id';
    foreach (all($sql, $day0 ? [$day0] : []) as $r) $high[(int) $r['user_id']] = (int) $r['hi'];

    $members = [];
    foreach ($pts as $id => $p) {
        $values = array_column($p, 1);
        $members[] = ['id' => $id, 'name' => $names[$id], 'me' => $id === $me, 'first' => $values[0], 'last' => end($values), 'high' => max($high[$id] ?? 0, ...$values), 'pts' => $p];
    }
    usort($members, function ($a, $b) { return $b['last'] <=> $a['last'] ?: strcasecmp($a['name'], $b['name']); });

    // Les couleurs : moi, puis les plus riches, jusqu'à HISTO_COLORS.
    $colored = [];
    foreach ($members as $m) if ($m['me']) $colored[] = $m['id'];
    foreach ($members as $m) if (count($colored) < HISTO_COLORS && !$m['me']) $colored[] = $m['id'];
    sort($colored);
    foreach ($members as &$m) $m['slot'] = ($i = array_search($m['id'], $colored, true)) === false ? 0 : $i + 1;
    unset($m);

    // « Bite the dust » : une ligne par portefeuille, toutes dans la même seconde ou presque.
    $resets = array_map('intval', array_column(all("SELECT MIN(UNIX_TIMESTAMP(at)) t FROM casino_log WHERE game = 'reset' AND at >= FROM_UNIXTIME(?) GROUP BY FLOOR(UNIX_TIMESTAMP(at) / 60)", [$from]), 't'));
    return ['from' => $from, 'to' => $to, 'members' => $members, 'resets' => $resets];
}

/** Bilan par jeu d'un membre sur la période : ce qui est sorti du porte-monnaie, ce qui y est entré, et la différence. */
function histo_games(int $user, ?string $day0): array
{
    $rows = all('SELECT game, SUM(n) n, SUM(sortie) sortie, SUM(entree) entree FROM casino_days WHERE user_id = ?' . ($day0 ? ' AND d >= ?' : '') . ' GROUP BY game', $day0 ? [$user, $day0] : [$user]);
    foreach ($rows as &$r) {
        foreach (['n', 'sortie', 'entree'] as $k) $r[$k] = (int) $r[$k];
        $r['net'] = $r['entree'] - $r['sortie'];
    }
    unset($r);
    usort($rows, function ($a, $b) { return $b['net'] <=> $a['net']; });
    return $rows;
}

/**
 * Records d'un membre sur la période : plus haut et plus bas du porte-monnaie, meilleure et pire journée
 * (somme des mouvements du jour, sans le capital de départ ni « Bite the dust »).
 */
function histo_records(int $user, ?string $day0): array
{
    $args = $day0 ? [$user, $day0] : [$user];
    $and = $day0 ? ' AND d >= ?' : '';
    $b = one('SELECT MAX(hi) hi, MIN(lo) lo FROM casino_days WHERE user_id = ?' . $and, $args);
    $days = all("SELECT d, SUM(entree) - SUM(sortie) n FROM casino_days WHERE user_id = ?$and AND game NOT IN ('depart', 'reset') GROUP BY d ORDER BY n DESC, d DESC", $args);
    $day = function ($r) { return $r ? ['d' => $r['d'], 'n' => (int) $r['n']] : null; };
    return [
        'hi' => $b && $b['hi'] !== null ? (int) $b['hi'] : null,
        'lo' => $b && $b['lo'] !== null ? (int) $b['lo'] : null,
        'best' => $day($days[0] ?? null),
        'worst' => count($days) > 1 ? $day(end($days)) : null,
    ];
}

/**
 * Une page de mouvements d'un membre, du plus récent au plus ancien, filtrée par jeu ($game '' : tous).
 * $before : id du dernier mouvement de la page précédente (0 : première page). Renvoie [mouvements, id pour la page suivante ou 0].
 */
function histo_moves(int $user, ?string $day0, string $game, int $before): array
{
    $sql = 'SELECT id, game, delta, balance, note, at FROM casino_log WHERE user_id = ?';
    $args = [$user];
    if ($day0) {
        // Le premier mouvement de la période, trouvé par l'index sur « at » : la suite ne lit que ses propres lignes.
        $sql .= ' AND id >= ?';
        $args[] = (int) (val('SELECT id FROM casino_log WHERE at >= ? ORDER BY at, id LIMIT 1', [$day0 . ' 00:00:00']) ?: PHP_INT_MAX);
    }
    if ($game !== '') { $sql .= ' AND game = ?'; $args[] = $game; }
    if ($before) { $sql .= ' AND id < ?'; $args[] = $before; }
    $rows = all($sql . ' ORDER BY id DESC LIMIT ' . (HISTO_PAGE + 1), $args);
    $more = count($rows) > HISTO_PAGE;
    if ($more) array_pop($rows);
    return [$rows, $more ? (int) end($rows)['id'] : 0];
}

/** Somme des mouvements de chaque jour donné (« AAAA-MM-JJ » => total), avec le même filtre de jeu. */
function histo_day_totals(int $user, array $days, string $game): array
{
    if (!$days) return [];
    $sql = 'SELECT d, SUM(entree) - SUM(sortie) n FROM casino_days WHERE user_id = ? AND d IN (' . implode(',', array_fill(0, count($days), '?')) . ')';
    $args = array_merge([$user], $days);
    if ($game !== '') { $sql .= ' AND game = ?'; $args[] = $game; }
    $out = [];
    foreach (all($sql . ' GROUP BY d', $args) as $r) $out[$r['d']] = (int) $r['n'];
    return $out;
}

/** « Aujourd'hui », « Hier » ou « lundi 14 décembre » (l'année si ce n'est pas celle en cours). */
function histo_day_label(string $day): string
{
    if ($day === date('Y-m-d')) return "Aujourd'hui";
    if ($day === date('Y-m-d', strtotime('yesterday'))) return 'Hier';
    $t = strtotime($day);
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $jours[(int) date('w', $t)] . ' ' . date('j', $t) . ' ' . $mois[(int) date('n', $t) - 1] . (date('Y', $t) !== date('Y') ? ' ' . date('Y', $t) : '');
}

/** Un nombre de jetons signé : « +1 200 » ou « −350 ». */
function histo_signed(int $n): string { return ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . fmt_chips(abs($n)); }
