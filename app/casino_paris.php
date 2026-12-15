<?php
declare(strict_types=1);

/* Paris entre membres : les règles (cotes, partage du pot) sont dans casino_rules.php ; ici, la base.
   casino_bets : un pari, retrouvé par son code (le lien à partager). casino_bet_stakes : une ligne par membre et par
   réponse jouée (miser encore sur la même réponse s'ajoute à la ligne). */

/** Le pari et son état du moment (state : voir bet_state), ou null. */
function bet_get(string $code): ?array
{
    $b = one('SELECT b.*, u.username, u.profile_picture FROM casino_bets b LEFT JOIN users u ON u.id = b.user_id WHERE b.code = ?', [$code]);
    return $b ? bet_row($b) : null;
}
function bet_row(array $b): array
{
    $b['id'] = (int) $b['id'];
    $b['user_id'] = (int) $b['user_id'];
    $b['options'] = json_decode($b['options'], true);
    $b['winner'] = $b['winner'] === null ? null : (int) $b['winner'];
    $b['state'] = bet_state($b['status'], $b['closes_at'], time());
    return $b;
}
/** Les mises du pari, de la plus ancienne à la plus récente, avec le pseudo (null : compte supprimé). */
function bet_stakes(int $bet): array
{
    $rows = all('SELECT s.user_id, s.opt, s.amount, s.payout, s.at, u.username, u.profile_picture FROM casino_bet_stakes s LEFT JOIN users u ON u.id = s.user_id WHERE s.bet_id = ? ORDER BY s.at, s.user_id, s.opt', [$bet]);
    foreach ($rows as &$r) { $r['user_id'] = (int) $r['user_id']; $r['opt'] = (int) $r['opt']; $r['amount'] = (int) $r['amount']; $r['payout'] = $r['payout'] === null ? null : (int) $r['payout']; }
    unset($r);
    return $rows;
}
/** Qui peut fermer, régler ou annuler ce pari : son créateur et les admins. */
function bet_can_judge(array $b): bool { return $b['user_id'] === (int) me()['id'] || is_admin(); }
function bet_url(string $code): string { return '/casino/paris/' . $code; }
function bet_full_url(string $code): string { return (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . bet_url($code); }

/**
 * Crée un pari. $closes : fin des mises venue du formulaire (AAAA-MM-JJTHH:MM, heure de Paris) ou ''.
 * Renvoie [erreur, null] ou [null, code].
 */
function bet_create(int $user, string $question, string $details, array $options, string $closes, bool $listed): array
{
    [$err, $q, $opts] = bet_clean($question, $options);
    if ($err) return [$err, null];
    $details = trim($details);
    if (mb_strlen($details) > BET_DETAILS_MAX) return ['Les précisions sont trop longues (' . BET_DETAILS_MAX . ' caractères au plus).', null];
    $at = null;
    if ($closes !== '') {
        $t = DateTime::createFromFormat('!Y-m-d\TH:i', $closes) ?: DateTime::createFromFormat('!Y-m-d\TH:i:s', $closes);
        if (!$t) return ['La date de fin des mises est illisible.', null];
        if ($t->getTimestamp() <= time() + 60) return ['La fin des mises doit être dans le futur.', null];
        if ($t->getTimestamp() > time() + 366 * 86400) return ['La fin des mises doit être dans moins d\'un an.', null];
        $at = $t->format('Y-m-d H:i:s');
    }
    if ((int) val("SELECT COUNT(*) FROM casino_bets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR", [$user]) >= 20)
        return ['Doucement : 20 paris par heure au plus.', null];
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789'; // sans 0/o ni 1/l/i, qu'on confond en recopiant
    for ($try = 0; $try < 5; $try++) {
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        if (run('INSERT IGNORE INTO casino_bets (code, user_id, question, details, options, listed, closes_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$code, $user, $q, $details, json_encode($opts, JSON_UNESCAPED_UNICODE), $listed ? 1 : 0, $at])->rowCount()) return [null, $code];
    }
    return ['Le serveur n\'a pas trouvé de code libre, réessaie.', null];
}

/** Verrouille le pari le temps de $fn($bet), dans une transaction. */
function bet_tx(string $code, callable $fn)
{
    db()->beginTransaction();
    try {
        $b = one('SELECT * FROM casino_bets WHERE code = ? FOR UPDATE', [$code]);
        $out = $fn($b ? bet_row($b) : null);
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** Mise $amount jetons sur la réponse $opt. Renvoie un message d'erreur, ou null si c'est fait. */
function bet_place(int $user, string $code, int $opt, int $amount): ?string
{
    return bet_tx($code, function ($b) use ($user, $opt, $amount) {
        if (!$b) return 'Ce pari n\'existe pas.';
        if ($b['state'] !== 'open') return 'Les mises sont fermées.';
        if (!isset($b['options'][$opt])) return 'Choisis une réponse.';
        if ($amount < 1) return 'Indique combien tu mises.';
        $pool = (int) val('SELECT COALESCE(SUM(amount), 0) FROM casino_bet_stakes WHERE bet_id = ?', [$b['id']]);
        if ($amount > BET_POOL_MAX - $pool) return 'Le pot est plein : ' . fmt_chips(BET_POOL_MAX) . ' jetons au plus.';
        $note = mb_substr($b['question'], 0, 70) . ' → ' . $b['options'][$opt];
        if (!chips_move($user, -$amount, 'pari', $note)) return 'Tu n\'as que ' . fmt_chips(chips($user)) . ' jetons.';
        run('INSERT INTO casino_bet_stakes (bet_id, user_id, opt, amount) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)', [$b['id'], $user, $opt, $amount]);
        return null;
    });
}

/** Le créateur (ou un admin) ferme les mises avant l'heure prévue. */
function bet_close(string $code): ?string
{
    return bet_tx($code, function ($b) {
        if (!$b) return 'Ce pari n\'existe pas.';
        if (!bet_can_judge($b)) return 'Seul le créateur du pari peut le fermer.';
        if ($b['state'] !== 'open') return 'Les mises sont déjà fermées.';
        run("UPDATE casino_bets SET status = 'closed', closes_at = NOW() WHERE id = ?", [$b['id']]);
        return null;
    });
}

/**
 * La réponse $winner gagne : le pot est partagé (bet_payouts) et versé. Si personne ne l'avait jouée, tout le monde
 * récupère sa mise. Les parts des comptes supprimés ne sont versées à personne.
 */
function bet_settle(string $code, int $winner): ?string
{
    return bet_tx($code, function ($b) use ($winner) {
        if (!$b) return 'Ce pari n\'existe pas.';
        if (!bet_can_judge($b)) return 'Seul le créateur du pari désigne la bonne réponse.';
        if (!in_array($b['state'], ['open', 'closed'], true)) return 'Ce pari est déjà réglé.';
        if (!isset($b['options'][$winner])) return 'Choisis la bonne réponse.';
        $stakes = bet_stakes($b['id']);
        $pay = bet_payouts($stakes, $winner);
        $nobody = !array_filter($stakes, function ($s) use ($winner) { return $s['opt'] === $winner; });
        $per = [];
        foreach ($stakes as $k => $s) {
            run('UPDATE casino_bet_stakes SET payout = ? WHERE bet_id = ? AND user_id = ? AND opt = ?', [$pay[$k], $b['id'], $s['user_id'], $s['opt']]);
            if ($s['username'] !== null) $per[$s['user_id']] = ($per[$s['user_id']] ?? 0) + $pay[$k];
        }
        $note = mb_substr($b['question'], 0, 70) . ($nobody ? ' (remboursé)' : ' → ' . $b['options'][$winner]);
        foreach ($per as $u => $n) if ($n > 0) chips_move($u, $n, 'pari', $note);
        run("UPDATE casino_bets SET status = 'won', winner = ?, settled_at = NOW(), closes_at = LEAST(COALESCE(closes_at, NOW()), NOW()) WHERE id = ?", [$winner, $b['id']]);
        return null;
    });
}

/** Annule le pari : chacun récupère ce qu'il a misé. $force : sans vérifier les droits (compte supprimé). */
function bet_void(string $code, bool $force = false): ?string
{
    return bet_tx($code, function ($b) use ($force) { return bet_void_locked($b, $force); });
}
function bet_void_locked(?array $b, bool $force = false): ?string
{
    if (!$b) return 'Ce pari n\'existe pas.';
    if (!$force && !bet_can_judge($b)) return 'Seul le créateur du pari peut l\'annuler.';
    if (!in_array($b['state'], ['open', 'closed'], true)) return 'Ce pari est déjà réglé.';
    $per = [];
    foreach (bet_stakes($b['id']) as $s) if ($s['username'] !== null) $per[$s['user_id']] = ($per[$s['user_id']] ?? 0) + $s['amount'];
    run('UPDATE casino_bet_stakes SET payout = amount WHERE bet_id = ?', [$b['id']]);
    foreach ($per as $u => $n) chips_move($u, $n, 'pari', mb_substr($b['question'], 0, 70) . ' (annulé, remboursé)');
    run("UPDATE casino_bets SET status = 'void', settled_at = NOW(), closes_at = LEAST(COALESCE(closes_at, NOW()), NOW()) WHERE id = ?", [$b['id']]);
    return null;
}

/** Quand un compte est supprimé (dans sa transaction) : ses paris pas encore réglés sont annulés et remboursés. */
function bets_of_deleted(int $user): void
{
    foreach (all("SELECT * FROM casino_bets WHERE user_id = ? AND status IN ('open', 'closed') FOR UPDATE", [$user]) as $b)
        bet_void_locked(bet_row($b), true);
}

/** Jetons posés sur des paris pas encore réglés, par membre (comptés dans les fortunes). */
function bets_pending(): array
{
    // La page Casino passe par ici : tant que bin/update.php n'a pas créé les tables (juste après un déploiement), elle s'affiche sans.
    try {
        return array_map('intval', array_column(all("SELECT s.user_id, SUM(s.amount) AS n FROM casino_bet_stakes s JOIN casino_bets b ON b.id = s.bet_id WHERE b.status IN ('open', 'closed') GROUP BY s.user_id"), 'n', 'user_id'));
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Les paris que ce membre voit dans la liste : ceux affichés pour tous, ceux qu'il a créés et ceux où il a misé.
 * Avec, pour chacun, le pot, le nombre de parieurs et sa propre mise.
 */
function bets_for(int $user, bool $finished, int $limit = 50): array
{
    $where = $finished ? "b.status IN ('won', 'void', 'dust')" : "b.status IN ('open', 'closed')";
    $rows = all("SELECT b.*, u.username, u.profile_picture,
            (SELECT COALESCE(SUM(amount), 0) FROM casino_bet_stakes WHERE bet_id = b.id) AS pot,
            (SELECT COUNT(DISTINCT user_id) FROM casino_bet_stakes WHERE bet_id = b.id) AS bettors,
            (SELECT COALESCE(SUM(amount), 0) FROM casino_bet_stakes WHERE bet_id = b.id AND user_id = ?) AS mine,
            (SELECT SUM(payout) FROM casino_bet_stakes WHERE bet_id = b.id AND user_id = ?) AS mine_back
        FROM casino_bets b LEFT JOIN users u ON u.id = b.user_id
        WHERE $where AND (b.listed = 1 OR b.user_id = ? OR EXISTS (SELECT 1 FROM casino_bet_stakes WHERE bet_id = b.id AND user_id = ?))
        ORDER BY " . ($finished ? 'b.settled_at DESC' : 'b.closes_at IS NULL, b.closes_at, b.id DESC') . " LIMIT $limit", [$user, $user, $user, $user]);
    return array_map(function ($b) {
        $b = bet_row($b);
        foreach (['pot', 'bettors', 'mine'] as $k) $b[$k] = (int) $b[$k];
        $b['mine_back'] = $b['mine_back'] === null ? null : (int) $b['mine_back'];
        return $b;
    }, $rows);
}
/** Nombre de paris de ce membre dont les mises sont fermées et qui attendent qu'il désigne la bonne réponse. */
function bets_to_judge(int $user): int
{
    return (int) val("SELECT COUNT(*) FROM casino_bets WHERE user_id = ? AND (status = 'closed' OR (status = 'open' AND closes_at <= NOW()))", [$user]);
}

/** Temps restant, en mots : « 3 j 4 h », « 2 h 10 min », « 5 min ». */
function bet_left(string $at): string
{
    $d = max(0, strtotime($at) - time());
    if ($d >= 86400) return floor($d / 86400) . ' j ' . floor($d % 86400 / 3600) . ' h';
    if ($d >= 3600) return floor($d / 3600) . ' h ' . floor($d % 3600 / 60) . ' min';
    return max(1, (int) ceil($d / 60)) . ' min';
}

/** Change dès qu'une mise arrive ou que l'état du pari bouge : la page ouverte sait alors qu'elle est en retard. */
function bet_version(array $b, array $stakes): string
{
    return substr(md5($b['state'] . '|' . count($stakes) . '|' . array_sum(array_column($stakes, 'amount'))), 0, 10);
}
